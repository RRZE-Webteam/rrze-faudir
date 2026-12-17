<?php

declare(strict_types=1);

use RRZE\FAUdir\Config;
use RRZE\FAUdir\Constants;
use RRZE\FAUdir\Filters;
use RRZE\FAUdir\OutputCache;
use RRZE\FAUdir\Person;
use RRZE\FAUdir\SeoCompatibility;

/** Exercise profile link resolution independently of The SEO Framework. */
final class ProfileLinksTest extends WP_UnitTestCase {
    private const ID = 'a123456789';

    /** Supply the same offline person to the shortcode and public link filter. */
    public function set_up(): void {
        parent::set_up();
        wp_set_current_user(0);
        update_option('rrze_faudir_options', ['api_key' => 'fixture', 'redirect_to_canonicals' => false]);
        add_filter('pre_http_request', [$this, 'directoryResponse'], 1, 3);
    }

    /**
     * Respond to a directory detail request or an identifier search.
     *
     * @param mixed $previous Earlier response, if any.
     * @param array $args Request options.
     * @param string $url Requested URL.
     * @return mixed Directory fixture or the previous response for other endpoints.
     */
    public function directoryResponse($previous, array $args, string $url) {
        $person = ['identifier' => self::ID, 'givenName' => 'Ada', 'familyName' => 'Lovelace', 'contacts' => []];
        if ($url === Constants::API_BASE_URL . 'persons/' . self::ID) {
            $body = $person;
        } elseif (str_starts_with($url, Constants::API_BASE_URL . 'persons?')) {
            $body = ['data' => [$person]];
        } else {
            return $previous;
        }
        return ['response' => ['code' => 200], 'body' => wp_json_encode($body)];
    }

    /** Existing cards and external callers follow the same site setting and canonical metadata. */
    public function testProfileLinksFollowTheCanonicalSetting(): void {
        // Also simulate a disabled profile type when the optional TSF suite is loaded.
        add_filter('the_seo_framework_post_type_disabled', '__return_true');
        self::assertFalse(SeoCompatibility::isSupported());
        $id = self::factory()->post->create([
            'post_type' => 'custom_person', 'post_status' => 'publish',
            'meta_input' => ['person_id' => self::ID, '_genesis_canonical_uri' => home_url('/inactive/')],
        ]);
        $permalink = get_permalink($id);
        $canonical = home_url('/team/ada/');
        update_post_meta($id, 'canonical_url', $canonical);
        $person = new Person(['identifier' => self::ID, 'postid' => $id]);
        $card = '[faudir format="card" identifier="' . self::ID . '" show="displayname,link"]';

        self::assertSame($permalink, $person->getTargetURL());
        self::assertSame($permalink, Filters::get_target_url(self::ID));
        self::assertStringContainsString('href="' . esc_url($permalink) . '"', do_shortcode($card));

        (new Config())->setOption('redirect_to_canonicals', true);
        self::assertSame($canonical, $person->getTargetURL());
        self::assertSame($canonical, Filters::get_target_url(self::ID));
        self::assertStringContainsString('href="' . esc_url($canonical) . '"', do_shortcode($card));

        delete_post_meta($id, 'canonical_url');
        self::assertSame($permalink, $person->getTargetURL());
        self::assertSame($permalink, Filters::get_target_url(self::ID));
        self::assertStringContainsString('href="' . esc_url($permalink) . '"', do_shortcode($card));
    }

    /** A theme change must not reuse a compact card with a different set of profile links. */
    public function testCompactProfileActionIsLimitedToElementalAndEnabledLinks(): void {
        $profile = self::factory()->post->create([
            'post_type' => 'custom_person', 'post_status' => 'publish',
            'meta_input' => ['person_id' => self::ID],
        ]);
        $shortcode = '[faudir format="compact" identifier="' . self::ID . '" show="displayname,link"]';
        $target = 'href="' . esc_url(get_permalink($profile)) . '"';
        $original = do_shortcode($shortcode);
        self::assertSame(1, substr_count($original, $target));
        self::assertStringNotContainsString('class="profile-link"', $original);

        /** Return the parent template slug without installing or activating another theme. */
        $elemental = static fn(): string => 'FAU-Elemental';
        add_filter('template', $elemental);
        try {
            $html = do_shortcode($shortcode);
            self::assertSame(2, substr_count($html, $target));
            self::assertStringContainsString('class="profile-link"', $html);
            self::assertStringContainsString(esc_html__('View profile', 'rrze-faudir'), $html);
            $unlinked = do_shortcode(str_replace('displayname,link', 'displayname', $shortcode));
            self::assertStringNotContainsString('class="profile-link"', $unlinked);
            self::assertStringNotContainsString($target, $unlinked);
        } finally {
            remove_filter('template', $elemental);
        }
        rrze_faudir_assert_cached_section($original, do_shortcode($shortcode));
    }

    /** Scope the existing canonical filters to the public profile being viewed. */
    public function testCanonicalOnlyAppliesToTheQueriedPublicProfile(): void {
        $canonical = home_url('/team/ada/');
        $id = self::factory()->post->create([
            'post_type' => 'custom_person', 'post_status' => 'publish',
            'meta_input' => ['person_id' => self::ID, 'canonical_url' => $canonical],
        ]);
        $other = self::factory()->post->create(['post_status' => 'publish']);
        $this->go_to(get_permalink($id));
        self::assertSame($canonical, wp_get_canonical_url($id));
        self::assertSame(get_permalink($other), wp_get_canonical_url($other));
        self::assertSame($canonical, apply_filters('wpseo_canonical', get_permalink($id)));
        self::assertSame($canonical, apply_filters('rank_math/frontend/canonical', get_permalink($id)));

        $GLOBALS['wp_query']->is_preview = true;
        self::assertSame(get_permalink($id), wp_get_canonical_url($id));
        $GLOBALS['wp_query']->is_preview = false;
        wp_update_post(['ID' => $id, 'post_password' => 'example']);
        $this->go_to(get_permalink($id));
        self::assertSame(get_permalink($id), wp_get_canonical_url($id));
    }

    /** Directory-only entries still support explicit opt-out and the public lookup fallback. */
    public function testPersonWithoutLocalProfile(): void {
        $person = new Person(['identifier' => self::ID]);
        $directory = Constants::FAUDIR_PUBLIC_PERSON_PREFIX . self::ID;
        self::assertSame('', $person->getTargetURL(false));
        self::assertSame($directory, $person->getTargetURL());
        self::assertSame($directory, Filters::get_target_url(self::ID));
        self::assertSame('unchanged', Filters::filter_get_target_url('unchanged', '  '));
    }

    /** Changes to SEO metadata invalidate cards only when made on a directory profile. */
    public function testSeoMetadataInvalidatesOnlyProfileOutput(): void {
        $profile = self::factory()->post->create(['post_type' => 'custom_person', 'post_status' => 'publish']);
        $other = self::factory()->post->create();
        $attributes = ['format' => 'card', 'identifier' => self::ID];
        $generation = OutputCache::key($attributes);
        foreach (['_genesis_canonical_uri', '_social_image_url', '_social_image_id'] as $key) {
            update_post_meta($other, $key, 'unrelated');
            self::assertSame($generation, OutputCache::key($attributes));
            update_post_meta($profile, $key, 'first');
            $added = OutputCache::key($attributes);
            self::assertNotSame($generation, $added);
            update_post_meta($profile, $key, 'second');
            $changed = OutputCache::key($attributes);
            self::assertNotSame($added, $changed);
            delete_post_meta($profile, $key);
            $generation = OutputCache::key($attributes);
            self::assertNotSame($changed, $generation);
        }
    }
}
