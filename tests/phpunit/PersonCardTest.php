<?php

declare(strict_types=1);

use RRZE\FAUdir\Config;
use RRZE\FAUdir\Constants;
use RRZE\FAUdir\Person;

/** Exercise theme-dependent cards through the registered block, shortcode and editor API. */
final class PersonCardTest extends WP_UnitTestCase {
    private const ID = 'a123456789';
    private const FIELDS = ['displayname', 'jobTitle', 'organization', 'teasertext', 'email', 'socialmedia'];
    private const BOTH = ['cardLayout' => 'horizontal', 'roundImage' => true];
    private int $htmlWrites = 0;
    private int $profileId;

    /** Render as a visitor with a published profile and an offline directory. */
    public function set_up(): void {
        parent::set_up();
        wp_set_current_user(0);
        update_option('rrze_faudir_options', ['api_key' => 'fixture']);
        add_filter('pre_http_request', [$this, 'directoryResponse'], 1, 3);
        $this->profileId = self::factory()->post->create([
            'post_type' => 'custom_person', 'post_status' => 'publish',
            'post_excerpt' => 'Research summary', 'meta_input' => ['person_id' => self::ID],
        ]);
        $hook = version_compare(get_bloginfo('version'), '6.8', '<') ? 'setted_transient' : 'set_transient';
        add_action($hook, [$this, 'countOutputWrites']);
    }

    /**
     * Count HTML cache writes independently of the directory response.
     *
     * @param string $key Transient name.
     */
    public function countOutputWrites(string $key): void {
        if (str_starts_with($key, Constants::TRANSIENT_PREFIX_SHORTCODE)) {
            ++$this->htmlWrites;
        }
    }

    /**
     * Return a person with distinct job, organization and contact details.
     *
     * @param mixed $previous Earlier HTTP response.
     * @param array $args Request options.
     * @param string $url Requested URL.
     * @return mixed Fixture response or the previous HTTP result.
     */
    public function directoryResponse($previous, array $args, string $url) {
        if ($url !== Constants::API_BASE_URL . 'persons/' . self::ID) {
            return $previous;
        }
        return ['response' => ['code' => 200], 'body' => wp_json_encode([
            'identifier' => self::ID, 'givenName' => 'Ada', 'familyName' => 'Lovelace',
            'email' => 'ada@example.org',
            'contacts' => [[
                'functionLabel' => ['en' => 'Researcher'],
                'organization' => ['longDescription' => ['en' => 'Example Institute']],
                'socials' => [['platform' => 'Website', 'url' => 'https://example.org/ada/']],
            ]],
        ])];
    }

    /** Simulate a child theme with FAU-Elemental as its parent. */
    public function elementalTemplate(): string {
        return 'FAU-Elemental';
    }

    /**
     * Describe the options supported by each parent theme.
     *
     * @return array[] Parent template, layout support and FAU-Elemental status.
     */
    public static function cardThemes(): array {
        return [
            'Elemental' => ['FAU-Elemental', true, true],
            'RRZE' => ['rrze-2019', true, false],
            'neutral' => ['twentytwentyfive', true, false],
            'legacy' => ['FAU-Einrichtungen', false, false],
        ];
    }

    /**
     * Pass saved attributes through WordPress block parsing and rendering.
     *
     * @param array $attributes Options overriding the default person card.
     * @return string Rendered block HTML.
     */
    private function render(array $attributes = []): string {
        $attributes += ['selectedFormat' => 'card', 'identifier' => self::ID, 'selectedFields' => self::FIELDS];
        return do_blocks('<!-- wp:rrze-faudir/block ' . serialize_block_attributes($attributes) . ' /-->');
    }

    /**
     * Inspect the name and the link target in the same card.
     *
     * @param array $fields Visible fields including the optional name link.
     * @return DOMXPath Queries for the rendered block.
     */
    private function profileCard(array $fields): DOMXPath {
        $html = $this->render([
            'selectedFields' => $fields,
            'format_displayname' => '#familyName#, #givenName#',
        ]);
        $doc = new DOMDocument();
        $doc->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        return new DOMXPath($doc);
    }

