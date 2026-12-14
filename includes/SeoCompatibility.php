<?php

declare(strict_types=1);

namespace RRZE\FAUdir;

defined('ABSPATH') || exit;

/** Resolve profile URLs and adapt The SEO Framework's existing frontend metadata. */
final class SeoCompatibility {
    private string $generated;
    private string $canonical;

    /**
     * Keep the selected fields local to this one page request.
     *
     * @param string[] $fields Visible fields, empty if the directory record is unavailable.
     */
    private function __construct(private readonly array $fields) {
    }

    /**
     * Check the optional TSF 5 API only after WordPress has registered our post type.
     *
     * @return bool Whether TSF manages local person profiles on this site.
     */
    public static function isSupported(): bool {
        return function_exists('tsf')
            && defined('THE_SEO_FRAMEWORK_VERSION')
            && version_compare(THE_SEO_FRAMEWORK_VERSION, '5.0', '>=')
            && did_action('the_seo_framework_loaded')
            && post_type_exists(Constants::PERSON_POST_TYPE)
            && \tsf()->post_type()->is_supported(Constants::PERSON_POST_TYPE);
    }

    /**
     * Restrict changes to public, standalone profiles in the main frontend query.
     *
     * @return int Queried post ID or zero outside a public profile.
     */
    public static function publicProfileId(): int {
        if (is_admin() || !is_singular(Constants::PERSON_POST_TYPE) || is_preview() || is_feed() || is_embed()) {
            return 0;
        }

        $post = get_queried_object();
        return $post instanceof \WP_Post && $post->post_status === 'publish' && $post->post_password === ''
            ? $post->ID : 0;
    }

    /**
     * Resolve a profile link without changing the site's permalink or redirects.
     *
     * @param int $postId Local profile ID.
     * @param bool $useCanonical Whether the site links directly to canonical targets.
     * @return string Profile link, or an empty string if no permalink exists.
     */
    public static function profileUrl(int $postId, bool $useCanonical): string {
        $custom = $useCanonical ? self::customCanonical($postId) : '';
        return $custom ?: (string) get_permalink($postId);
    }

    /**
     * Give an explicit TSF canonical precedence over the local FAUdir setting.
     *
     * @param int $postId Local profile ID, also usable on directory listings.
     * @return string Custom HTTP(S) URL or an empty string to keep the default.
     */
    public static function customCanonical(int $postId): string {
        if (self::isSupported()) {
            $custom = \tsf()->uri()->get_custom_canonical_url(['id' => $postId]);
            if ($custom !== '') {
                return $custom;
            }
        }

        return self::faudirCanonical($postId);
    }

    /**
     * Validate stored profile metadata locally, without a DNS lookup on each render.
     *
     * @param int $postId Local profile ID.
     * @return string Absolute web URL or an empty string for invalid metadata.
     */
    private static function faudirCanonical(int $postId): string {
        $url = get_post_meta($postId, 'canonical_url', true);
        return is_string($url) && filter_var($url, FILTER_VALIDATE_URL)
            ? esc_url_raw($url, ['http', 'https']) : '';
    }

    /**
     * Let TSF and the template share one directory lookup, including a failed lookup.
     * Leave the regular render path intact outside public profiles managed by TSF.
     *
     * @param Shortcode $renderer Profile renderer used by the single template.
     * @return array|null Prepared template variables, or null to render normally.
     */
    public static function prepareProfile(Shortcode $renderer): ?array {
        $postId = self::publicProfileId();
        if (!$postId || !self::isSupported()) {
            return null;
        }

        $profile = $renderer->preparePersonPage((string) get_post_meta($postId, 'person_id', true));
        $fields = !empty($profile['profile_post_id']) ? $profile['show_fields'] : [];
        $adapter = new self($fields);
        add_action('the_seo_framework_do_before_output', [$adapter, 'registerHooks']);
        return $profile;
    }

    /** Adapt the existing TSF output only when TSF actually supports this query. */
    public function registerHooks(): void {
        if (!doing_action('wp_head')) {
            return;
        }

        add_filter('the_seo_framework_image_generation_params', [$this, 'filterImages'], 10, 3);
        $canonical = self::faudirCanonical(get_queried_object_id());
        if ($canonical === '' || \tsf()->uri()->get_custom_canonical_url() !== '') {
            return;
        }

        $generated = \tsf()->uri()->get_generated_url();
        if (!$generated || $generated === $canonical) {
            return;
        }

        $this->generated = $generated;
        $this->canonical = $canonical;
        add_filter('the_seo_framework_meta_render_data', [$this, 'filterTags']);
        add_filter('the_seo_framework_schema_graph_data', [$this, 'filterGraph'], 10, 2);
    }

    /**
     * Only replace URLs TSF actually generated. In particular, keep a suppressed
     * canonical absent when TSF excludes the page from indexing.
     *
     * @param array $tags Render data keyed by TSF tag ID.
     * @return array Existing tags with matching page URLs updated.
     */
    public function filterTags(array $tags): array {
        if (doing_action('wp_head')) {
            foreach (['canonical' => 'href', 'og:url' => 'content'] as $key => $attribute) {
                if (($tags[$key]['attributes'][$attribute] ?? null) === $this->generated) {
                    $tags[$key]['attributes'][$attribute] = $this->canonical;
                }
            }
        }
        return $tags;
    }

    /**
     * Update the WebPage node and references to its ID in the current query's graph.
     *
     * @param array $graph Sequential TSF schema nodes.
     * @param array|null $args Explicit generation arguments, null for the main query.
     * @return array Graph retaining all unrelated entities and URLs.
     */
    public function filterGraph(array $graph, ?array $args): array {
        if ($args !== null || !doing_action('wp_head')) {
            return $graph;
        }

        foreach ($graph as $index => $node) {
            if (($node['@id'] ?? null) !== $this->generated || !in_array('WebPage', (array) ($node['@type'] ?? []), true)) {
                continue;
            }

            if (($node['url'] ?? null) === $this->generated) {
                $graph[$index]['url'] = $this->canonical;
            }
            if (($node['potentialAction']['target'] ?? null) === $this->generated) {
                $graph[$index]['potentialAction']['target'] = $this->canonical;
            }
            array_walk_recursive($graph, [$this, 'updatePageReference']);
            break;
        }
        return $graph;
    }

    /**
     * Keep JSON-LD references in sync when the page identifier changes.
     *
     * @param mixed $value Scalar graph value, updated in place.
     * @param int|string $key Property name or list index.
     */
    private function updatePageReference(mixed &$value, int|string $key): void {
        if ($key === '@id' && $value === $this->generated) {
            $value = $this->canonical;
        }
    }

    /**
     * TSF already prioritizes explicit social images, then the full featured image.
     * Exclude automatic sources hidden by the page template, retaining TSF fallbacks.
     *
     * @param array $params TSF image generators and fallback settings.
     * @param array|null $args Explicit generation arguments, null for the main query.
     * @param string $context TSF image purpose.
     * @return array Filtered generation parameters.
     */
    public function filterImages(array $params, ?array $args, string $context): array {
        if ($args !== null || $context !== 'social' || !doing_action('wp_head')) {
            return $params;
        }

        if (!in_array('image', $this->fields, true)) {
            unset($params['cbs']['featured']);
        }
        if (!in_array('content', $this->fields, true)) {
            unset($params['cbs']['content']);
        }
        return $params;
    }
}
