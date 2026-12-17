<?php

namespace RRZE\FAUdir;

defined('ABSPATH') || exit;



class Template {
    private const TITLE_PREFIX = 'faudir-section-title-';

    protected $template_dir;
    protected Config $config;
    

    public function __construct(Config $config, $template_dir) {
        $this->config = $config;
        $this->template_dir = $template_dir;
    }

    public function render($template_name, $data = []) {
        $template_path = $this->template_dir . $template_name . '.php';
        
       
        if (!file_exists($template_path)) {
            do_action( 'rrze.log.error', 'FAUdir\Template (render): Template file doesnt exists: '.$template_path);         
            return ''; // Return an empty string if the template doesn't exist            
        }

        ob_start();
        extract($data);  // Make the $data array available as variables in the template
        include $template_path;
        return ob_get_clean();
    }

    /**
     * Generate an ID only when the section has a visible heading.
     *
     * @param string $name Formatted name as rendered by the template.
     * @return string Heading ID or an empty string to omit both heading and reference.
     */
    private function getSectionTitleId(string $name): string {
        return trim(wp_strip_all_tags($name)) !== '' ? wp_unique_id(self::TITLE_PREFIX) : '';
    }

    /**
     * Give each cached person or organization its own heading on the current page.
     *
     * @param string $html Cached markup before nested block and shortcode expansion.
     * @return string Markup with matching IDs on each section, profile link and heading.
     */
    public static function refreshSectionIds(string $html): string {
        if (!str_contains($html, self::TITLE_PREFIX)) {
            return $html;
        }

        $tags = new \WP_HTML_Tag_Processor($html);
        while ($tags->next_tag('SECTION')) {
            $oldId = $tags->get_attribute('aria-labelledby');
            if (!is_string($oldId) || !str_starts_with($oldId, self::TITLE_PREFIX)
                || !in_array($tags->get_attribute('itemtype'), ['https://schema.org/Person', 'https://schema.org/Organization'], true)) {
                continue;
            }

            $newId = wp_unique_id(self::TITLE_PREFIX);
            $tags->set_attribute('aria-labelledby', $newId);
            // A card's profile link can also refer to its heading. Stop before editorial content.
            while ($tags->next_tag()) {
                if ($tags->get_attribute('id') === $oldId) {
                    $tags->set_attribute('id', $newId);
                    break;
                }
                if ($tags->get_attribute('aria-labelledby') === $oldId) {
                    $tags->set_attribute('aria-labelledby', $newId);
                }
            }
        }
        return $tags->get_updated_html();
    }
}