    /** A credited portrait shares one link with the formatted name, also on cache hits. */
    public function testPortraitAndNameShareOneAccessibleProfileLink(): void {
        (new Config())->setOption('default_visible_bildunterschrift', true);
        $id = self::factory()->attachment->create_upload_object(DIR_TESTDATA . '/images/test-image-3.jpg', $this->profileId);
        self::assertNotFalse(set_post_thumbnail($this->profileId, $id));
        wp_update_post(['ID' => $id, 'post_excerpt' => 'Photo credit']);
        $fields = ['displayname', 'link', 'image', 'email'];
        foreach (['first', 'cached'] as $pass) {
            $xpath = $this->profileCard($fields);
            self::assertCount(1, $xpath->query('//a[@href="' . get_permalink($this->profileId) . '"]'), $pass);
            self::assertCount(1, $xpath->query('//a[@aria-labelledby = h1/@id][.//img[@alt=""]][.//figcaption]'));
            self::assertSame('Lovelace, Ada', $xpath->evaluate('normalize-space(//a/h1)'));
            self::assertCount(0, $xpath->query('//a//a'));
            self::assertCount(1, $xpath->query('//a[@href="mailto:ada@example.org"]'));
        }
        self::assertSame(1, $this->htmlWrites);
        update_post_meta($id, '_wp_attachment_image_alt', 'Ada at work');
        self::assertSame('Ada at work', $this->profileCard($fields)->evaluate('string(//a//img/@alt)'));
    }

    /** Keep image-only targets named and omit the extra link when an image is unavailable. */
    public function testInitialsAndNameOnlyLinks(): void {
        $xpath = $this->profileCard(['displayname', 'image']);
        self::assertCount(1, $xpath->query('//a[.//figure[contains(@class, "signature")]]'));
        self::assertSame('Profile of Lovelace, Ada', $xpath->evaluate('string(//a/@aria-label)'));
        self::assertCount(0, $xpath->query('//h1/a | //a/h1'));

        $nameOnly = $this->profileCard(['displayname', 'link']);
        self::assertCount(1, $nameOnly->query('//h1/a'));
        self::assertCount(0, $nameOnly->query('//figure | //a[not(normalize-space())]'));

        (new Config())->setOption('default_placeholder_image_with_signature', false);
        $noPlaceholder = $this->profileCard(['displayname', 'link', 'image']);
        self::assertCount(1, $noPlaceholder->query('//h1/a'));
        self::assertCount(0, $noPlaceholder->query('//figure | //a[not(normalize-space())]'));
    }

    /** A card without a visible name still identifies the profile behind its photo. */
    public function testHiddenNameKeepsAnAccessibleImageLink(): void {
        (new Config())->setOption('default_fallback_displayname', false);
        $imageOnly = $this->profileCard(['image', 'link']);
        self::assertCount(0, $imageOnly->query('//h1 | //section/@aria-labelledby'));
        self::assertSame('Profile of Ada Lovelace', $imageOnly->evaluate('string(//a/@aria-label)'));
    }

    /** Direct image rendering also needs a name when no card heading is present. */
    public function testStandaloneFigureLink(): void {
        $person = new Person(['postid' => $this->profileId, 'givenName' => 'Ada', 'familyName' => 'Lovelace']);
        $url = get_permalink($this->profileId);
        $initials = $person->getImage(link_url: $url);
        self::assertStringContainsString('aria-label="Ada Lovelace"', $initials);
        self::assertStringNotContainsString('<a ', $person->getImage(link_url: 'invalid'));
        self::assertSame('', $person->getImage(signature: false, link_url: $url));
    }

    /**
     * Compare the actual reading order of the heading and selected fields.
     *
     * @param string $html Rendered person card.
     * @param bool $elemental Whether the FAU-Elemental sequence is expected.
     */
    private function assertReadingOrder(string $html, bool $elemental): void {
        $document = new DOMDocument();
        $document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $fields = [];
        foreach ($xpath->query('//*[@class="profile-header"]/* | //*[@class="profile-details"]/*') as $node) {
            $fields[] = $node->getAttribute('class') ?: $node->tagName;
        }
        self::assertSame($elemental
            ? ['h1', 'jobtitle', 'organisation_name', 'teasertext', 'profile-contact icon icon-list', 'profile-socialmedia']
            : ['h1', 'organisation_name', 'jobtitle', 'profile-contact icon icon-list', 'profile-socialmedia', 'teasertext'],
            $fields
        );
        self::assertSame('Researcher', $xpath->evaluate('string(//p[@class="jobtitle"])'));
        self::assertSame('Research summary', $xpath->evaluate('string(//div[@class="teasertext"])'));
    }

