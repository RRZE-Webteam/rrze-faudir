<?php

use RRZE\FAUdir\Cache;
use RRZE\FAUdir\Config;
use RRZE\FAUdir\Constants;
use RRZE\FAUdir\CPT;
use RRZE\FAUdir\OutputCache;
use RRZE\FAUdir\Settings;

/** Exercise FAUdir admin actions through the WordPress AJAX and Settings API hooks. */
final class AdminPermissionsTest extends WP_Ajax_UnitTestCase {
    /**
     * Run an authenticated admin action and decode the JSON returned by WordPress.
     *
     * @param string $action Action suffix after rrze_faudir_.
     * @param array $fields Form fields including the action nonce.
     * @return array Decoded AJAX envelope.
     */
    private function request(string $action, array $fields): array {
        $this->_last_response = '';
        $_POST = $fields;
        try {
            $this->_handleAjax('rrze_faudir_' . $action);
        } catch (WPAjaxDieContinueException $e) {
            return json_decode($this->_last_response, true, 512, JSON_THROW_ON_ERROR);
        }
        self::fail('Expected the AJAX action to send a JSON response.');
    }

    /**
     * Provide a local directory response for the result card and publish-button tests.
     *
     * @return array WordPress HTTP response with one fictitious directory person.
     */
    public static function directoryResponse(): array {
        return [
            'response' => ['code' => 200],
            'body' => wp_json_encode(['data' => [[
                'identifier' => 'example123',
                'givenName' => 'Sample',
                'familyName' => 'Contact',
                'contacts' => [],
            ]]]),
        ];
    }

    /**
     * Check the same permission boundary for publication and the button in directory search.
     *
     * @dataProvider roleCases
     * @param string $role WordPress role to exercise.
     * @param bool $canSearch Whether the user may search the directory.
     * @param bool $canPublish Whether the user may publish a person.
     */
    public function testSearchAndPublication(string $role, bool $canSearch, bool $canPublish): void {
        $this->_setRole($role);
        (new Config())->setOption('api_key', 'fixture');
        add_filter('pre_http_request', [self::class, 'directoryResponse']);
        $fields = ['security' => wp_create_nonce('rrze_faudir_api_nonce'), 'person_id' => 'example123'];

        $search = $this->request('search_person', $fields);
        self::assertSame($canSearch, $search['success']);
        if ($canSearch) {
            self::assertStringContainsString('Sample Contact', $search['data']);
            self::assertSame($canPublish, str_contains($search['data'], 'add-person button'));
        }
        $created = $this->request('create_custom_person', $fields + ['person_name' => 'Sample Contact']);
        self::assertSame($canPublish, $created['success']);
        $posts = get_posts(['post_type' => 'custom_person', 'meta_key' => 'person_id', 'meta_value' => 'example123']);
        self::assertCount($canPublish ? 1 : 0, $posts);
        if ($canPublish) {
            self::assertSame('publish', $posts[0]->post_status);
        }
    }

    /**
     * List the expected permissions of the standard roles on a single site.
     *
     * @return array<string,array{string,bool,bool}> Role, search permission and publication permission.
     */
    public static function roleCases(): array {
        return [
            'subscriber' => ['subscriber', false, false],
            'contributor' => ['contributor', true, false],
            'author' => ['author', true, true],
            'administrator' => ['administrator', true, true],
        ];
    }

    /**
     * Run a search and check which directory endpoints were actually queried.
     *
     * @param array $fields Search criteria sent by the form.
     * @param array<string,array|WP_Error> $fixtures Expected endpoints and HTTP responses in request order.
     * @return array Decoded AJAX envelope.
     */
    private function search(array $fields, array $fixtures): array {
        $this->_setRole('author');
        (new Config())->setOption('api_key', 'fixture');
        $requests = [];
        /**
         * Supply local responses only for FAUdir calls.
         *
         * @param mixed $previous Existing filter result.
         * @param array $args Request options.
         * @param string $url Requested URL.
         * @return mixed The selected fixture or the previous HTTP result.
         */
        $respond = static function ($previous, array $args, string $url) use ($fixtures, &$requests) {
            if (!str_starts_with($url, Constants::API_BASE_URL)) {
                return $previous;
            }
            $endpoint = basename(wp_parse_url($url, PHP_URL_PATH));
            $requests[] = $endpoint;
            return $fixtures[$endpoint] ?? $previous;
        };
        add_filter('pre_http_request', $respond, 10, 3);
        try {
            $result = $this->request('search_person', $fields + ['security' => wp_create_nonce('rrze_faudir_api_nonce')]);
        } finally {
            remove_filter('pre_http_request', $respond);
        }
        self::assertSame(array_keys($fixtures), $requests);
        return $result;
    }

