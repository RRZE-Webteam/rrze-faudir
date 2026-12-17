<?php

declare(strict_types=1);

use RRZE\FAUdir\Config;
use RRZE\FAUdir\Constants;
use RRZE\FAUdir\OutputCache;
use RRZE\FAUdir\Shortcode;

/** Anonymous profile rendering with real WordPress attachments and an offline directory. */
final class ProfilePageTest extends WP_UnitTestCase {
    private const ID = 'a123456789';
    private const FIELDS = ['displayname', 'image', 'organization', 'jobTitle', 'content'];
    private int $postId;
    private int $requests = 0;
    private int $htmlWrites = 0;
    private Shortcode $renderer;
    private array $record = [
        'identifier' => self::ID, 'givenName' => 'Ada', 'familyName' => 'Lovelace',
        'contacts' => [[
            'workplaces' => [['room' => '123']],
            'functionLabel' => ['en' => 'Research & Development'],
            'organization' => ['longDescription' => ['en' => 'Example Institute']],
        ]],
    ];

    /** Prepare a singular profile query as a visitor with no logged-in session. */
    public function set_up(): void {
        parent::set_up();
        wp_set_current_user(0);
        update_option('rrze_faudir_options', [
            'api_key' => 'fixture', 'show_output_fields_person_page' => self::FIELDS,
        ]);
        add_filter('pre_http_request', [$this, 'directoryResponse'], 1, 3);
        $this->postId = self::factory()->post->create([
            'post_type' => 'custom_person', 'post_status' => 'publish',
            'post_content' => 'Local biography', 'meta_input' => ['person_id' => self::ID],
        ]);
        $this->go_to(get_permalink($this->postId));
        self::assertTrue(is_singular('custom_person'));
        $this->renderer = new Shortcode(new Config());
        $hook = version_compare(get_bloginfo('version'), '6.8', '<') ? 'setted_transient' : 'set_transient';
        add_action($hook, [$this, 'countOutputWrites']);
    }

    /**
     * Count shortcode writes independently of the underlying storage mechanism.
     *
     * @param string $key Transient name.
     */
    public function countOutputWrites(string $key): void {
        if (str_starts_with($key, Constants::TRANSIENT_PREFIX_SHORTCODE)) {
            ++$this->htmlWrites;
        }
    }

    /**
     * Count detail requests to ensure fresh HTML still reuses the directory response.
     *
     * @param mixed $previous Earlier HTTP filter result.
     * @param array $args Request options.
     * @param string $url Requested URL.
     * @return mixed Local response or the previous HTTP filter result.
     */
    public function directoryResponse($previous, array $args, string $url) {
        if ($url !== Constants::API_BASE_URL . 'persons/' . self::ID) {
            return $previous;
        }
        ++$this->requests;
        return ['response' => ['code' => 200], 'body' => wp_json_encode($this->record)];
    }

    /**
     * Assign a media library image to the queried profile.
     *
     * @param string $file Image fixture from the WordPress test library.
     * @return int Attachment ID.
     */
    private function portrait(string $file): int {
        $id = self::factory()->attachment->create_upload_object(DIR_TESTDATA . '/images/' . $file, $this->postId);
        self::assertNotFalse(set_post_thumbnail($this->postId, $id));
        return $id;
    }

    /**
     * Check parent scopes and values in the rendered document rather than attribute order.
     *
     * @param string $html Profile markup.
     * @param string $url Expected full-size attachment URL.
     */
    private function assertProfileImage(string $html, string $url): void {
        $document = new DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $xpath = new DOMXPath($document);
        $page = '//*[@itemscope and @itemtype="https://schema.org/ProfilePage"]';
        $person = $page . '/*[@itemprop="mainEntity" and @itemtype="https://schema.org/Person"]';
        $image = $person . '//*[@itemprop="image" and @itemtype="https://schema.org/ImageObject"]';
        self::assertSame(1, $xpath->query($page)->length);
        self::assertSame(1, $xpath->query($person)->length);
        self::assertSame('Ada Lovelace', $xpath->evaluate('normalize-space(' . $person . '//h1//*[@itemprop="name"])'));
        self::assertSame('Example Institute', $xpath->evaluate('string(' . $person . '//*[@itemprop="worksFor" and @itemtype="https://schema.org/Organization"]//*[@itemprop="name"])'));
        self::assertSame('Research & Development', $xpath->evaluate('string(' . $person . '//*[@itemprop="jobTitle"])'));
        self::assertSame($url, $xpath->evaluate('string(' . $page . '/link[@itemprop="primaryImageOfPage"]/@href)'));
        self::assertSame($url, $xpath->evaluate('string(' . $image . '/link[@itemprop="url"]/@href)'));
        self::assertSame($url, $xpath->evaluate('string(' . $image . '/img[@itemprop="contentUrl"]/@src)'));
        self::assertStringNotContainsString('itemprop="license"', $html);
    }

