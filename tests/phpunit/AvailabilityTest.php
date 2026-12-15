<?php

declare(strict_types=1);

use RRZE\FAUdir\API;
use RRZE\FAUdir\Config;
use RRZE\FAUdir\Constants;
use RRZE\FAUdir\Cron;
use RRZE\FAUdir\OutputCache;

/** Exercises both availability entry points against WordPress with offline HTTP fixtures. */
final class AvailabilityTest extends WP_Ajax_UnitTestCase {
    private const PERSON = 'a123456789';
    private const RECORD = ['identifier' => self::PERSON, 'givenName' => 'Example', 'familyName' => 'Person', 'contacts' => []];
    private const QUERY = Constants::API_BASE_URL . 'persons?limit=1&offset=0&lq=identifier%3D' . self::PERSON;
    private Cron $cron;
    private API $api;
    private array|WP_Error $response;
    private array $urls = [];

    /** Configure an isolated profile client and supply a valid default response. */
    public function set_up(): void {
        parent::set_up();
        update_option('rrze_faudir_options', ['api_key' => 'offline-test-key']);
        $config = new Config();
        $this->api = new API($config);
        $this->cron = new Cron($config);
        $this->respond(200, self::page([self::RECORD]));
        add_filter('pre_http_request', [$this, 'directory_response'], 1, 3);
    }

    /**
     * Intercept only the plugin's directory HTTP requests.
     *
     * @param mixed $previous Existing filter result.
     * @param array $args Request options.
     * @param string $url Requested URL.
     * @return mixed Fixture response or the previous HTTP filter result.
     */
    public function directory_response($previous, array $args, string $url) {
        if (str_starts_with($url, Constants::API_BASE_URL)) {
            $this->urls[] = $url;
            return $this->response;
        }
        return $previous;
    }

    /**
     * Select a JSON response for subsequent checks.
     *
     * @param int $status HTTP status code.
     * @param array|string $body JSON value or a raw malformed body.
     */
    private function respond(int $status, array|string $body): void {
        $this->response = [
            'headers' => ['content-type' => 'application/json'],
            'response' => ['code' => $status, 'message' => ''],
            'body' => is_string($body) ? $body : wp_json_encode($body),
        ];
    }

    /**
     * Construct the shape of the directory's response to an exact filtered page request.
     *
     * @param array $records Person records matching the query.
     * @return array Directory collection with native pagination fields.
     */
    private static function page(array $records): array {
        return [
            'data' => $records,
            'pagination' => [
                'limit' => 1, 'offset' => 0, 'page' => 1,
                'count' => count($records), 'total' => count($records), 'remaining' => 0,
            ],
        ];
    }

    /**
     * Create a local profile pointing to the fixture's directory record.
     *
     * @param string $status Initial WordPress status.
     * @return int Profile post ID.
     */
    private function profile(string $status = 'publish'): int {
        return self::factory()->post->create([
            'post_type' => 'custom_person', 'post_status' => $status,
            'meta_input' => ['person_id' => self::PERSON],
        ]);
    }

    /** Technical failures preserve status, timestamps and any existing confirmed series. */
    public function test_indeterminate_results_do_not_count(): void {
        $post = $this->profile();
        $this->respond(200, self::page([]));
        $this->cron->check_single_post($post, $this->api, 'first');
        $initial = Cron::get_availability_state($post);
        $this->assertSame(1, $initial['count']);
        foreach ([503, 503, 503, 503, 503, 503, 401, 429] as $i => $code) {
            $this->respond($code, ['message' => 'Unavailable']);
            $this->assertWPError($this->cron->check_single_post($post, $this->api, "outage-$i"));
        }
        $wrongTotal = self::page([]);
        $wrongTotal['pagination']['total'] = 1;
        $wrongShape = self::page([]);
        $wrongShape['data'] = new stdClass();
        foreach ([
            [404, ''], [404, ['message' => 'Person not found']], [404, '<html>Not found</html>'],
            [404, ['message' => 'Gateway misconfigured']], [200, 'broken'], [200, []],
            [202, self::page([])], [200, ['errors' => ['Query failed']] + self::page([])],
            [200, ['data' => []]], [200, $wrongTotal], [200, $wrongShape],
            [200, self::page([['identifier' => self::PERSON]])],
            [200, self::page([['identifier' => 'b123456789'] + self::RECORD])],
            [200, self::page([self::RECORD, self::RECORD])],
        ] as [$code, $body]) {
            $this->respond($code, $body);
            $result = $this->cron->check_single_post($post, $this->api, 'invalid');
            $this->assertWPError($result);
            $this->assertNotSame(API::PERSON_MISSING, $result->get_error_code());
        }
        $this->response = new WP_Error('http_request_failed', 'Simulated timeout');
        $this->assertWPError($this->cron->check_single_post($post, $this->api, 'timeout'));
        $this->assertSame($initial, Cron::get_availability_state($post));
        $this->assertSame('publish', get_post_status($post));
    }