    /** Keep the public-entry requirement in the fieldset, before the inputs and outside the dynamic results. */
    public function testSearchFormDescribesPublicVisibilityBeforeInputs(): void {
        $settings = new Settings(new Config(), $this->createStub(CPT::class));
        ob_start();
        $settings->render_contacts_tab();
        $markup = ob_get_clean();
        $html = new WP_HTML_Tag_Processor($markup);
        self::assertTrue($html->next_tag('fieldset'));
        self::assertStringContainsString('faudir-search-visibility', $html->get_attribute('aria-describedby'));
        self::assertTrue($html->next_tag(['class_name' => 'faudir-person-search__notice']));
        self::assertSame('faudir-search-visibility', $html->get_attribute('id'));
        self::assertStringContainsString('public FAUdir entry', $markup);
        self::assertTrue($html->next_tag('input'));
        self::assertSame('given-name', $html->get_attribute('id'));
        self::assertTrue($html->next_tag(['class_name' => 'faudir-person-search__status']));
        self::assertSame('status', $html->get_attribute('role'));
    }

    /** A confirmed empty search points to the public portal without sending the search criteria. */
    public function testEmptySearchLinksToPublicDirectory(): void {
        $empty = ['response' => ['code' => 200], 'body' => '{"data":[]}'];
        $result = $this->search(['family_name' => 'Example'], ['persons' => $empty]);
        self::assertTrue($result['success']);
        self::assertStringContainsString('faudir-person-search__empty', $result['data']);
        self::assertStringNotContainsString('contact-card', $result['data']);
        $html = new WP_HTML_Tag_Processor($result['data']);
        self::assertTrue($html->next_tag('a'));
        self::assertSame('https://faudir.fau.de/public', $html->get_attribute('href'));
    }

    /**
     * Technical errors must never be presented as an empty public directory search.
     *
     * @dataProvider failedSearchCases
     * @param int $status HTTP status code.
     * @param string $body Raw directory response.
     */
    public function testFailedSearchReturnsAnError(int $status, string $body): void {
        $response = ['response' => ['code' => $status], 'body' => $body];
        $result = $this->search(['family_name' => 'Example'], ['persons' => $response]);
        self::assertFalse($result['success']);
        self::assertIsString($result['data']);
        self::assertNotSame('', $result['data']);
        self::assertStringNotContainsString('faudir-person-search__empty', $result['data']);
    }

    /**
     * Include error envelopes even when the directory supplies an empty list.
     *
     * @return array<string,array{int,string}> HTTP status and raw response body.
     */
    public static function failedSearchCases(): array {
        return [
            'unavailable' => [503, '{"data":[]}'],
            'malformed JSON' => [200, 'broken'],
            'missing data' => [200, '{}'],
            'invalid list' => [200, '{"data":"unexpected"}'],
            'invalid person' => [200, '{"data":[null]}'],
            'directory error' => [200, '{"data":[],"errors":["Search failed"]}'],
            'unsuccessful response' => [200, '{"data":[],"success":false}'],
        ];
    }

    /** An unavailable workplace lookup prevents a definitive negative answer. */
    public function testFailedWorkplaceLookupWithNoDirectMatchReturnsAnError(): void {
        $result = $this->search(['email' => 'sample@example.org'], [
            'contacts' => new WP_Error('http_request_failed', 'Simulated timeout'),
            'persons' => ['response' => ['code' => 200], 'body' => '{"data":[]}'],
        ]);
        self::assertFalse($result['success']);
        self::assertIsString($result['data']);
        self::assertNotSame('', $result['data']);
    }

