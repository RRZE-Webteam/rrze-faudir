<?php

declare(strict_types=1);

use RRZE\FAUdir\Config;
use RRZE\FAUdir\Constants;
use RRZE\FAUdir\OutputCache;
use RRZE\FAUdir\Template;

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
        rrze_faudir_assert_cached_section($standard, do_shortcode(sprintf($shortcode, 'default')));
        rrze_faudir_assert_cached_section($compact, do_shortcode(sprintf($shortcode, 'compact')));
    }

    /** Keep each card's section and link paired with its own heading across cached copies. */
    public function testCachedCardsKeepLocalLabelsAndEditorialIds(): void {
        $template = new Template(new Config(), dirname(__DIR__, 2) . '/templates/');
        $cards = $template->render('person_card', [
            'persons' => [
                ['identifier' => 'a123456789', 'givenName' => 'Ada', 'familyName' => 'Lovelace'],
                ['identifier' => 'b123456789', 'givenName' => 'Grace', 'familyName' => 'Hopper'],
            ],
            'show_fields' => ['displayname', 'link', 'image'], 'url' => 'https://example.org/', 'role' => '',
        ]);
        $editorial = '<section aria-labelledby="faudir-section-title-team"><h2 id="faudir-section-title-team">Team</h2></section>';
        $repeated = Template::refreshSectionIds($cards . $editorial);
        self::assertStringEndsWith($editorial, $repeated);
        $doc = new DOMDocument();
        $doc->loadHTML($cards . $repeated, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($doc);
        $ids = [];
        foreach ($xpath->query('//section[@class="format-card-container"]') as $section) {
            $id = $section->getAttribute('aria-labelledby');
            self::assertNotEmpty($id);
            self::assertSame($id, $xpath->evaluate('string(.//h1/@id)', $section));
            self::assertSame($id, $xpath->evaluate('string(.//a[@class="profile-identity"]/@aria-labelledby)', $section));
            $ids[] = $id;
        }
        self::assertCount(4, array_unique($ids));
    }

    /** Hidden person names and missing organization names must not create dangling labels. */
    public function testSectionsWithoutTitlesOmitHeadingAndLabel(): void {
        $template = new Template(new Config(), dirname(__DIR__, 2) . '/templates/');
        foreach (['person_card', 'person_compact', 'person_page', 'org_default', 'org_compact'] as $name) {
            $html = $template->render($name, [
                'persons' => [['identifier' => 'a123456789', 'givenName' => 'Ada']],
                'orgdata' => ['identifier' => 'b123456789'],
                'show_fields' => [], 'url' => 'https://example.org/', 'role' => '',
            ]);
            self::assertStringContainsString('<section', $html, $name);
            self::assertStringNotContainsString('aria-labelledby=', $html, $name);
            self::assertStringNotContainsString('<h1', $html, $name);
        }
    }

    /** Localized labels on image-only profile links follow the site locale. */
    public function testCardCacheSeparatesLocales(): void {
        $attributes = ['format' => 'card', 'lang' => 'en'];
        $key = OutputCache::key($attributes);
        /** Switch the WordPress translation locale independently of directory data. */
        $locale = static fn (): string => 'de_DE_formal';
        add_filter('locale', $locale);
        self::assertNotSame($key, OutputCache::key($attributes));
        remove_filter('locale', $locale);
        self::assertSame($key, OutputCache::key($attributes));
    }
}