    /** Missing and invalid IDs or API keys never trigger a directory request or a failure increment. */
    public function test_unconfigured_checks_are_indeterminate(): void {
        $post = $this->profile();
        update_post_meta($post, 'person_id', '!');
        $this->assertWPError($this->cron->check_single_post($post, $this->api, 'no-id'));
        update_post_meta($post, 'person_id', self::PERSON);
        update_option('rrze_faudir_options', ['api_key' => '']);
        $this->assertWPError($this->cron->check_single_post($post, new API(new Config()), 'no-key'));
        $this->assertSame([], $this->urls);
        $this->assertSame(0, Cron::get_availability_state($post)['count']);
    }

    /** A public URL from legacy data is checked through the same exact search. */
    public function test_legacy_profile_url_and_confirmed_empty_search(): void {
        $post = $this->profile();
        update_post_meta($post, 'person_id', Constants::FAUDIR_PUBLIC_PERSON_PREFIX . self::PERSON . '?lang=en');
        $this->respond(200, self::page([]));
        $result = $this->cron->check_single_post($post, $this->api, 'first');
        $this->assertWPError($result);
        $this->assertSame(API::PERSON_MISSING, $result->get_error_code());
        $this->assertSame(1, Cron::get_availability_state($post)['count']);
        $this->assertSame([self::QUERY], $this->urls);
    }

    /** Only new confirmed checks contribute to withdrawal; the next live match restores the post. */
    public function test_six_confirmed_misses_then_recovery(): void {
        $post = $this->profile();
        update_post_meta($post, Constants::META_FAILURE_COUNT, 5);
        // Prime the regular rendering cache; it must not mask a withdrawal or a recovery.
        $this->respond(200, self::RECORD);
        $this->assertSame(self::PERSON, $this->api->getPerson(self::PERSON)['identifier']);
        $this->respond(200, self::page([]));
        for ($count = 1; $count <= Constants::PERSON_AVAILABILITY_MAX_FAILURES; $count++) {
            $this->cron->check_single_post($post, $this->api, "pass-$count");
            $this->cron->check_single_post($post, $this->api, "pass-$count");
            $this->assertSame($count, Cron::get_availability_state($post)['count']);
            $this->assertSame($count === 6 ? 'private' : 'publish', get_post_status($post));
        }
        $this->assertSame('publish', get_post_meta($post, Constants::META_PREV_STATUS, true));
        $this->respond(200, self::page([self::RECORD]));
        $this->cron->check_single_post($post, $this->api, 'recovered');
        $this->assertSame('publish', get_post_status($post));
        $this->assertSame('', get_post_meta($post, Constants::META_PREV_STATUS, true));
        $this->assertSame(0, Cron::get_availability_state($post)['count']);
        $this->assertSame(0, Cron::get_availability_state($post)['last_failure_at']);
    }

    /** Both list views explain a confirmed withdrawal until the next successful match. */
    public function test_private_profile_explanation_in_both_list_views(): void {
        $this->_setRole('editor');
        $post = $this->profile('private');
        update_post_meta($post, Constants::META_PREV_STATUS, 'publish');
        $this->respond(200, self::page([]));
        $this->cron->check_single_post($post, $this->api, 'missing');
        stick_post($post);
        set_current_screen('edit-custom_person');

        $states = get_post_states(get_post($post));
        $this->assertArrayHasKey('sticky', $states);
        $this->assertSame('private', array_key_last($states));
        $this->assertStringContainsString('faudir-auto-private', $states['private']);
        $this->assertStringContainsString('Automatically set to private', $states['private']);
        $this->assertStringContainsString('The public FAUdir API did not return this person.', $states['private']);
        $this->assertStringContainsString('The profile will be published again automatically when the next check finds this person.', $states['private']);

        // WordPress omits its own Private label when filtering by private status.
        $request = $_REQUEST;
        try {
            $_REQUEST['post_status'] = 'private';
            $this->assertSame($states['private'], get_post_states(get_post($post))['private']);
        } finally {
            $_REQUEST = $request;
        }
        $this->assertSame([self::QUERY], $this->urls);

        $this->respond(200, self::page([self::RECORD]));
        $this->cron->check_single_post($post, $this->api, 'recovered');
        $this->assertArrayNotHasKey('private', get_post_states(get_post($post)));
    }