    /** A personal suffix with parentheses keeps its own punctuation in both profile headings. */
    public function testProfileAndCompactHeadingsRespectPersonalTitleSuffix(): void {
        $this->record['honorificPrefix'] = 'Dr.';
        $this->record['honorificSuffix'] = 'LL.M.';
        $this->record['personalTitleSuffix'] = 'LL.M. (Cambridge)';

        $profile = $this->renderer->renderPersonPage(self::ID);
        $compact = do_shortcode('[faudir format="compact" identifier="' . self::ID . '" show="displayname"]');
        foreach ([$profile, $compact] as $html) {
            $document = new DOMDocument();
            $document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($document);
            $name = '//h1//*[@itemprop="name"]';
            self::assertSame('Dr. Ada Lovelace, LL.M. (Cambridge)', $xpath->evaluate('normalize-space(' . $name . ')'));
            self::assertSame('LL.M. (Cambridge)', $xpath->evaluate('string(' . $name . '//*[@itemprop="honorificSuffix"])'));
        }
    }

    /** A cached embed cannot supply a profile page or receive its page-only metadata. */
    public function testProfileAndEmbedsShareApiDataOnly(): void {
        $first = $this->portrait('test-image-3.jpg');
        $embed = '[faudir format="page" identifier="' . self::ID . '"]';
        $cached = do_shortcode($embed);
        self::assertStringContainsString('Lovelace', $cached);
        self::assertStringNotContainsString('ProfilePage', $cached);
        $this->assertProfileImage($this->renderer->renderPersonPage(self::ID), wp_get_attachment_url($first));
        rrze_faudir_assert_cached_section($cached, do_shortcode($embed));

        $second = $this->portrait('test-image-4.png');
        $fresh = $this->renderer->renderPersonPage(self::ID);
        $this->assertProfileImage($fresh, wp_get_attachment_url($second));
        self::assertStringNotContainsString(wp_get_attachment_url($first), $fresh);
        $embedded = do_shortcode($embed);
        self::assertStringContainsString(wp_get_attachment_url($second), $embedded);
        self::assertStringNotContainsString('primaryImageOfPage', $embedded);
        self::assertStringNotContainsString('mainEntity', $embedded);
        self::assertSame(1, $this->requests);
        self::assertSame(2, $this->htmlWrites);
    }

    /** A second local post with the same FAUdir identifier must never supply the portrait. */
    public function testImageIsBoundToQueriedPost(): void {
        $image = $this->portrait('test-image-3.jpg');
        self::factory()->post->create([
            'post_type' => 'custom_person', 'post_status' => 'publish',
            'post_content' => 'Different biography', 'meta_input' => ['person_id' => self::ID],
        ]);
        $html = $this->renderer->renderPersonPage(self::ID);
        self::assertStringContainsString('Local biography', $html);
        self::assertStringNotContainsString('Different biography', $html);
        $this->assertProfileImage($html, wp_get_attachment_url($image));
    }

    /** Simulate a child theme with FAU-Elemental as its parent. */
    public function elementalTemplate(): string {
        return 'FAU-Elemental';
    }

    /**
     * Verify the reading order and ensure responsive layouts share one image.
     *
     * @param string $html Rendered profile with a single featured image.
     * @param bool $headerFirst Whether the name and position precede the photo.
     */
    private function assertPhotoOrder(string $html, bool $headerFirst): void {
        $document = new DOMDocument();
        $document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $sections = [];
        foreach ($xpath->query('//section/*[@class="profile-header" or @class="profile-image-section" or @class="profile-details"]') as $node) {
            $sections[] = $node->getAttribute('class');
        }
        self::assertSame($headerFirst
            ? ['profile-header', 'profile-image-section', 'profile-details']
            : ['profile-image-section', 'profile-header', 'profile-details'],
            $sections
        );
        self::assertSame(1, $xpath->query('//section//img')->length);
    }

    /** The portrait layout is opt-in and limited to the single profile, even for an identical page embed. */
    public function testPortraitLayoutAppliesOnlyToTheSingleProfile(): void {
        add_filter('template', [$this, 'elementalTemplate']);
        $image = $this->portrait('test-image-3.jpg');
        $default = $this->renderer->renderPersonPage(self::ID);
        self::assertStringContainsString(wp_get_attachment_url($image), $default);
        self::assertStringNotContainsString('is-portrait-layout', $default);
        $this->assertPhotoOrder($default, false);

        (new Config())->setOption('enable_profile_portrait', 1);
        $html = $this->renderer->renderPersonPage(self::ID);
        $this->assertPhotoOrder($html, true);
        $profile = new WP_HTML_Tag_Processor($html);
        self::assertTrue($profile->next_tag(['class_name' => 'format-page-container']));
        self::assertTrue($profile->has_class('is-portrait-layout'));

        // The layout is a presentation choice independent of public SEO markup.
        $GLOBALS['wp_query']->is_preview = true;
        try {
            $preview = $this->renderer->renderPersonPage(self::ID);
            self::assertStringContainsString('is-portrait-layout', $preview);
            self::assertStringNotContainsString('ProfilePage', $preview);
            $this->assertPhotoOrder($preview, true);
        } finally {
            $GLOBALS['wp_query']->is_preview = false;
        }

        $embed = do_shortcode('[faudir format="page" identifier="' . self::ID . '"]');
        self::assertStringContainsString(wp_get_attachment_url($image), $embed);
        self::assertStringNotContainsString('is-portrait-layout', $embed);
        $this->assertPhotoOrder($embed, false);

        remove_filter('template', [$this, 'elementalTemplate']);
        $this->assertPhotoOrder($this->renderer->renderPersonPage(self::ID), false);
    }