    /** Switching themes changes the source order without invalidating the original cached card. */
    public function testThemeSwitchSeparatesCardMarkup(): void {
        $original = $this->render();
        $this->assertReadingOrder($original, false);
        self::assertStringContainsString('class="format-card"', $original);
        add_filter('template', [$this, 'elementalTemplate']);
        $this->assertReadingOrder($this->render(self::BOTH), true);
        remove_filter('template', [$this, 'elementalTemplate']);
        rrze_faudir_assert_cached_section($original, $this->render());
        self::assertSame(2, $this->htmlWrites);
    }

    /**
     * Block options vary independently on top of a single cached shortcode result.
     *
     * @dataProvider cardThemes
     * @param string $template Simulated parent template.
     * @param bool $supportsLayout Whether grid alignment and horizontal layout are available.
     * @param bool $elemental Whether the theme supports changing the image shape.
     */
    public function testCardOptionsDoNotLeakBetweenBlocksOrShortcodes(
        string $template,
        bool $supportsLayout,
        bool $elemental
    ): void {
        /** Simulate the parent template without switching the installed theme. */
        add_filter('template', static fn(): string => $template);
        $cases = [
            self::BOTH,
            ['roundImage' => true],
            ['cardLayout' => 'horizontal'],
            ['cardAlignment' => 'left'],
            ['cardAlignment' => 'left', 'roundImage' => true],
            ['cardAlignment' => 'left', 'cardLayout' => 'horizontal'],
            ['cardAlignment' => 'center'],
            ['cardAlignment' => 'invalid'],
            ['cardLayout' => 'invalid'],
            [],
        ];
        foreach ($cases as $options) {
            $tags = new WP_HTML_Tag_Processor($this->render($options));
            self::assertTrue($tags->next_tag(['class_name' => 'format-card']));
            $horizontal = $supportsLayout && ($options['cardLayout'] ?? 'grid') === 'horizontal';
            self::assertSame($horizontal, $tags->has_class('is-horizontal'));
            self::assertSame(
                $supportsLayout && !$horizontal && ($options['cardAlignment'] ?? 'center') === 'left',
                $tags->has_class('is-aligned-left')
            );
            self::assertSame($elemental && ($options['roundImage'] ?? false), $tags->has_class('has-round-image'));
        }
        self::assertSame(1, $this->htmlWrites);
        $shortcode = '[faudir format="card" identifier="' . self::ID . '" show="' . implode(',', self::FIELDS) . '"]';
        $html = do_shortcode($shortcode);
        $this->assertReadingOrder($html, $elemental);
        self::assertStringContainsString('class="format-card"', $html);
    }

    /** Leave nested card markup and unrelated formats alone even when old block options remain. */
    public function testLayoutOnlyTouchesTheOuterPersonCard(): void {
        add_filter('template', [$this, 'elementalTemplate']);
        $nested = '<div class="format-card"><div class="format-card"></div></div>';
        /** Simulate a card embedded inside user-supplied shortcode content. */
        $fixture = static fn(): string => $nested;
        add_filter('pre_do_shortcode_tag', $fixture);
        self::assertSame($nested, $this->render(self::BOTH + ['selectedFormat' => 'compact']));
        self::assertSame($nested, $this->render(self::BOTH + ['display' => 'org', 'orgid' => 'b123456789']));
        $left = ['cardAlignment' => 'left'];
        self::assertSame($nested, $this->render($left + ['selectedFormat' => 'table']));
        self::assertSame($nested, $this->render($left + ['display' => 'org', 'orgid' => 'b123456789']));
        self::assertSame('<div class="format-card is-aligned-left"><div class="format-card"></div></div>', $this->render($left));
        $html = $this->render(self::BOTH);
        self::assertSame(1, substr_count($html, 'is-horizontal'));
        self::assertSame(1, substr_count($html, 'has-round-image'));
        self::assertStringEndsWith('<div class="format-card"></div></div>', $html);
    }

    /**
     * The editor API reports layout support independently of FAU-Elemental image options.
     *
     * @dataProvider cardThemes
     * @param string $template Simulated parent template.
     * @param bool $supportsLayout Whether the editor should expose the layout controls.
     * @param bool $elemental Whether the editor should expose image shape.
     */
    public function testSettingsReportTheCurrentParentTheme(string $template, bool $supportsLayout, bool $elemental): void {
        wp_set_current_user(self::factory()->user->create(['role' => 'editor']));
        /** Simulate the parent template without switching the installed theme. */
        add_filter('template', static fn(): string => $template);
        $settings = rest_do_request('/wp/v2/settings/rrze_faudir_options')->get_data();
        self::assertSame($supportsLayout, $settings['supports_card_layout']);
        self::assertSame($elemental, $settings['is_fau_elemental']);
    }
}
