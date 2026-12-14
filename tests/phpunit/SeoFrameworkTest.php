<?php

declare(strict_types=1);

use RRZE\FAUdir\Config;
use RRZE\FAUdir\Constants;
use RRZE\FAUdir\Filters;
use RRZE\FAUdir\SeoCompatibility;
use RRZE\FAUdir\Shortcode;

if (getenv('RRZE_FAUDIR_TSF_FILE')) {
    /**
     * Exercise the real TSF head and FAUdir markup in one anonymous request per process.
     * TSF memoizes the current query, canonical URL and schema graph for the request.
     *
     * @runTestsInSeparateProcesses
     * @preserveGlobalState disabled
     */
    final class SeoFrameworkTest extends WP_UnitTestCase {
        private const ID = 'a123456789';
        private const FAUDIR = 'https://faudir.example.org/directory/alex/';
        private const TSF = 'https://faculty.example.org/alex/';
        private int $postId;
        private int $requests = 0;
        private bool $available = true;
        private string $portrait;
        private DOMXPath $xpath;

        /**
         * Supply a synthetic public person without making external requests.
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
            ++$this->requests;
            if (!$this->available) {
                return ['response' => ['code' => 404], 'body' => '{}'];
            }
            return ['response' => ['code' => 200], 'body' => wp_json_encode([
                'identifier' => self::ID, 'givenName' => 'Alex', 'familyName' => 'Example', 'contacts' => [],
            ])];
        }

        /**
         * Set all metadata before the first query, then render the actual head and profile.
         *
         * @param array $meta Post metadata for this request.
         * @param bool $visible Whether the profile displays the featured image.
         */
        private function render(array $meta, bool $visible = true): void {
            self::assertTrue(defined('THE_SEO_FRAMEWORK_VERSION'));
            wp_set_current_user(0);
            update_option('blog_public', '1');
            update_option('rrze_faudir_options', [
                'api_key' => 'fixture', 'redirect_to_canonicals' => true,
                'show_output_fields_person_page' => $visible ? ['displayname', 'image', 'content'] : ['displayname', 'content'],
            ]);
            add_filter('pre_http_request', [$this, 'directoryResponse'], 1, 3);
            $this->postId = self::factory()->post->create([
                'post_type' => 'custom_person', 'post_status' => 'publish', 'post_title' => 'Alex Example',
                'post_content' => 'Example biography', 'post_excerpt' => 'Example biography',
                'meta_input' => ['person_id' => self::ID] + $meta,
            ]);
            $imageId = self::factory()->attachment->create_upload_object(DIR_TESTDATA . '/images/canola.jpg', $this->postId);
            self::assertNotFalse(set_post_thumbnail($this->postId, $imageId));
            $this->portrait = wp_get_attachment_url($imageId);
            $this->go_to(get_permalink($this->postId));
            self::assertTrue(is_singular('custom_person'));
            $renderer = new Shortcode(new Config());
            $prepared = SeoCompatibility::prepareProfile($renderer);
            self::assertNotNull($prepared);

            ob_start();
            try {
                wp_head();
                $head = ob_get_contents();
            } finally {
                ob_end_clean();
            }
            $profile = $renderer->renderPreparedPersonPage($prepared);
            self::assertSame(1, $this->requests);
            $html = '<!doctype html><html lang="en"><head><meta charset="utf-8">' . $head
                . '</head><body>' . $profile . '</body></html>';
            $document = new DOMDocument();
            self::assertTrue($document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET));
            $this->xpath = new DOMXPath($document);

            $page = '//body//*[@itemscope and @itemtype="https://schema.org/ProfilePage"]';
            if (!$this->available) {
                self::assertSame(0, $this->xpath->query($page)->length);
                return;
            }
            $person = $page . '/*[@itemprop="mainEntity" and @itemtype="https://schema.org/Person"]';
            $image = $person . '//*[@itemprop="image" and @itemtype="https://schema.org/ImageObject"]';
            self::assertSame(1, $this->xpath->query($page)->length);
            self::assertSame(1, $this->xpath->query($person)->length);
            self::assertSame('Alex Example', $this->xpath->evaluate('normalize-space(' . $person . '//h1//*[@itemprop="name"])'));
            if ($visible) {
                self::assertSame($this->portrait, $this->xpath->evaluate('string(' . $page . '/link[@itemprop="primaryImageOfPage"]/@href)'));
                self::assertSame($this->portrait, $this->xpath->evaluate('string(' . $image . '/link[@itemprop="url"]/@href)'));
                self::assertSame($this->portrait, $this->xpath->evaluate('string(' . $image . '/img[@itemprop="contentUrl"]/@src)'));
            } else {
                self::assertSame(0, $this->xpath->query($page . '//*[@itemprop="primaryImageOfPage" or @itemprop="image"]')->length);
            }
        }

        /**
         * Check for a single canonical, Open Graph URL and matching WebPage graph node.
         *
         * @param string $url Expected page URL.
         */
        private function assertPageUrl(string $url): void {
            self::assertSame($url, wp_get_canonical_url($this->postId));
            self::assertSame($url, Filters::get_target_url(self::ID));
            $card = do_shortcode('[faudir format="card" identifier="' . self::ID . '" show="displayname,link"]');
            self::assertStringContainsString('href="' . esc_url($url) . '"', $card);
            foreach (['//head/link[@rel="canonical"]/@href', '//head/meta[@property="og:url"]/@content'] as $path) {
                self::assertSame(1, $this->xpath->query($path)->length, $path);
                self::assertSame($url, $this->xpath->evaluate('string(' . $path . ')'), $path);
            }
            $pages = [];
            foreach ($this->xpath->query('//head/script[@type="application/ld+json"]') as $script) {
                $json = json_decode($script->textContent, true, 512, JSON_THROW_ON_ERROR);
                foreach ($json['@graph'] ?? [] as $node) {
                    if ($node['@type'] === 'WebPage') {
                        $pages[] = $node;
                    }
                }
            }
            self::assertCount(1, $pages);
            self::assertSame($url, $pages[0]['@id']);
            self::assertSame($url, $pages[0]['url']);
            self::assertSame($url, $pages[0]['potentialAction']['target']);
        }

        /**
         * Check the selected Open Graph and Twitter images.
         *
         * @param string $url Expected social image URL.
         */
        private function assertSocialImage(string $url): void {
            foreach (['@property="og:image"', '@name="twitter:image"'] as $selector) {
                $path = '//head/meta[' . $selector . ']/@content';
                self::assertSame(1, $this->xpath->query($path)->length, $selector);
                self::assertSame($url, $this->xpath->evaluate('string(' . $path . ')'), $selector);
            }
        }

        /** A FAUdir URL fills the missing TSF canonical without persisting an override. */
        public function testFaudirFallbackAndVisiblePortrait(): void {
            $this->render(['canonical_url' => self::FAUDIR]);
            self::assertSame(self::FAUDIR, get_post_meta($this->postId, 'canonical_url', true));
            $this->assertPageUrl(self::FAUDIR);
            $this->assertSocialImage($this->portrait);
            self::assertSame('', get_post_meta($this->postId, '_genesis_canonical_uri', true));
            $this->exportFixture();
        }

        /** TSF overrides both canonical and social image but leaves the profile portrait intact. */
        public function testExplicitSeoOverrides(): void {
            $id = self::factory()->attachment->create_upload_object(DIR_TESTDATA . '/images/test-image-4.png');
            $social = wp_get_attachment_url($id);
            $this->render([
                'canonical_url' => self::FAUDIR, '_genesis_canonical_uri' => self::TSF,
                '_social_image_id' => $id, '_social_image_url' => $social,
            ]);
            $this->assertPageUrl(self::TSF);
            $this->assertSocialImage($social);
            self::assertSame(self::TSF, SeoCompatibility::profileUrl($this->postId, true));
            self::assertSame(get_permalink($this->postId), SeoCompatibility::profileUrl($this->postId, false));
        }

        /** Without overrides the permalink remains canonical and hidden photos stay private. */
        public function testPermalinkAndHiddenPortrait(): void {
            $this->render([], false);
            $this->assertPageUrl(get_permalink($this->postId));
            $this->assertPortraitExcluded();
        }

        /** A missing public record must not expose a local portrait or trigger a retry. */
        public function testMissingDirectoryRecord(): void {
            $this->available = false;
            $this->render([]);
            $this->assertPortraitExcluded();
        }

        /** Neither automatic social channel may include an unavailable portrait. */
        private function assertPortraitExcluded(): void {
            $images = '//head/meta[@property="og:image" or @name="twitter:image"]';
            self::assertSame(0, $this->xpath->query($images . '[@content="' . $this->portrait . '"]')->length);
        }

        /** The SEO plugin keeps control over disabled post types, including existing meta. */
        public function testDisabledPostTypeIsRespected(): void {
            $id = self::factory()->post->create([
                'post_type' => 'custom_person', 'post_status' => 'publish',
                'meta_input' => [
                    'person_id' => self::ID, 'canonical_url' => self::FAUDIR, '_genesis_canonical_uri' => self::TSF,
                ],
            ]);
            $this->go_to(get_permalink($id));
            self::assertTrue(SeoCompatibility::isSupported());
            add_filter('the_seo_framework_post_type_disabled', '__return_true');
            self::assertFalse(SeoCompatibility::isSupported());
            self::assertNull(SeoCompatibility::prepareProfile(new Shortcode(new Config())));
            self::assertSame(self::FAUDIR, SeoCompatibility::profileUrl($id, true));
        }

        /** A FAUdir fallback must respect TSF's suppression of the canonical on noindex pages. */
        public function testNoindexSuppressesGeneratedCanonical(): void {
            $this->render(['canonical_url' => self::FAUDIR, '_genesis_noindex' => 1]);
            self::assertStringContainsString('noindex', $this->xpath->evaluate('string(//head/meta[@name="robots"]/@content)'));
            self::assertSame(0, $this->xpath->query('//head/link[@rel="canonical"]')->length);
        }

        /** Keep an explicit TSF canonical even when TSF excludes the profile from indexing. */
        public function testNoindexWithExplicitCanonical(): void {
            $this->render([
                'canonical_url' => self::FAUDIR, '_genesis_canonical_uri' => self::TSF, '_genesis_noindex' => 1,
            ]);
            self::assertStringContainsString('noindex', $this->xpath->evaluate('string(//head/meta[@name="robots"]/@content)'));
            self::assertSame(self::TSF, $this->xpath->evaluate('string(//head/link[@rel="canonical"]/@href)'));
        }

        /** Export only synthetic metadata and profile markup, omitting local script and style paths. */
        private function exportFixture(): void {
            $path = getenv('RRZE_FAUDIR_TSF_EXPORT');
            if (!$path) {
                return;
            }
            self::assertTrue(path_is_absolute($path) && str_ends_with($path, '.html'));
            $directory = realpath(dirname($path));
            self::assertNotFalse($directory);
            $temporary = realpath(sys_get_temp_dir());
            $shared = realpath('/tmp');
            self::assertTrue(
                ($temporary && str_starts_with($directory . '/', $temporary . '/'))
                || ($shared && str_starts_with($directory . '/', $shared . '/')),
                'RRZE_FAUDIR_TSF_EXPORT must point to a new temporary HTML file.'
            );
            $document = $this->xpath->document;
            $html = '<!doctype html><html lang="en"><head>';
            $metadata = '//head/meta | //head/link[@rel="canonical"] | //head/script[@type="application/ld+json"]';
            foreach ($this->xpath->query($metadata) as $node) {
                $html .= $document->saveHTML($node);
            }
            $html .= '</head>' . $document->saveHTML($this->xpath->query('//body')->item(0)) . '</html>';
            $handle = fopen($path, 'xb');
            self::assertIsResource($handle);
            try {
                self::assertSame(strlen($html), fwrite($handle, $html));
            } finally {
                fclose($handle);
            }
        }
    }
}