    /** Only a visible image can trigger portrait layout or become the primary image of the page. */
    public function testMissingHiddenAndRemovedImages(): void {
        (new Config())->setOption('enable_profile_portrait', 1);
        $missing = $this->renderer->renderPersonPage(self::ID);
        $this->portrait('test-image-3.jpg');
        $hidden = $this->renderer->renderPersonPage(self::ID, ['displayname']);
        delete_post_thumbnail($this->postId);
        $removed = $this->renderer->renderPersonPage(self::ID);
        foreach ([$missing, $hidden, $removed] as $html) {
            self::assertStringContainsString('ProfilePage', $html);
            self::assertStringNotContainsString('is-portrait-layout', $html);
            self::assertStringNotContainsString('primaryImageOfPage', $html);
            self::assertStringNotContainsString('ImageObject', $html);
            self::assertStringNotContainsString('<img', $html);
        }
        self::assertSame(1, $this->requests);
        self::assertSame(0, $this->htmlWrites);
    }

    /** Cached cards follow local media and content edits while preserving API responses. */
    public function testCachedCardsObserveProfileAndMediaUpdates(): void {
        $portrait = $this->portrait('test-image-3.jpg');
        $card = '[faudir format="card" identifier="' . self::ID . '" show="displayname,image,teasertext"]';
        $first = do_shortcode($card);
        rrze_faudir_assert_cached_section($first, do_shortcode($card));
        self::assertSame(1, $this->htmlWrites);
        update_post_meta($portrait, '_wp_attachment_image_alt', 'Updated portrait');
        self::assertStringContainsString('alt="Updated portrait"', do_shortcode($card));
        wp_update_post(['ID' => $this->postId, 'post_excerpt' => 'Updated biography']);
        self::assertStringContainsString('Updated biography', do_shortcode($card));
        $key = OutputCache::key([]);
        update_post_meta($this->postId, Constants::META_LAST_SUCCESS_AT, time());
        self::assertSame($key, OutputCache::key([]));
        wp_delete_attachment($portrait, true);
        self::assertStringNotContainsString('Updated portrait', do_shortcode($card));
        self::assertSame(4, $this->htmlWrites);
        self::assertSame(1, $this->requests);
    }

    /** Term membership and site-wide formatting options affect already cached lists. */
    public function testCategoryAndDisplaySettingsInvalidateLists(): void {
        $list = '[faudir format="list" category="team" show="displayname,jobTitle"]';
        $term = wp_insert_term('Team', 'custom_taxonomy');
        self::assertStringNotContainsString('Lovelace', do_shortcode($list));
        wp_set_object_terms($this->postId, [$term['term_id']], 'custom_taxonomy');
        self::assertStringContainsString('Lovelace', do_shortcode($list));
        (new Config())->setOption('jobtitle_format', 'Updated #functionlabel#');
        self::assertStringContainsString('Updated', do_shortcode($list));
        wp_remove_object_terms($this->postId, [$term['term_id']], 'custom_taxonomy');
        self::assertStringNotContainsString('Lovelace', do_shortcode($list));
        self::assertSame(4, $this->htmlWrites);
    }

    /** A preview or a nonpublic profile cannot identify itself as a public profile page. */
    public function testPrivateProtectedAndPreviewProfiles(): void {
        $GLOBALS['wp_query']->is_preview = true;
        self::assertStringNotContainsString('ProfilePage', $this->renderer->renderPersonPage(self::ID));
        $GLOBALS['wp_query']->is_preview = false;
        $post = get_queried_object();
        $post->post_password = 'protected';
        self::assertStringNotContainsString('ProfilePage', $this->renderer->renderPersonPage(self::ID));
        $post->post_password = '';
        $post->post_status = 'private';
        self::assertStringNotContainsString('ProfilePage', $this->renderer->renderPersonPage(self::ID));
    }

    /**
     * Omit page markup when the directory does not supply the expected named person.
     *
     * @dataProvider invalidRecords
     * @param array $record Directory body returned for the requested identifier.
     */
    public function testInvalidRecordGetsNoPageMarkup(array $record): void {
        $this->record = $record;
        self::assertStringNotContainsString('ProfilePage', $this->renderer->renderPersonPage(self::ID));
    }

    /**
     * Supply empty, erroneous, mismatched and nameless directory responses.
     *
     * @return array<string,array{array}> Invalid record cases.
     */
    public static function invalidRecords(): array {
        return [
            'missing' => [[]],
            'error' => [['error' => 'Directory failed']],
            'different person' => [['identifier' => 'b123456789', 'givenName' => 'Another']],
            'missing name' => [['identifier' => self::ID]],
        ];
    }
}