    /** A direct email match remains usable when the workplace lookup fails. */
    public function testDirectEmailMatchSurvivesFailedWorkplaceLookup(): void {
        $result = $this->search(['email' => 'sample@example.org'], [
            'contacts' => new WP_Error('http_request_failed', 'Simulated timeout'),
            'persons' => self::directoryResponse(),
        ]);
        self::assertTrue($result['success']);
        self::assertStringContainsString('contact-card', $result['data']);
        self::assertStringContainsString('Sample Contact', $result['data']);
    }

    /** Match a mixed-case identifier with its published profile and present all available addresses. */
    public function testPersonCardWithOneNameAndMultipleEmails(): void {
        self::factory()->post->create([
            'post_type' => 'custom_person', 'post_status' => 'publish',
            'meta_input' => ['person_id' => 'example123'],
        ]);
        $result = $this->search(['family_name' => 'Example'], ['persons' => [
            'response' => ['code' => 200],
            'body' => wp_json_encode(['data' => [[
                'identifier' => 'Example123',
                'familyName' => 'Example & Co.',
                'email' => ['one@example.org', 'two@example.org'],
            ]]]),
        ]]);
        self::assertTrue($result['success']);
        self::assertStringContainsString('Example &amp; Co.', $result['data']);
        self::assertStringContainsString('one@example.org, two@example.org', $result['data']);
        self::assertStringNotContainsString('add-person', $result['data']);
    }

    /** Reject missing criteria and single-character name filters before any directory request. */
    public function testInvalidCriteriaDoNotQueryTheDirectory(): void {
        foreach ([[], ['family_name' => '   '], ['given_name' => ' A '], ['family_name' => 'Ö'], ['email' => 'test@']] as $fields) {
            $result = $this->search($fields, []);
            self::assertFalse($result['success']);
            self::assertIsString($result['data']);
        }
    }

    /** Existing profiles offer editing only to users with permission to edit that post. */
    public function testExistingProfileActionsRespectEditPermission(): void {
        (new Config())->setOption('api_key', 'fixture');
        add_filter('pre_http_request', [self::class, 'directoryResponse']);
        $post = self::factory()->post->create([
            'post_type' => 'custom_person', 'post_status' => 'publish',
            'meta_input' => ['person_id' => 'example123'],
        ]);
        foreach (['administrator' => true, 'contributor' => false] as $role => $canEdit) {
            $this->_setRole($role);
            $result = $this->request('search_person', [
                'security' => wp_create_nonce('rrze_faudir_api_nonce'), 'person_id' => 'example123',
            ]);
            self::assertTrue($result['success']);
            self::assertStringContainsString('Sample Contact', $result['data']);
            self::assertStringNotContainsString('add-person', $result['data']);
            $html = new WP_HTML_Tag_Processor($result['data']);
            self::assertSame($canEdit, $html->next_tag(['tag_name' => 'a', 'class_name' => 'edit-person']));
            if ($canEdit) {
                self::assertSame(get_edit_post_link($post, 'raw'), $html->get_attribute('href'));
            }
        }
    }

    /** Ensure a rejected WordPress insert is reported without an edit link or a new person. */
    public function testRejectedInsertReturnsAnError(): void {
        $this->_setRole('author');
        add_filter('wp_insert_post_empty_content', '__return_true');
        $result = $this->request('create_custom_person', [
            'security' => wp_create_nonce('rrze_faudir_api_nonce'),
            'person_name' => 'Sample Contact',
            'person_id' => 'example123',
        ]);
        self::assertFalse($result['success']);
        self::assertIsString($result['data']);
        self::assertSame([], get_posts(['post_type' => 'custom_person', 'meta_key' => 'person_id', 'meta_value' => 'example123']));
    }

