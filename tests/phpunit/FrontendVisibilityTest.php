<?php

declare(strict_types=1);

use RRZE\FAUdir\Config;
use RRZE\FAUdir\Constants;
use RRZE\FAUdir\Template;

/** Exercise the site's error setting through its public renderers and HTML cache. */
final class FrontendVisibilityTest extends WP_UnitTestCase {
    private const PERSON = [
        'identifier' => 'a123456789', 'givenName' => 'Ada', 'familyName' => 'Lovelace', 'contacts' => [],
    ];
    private const ORG_ID = 'b123456789';

    /** Render as an anonymous visitor and serve directory data entirely from fixtures. */
    public function set_up(): void {
        parent::set_up();
        wp_set_current_user(0);
        add_filter('pre_http_request', [$this, 'directory_response'], 1, 3);
    }

    /**
     * Supply one directory person and an empty organization response.
     *
     * @param mixed  $previous Earlier fixture response, if any.
     * @param array  $args     HTTP request options.
     * @param string $url      Requested directory URL.
     * @return mixed The local fixture or the previous response for other URLs.
     */
    public function directory_response($previous, array $args, string $url) {
        $fixtures = [
            Constants::API_BASE_URL . 'persons/' . self::PERSON['identifier'] => self::PERSON,
            Constants::API_BASE_URL . 'organizations/' . self::ORG_ID => [],
        ];
        if (!array_key_exists($url, $fixtures)) {
            return $previous;
        }
        return [
            'response' => ['code' => 200],
            'headers' => ['content-type' => 'application/json'],
            'body' => wp_json_encode($fixtures[$url]),
        ];
    }

    /**
     * Change the setting through WordPress, retaining the offline API key.
     *
     * @param bool $visible Whether diagnostic messages may appear.
     */
    private function set_visibility(bool $visible): void {
        update_option('rrze_faudir_options', ['show_error_message' => $visible, 'api_key' => 'offline-test-key']);
    }

    /**
     * Check both the diagnostic text and its HTML marker in the rendered response.
     *
     * @param string $html    Rendered content.
     * @param bool   $visible Whether the diagnostic is expected.
     * @param string $message Expected diagnostic, or a distinctive fragment.
     */
    private function assert_diagnostic(string $html, bool $visible, string $message): void {
        if ($visible) {
            self::assertStringContainsString('faudir-error', $html);
            self::assertStringContainsString($message, wp_strip_all_tags($html));
        } else {
            self::assertStringNotContainsString('faudir-error', $html);
            self::assertStringNotContainsString($message, wp_strip_all_tags($html));
        }
    }

    /** The block's own validation and delegated shortcode errors respect the same option. */
    public function test_registered_block_validation_and_shortcode_errors(): void {
        foreach ([false, true] as $visible) {
            $this->set_visibility($visible);
            $block = do_blocks('<!-- wp:rrze-faudir/block {"display":"org"} /-->');
            $this->assert_diagnostic($block, $visible, 'orgid');

            $block = do_blocks('<!-- wp:rrze-faudir/block /-->');
            $this->assert_diagnostic($block, $visible, 'No people could be found');
            if (!$visible) {
                self::assertSame('', trim($block));
            }
        }
    }

    /** An intentionally empty shortcode result stays empty even with diagnostics enabled. */
    public function test_block_preserves_intentionally_empty_shortcode_output(): void {
        $this->set_visibility(true);
        add_filter('pre_do_shortcode_tag', '__return_empty_string');
        try {
            self::assertSame('', trim(do_blocks('<!-- wp:rrze-faudir/block /-->')));
        } finally {
            remove_filter('pre_do_shortcode_tag', '__return_empty_string');
        }
    }

    /** Repeated anonymous shortcode requests observe both directions of a setting change. */
    public function test_warm_shortcode_cache_observes_visibility_changes(): void {
        foreach ([true, false, true] as $visible) {
            $this->set_visibility($visible);
            $first = do_shortcode('[faudir]');
            $this->assert_diagnostic($first, $visible, 'No people could be found');
            $error_logs = did_action('rrze.log.error');
            self::assertSame($first, do_shortcode('[faudir]'));
            self::assertSame($error_logs, did_action('rrze.log.error'), 'The cache hit must not render the error again.');
        }
    }

    /** Exercise an empty result after the local taxonomy filter and an empty directory organization. */
    public function test_registered_shortcode_handles_filtered_people_and_empty_organization(): void {
        $this->set_visibility(false);
        $attributes = 'identifier="' . self::PERSON['identifier'] . '" show="displayname" url="#"';
        self::assertStringContainsString('Lovelace', do_shortcode('[faudir ' . $attributes . ']'));

        foreach ([false, true] as $visible) {
            $this->set_visibility($visible);
            $filtered = do_shortcode('[faudir ' . $attributes . ' category="unassigned-fixture"]');
            $this->assert_diagnostic($filtered, $visible, 'No people could be found');
            self::assertStringNotContainsString('Lovelace', $filtered);

            $organization = do_shortcode('[faudir display="org" orgid="' . self::ORG_ID . '"]');
            $this->assert_diagnostic($organization, $visible, 'No org entry could be found');
        }
    }

    /** Direct template consumers honor the same setting when their entire dataset is empty. */
    public function test_empty_template_datasets(): void {
        $template = new Template(new Config(), dirname(__DIR__, 2) . '/templates/');
        foreach ([false, true] as $visible) {
            $this->set_visibility($visible);
            foreach (['person_card', 'person_compact', 'person_list', 'person_page'] as $name) {
                $html = $template->render($name, ['persons' => [], 'show_fields' => []]);
                $this->assert_diagnostic($html, $visible, 'No contact entry could be found');
            }
            foreach (['org_compact', 'org_default'] as $name) {
                $html = $template->render($name, ['orgdata' => [], 'show_fields' => []]);
                $this->assert_diagnostic($html, $visible, 'No org entry could be found');
            }
        }
    }

    /** An empty list or table entry never causes a valid adjacent person to disappear. */
    public function test_mixed_template_entries_preserve_valid_people(): void {
        $template = new Template(new Config(), dirname(__DIR__, 2) . '/templates/');
        $data = [
            'persons' => [[], self::PERSON, ['error' => true, 'message' => 'Fixture lookup failed.']],
            'show_fields' => ['displayname'], 'format_displayname' => '', 'url' => '#', 'role' => '',
        ];
        foreach ([false, true] as $visible) {
            $this->set_visibility($visible);
            foreach (['person_list', 'person_table'] as $name) {
                $html = $template->render($name, $data);
                self::assertStringContainsString('Lovelace', $html);
                $this->assert_diagnostic($html, $visible, 'No contact entry could be found');
                $this->assert_diagnostic($html, $visible, 'Fixture lookup failed.');
            }
        }
    }
}
