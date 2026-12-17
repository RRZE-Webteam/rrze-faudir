<?php

declare(strict_types=1);

namespace RRZE\FAUdir;

defined('ABSPATH') || exit;

/** Site-local HTML cache shared by embedded directory shortcodes and blocks. */
final class OutputCache {
    private const GENERATION = 'rrze_faudir_output_generation';
    private const PERSON_TEMPLATE_VERSION = 3;
    private const ORG_TEMPLATE_VERSION = 2;

    /**
     * Use the same profile type and taxonomy as the public renderer.
     *
     * @param Config $config Current site configuration.
     */
    public function __construct(private readonly Config $config) {}

    /** Track changes to rendered data, including media edited outside the profile editor. */
    public function register_hooks(): void {
        $type = $this->config->get('person_post_type');
        $taxonomy = $this->config->get('person_taxonomy');
        foreach ([
            "save_post_{$type}", "deleted_post_{$type}", "edited_{$taxonomy}", "delete_{$taxonomy}",
            'add_option_rrze_faudir_options', 'update_option_rrze_faudir_options', 'delete_option_rrze_faudir_options',
        ] as $hook) {
            add_action($hook, [self::class, 'invalidate'], 20, 0);
        }

        foreach (['added_post_meta', 'updated_post_meta', 'deleted_post_meta'] as $hook) {
            add_action($hook, [$this, 'metadataChanged'], 10, 3);
        }
        add_action('edit_attachment', [$this, 'attachmentChanged']);
        add_action('delete_attachment', [$this, 'attachmentChanged']);
        add_action('added_term_relationship', [$this, 'categoryChanged'], 10, 3);
        add_action('deleted_term_relationships', [$this, 'categoryChanged'], 10, 3);
    }

    /**
     * Separate cached links, markup revisions and localized theme templates.
     *
     * @param array $attributes Resolved display fields, language and selection.
     * @return string WordPress transient key.
     */
    public static function key(array $attributes): string {
        $display = $attributes['display'] ?? 'person';
        $format = $attributes['format'] ?? '';
        if ($display === 'person') {
            $attributes['person_template_version'] = self::PERSON_TEMPLATE_VERSION;
            if (in_array($format, ['compact', 'card', 'table'], true) && FaudirUtils::isFauElemental()) {
                $attributes['elemental_person_template'] = get_locale();
            } elseif ($format === 'card') {
                $attributes['card_locale'] = get_locale();
            } elseif ($format === 'table' && !FaudirUtils::isClassicFauTheme()) {
                // Keep translated headings separate from the older FAU themes' single-field columns.
                $attributes['neutral_grouped_table'] = get_locale();
            }
        } elseif ($display === 'org') {
            $attributes['org_template_version'] = self::ORG_TEMPLATE_VERSION;
        }
        ksort($attributes);
        return Constants::TRANSIENT_PREFIX_SHORTCODE . md5(wp_json_encode([
            get_option(self::GENERATION, ''), SeoCompatibility::isSupported(), $attributes,
        ]));
    }

    /** Retire all rendered variants on this site without evicting API details or other sites. */
    public static function invalidate(): void {
        update_option(self::GENERATION, wp_generate_uuid4(), false);
    }

    /**
     * Invalidate embedded output when profile, SEO or featured image metadata changes.
     *
     * @param int|array $metaIds Changed metadata row ID or deleted row IDs.
     * @param int $postId Object whose metadata changed.
     * @param string $key Metadata key.
     */
    public function metadataChanged($metaIds, int $postId, string $key): void {
        if (in_array($key, [
            'person_id', 'displayed_contacts', 'canonical_url', '_thumbnail_id',
            '_genesis_canonical_uri', '_social_image_url', '_social_image_id',
        ], true)
            && get_post_type($postId) === $this->config->get('person_post_type')) {
            self::invalidate();
        } elseif (in_array($key, ['_wp_attachment_image_alt', '_wp_attachment_metadata', '_wp_attached_file', 'caption'], true)) {
            $this->attachmentChanged($postId);
        }
    }

    /**
     * Limit media-library invalidation to images used by a published profile.
     *
     * @param int $attachmentId Updated attachment, or one about to be removed.
     */
    public function attachmentChanged(int $attachmentId): void {
        $profiles = get_posts([
            'post_type' => $this->config->get('person_post_type'),
            'post_status' => 'publish',
            'meta_key' => '_thumbnail_id',
            'meta_value' => $attachmentId,
            'posts_per_page' => 1,
            'fields' => 'ids',
        ]);
        if ($profiles) {
            self::invalidate();
        }
    }

    /**
     * Invalidate category selections even when assignments change outside a post save.
     *
     * @param int $postId Object whose terms changed.
     * @param int|array $termIds Added or removed term taxonomy IDs.
     * @param string $taxonomy Taxonomy owning the assignment.
     */
    public function categoryChanged(int $postId, $termIds, string $taxonomy): void {
        if ($taxonomy === $this->config->get('person_taxonomy')) {
            self::invalidate();
        }
    }
}
