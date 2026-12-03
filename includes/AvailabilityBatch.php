<?php

declare(strict_types=1);

namespace RRZE\FAUdir;

defined('ABSPATH') || exit;

/** Resume a site's twice-daily profile checks in bounded WP-Cron requests. */
final class AvailabilityBatch {
    private const SIZE = 10;
    private const BUDGET = 30;
    private const DELAY = 60;

    /**
     * @param Config $config Site configuration.
     * @param Cron $cron Applies each directory observation to its profile.
     * @param ?\Closure $clock Optional monotonic clock in seconds for testing time limits.
     */
    public function __construct(
        private Config $config,
        private Cron $cron,
        private ?\Closure $clock = null
    ) {}

    /** Return elapsed-clock seconds, independent of changes to the wall clock. */
    private function now(): float {
        return $this->clock === null ? hrtime(true) / 1e9 : ($this->clock)();
    }

    /** Identify the database and site's option table within the server-wide lock namespace. */
    private static function lock_name(): string {
        global $wpdb;
        return 'rrze_faudir_batch_' . md5(DB_NAME . ':' . $wpdb->options);
    }

    /**
     * Queue a replacement before the worker makes a request or yields to another worker.
     *
     * @param string $run_id Generation that may resume.
     * @return bool Whether a continuation exists.
     */
    private function schedule_continuation(string $run_id): bool {
        $hook = Constants::CRON_HOOK_AVAILABILITY_BATCH;
        $args = [$run_id];
        if (wp_next_scheduled($hook, $args) || wp_schedule_single_event(time() + self::DELAY, $hook, $args, true) === true) {
            return true;
        }
        do_action('rrze.log.error', 'FAUdir: Could not schedule availability batch.');
        return false;
    }

    /**
     * Advance only the saved generation. A delayed worker must never recreate a cancelled run.
     *
     * @param array $run Current saved state.
     * @param int $post_id Last processed post.
     * @return bool Whether this worker advanced the cursor.
     */
    private function checkpoint(array &$run, int $post_id): bool {
        global $wpdb;
        $previous = maybe_serialize($run);
        $run['cursor'] = $post_id;
        $updated = $wpdb->update($wpdb->options, ['option_value' => maybe_serialize($run)], [
            'option_name' => Constants::OPTION_AVAILABILITY_RUN,
            'option_value' => $previous,
        ]);
        wp_cache_delete(Constants::OPTION_AVAILABILITY_RUN, 'options');
        return $updated === 1;
    }

    /**
     * Process at most one batch, with a durable continuation queued before the first HTTP request.
     *
     * @param string $run_id Empty for a regular start, otherwise the generation to resume.
     */
    public function process(string $run_id = ''): void {
        global $wpdb;
        $deadline = $this->now() + self::BUDGET;
        $lock = self::lock_name();
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) !== 1) {
            // WP-Cron removes a one-off event before dispatch. Preserve the retry on contention.
            if ($run_id !== '' && (get_option(Constants::OPTION_AVAILABILITY_RUN, [])['id'] ?? '') === $run_id) {
                $this->schedule_continuation($run_id);
            }
            return;
        }

        try {
            $run = get_option(Constants::OPTION_AVAILABILITY_RUN, []);
            if ($run_id !== '' && ($run['id'] ?? '') !== $run_id) {
                return;
            }
            $post_type = (string) $this->config->get('person_post_type');
            if (!$run) {
                $upper = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT MAX(ID) FROM {$wpdb->posts} WHERE post_type = %s", $post_type
                ));
                if (!$upper) {
                    return;
                }
                $run = ['id' => wp_generate_uuid4(), 'upper' => $upper, 'cursor' => 0];
                if (!add_option(Constants::OPTION_AVAILABILITY_RUN, $run, '', false)) {
                    return;
                }
            }

            if (!$this->schedule_continuation($run['id'])) {
                return;
            }

            // One extra row tells us whether finishing a full batch also finishes the run.
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT p.ID FROM {$wpdb->posts} p
                 WHERE p.post_type = %s AND p.ID > %d AND p.ID <= %d
                   AND (p.post_status = 'publish' OR (p.post_status = 'private' AND EXISTS (
                       SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID
                       AND m.meta_key = %s AND m.meta_value = 'publish'
                   )))
                 ORDER BY p.ID LIMIT %d",
                $post_type, $run['cursor'], $run['upper'], Constants::META_PREV_STATUS, self::SIZE + 1
            ));
            if ($wpdb->last_error !== '') {
                return;
            }

            $api = new API($this->config);
            foreach (array_slice($ids, 0, self::SIZE) as $post_id) {
                if ($this->now() + API::HTTP_TIMEOUT > $deadline) {
                    return;
                }
                $result = $this->cron->check_single_post((int) $post_id, $api, $run['id']);
                if (is_wp_error($result) && $result->get_error_code() === 'faudir_check_busy') {
                    // A concurrent manual refresh holds the profile. Retry it with the same run ID.
                    return;
                }
                if (!$this->checkpoint($run, (int) $post_id)) {
                    return;
                }
            }

            if (count($ids) <= self::SIZE) {
                delete_option(Constants::OPTION_AVAILABILITY_RUN);
                wp_clear_scheduled_hook(Constants::CRON_HOOK_AVAILABILITY_BATCH, [$run['id']]);
            }
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    /** Remove this site's cursor and events, waiting for any bounded active batch to finish. */
    public static function clear(): void {
        global $wpdb;
        $lock = self::lock_name();
        $acquired = (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lock, self::BUDGET + API::HTTP_TIMEOUT));
        try {
            wp_unschedule_hook(Constants::CRON_HOOK_PERSON_AVAILABILITY);
            wp_unschedule_hook(Constants::CRON_HOOK_AVAILABILITY_BATCH);
            delete_option(Constants::OPTION_AVAILABILITY_RUN);
            delete_transient(Constants::TRANSIENT_AVAILABILITY_RUNNING);
        } finally {
            if ($acquired === 1) {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
            }
        }
    }
}
