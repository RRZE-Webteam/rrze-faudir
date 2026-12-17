<?php

declare(strict_types=1);

use RRZE\FAUdir\Constants;

/** Exercise format-specific cached markup through the public shortcode. */
final class OutputCacheTest extends WP_UnitTestCase {
    /** The standard organization layout retains its marker across compact renders and cache hits. */
    public function testOrganizationFormatsKeepSeparateMarkup(): void {
        wp_set_current_user(0);
        update_option('rrze_faudir_options', ['api_key' => 'fixture']);
        /**
         * Provide an offline organization without affecting other requests.
         *
         * @param mixed $previous Earlier HTTP response.
         * @param array $args Request options.
         * @param string $url Requested URL.
         * @return mixed Local response or the previous HTTP result.
         */
        $fixture = static function ($previous, array $args, string $url) {
            if ($url !== Constants::API_BASE_URL . 'organizations/b123456789') {
                return $previous;
            }
            return ['response' => ['code' => 200], 'body' => wp_json_encode([
                'identifier' => 'b123456789', 'name' => 'Example Institute',
            ])];
        };
        add_filter('pre_http_request', $fixture, 1, 3);
        $shortcode = '[faudir display="org" orgid="b123456789" show="name" format="%s"]';
        $standard = do_shortcode(sprintf($shortcode, 'default'));
        self::assertStringContainsString('class="format-org-compact is-default"', $standard);
        $compact = do_shortcode(sprintf($shortcode, 'compact'));
        self::assertStringContainsString('class="format-org-compact"', $compact);
        self::assertSame($standard, do_shortcode(sprintf($shortcode, 'default')));
    }
}