    /** A legacy failure, outage or check for another person cannot prove a missing record. */
    public function test_private_profile_explanation_requires_current_evidence(): void {
        $this->_setRole('editor');
        $post = $this->profile('private');
        update_post_meta($post, Constants::META_PREV_STATUS, 'publish');
        update_post_meta($post, Constants::META_FAILURE_COUNT, 7);
        $this->respond(503, ['message' => 'Unavailable']);
        $this->cron->check_single_post($post, $this->api, 'outage');
        set_current_screen('edit-custom_person');
        $neutral = get_post_states(get_post($post))['private'];
        $this->assertStringContainsString('Automatically set to private', $neutral);
        $this->assertStringContainsString('The profile will be published again automatically when the next check finds this person.', $neutral);
        $this->assertStringNotContainsString('The public FAUdir API did not return this person.', $neutral);

        $this->respond(200, self::page([]));
        $this->cron->check_single_post($post, $this->api, 'missing');
        update_post_meta($post, 'person_id', 'b123456789');
        $this->assertSame($neutral, get_post_states(get_post($post))['private']);
    }

    /** Other screens, post types, statuses and users retain WordPress's original labels. */
    public function test_private_profile_explanation_is_scoped_to_authorized_person_rows(): void {
        $this->_setRole('editor');
        set_current_screen('edit-custom_person');
        $private = $this->profile('private');
        $label = _x('Private', 'post status');
        $this->assertSame($label, get_post_states(get_post($private))['private']);
        foreach (['publish', 'draft'] as $status) {
            $post = $this->profile($status);
            update_post_meta($post, Constants::META_PREV_STATUS, 'publish');
            $this->assertArrayNotHasKey('private', get_post_states(get_post($post)));
        }
        $other = self::factory()->post->create(['post_status' => 'private']);
        update_post_meta($other, Constants::META_PREV_STATUS, 'publish');
        $this->assertSame($label, get_post_states(get_post($other))['private']);

        update_post_meta($private, Constants::META_PREV_STATUS, 'publish');
        set_current_screen('custom_person');
        $this->assertSame($label, get_post_states(get_post($private))['private']);
        set_current_screen('edit-custom_person');
        $this->_setRole('subscriber');
        $this->assertSame($label, get_post_states(get_post($private))['private']);
        $this->assertSame([], $this->urls);
    }

    /** Quick Edit renders a replacement list row while the current screen is AJAX. */
    public function test_quick_edit_preserves_the_automatic_private_explanation(): void {
        // The plugin test bootstrap does not run wp-admin/admin-ajax.php.
        require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';
        add_action('wp_ajax_inline-save', 'wp_ajax_inline_save', 1);
        $this->_setRole('editor');
        $post = $this->profile('private');
        update_post_meta($post, Constants::META_PREV_STATUS, 'publish');
        $_POST = [
            'post_ID' => $post, 'post_type' => 'custom_person', 'post_view' => 'list',
            'screen' => 'edit-custom_person', 'keep_private' => 'private',
            '_inline_edit' => wp_create_nonce('inlineeditnonce'),
        ];
        try {
            $this->_handleAjax('inline-save');
        } catch (WPAjaxDieContinueException $exception) {
            // WordPress ends the Ajax response after rendering the new row.
        }
        $this->assertStringContainsString('Automatically set to private', $this->_last_response);
        $this->assertSame([], $this->urls);
    }

    /** A local publication decision is kept for private, draft and manually changed profiles. */
    public function test_manual_status_is_preserved_and_marked_legacy_profile_recovers(): void {
        $private = $this->profile('private');
        $draft = $this->profile('draft');
        $marked = $this->profile('private');
        update_post_meta($marked, Constants::META_PREV_STATUS, 'publish');
        $this->cron->check_single_post($private, $this->api, 'pass');
        $this->cron->check_single_post($draft, $this->api, 'pass');
        $this->cron->check_single_post($marked, $this->api, '', false);
        $this->assertSame('private', get_post_status($private));
        $this->assertSame('draft', get_post_status($draft));
        $this->assertSame('private', get_post_status($marked));
        $this->cron->check_single_post($marked, $this->api, 'pass');
        $this->assertSame('publish', get_post_status($marked));

        wp_update_post(['ID' => $marked, 'post_status' => 'private']);
        update_post_meta($marked, Constants::META_PREV_STATUS, 'publish');
        wp_update_post(['ID' => $marked, 'post_status' => 'draft']);
        wp_update_post(['ID' => $marked, 'post_status' => 'private']);
        $this->cron->check_single_post($marked, $this->api, 'next-pass');
        $this->assertSame('private', get_post_status($marked));
    }

