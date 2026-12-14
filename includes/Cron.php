<?php

declare(strict_types=1);

namespace RRZE\FAUdir;

defined('ABSPATH') || exit;

use RRZE\FAUdir\API;

final class Cron {
    protected Config $config;

    public function __construct(Config $config) {
        $this->config = $config;
    }

    /** Register the recurring start, one-off continuations and profile status tracking. */
    public function register_hooks(): void {
        add_action(Constants::CRON_HOOK_PERSON_AVAILABILITY, [$this, 'check_api_person_availability']);
        add_action(Constants::CRON_HOOK_AVAILABILITY_BATCH, [$this, 'check_api_person_availability']);
        add_action('transition_post_status', [$this, 'clear_previous_status_on_transition'], 10, 3);
        $this->migrate_scheduler_hook();
    }

    /** Schedule the regular twice-daily availability check for the current site. */
    public function on_plugin_activation(): void {
        if (!wp_next_scheduled(Constants::CRON_HOOK_PERSON_AVAILABILITY)) {
            wp_schedule_event(time(), Constants::CRON_INTERVAL, Constants::CRON_HOOK_PERSON_AVAILABILITY);
        }
    }

    /**
     * Remove outstanding availability work on the sites being deactivated.
     *
     * @param bool $network_wide Whether WordPress is deactivating the plugin network-wide.
     */
    public function on_plugin_deactivation(bool $network_wide = false): void {
        if (!$network_wide || !is_multisite()) {
            AvailabilityBatch::clear();
            return;
        }

        $offset = 0;
        do {
            $sites = get_sites(['network_id' => get_current_network_id(), 'fields' => 'ids',
                'number' => 100, 'offset' => $offset, 'orderby' => 'id', 'order' => 'ASC']);
            foreach ($sites as $site) {
                switch_to_blog((int) $site);
                try {
                    AvailabilityBatch::clear();
                } finally {
                    restore_current_blog();
                }
            }
            $offset += count($sites);
        } while (count($sites) === 100);
    }

    /** Replace the legacy schedule and ensure a recurring start exists on upgrades. */
    public function migrate_scheduler_hook(): void {
        wp_clear_scheduled_hook(Constants::CRON_HOOK_PERSON_AVAILABILITY_OLD);
        $this->on_plugin_activation();
    }

    /**
     * Process one bounded batch from a recurring start or a scheduled continuation.
     *
     * @param string $run_id ID supplied only by the continuation event.
     */
    public function check_api_person_availability(string $run_id = ''): void {
        $worker = new AvailabilityBatch($this->config, $this);
        $worker->process($run_id);
    }

