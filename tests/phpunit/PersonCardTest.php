<?php

declare(strict_types=1);

use RRZE\FAUdir\Constants;

/** Exercise FAU-Elemental card markup through the registered block, shortcode and editor API. */
final class PersonCardTest extends WP_UnitTestCase {
    private const ID = 'a123456789';
    private const FIELDS = ['displayname', 'jobTitle', 'organization', 'teasertext', 'email', 'socialmedia'];
    private const BOTH = ['cardLayout' => 'horizontal', 'roundImage' => true];
    private int $htmlWrites = 0;

    /** Render as a visitor with a published profile and an offline directory. */
    public function set_up(): void {
        parent::set_up();
        wp_set_current_user(0);
        update_option('rrze_faudir_options', ['api_key' => 'fixture']);
        add_filter('pre_http_request', [$this, 'directoryResponse'], 1, 3);
        self::factory()->post->create([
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
        $legacy = $this->render(self::BOTH);
        $this->assertReadingOrder($legacy, false);
        self::assertStringContainsString('class="format-card"', $legacy);
        add_filter('template', [$this, 'elementalTemplate']);
        $this->assertReadingOrder($this->render(self::BOTH), true);
        remove_filter('template', [$this, 'elementalTemplate']);
        self::assertSame($legacy, $this->render());
        self::assertSame(2, $this->htmlWrites);
    }

    /** Block options vary independently on top of a single cached shortcode result. */
    public function testCardOptionsDoNotLeakBetweenBlocksOrShortcodes(): void {
        add_filter('template', [$this, 'elementalTemplate']);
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
            $horizontal = ($options['cardLayout'] ?? 'grid') === 'horizontal';
            self::assertSame($horizontal, $tags->has_class('is-horizontal'));
            self::assertSame(
                !$horizontal && ($options['cardAlignment'] ?? 'center') === 'left',
                $tags->has_class('is-aligned-left')
            );
            self::assertSame($options['roundImage'] ?? false, $tags->has_class('has-round-image'));
        }
        self::assertSame(1, $this->htmlWrites);
        $shortcode = '[faudir format="card" identifier="' . self::ID . '" show="' . implode(',', self::FIELDS) . '"]';
        $html = do_shortcode($shortcode);
        $this->assertReadingOrder($html, true);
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

    /** The authenticated editor API reports theme support without persisting it in site options. */
    public function testSettingsReportTheCurrentParentTheme(): void {
        wp_set_current_user(self::factory()->user->create(['role' => 'editor']));
        $endpoint = '/wp/v2/settings/rrze_faudir_options';
        self::assertFalse(rest_do_request($endpoint)->get_data()['is_fau_elemental']);
        add_filter('template', [$this, 'elementalTemplate']);
        self::assertTrue(rest_do_request($endpoint)->get_data()['is_fau_elemental']);
    }
}
