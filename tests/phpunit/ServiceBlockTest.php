<?php

declare(strict_types=1);

use RRZE\FAUdir\Constants;

/** Exercise service card sections and their accessible labels through the registered block. */
final class ServiceBlockTest extends WP_UnitTestCase {
    private const ORG_ID = 'b987654321';
    private const IMAGE = 'https://example.org/campus.jpg';

    /** Serve the test organization locally for anonymous visitors. */
    public function set_up(): void {
        parent::set_up();
        wp_set_current_user(0);
        update_option('rrze_faudir_options', ['api_key' => 'fixture']);
        add_filter('pre_http_request', [$this, 'directoryResponse'], 1, 3);
    }

    /**
     * Supply an organization with office hours and a street but no postal code.
     *
     * @param mixed $previous Earlier HTTP response.
     * @param array $args Request options.
     * @param string $url Requested URL.
     * @return mixed The directory fixture or the previous response for other URLs.
     */
    public function directoryResponse($previous, array $args, string $url) {
        if ($url !== Constants::API_BASE_URL . 'organizations/' . self::ORG_ID) {
            return $previous;
        }
        return ['response' => ['code' => 200], 'body' => wp_json_encode([
            'identifier' => self::ORG_ID,
            'name' => 'Student Advice',
            'address' => [
                'street' => 'Campus 1', 'phone' => '+49 1234',
                'mail' => 'advice@example.org', 'url' => 'https://example.org/advice/',
            ],
            'officeHours' => [['weekday' => 1, 'from' => '10:00', 'to' => '16:00']],
        ])];
    }

    /**
     * Render a saved service block and verify that each section names its own heading.
     *
     * @param array $attributes Saved image and field preferences.
     * @return DOMXPath Queries for the rendered card.
     */
    private function render(array $attributes): DOMXPath {
        $attributes['orgid'] = self::ORG_ID;
        $html = do_blocks('<!-- wp:rrze-faudir/service ' . serialize_block_attributes($attributes) . ' /-->');
        $document = new DOMDocument();
        self::assertTrue($document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING));
        $xpath = new DOMXPath($document);
        self::assertCount(1, $xpath->query('//article'));
        self::assertCount(0, $xpath->query('//section[not(@aria-labelledby = h3/@id)]'));
        return $xpath;
    }

    /** Keep address, hours and contact independently selectable, with a stable link reading order. */
    public function testImageCardHasDistinctSectionsAndOrderedContacts(): void {
        $xpath = $this->render(['imageURL' => self::IMAGE]);
        self::assertSame(self::IMAGE, $xpath->evaluate('string(//article/figure/img/@src)'));
        self::assertCount(1, $xpath->query('//article[@aria-labelledby = .//h2/@id]'));
        self::assertCount(1, $xpath->query('//section[@class="rrze-elements-blocks_service__information"]/address'));
        self::assertCount(1, $xpath->query('//section[@class="hours-section"]//li[@class="hoursAvailable"]'));
        $links = [];
        foreach ($xpath->query('//section[@class="contact-section"]//a') as $link) {
            $links[] = $link->getAttribute('href');
        }
        self::assertSame(['tel:+491234', 'mailto:advice@example.org', 'https://example.org/advice/'], $links);
    }

    /** A missing postal code must not create an empty address when the title and street are hidden. */
    public function testImageCardWithoutTitleOnlyShowsAvailableSelectedFields(): void {
        $xpath = $this->render(['imageURL' => self::IMAGE, 'visibleFields' => ['zip', 'mail']]);
        self::assertCount(0, $xpath->query('//article/@aria-labelledby | //h2'));
        self::assertCount(1, $xpath->query('//section'));
        self::assertCount(1, $xpath->query('//section//a'));
        self::assertSame('mailto:advice@example.org', $xpath->evaluate('string(//section//a/@href)'));
    }

    /** The original text-only variant must remain available without an empty figure. */
    public function testCardWithoutImageKeepsItsTextOnlyLayout(): void {
        $xpath = $this->render(['visibleFields' => ['name', 'street']]);
        self::assertCount(1, $xpath->query('//article[contains(@class, "no_image")]'));
        self::assertCount(0, $xpath->query('//figure | //img'));
        self::assertCount(1, $xpath->query('//section'));
        self::assertSame('Campus 1', $xpath->evaluate('normalize-space(//address)'));
    }
}