    /**
     * Check the stored directory ID and apply a confirmed observation to this profile.
     *
     * @param int $post_id WordPress profile ID.
     * @param API $api Directory client.
     * @param string $run_id Stable ID across retries of the same scheduled pass.
     * @param bool $can_change_status Whether a manual caller may change publication status.
     * @return array|\WP_Error Fresh person data, confirmed absence, or diagnostic error.
     */
    public function check_single_post(int $post_id, API $api, string $run_id = '', bool $can_change_status = true): array|\WP_Error {
        global $wpdb;
        // A manual refresh can overlap the cron. Connection-scoped locks also release on a fatal exit.
        $lock = 'rrze_faudir_post_' . md5(DB_NAME . ':' . $wpdb->posts . ':' . $post_id);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) !== 1) {
            return new \WP_Error('faudir_check_busy', __('This profile is already being checked.', 'rrze-faudir'));
        }
        try {
            $person_id = (string) get_post_meta($post_id, 'person_id', true);
            $result = $api->checkPersonAvailability($person_id);
            $missing = is_wp_error($result) && $result->get_error_code() === API::PERSON_MISSING;
            if (is_wp_error($result) && !$missing) {
                return $result;
            }

            // Refresh the cache after HTTP: an editor could have changed the profile in the meantime.
            wp_cache_delete($post_id, 'posts');
            wp_cache_delete($post_id, 'post_meta');
            if ($person_id !== (string) get_post_meta($post_id, 'person_id', true)
                || get_post_type($post_id) !== $this->config->get('person_post_type')) {
                return new \WP_Error('faudir_profile_changed', __('The profile changed during the availability check.', 'rrze-faudir'));
            }

            $status = get_post_status($post_id);
            $auto_private = $status === Constants::PERSON_STATUS_ON_MISSING
                && get_post_meta($post_id, Constants::META_PREV_STATUS, true) === 'publish';
            if ($status !== 'publish' && !$auto_private) {
                return $result;
            }

            $check = self::get_availability_state($post_id);
            // Invalidate only on a change of availability, not for each healthy cron record.
            if (($missing && $check['count'] === 0) || (!$missing && $check['count'] > 0 && $run_id !== '')) {
                Cache::invalidatePersonLists();
                OutputCache::invalidate();
            }
            if (!$missing) {
                $check['count'] = 0;
                $check['last_failure_at'] = 0;
            } elseif ($run_id === '' || $check['run_id'] !== $run_id) {
                $check['count']++;
                $check['last_failure_at'] = time();
            }
            if ($run_id !== '') {
                $check['run_id'] = $run_id;
            }
            // Persist count and run together. A retried worker can finish a status change without counting twice.
            if ($check !== get_post_meta($post_id, Constants::META_AVAILABILITY_CHECK, true)
                && !update_post_meta($post_id, Constants::META_AVAILABILITY_CHECK, $check)) {
                return new \WP_Error('faudir_save_failed', __('Unable to save the availability check.', 'rrze-faudir'));
            }
            if (!$missing) {
                update_post_meta($post_id, Constants::META_LAST_SUCCESS_AT, time());
            }
            if (!$can_change_status) {
                return $result;
            }

            if ($missing && $status === 'publish' && $check['count'] >= Constants::PERSON_AVAILABILITY_MAX_FAILURES) {
                $update = $this->change_profile_status($post_id, Constants::PERSON_STATUS_ON_MISSING);
                if (is_wp_error($update)) {
                    return $update;
                }
                $this->add_private_alert($post_id, 'publish');
            } elseif (!$missing && $auto_private) {
                $update = $this->change_profile_status($post_id, 'publish');
                if (is_wp_error($update)) {
                    return $update;
                }
            }
            return $result;
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    /**
     * Read the confirmed failure series for the current person ID.
     *
     * @param int $post_id WordPress profile ID.
     * @return array{person_id:string, count:int, last_failure_at:int, run_id:string} Current series.
     */
    public static function get_availability_state(int $post_id): array {
        $person_id = (string) get_post_meta($post_id, 'person_id', true);
        $check = get_post_meta($post_id, Constants::META_AVAILABILITY_CHECK, true);
        if (is_array($check) && ($check['person_id'] ?? null) === $person_id) {
            return $check;
        }
        return ['person_id' => $person_id, 'count' => 0, 'last_failure_at' => 0, 'run_id' => ''];
    }

    /**
     * Persist the new status and retain the recovery marker only for a successful automatic withdrawal.
     *
     * @param int $post_id WordPress profile ID.
     * @param string $status Published or automatically private.
     * @return true|\WP_Error Whether WordPress applied the requested transition.
     */
    private function change_profile_status(int $post_id, string $status): true|\WP_Error {
        $post = ['ID' => $post_id, 'post_status' => $status];
        if ($status === Constants::PERSON_STATUS_ON_MISSING) {
            $post['meta_input'] = [Constants::META_PREV_STATUS => 'publish'];
        }
        $updated = wp_update_post($post, true);
        if (is_wp_error($updated)) {
            return $updated;
        }
        if (get_post_status($post_id) !== $status) {
            if ($status === Constants::PERSON_STATUS_ON_MISSING) {
                delete_post_meta($post_id, Constants::META_PREV_STATUS);
            }
            return new \WP_Error('faudir_status_unchanged', __('WordPress could not change the profile status.', 'rrze-faudir'));
        }
        if ($status === 'publish') {
            delete_post_meta($post_id, Constants::META_PREV_STATUS);
        }
        return true;
    }

    /**
     * Release an automatic withdrawal marker when an editor moves the post out of private.
     *
     * @param string $new_status New post status.
     * @param string $old_status Previous post status.
     * @param \WP_Post $post Affected post.
     */
    public function clear_previous_status_on_transition(string $new_status, string $old_status, \WP_Post $post): void {
        if ($old_status === Constants::PERSON_STATUS_ON_MISSING && $new_status !== $old_status
            && $post->post_type === $this->config->get('person_post_type')) {
            delete_post_meta($post->ID, Constants::META_PREV_STATUS);
        }
    }

    /**
     * Record an automatic withdrawal for the dashboard widget.
     *
     * @param int $post_id WordPress profile ID.
     * @param string $old_status Status immediately before the withdrawal.
     */
    private function add_private_alert(int $post_id, string $old_status): void {
        $opt = get_option(Constants::OPTION_DASHBOARD_PRIVATE_ALERTS, []);
        if (!is_array($opt)) {
            $opt = [];
        }

        $items = isset($opt['items']) && is_array($opt['items']) ? $opt['items'] : [];

        array_unshift($items, [
            'post_id'     => $post_id,
            'old_status'  => $old_status,
            'at'          => time(),
        ]);

        $items = array_slice($items, 0, 20);

        $opt['items']   = $items;
        $opt['count']   = isset($opt['count']) ? ((int) $opt['count'] + 1) : 1;
        $opt['last_at'] = time();

        update_option(Constants::OPTION_DASHBOARD_PRIVATE_ALERTS, $opt, false);
    }
}
