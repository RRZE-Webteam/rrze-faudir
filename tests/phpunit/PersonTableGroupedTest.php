<?php

declare(strict_types=1);

use RRZE\FAUdir\Config;
use RRZE\FAUdir\Constants;
use RRZE\FAUdir\OutputCache;
use RRZE\FAUdir\Template;

/** Verify grouped, accessible person tables in FAU-Elemental and neutral themes. */
final class PersonTableGroupedTest extends WP_UnitTestCase {
    private const PROFILE = 'https://example.org/profile';
    private const PERSON = ['identifier' => 'a123456789', 'givenName' => 'Ada', 'familyName' => 'Lovelace'];
    private string $theme = 'FAU-Elemental';

    /** Simulate theme switches without activating a theme or changing site-wide settings. */
    public function set_up(): void {
        parent::set_up();
        add_filter('template', [$this, 'parentTemplate']);
    }

    /** Supply the current parent template for WordPress and child themes. */
    public function parentTemplate(): string {
        return $this->theme;
    }

    /**
     * Render selected fields through the person table template and verify its column headers.
     *
     * @param array $people Directory records in result order.
     * @param string[] $fields Requested fields, including any presentation flags.
     * @param string[] $headers Expected column headings in reading order.
     * @return DOMXPath Parsed table for checks on individual rows and values.
     */
    private function render(array $people, array $fields, array $headers = ['Person', 'Contact']): DOMXPath {
        $template = new Template(new Config(), dirname(__DIR__, 2) . '/templates/');
        $html = $template->render('person_table', [
            'persons' => $people, 'show_fields' => $fields, 'url' => self::PROFILE, 'role' => '',
        ]);
        $document = new DOMDocument();
        self::assertTrue($document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING));
        $xpath = new DOMXPath($document);
        $classes = explode(' ', $xpath->evaluate('string(//table/@class)'));
        self::assertContains('format-table', $classes);
        self::assertContains('is-grouped', $classes);
        $labels = [];
        foreach ($xpath->query('//table/thead/tr/th') as $heading) {
            self::assertSame('col', $heading->getAttribute('scope'));
            $labels[] = trim($heading->textContent);
        }
        self::assertSame($headers, $labels);
        self::assertCount(count($people), $xpath->query('//table/tbody/tr'));
        return $xpath;
    }

    /**
     * Supply each layout that uses the shared grouped table.
     *
     * @return string[][] Parent template names.
     */
    public static function groupedThemes(): array {
        return [['FAU-Elemental'], ['rrze-2019'], ['twentytwentyfive']];
    }

    /**
     * The two cells keep their configured field order regardless of the input selection order.
     *
     * @dataProvider groupedThemes
     * @param string $theme Parent template for this table.
     */
    public function testPortraitAndJobStayWithTheNameAndTeaserFollowsContactDetails(string $theme): void {
        $this->theme = $theme;
        $postId = self::factory()->post->create([
            'post_type' => 'custom_person', 'post_status' => 'publish', 'post_excerpt' => 'Research summary',
            'meta_input' => ['person_id' => self::PERSON['identifier']],
        ]);
        $image = self::factory()->attachment->create_upload_object(DIR_TESTDATA . '/images/test-image-3.jpg', $postId);
        self::assertNotFalse(set_post_thumbnail($postId, $image));
        $person = self::PERSON + [
            'postid' => $postId, 'telephone' => '+49 9131 123456', 'email' => 'ada@example.org',
            'contacts' => [[
                'functionLabel' => ['en' => 'Researcher'],
                'organization' => ['longDescription' => ['en' => 'Example Institute']],
            ]],
        ];
        $xpath = $this->render([$person], [
            'email', 'teasertext', 'link', 'organization', 'displayname', 'phone', 'jobTitle', 'image', 'fax',
        ]);
        $groups = [];
        foreach ($xpath->query('//tbody/tr/td') as $cell) {
            $fields = [];
            foreach ($xpath->query('./div[@class="faudir-image"] | ./div[@class="faudir-table-fields"]/div', $cell) as $field) {
                $fields[] = $field->getAttribute('class');
            }
            $groups[$cell->getAttribute('class')] = $fields;
        }
        self::assertSame([
            'faudir-person' => ['faudir-image', 'faudir-displayname', 'faudir-jobtitle', 'faudir-organization'],
            'faudir-contact' => ['faudir-phone', 'faudir-email', 'faudir-teasertext'],
        ], $groups);
        self::assertCount(1, $xpath->query('//div[@class="faudir-image"]//img'));
        self::assertSame(self::PROFILE, $xpath->evaluate('string(//div[@class="faudir-displayname"]//a/@href)'));
        self::assertSame('mailto:ada@example.org', $xpath->evaluate('string(//div[@class="faudir-email"]//a/@href)'));
        self::assertSame('Research summary', $xpath->evaluate('normalize-space(//div[@class="faudir-teasertext"])'));
    }

    /** Selected name parts share a single unlinked field and never duplicate the nobility title. */
    public function testPartialNameIsOnePersonField(): void {
        $person = self::PERSON + ['honorificPrefix' => 'Dr.', 'titleOfNobility' => 'von', 'honorificSuffix' => 'PhD'];
        $xpath = $this->render([$person], ['honorificPrefix', 'givenName', 'titleOfNobility', 'familyName', 'honorificSuffix'], ['Person']);
        self::assertCount(1, $xpath->query('//tbody/tr/td/div[@class="faudir-table-fields"]/div'));
        self::assertCount(0, $xpath->query('//tbody//a'));
        $name = $xpath->evaluate('normalize-space(//td[@class="faudir-person"]//div[@class="faudir-displayname"])');
        foreach (['Dr.', 'Ada', 'von', 'Lovelace', 'PhD'] as $part) {
            self::assertSame(1, substr_count($name, $part), $part);
        }

        $xpath = $this->render([$person], ['familyname', 'link'], ['Person']);
        self::assertSame('Lovelace', $xpath->evaluate('normalize-space(//td[@class="faudir-person"])'));
        self::assertSame(self::PROFILE, $xpath->evaluate('string(//td[@class="faudir-person"]//a/@href)'));
    }

    /** Sparse results retain the same cells even if the first row lacks all contact details. */
    public function testRowsKeepEmptyCellsWhenAnotherPersonUsesTheGroup(): void {
        $xpath = $this->render([self::PERSON + ['email' => 'invalid'], ['email' => 'other@example.org']], [
            'displayname', 'jobTitle', 'email', 'room',
        ]);
        self::assertCount(2, $xpath->query('//tbody/tr/td[1][@class="faudir-person"]'));
        self::assertCount(2, $xpath->query('//tbody/tr/td[2][@class="faudir-contact"]'));
        self::assertCount(2, $xpath->query('//tbody/tr/td/div[@class="faudir-table-fields"]/div'));
        self::assertCount(1, $xpath->query('//tbody/tr[1]/td[1]//div[@class="faudir-displayname"]'));
        self::assertCount(1, $xpath->query('//tbody/tr[2]/td[2]//div[@class="faudir-email"]'));
    }

    /** Two workplaces retain room zero, escape markup, and avoid repeating details in the address. */
    public function testAddressRoomAndFloorAreSeparateContactFields(): void {
        $person = self::PERSON + ['contacts' => [['workplaces' => [
            ['street' => 'Example Road', 'room' => '0', 'floor' => 'Level 5'],
            ['street' => 'Example Road', 'room' => 'R<em>17</em>'],
        ]]]];
        $xpath = $this->render([$person], ['address', 'room', 'floor'], ['Contact']);
        $contact = '//td[@class="faudir-contact"]';
        self::assertSame('Example Road', $xpath->evaluate('normalize-space(' . $contact . '//div[@class="faudir-address"])'));
        $rooms = $xpath->evaluate('string(' . $contact . '//div[@class="faudir-room"])');
        self::assertStringContainsString('0', $rooms);
        self::assertStringContainsString('R<em>17</em>', $rooms);
        self::assertCount(0, $xpath->query($contact . '//em'));
        self::assertStringContainsString('Level 5', $xpath->evaluate('string(' . $contact . '//div[@class="faudir-floor"])'));
    }

    /** Visible diagnostics span only those columns that contain usable field values. */
    public function testErrorSpanFollowsPopulatedGroups(): void {
        update_option('rrze_faudir_options', ['show_error_message' => true]);
        $error = ['error' => true, 'message' => 'Lookup failed'];
        $email = ['email' => 'ada@example.org'];
        foreach ([
            [self::PERSON + ['email' => 'invalid'], ['Person']],
            [$email, ['Contact']],
            [self::PERSON + $email, ['Person', 'Contact']],
        ] as [$person, $headers]) {
            $xpath = $this->render([$error, $person], ['displayname', 'email', 'room'], $headers);
            self::assertSame((string) count($headers), $xpath->evaluate('string(//td[@class="faudir-error"]/@colspan)'));
            self::assertCount(count($headers), $xpath->query('//tbody/tr/td[not(@class="faudir-error")]'));
        }
    }

    /** Translated neutral headers must vary with the site locale even for a fixed directory language. */
    public function testNeutralTableCacheSeparatesLocales(): void {
        $this->theme = 'rrze-2019';
        $attributes = ['format' => 'table', 'lang' => 'en'];
        $key = OutputCache::key($attributes);
        /** Switch only the locale used by the translated column headings. */
        $locale = static fn (): string => 'de_DE_formal';
        add_filter('locale', $locale);
        self::assertNotSame($key, OutputCache::key($attributes));
        remove_filter('locale', $locale);
        self::assertSame($key, OutputCache::key($attributes));
    }

    /** A warmed shortcode cache cannot leak grouped tables into older FAU themes or vice versa. */
    public function testThemeSwitchSeparatesTableMarkup(): void {
        wp_set_current_user(0);
        update_option('rrze_faudir_options', ['api_key' => 'fixture']);
        /**
         * Return the requested public person without contacting FAUdir.
         *
         * @param mixed $previous Earlier response.
         * @param array $args Request options.
         * @param string $url Requested URL.
         * @return mixed Local response or the previous HTTP result.
         */
        $fixture = static function ($previous, array $args, string $url) {
            if ($url !== Constants::API_BASE_URL . 'persons/' . self::PERSON['identifier']) {
                return $previous;
            }
            return ['response' => ['code' => 200], 'body' => wp_json_encode(self::PERSON + ['email' => 'ada@example.org'])];
        };
        add_filter('pre_http_request', $fixture, 1, 3);
        $shortcode = '[faudir format="table" identifier="' . self::PERSON['identifier'] . '" show="displayname,email"]';
        $this->theme = 'FAU-Einrichtungen';
        $legacy = do_shortcode($shortcode);
        self::assertStringContainsString('<td class="faudir-email">', $legacy);
        foreach (['rrze-2019', 'FAU-Elemental'] as $theme) {
            $this->theme = $theme;
            $grouped = do_shortcode($shortcode);
            self::assertStringContainsString('is-grouped', $grouped);
            self::assertStringContainsString('class="faudir-contact"', $grouped);
            self::assertSame($grouped, do_shortcode($shortcode));
        }
        $this->theme = 'FAU-Natfak';
        self::assertSame($legacy, do_shortcode($shortcode));
    }
}
