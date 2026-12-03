<?php

use RRZE\FAUdir\Config;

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

    /** Verify both form groups on the shared option and a separate programmatic organization write. */
    public function testPartialUpdatesRespectTheVerifiedFormGroup(): void {
        $config = new Config();
        $initial = [
            'version' => $config->getConfigVersion(),
            'api_key' => 'fixture',
            'person_slug' => 'staff',
            'cache_timeout' => 77,
            'enable_history' => 1,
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
                'version' => 0, 'default_organization' => ['name' => 'Foreign'],
            ]);
            $initial['show_error_message'] = 1;
            self::assertSame($initial, $config->getRawOptions());

            $GLOBALS['option_page'] = 'rrze_faudir_admin';
            update_option('rrze_faudir_options', ['api_key' => 'unauthorized']);
            self::assertSame($initial, $config->getRawOptions());

            $this->_setRole('administrator');
            update_option('rrze_faudir_options', ['person_slug' => 'People Here', 'show_error_message' => 0]);
            $initial['person_slug'] = 'people-here';
            self::assertSame($initial, $config->getRawOptions());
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