    /** Ensure only administrators with the corresponding nonce can modify cache or defaults. */
    public function testMaintenanceRequiresCapabilityAndActionNonce(): void {
        $config = new Config();
        $config->setOption('cache_timeout', 47);
        set_transient('faudir_test_admin', 'cached', 300);
        $actions = ['clear_cache' => 'rrze_faudir_clear_cache', 'reset_defaults' => 'rrze_faudir_reset_defaults_nonce'];
        $this->_setRole('author');
        foreach ($actions as $action => $nonce) {
            self::assertFalse($this->request($action, ['security' => wp_create_nonce($nonce)])['success']);
        }
        $this->_setRole('administrator');
        foreach (array_keys($actions) as $action) {
            try {
                $this->request($action, ['security' => wp_create_nonce('rrze_faudir_api_nonce')]);
                self::fail('Expected the unrelated nonce to be rejected.');
            } catch (WPAjaxDieStopException $e) {
                self::assertSame('-1', $e->getMessage());
            }
        }
        self::assertSame('cached', get_transient('faudir_test_admin'));
        self::assertSame(47, $config->get('cache_timeout'));
        self::assertTrue($this->request('reset_defaults', ['security' => wp_create_nonce($actions['reset_defaults'])])['success']);
        self::assertSame($config->getAll()['cache_timeout'], $config->get('cache_timeout'));
    }

    /**
     * Clear local FAUdir options including cached reads while preserving network and other-site transients.
     *
     * @group ms-required
     */
    public function testCacheClearStaysOnCurrentBlog(): void {
        $this->_setRole('administrator');
        $other = self::factory()->blog->create();
        $key = 'faudir_test_admin';
        set_transient($key, 'current', 300);
        set_transient('other_plugin_test', 'unrelated', 300);
        set_site_transient($key, 'network', 300);
        switch_to_blog($other);
        set_transient($key, 'second', 300);
        restore_current_blog();

        self::assertTrue($this->request('clear_cache', ['security' => wp_create_nonce('rrze_faudir_clear_cache')])['success']);
        self::assertFalse(get_transient($key));
        self::assertSame('unrelated', get_transient('other_plugin_test'));
        self::assertSame('network', get_site_transient($key));
        switch_to_blog($other);
        try {
            self::assertSame('second', get_transient($key));
        } finally {
            restore_current_blog();
        }
    }

    /**
     * Exercise the real maintenance endpoint with transients outside wp_options.
     *
     * @group ms-required
     */
    public function testExternalCacheClearRetiresBothGenerationsOnThisBlogOnly(): void {
        $this->_setRole('administrator');
        $other = self::factory()->blog->create();
        $cache = new Cache(Constants::API_BASE_URL);
        $initial = wp_using_ext_object_cache(true);
        try {
            $person = $cache->getTransientKeyForPerson('a123456789');
            $html = OutputCache::key(['format' => 'card']);
            set_transient($person, ['name' => 'Cached person'], 300);
            set_transient($html, 'Cached card', 300);
            set_transient('unrelated_setting', 'Preserve me', 300);
            switch_to_blog($other);
            $otherKey = OutputCache::key(['format' => 'card']);
            set_transient($otherKey, 'Other site', 300);
            restore_current_blog();

            self::assertTrue($this->request('clear_cache', ['security' => wp_create_nonce('rrze_faudir_clear_cache')])['success']);
            self::assertFalse(get_transient($cache->getTransientKeyForPerson('a123456789')));
            self::assertFalse(get_transient(OutputCache::key(['format' => 'card'])));
            self::assertSame('Preserve me', get_transient('unrelated_setting'));
            switch_to_blog($other);
            try {
                self::assertSame('Other site', get_transient(OutputCache::key(['format' => 'card'])));
            } finally {
                restore_current_blog();
            }
        } finally {
            wp_using_ext_object_cache($initial);
        }
    }

