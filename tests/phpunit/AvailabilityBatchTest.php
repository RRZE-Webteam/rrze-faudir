<?php

declare(strict_types=1);

use RRZE\FAUdir\AvailabilityBatch;
use RRZE\FAUdir\Config;
use RRZE\FAUdir\Constants;
use RRZE\FAUdir\Cron;

/** Verify batch selection, interruption and continuation against real WordPress tables. */
final class AvailabilityBatchTest extends WP_UnitTestCase {
    private Cron $cron;
    private AvailabilityBatch $worker;
    private int $clock = 0;
    private int $latency = 0;
    private bool $missing = false;
    private array $requests = [];

    /** Set up the scheduler with a controlled clock and an offline directory. */
    public function set_up(): void {
        parent::set_up();
        update_option('rrze_faudir_options', ['api_key' => 'offline-test-key']);
        $config = new Config();
        $this->cron = new Cron($config);
        $this->worker = new AvailabilityBatch($config, $this->cron, fn (): int => $this->clock);
        add_filter('pre_http_request', [$this, 'directory'], 1, 3);
    }

    /**
     * Simulate directory latency without slowing down the tests.
     *
     * @param mixed $response Previous fixture response.
     * @param array $args Request arguments.
     * @param string $url Endpoint.
     * @return mixed The current fixture or previous response for unrelated endpoints.
     */
    public function directory($response, array $args, string $url) {
        if (!str_starts_with($url, Constants::API_BASE_URL . 'persons?')) {
            return $response;
        }
        parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $query);
        $this->assertMatchesRegularExpression('/^identifier=a[0-9]{9}$/', $query['lq']);
        $id = substr($query['lq'], strlen('identifier='));
        $this->requests[] = $id;
        $this->clock += $this->latency;
        $rows = $this->missing ? [] : [['identifier' => $id, 'givenName' => 'Example', 'familyName' => 'Person', 'contacts' => []]];
        return [
            'response' => ['code' => 200],
            'headers' => ['content-type' => 'application/json'],
            'body' => wp_json_encode(['data' => $rows, 'pagination' => [
                'count' => count($rows), 'total' => count($rows), 'offset' => 0, 'limit' => 1, 'remaining' => 0, 'page' => 1,
            ]]),
        ];
    }

    /**
     * Create profiles in ID order with deterministic FAUdir identifiers.
     *
     * @param int $count Number of profiles to create.
     * @return int[] WordPress post IDs.
     */
    private function profiles(int $count): array {
        $ids = [];
        for ($i = 0; $i < $count; $i++) {
            $id = self::factory()->post->create(['post_type' => 'custom_person', 'post_status' => 'publish']);
            update_post_meta($id, 'person_id', sprintf('a%09d', $id));
            $ids[] = $id;
        }
        return $ids;
    }

    /** Profiles added mid-run wait for the next run. Changes to visibility never shift the cursor. */
    public function test_bounded_snapshot_and_repeated_delivery(): void {
        $ids = $this->profiles(23);
        wp_update_post(['ID' => $ids[11], 'post_status' => 'private']);
        wp_update_post(['ID' => $ids[12], 'post_status' => 'private']);
        update_post_meta($ids[12], Constants::META_PREV_STATUS, 'publish');
        $start = time();
        $this->worker->process();
        $state = get_option(Constants::OPTION_AVAILABILITY_RUN);
        $this->assertSame($ids[9], $state['cursor']);
        $this->assertCount(10, $this->requests);
        $event = wp_get_scheduled_event(Constants::CRON_HOOK_AVAILABILITY_BATCH, [$state['id']]);
        $this->assertGreaterThanOrEqual($start + 60, $event->timestamp);

        $new = $this->profiles(1)[0];
        wp_update_post(['ID' => $ids[0], 'post_status' => 'private']);
        $this->worker->process($state['id']);
        $this->assertCount(20, $this->requests);
        $this->worker->process($state['id']);
        $this->worker->process($state['id']);
        $this->assertCount(22, array_unique($this->requests));
        $this->assertCount(22, $this->requests);
        $this->assertSame('publish', get_post_status($ids[12]));
        $this->assertNotContains(get_post_meta($new, 'person_id', true), $this->requests);
        $this->assertFalse(get_option(Constants::OPTION_AVAILABILITY_RUN));
        $this->assertFalse(wp_next_scheduled(Constants::CRON_HOOK_AVAILABILITY_BATCH, [$state['id']]));
        $this->worker->process();
        $next = get_option(Constants::OPTION_AVAILABILITY_RUN);
        $this->assertSame($new, $next['upper']);
        $this->assertNotSame($state['id'], $next['id']);
    }

    /** Reserve the full HTTP timeout before starting each lookup. */
    public function test_slow_requests_resume_with_the_remaining_profiles(): void {
        $ids = $this->profiles(5);
        $this->latency = 14;
        $this->worker->process();
        $state = get_option(Constants::OPTION_AVAILABILITY_RUN);
        $this->assertSame($ids[1], $state['cursor']);
        $this->worker->process($state['id']);
        $this->assertCount(4, $this->requests);
        $this->worker->process($state['id']);
        $this->assertCount(5, $this->requests);
        $this->assertFalse(get_option(Constants::OPTION_AVAILABILITY_RUN));
    }

    /** Resume after an interruption between storing a missing result and advancing the cursor. */
    public function test_interruption_after_observation_does_not_increment_twice(): void {
        $ids = $this->profiles(2);
        $this->missing = true;
        add_action('added_post_meta', [$this, 'interrupt_after_observation'], 10, 3);
        try {
            $this->worker->process();
            $this->fail('The simulated interruption was not reached.');
        } catch (RuntimeException $error) {
            $this->assertSame('interrupted', $error->getMessage());
        } finally {
            remove_action('added_post_meta', [$this, 'interrupt_after_observation']);
        }
        $state = get_option(Constants::OPTION_AVAILABILITY_RUN);
        $this->assertSame(0, $state['cursor']);
        $this->assertSame(1, Cron::get_availability_state($ids[0])['count']);
        $this->worker->process($state['id']);
        foreach ($ids as $id) {
            $this->assertSame(1, Cron::get_availability_state($id)['count']);
        }
        $this->assertFalse(get_option(Constants::OPTION_AVAILABILITY_RUN));
    }

    /**
     * Simulate the worker exiting immediately after recording the first result.
     *
     * @param int $meta_id Added meta row.
     * @param int $post_id Affected profile.
     * @param string $key Added meta key.
     */
    public function interrupt_after_observation(int $meta_id, int $post_id, string $key): void {
        if ($key === Constants::META_AVAILABILITY_CHECK) {
            throw new RuntimeException('interrupted');
        }
    }

    /** A competing connection cannot start work; deactivation cancels a stale delivery. */
    public function test_exclusive_worker_and_deactivation_cleanup(): void {
        global $wpdb;
        $this->profiles(11);
        $other = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
        $lock = 'rrze_faudir_batch_' . md5(DB_NAME . ':' . $wpdb->options);
        try {
            $this->assertSame('1', $other->get_var($other->prepare('SELECT GET_LOCK(%s, 0)', $lock)));
            $this->worker->process();
            $this->assertSame([], $this->requests);
        } finally {
            $other->close();
        }
        $this->worker->process();
        $state = get_option(Constants::OPTION_AVAILABILITY_RUN);
        // A dispatched continuation has already been removed from WordPress's queue.
        wp_clear_scheduled_hook(Constants::CRON_HOOK_AVAILABILITY_BATCH, [$state['id']]);
        $other = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
        try {
            $this->assertSame('1', $other->get_var($other->prepare('SELECT GET_LOCK(%s, 0)', $lock)));
            $this->worker->process($state['id']);
            $this->assertNotFalse(wp_next_scheduled(Constants::CRON_HOOK_AVAILABILITY_BATCH, [$state['id']]));
        } finally {
            $other->close();
        }
        $this->cron->on_plugin_deactivation();
        $this->worker->process($state['id']);
        $this->assertCount(10, $this->requests);
        $this->assertFalse(wp_next_scheduled(Constants::CRON_HOOK_PERSON_AVAILABILITY));
        $this->assertFalse(wp_next_scheduled(Constants::CRON_HOOK_AVAILABILITY_BATCH, [$state['id']]));
        $this->assertFalse(get_option(Constants::OPTION_AVAILABILITY_RUN));
    }

    /**
     * A site's deactivation only cancels its own events; network deactivation clears all member sites.
     *
     * @group ms-required
     */
    public function test_multisite_cleanup(): void {
        $site = self::factory()->blog->create();
        $run = ['id' => wp_generate_uuid4(), 'cursor' => 0, 'upper' => 1];
        switch_to_blog($site);
        try {
            update_option(Constants::OPTION_AVAILABILITY_RUN, $run, false);
            wp_schedule_single_event(time() + 60, Constants::CRON_HOOK_AVAILABILITY_BATCH, [$run['id']]);
        } finally {
            restore_current_blog();
        }

        $this->cron->on_plugin_deactivation();
        $this->assertSame($run, get_blog_option($site, Constants::OPTION_AVAILABILITY_RUN));
        $this->cron->on_plugin_deactivation(true);
        switch_to_blog($site);
        try {
            $this->assertFalse(get_option(Constants::OPTION_AVAILABILITY_RUN));
            $this->assertFalse(wp_next_scheduled(Constants::CRON_HOOK_AVAILABILITY_BATCH, [$run['id']]));
        } finally {
            restore_current_blog();
        }
    }
}