    /** Failed transitions can be retried without losing the marker or counting a pass twice. */
    public function test_failed_status_updates_are_retryable(): void {
        $post = $this->profile();
        $this->respond(200, self::page([]));
        for ($i = 1; $i <= 5; $i++) {
            $this->cron->check_single_post($post, $this->api, "pass-$i");
        }
        add_filter('wp_insert_post_empty_content', '__return_true');
        $this->assertWPError($this->cron->check_single_post($post, $this->api, 'pass-6'));
        remove_filter('wp_insert_post_empty_content', '__return_true');
        $this->assertSame('publish', get_post_status($post));
        $this->assertSame('', get_post_meta($post, Constants::META_PREV_STATUS, true));

        $this->cron->check_single_post($post, $this->api, 'pass-6');
        $this->assertSame('private', get_post_status($post));
        $this->assertSame(6, Cron::get_availability_state($post)['count']);

        $this->respond(200, self::page([self::RECORD]));
        add_filter('wp_insert_post_empty_content', '__return_true');
        $this->assertWPError($this->cron->check_single_post($post, $this->api, 'pass-7'));
        remove_filter('wp_insert_post_empty_content', '__return_true');
        $this->assertSame('publish', get_post_meta($post, Constants::META_PREV_STATUS, true));
        $this->assertSame('private', get_post_status($post));
        $this->cron->check_single_post($post, $this->api, 'pass-7');
        $this->assertSame('publish', get_post_status($post));
    }

    /** A manual refresh keeps the new detail record while expiring stale list results and rendered cards. */
    public function test_manual_refresh_replaces_details_and_retires_output_and_lists(): void {
        $post = $this->profile();
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $query = ['q' => 'Example'];
        $this->api->getPersons(60, 0, $query);
        $oldKey = OutputCache::key(['identifier' => self::PERSON]);
        $this->respond(200, self::page([['givenName' => 'Updated'] + self::RECORD]));
        $_POST = ['post_id' => $post, 'security' => wp_create_nonce('rrze_faudir_refresh_person_data')];
        try {
            $this->_handleAjax('rrze_faudir_refresh_person_data');
        } catch (WPAjaxDieContinueException $exception) {
            // The AJAX test harness captures wp_send_json_success().
        }
        self::assertTrue(json_decode($this->_last_response, true)['success']);
        self::assertNotSame($oldKey, OutputCache::key(['identifier' => self::PERSON]));
        self::assertSame('Updated', $this->api->getPerson(self::PERSON)['givenName']);
        self::assertCount(2, $this->urls);
        self::assertSame('Updated', $this->api->getPersons(60, 0, $query)['data'][0]['givenName']);
        self::assertCount(3, $this->urls);
    }

    /** Healthy cron checks leave cached HTML intact until the person's availability changes. */
    public function test_cron_expires_output_on_loss_and_recovery_only(): void {
        $post = $this->profile();
        $key = OutputCache::key([]);
        $this->cron->check_single_post($post, $this->api, 'available');
        self::assertSame($key, OutputCache::key([]));
        $this->respond(200, self::page([]));
        $this->cron->check_single_post($post, $this->api, 'withdrawn');
        $withdrawn = OutputCache::key([]);
        self::assertNotSame($key, $withdrawn);
        $this->respond(200, self::page([self::RECORD]));
        $this->cron->check_single_post($post, $this->api, 'recovered');
        self::assertNotSame($withdrawn, OutputCache::key([]));
    }

    /** The manual endpoint uses the author's stored identifier and explains the technical failure. */
    public function test_manual_refresh_uses_stored_id_and_reports_outage(): void {
        $post = $this->profile();
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $this->respond(503, ['message' => 'Unavailable']);
        $_POST = [
            'post_id' => $post, 'person_id' => 'b123456789',
            'security' => wp_create_nonce('rrze_faudir_refresh_person_data'),
        ];
        try {
            $this->_handleAjax('rrze_faudir_refresh_person_data');
        } catch (WPAjaxDieContinueException $exception) {
            // The WordPress Ajax test harness captures wp_send_json_error() here.
        }
        $result = json_decode($this->_last_response, true);
        $this->assertFalse($result['success']);
        $this->assertStringContainsString('503', $result['data']['message']);
        $this->assertSame(0, $result['data']['failure_count']);
        $this->assertSame([self::QUERY], $this->urls);
    }
}