    /** The Advanced form must submit an explicit zero when its portrait checkbox is unchecked. */
    public function testProfilePortraitCheckboxReflectsSiteSetting(): void {
        $this->_setRole('administrator');
        do_action('admin_init');
        $config = new Config();
        self::assertFalse($config->get('enable_profile_portrait'));

        foreach ([false, true] as $enabled) {
            if ($enabled) {
                $config->setOption('enable_profile_portrait', 1);
            }
            ob_start();
            do_settings_sections('rrze_faudir_settings_advanced');
            $html = new WP_HTML_Tag_Processor(ob_get_clean());
            $inputs = [];
            while ($html->next_tag('input')) {
                if ($html->get_attribute('name') === 'rrze_faudir_options[enable_profile_portrait]') {
                    $inputs[] = [
                        $html->get_attribute('type'),
                        $html->get_attribute('value'),
                        $html->get_attribute('checked') !== null,
                    ];
                }
            }
            self::assertSame([['hidden', '0', false], ['checkbox', '1', $enabled]], $inputs);
        }
    }

    /**
     * Enabling portrait layout on one site leaves the default intact on another.
     *
     * @group ms-required
     */
    public function testProfilePortraitIsSiteSpecific(): void {
        $config = new Config();
        $config->setOption('enable_profile_portrait', 1);
        switch_to_blog(self::factory()->blog->create());
        try {
            self::assertFalse($config->get('enable_profile_portrait'));
        } finally {
            restore_current_blog();
        }
        self::assertSame(1, $config->get('enable_profile_portrait'));
    }

    /** Verify both form groups on the shared option and a separate programmatic organization write. */
    public function testPartialUpdatesRespectTheVerifiedFormGroup(): void {
        $config = new Config();
        $initial = [
            'version' => $config->getConfigVersion(),
            'api_key' => 'fixture',
            'person_slug' => 'staff',
            'cache_timeout' => 77,
            'enable_history' => 1,
            'enable_profile_portrait' => 1,
            'redirect_archivpage_uri' => '/archive',
            'show_output_fields_person_page' => ['email'],
            'default_organization' => ['name' => 'Example', 'ids' => [], 'orgnr' => ''],
        ];
        do_action('admin_init');
        $config->saveOptions($initial);
        $config->deleteOption('default_organization');
        unset($initial['default_organization']);
        self::assertSame($initial, $config->getRawOptions());
        do_action('load-options.php');

        $this->_setRole('contributor');
        $GLOBALS['option_page'] = 'rrze_faudir_general';
        try {
            self::assertTrue(current_user_can(apply_filters('option_page_capability_rrze_faudir_general', 'manage_options')));
            self::assertFalse(current_user_can(apply_filters('option_page_capability_rrze_faudir_admin', 'manage_options')));
            update_option('rrze_faudir_options', [
                'show_error_message' => 1, 'api_key' => '', 'person_slug' => 'changed',
                'cache_timeout' => 16, 'enable_history' => 0, 'redirect_archivpage_uri' => '/changed',
                'enable_profile_portrait' => 0, 'version' => 0, 'default_organization' => ['name' => 'Foreign'],
            ]);
            $initial['show_error_message'] = 1;
            self::assertSame($initial, $config->getRawOptions());

            $GLOBALS['option_page'] = 'rrze_faudir_admin';
            update_option('rrze_faudir_options', ['api_key' => 'unauthorized', 'enable_profile_portrait' => 0]);
            self::assertSame($initial, $config->getRawOptions());

            $this->_setRole('administrator');
            update_option('rrze_faudir_options', ['person_slug' => 'People Here', 'show_error_message' => 0]);
            $initial['person_slug'] = 'people-here';
            self::assertSame($initial, $config->getRawOptions());
            foreach ([0, 1] as $value) {
                update_option('rrze_faudir_options', ['enable_profile_portrait' => (string) $value]);
                $initial['enable_profile_portrait'] = $value;
                self::assertSame($initial, $config->getRawOptions());
            }
            update_option('rrze_faudir_options', null);
            self::assertSame($initial, $config->getRawOptions());
            unset($GLOBALS['option_page']);
            update_option('rrze_faudir_options', ['api_key' => 'unscoped']);
            self::assertSame($initial, $config->getRawOptions());
        } finally {
            unset($GLOBALS['option_page']);
        }
    }
}
