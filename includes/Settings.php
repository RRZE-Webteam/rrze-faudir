<?php
namespace RRZE\FAUdir;

defined('ABSPATH') || exit;

use RRZE\FAUdir\FaudirUtils;
use RRZE\FAUdir\Config;
use RRZE\FAUdir\API;

class Settings {
    protected Config $config;
    protected CPT $cpt;
    
    public function __construct(Config $config, CPT $cpt) {
        $this->config = $config;
        $this->cpt = $cpt;
    }


    /**
     * Register administration screens, Settings API callbacks and AJAX actions.
     */
    public function register_hooks(): void {
        add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_init', [$this, 'settings_init']);
        add_action('load-options.php', [$this, 'register_form_sanitizer']);

        // Admin-Post + AJAX
        add_action('admin_post_delete_default_organization', [$this, 'delete_default_organization']);
        add_action('admin_post_save_default_organization',   [$this, 'save_default_organization']);

        add_action('wp_ajax_rrze_faudir_reset_defaults',     [$this, 'reset_defaults']);
        add_action('wp_ajax_rrze_faudir_clear_cache',        [$this, 'clear_cache']);
        add_action('wp_ajax_rrze_faudir_import_fau_person',  [$this, 'import_fau_person']);

        add_action('wp_ajax_rrze_faudir_search_person',      [$this, 'search_person_ajax']);
        add_action('wp_ajax_rrze_faudir_search_org',         [$this, 'search_org_callback']);
        
    }

    public function add_admin_menu(): void {
        add_options_page(
            __('RRZE FAUdir Settings', 'rrze-faudir'),
            __('RRZE FAUdir', 'rrze-faudir'),
            'edit_posts', // Auch Redakteure dürfen rein, da sie in einem der Tabs neue Kontakte anlegen
            'rrze-faudir',
            [$this, 'settings_page']
        );
    }


    /**
     * Register both groups of settings under the existing site option.
     */
    public function settings_init(): void {
        
        // Bei einem Admin Init prüfen wir ob die Version der Config geändert wurde und machen ggf eine Migration
        $this->config->maybeMigrateStoredOptions();

        
        register_setting('rrze_faudir_general', 'rrze_faudir_options');
        register_setting('rrze_faudir_admin', 'rrze_faudir_options');

        // Capabilities für Submit auf options.php:
        add_filter('option_page_capability_rrze_faudir_general', [$this, 'cap_general']);
        add_filter('option_page_capability_rrze_faudir_admin',   [$this, 'cap_admin']);

        // Sections & Fields wie gehabt
        $this->register_sections_and_fields();
    }

    /**
     * Scope partial form updates to options.php. Internal full-option writes use Config directly.
     */
    public function register_form_sanitizer(): void {
        add_filter('sanitize_option_rrze_faudir_options', [$this, 'sanitize_options']);
    }
    
    // Capability-Callbacks
    public function cap_general(): string { return 'edit_posts'; }     // Redakteure & höher
    public function cap_admin(): string   { return 'manage_options'; } // nur Admins
    

    /** Register the settings fields on the pages rendered by each FAUdir tab. */
    private function register_sections_and_fields(): void {
        /* --- Allgemeines --- */
        add_settings_section(
            'rrze_faudir_misc_section',
            __('General Settings', 'rrze-faudir'),
            [$this, 'misc_section_cb'],
            'rrze_faudir_settings_general'
        );
        
        
        add_settings_field(
            'rrze_faudir_default_normalize_honorificPrefix',
            __('Normalize Honorific Prefix', 'rrze-faudir'),
            [$this, 'render_normalize_honorific_prefix'],
            'rrze_faudir_settings_general',     
            'rrze_faudir_misc_section'     
        );
        add_settings_field(
            'rrze_faudir_redirect_to_canonicals',
            __('Canonical URL', 'rrze-faudir'),
            [$this, 'render_redirect_to_canonicals'],
            'rrze_faudir_settings_general',
            'rrze_faudir_misc_section'
        );
        add_settings_field(
            'rrze_faudir_default_visible_copyrightmeta',
            __('Copyright meta visibility', 'rrze-faudir'),
            [$this, 'render_default_visible_copyrightmeta'],
            'rrze_faudir_settings_general',
            'rrze_faudir_misc_section'
        );
        add_settings_field(
            'rrze_faudir_default_placeholder_image_with_signature',
            __('Image Placeholder', 'rrze-faudir'),
            [$this, 'render_default_placeholder_image_with_signature'],
            'rrze_faudir_settings_general',
            'rrze_faudir_misc_section'
        );
        add_settings_field(
            'rrze_faudir_default_visible_bildunterschrift',
            __('Image caption visibility', 'rrze-faudir'),
            [$this, 'render_default_visible_bildunterschrift'],
            'rrze_faudir_settings_general',
            'rrze_faudir_misc_section'
        );

       
         
         /* --- Fehlerbehandlung --- */
        add_settings_section(
            'rrze_faudir_error_section',
            __('Error Handling', 'rrze-faudir'),
            [$this, 'error_section_cb'],
            'rrze_faudir_settings_error'
        );
        add_settings_field(
            'rrze_faudir_error_message',
            __('Show Error Message for Invalid Contacts', 'rrze-faudir'),
            [$this, 'render_error_message'],
            'rrze_faudir_settings_error',
            'rrze_faudir_error_section'
        );
        
        /* --- Suche: Personen --- */
        add_settings_section(
            'rrze_faudir_contacts_search_section',
            __('Search and create persons', 'rrze-faudir'),
            [$this, 'contacts_search_section_cb'],
            'rrze_faudir_settings_contacts_search'
        );

        /* --- Suche: Organisationen --- */
        add_settings_section(
            'rrze_faudir_org_search_section',
            __('Search Organizations', 'rrze-faudir'),
            [$this, 'org_search_section_cb'],
            'rrze_faudir_settings_org_search'
        );

        /* --- Shortcodes: Personen-Ausgabe --- */
        add_settings_section(
            'rrze_faudir_shortcode_section',
            __('Default output fields', 'rrze-faudir'). ' '.__('Persons', 'rrze-faudir'),
            [$this, 'shortcode_section_cb'],
            'rrze_faudir_settings_shortcode'
        );
        add_settings_field(
            'rrze_faudir_default_output_fields',
            __('Output fields for formats', 'rrze-faudir'),
            [$this, 'render_default_output_fields'],
            'rrze_faudir_settings_shortcode',
            'rrze_faudir_shortcode_section'
        );
   
        add_settings_field(
            'rrze_faudir_fallback_link_faudir',
            __('Fallback FAUdir link', 'rrze-faudir'),
            [$this, 'render_fallback_link_faudir'],
            'rrze_faudir_settings_shortcode',
            'rrze_faudir_shortcode_section'
        );
        
        add_settings_field(
            'rrze_faudir_default_fallback_displayname',
            __('Fallback display name', 'rrze-faudir'),
            [$this, 'render_displayname_fallback'],
            'rrze_faudir_settings_shortcode',
            'rrze_faudir_shortcode_section'
        );
        
        
        
        add_settings_field(
            'rrze_faudir_jobtitle_format',
            __('Format', 'rrze-faudir') . ' ' . __('Jobtitle', 'rrze-faudir'),
            [$this, 'render_jobtitle_format'],
            'rrze_faudir_settings_shortcode',
            'rrze_faudir_shortcode_section'
        );

        /* --- Profilseite --- */
        add_settings_section(
            'rrze_faudir_profilpage_section',
            __('Default output fields', 'rrze-faudir'). ' '.__('Profilpages', 'rrze-faudir'),
            [$this, 'profilpage_section_cb'],
            'rrze_faudir_settings_profilpage'
        );
        add_settings_field(
            'rrze_faudir_profilpage_output_fields',
            __('Data fields that are shown on the profil page', 'rrze-faudir'),
            [$this, 'render_profilpage_output_fields'],
            'rrze_faudir_settings_profilpage',
            'rrze_faudir_profilpage_section'
        );

        /* --- Shortcodes: ORG/Folders-Ausgabe --- */
        add_settings_section(
            'rrze_faudir_shortcode_org_section',
            __('Default output fields', 'rrze-faudir'). ' '.__('Organizations and folders', 'rrze-faudir'),
            [$this, 'shortcode_section_cb'],
            'rrze_faudir_settings_org_shortcode'
        );
        add_settings_field(
            'rrze_faudir_default_org_output_fields',
            __('Output fields for formats', 'rrze-faudir'),
            [$this, 'render_default_output_org_fields'],
            'rrze_faudir_settings_org_shortcode',
            'rrze_faudir_shortcode_org_section'
        );

        
        
        /*
         * Erweiterte Einstellungen
         */
         /* --- Allgemeines --- */
        add_settings_section(
            'rrze_faudir_advanced_uri_section',
            __('General Settings', 'rrze-faudir'),
            [$this, 'advanced_section_cb'],
            'rrze_faudir_settings_advanced'
        );
        
        
       add_settings_field(
            'rrze_faudir_person_slug',
            __('Person Slug', 'rrze-faudir'),
            [$this, 'render_person_slug'],
            'rrze_faudir_settings_advanced',
            'rrze_faudir_advanced_uri_section'
        );
        add_settings_field(
            'rrze_faudir_redirect_archivpage_uri',
            __('Index page', 'rrze-faudir'),
            [$this, 'render_misc_section_message'],
            'rrze_faudir_settings_advanced',
            'rrze_faudir_advanced_uri_section'
        );
        add_settings_field(
            'rrze_faudir_enable_profile_portrait',
            __('Profile photo layout', 'rrze-faudir'),
            [$this, 'render_enable_profile_portrait'],
            'rrze_faudir_settings_advanced',
            'rrze_faudir_advanced_uri_section'
        );
        
        
        /* --- API --- */
        add_settings_section(
            'rrze_faudir_api_section',
            __('API Settings', 'rrze-faudir'),
            [$this, 'api_section_cb'],
            'rrze_faudir_settings_api' 
        );

        // Felder der API-Section registrieren
        add_settings_field(
            'rrze_faudir_api_key',
            __('API Key', 'rrze-faudir'),
            [$this, 'render_api_key'],
            'rrze_faudir_settings_api',
            'rrze_faudir_api_section'
        );

        if (FaudirUtils::isFauPersonActive()) {
            add_settings_field(
                'rrze_faudir_import_fau_person',
                __('Import', 'rrze-faudir'),
                [$this, 'render_import_fau_person'],
                'rrze_faudir_settings_api',
                'rrze_faudir_api_section'
            );
        }


        /* --- Cache --- */
        add_settings_section(
            'rrze_faudir_cache_section',
            __('Cache Settings', 'rrze-faudir'),
            [$this, 'cache_section_cb'],
            'rrze_faudir_settings_cache'
        );
        
       
       
        add_settings_field(
            'rrze_faudir_enable_history',
            __('Change history & revisions', 'rrze-faudir'),
            [$this, 'render_enable_history'],
            'rrze_faudir_settings_cache',
            'rrze_faudir_cache_section'
        );
        
        add_settings_field(
            'rrze_faudir_cache_timeout',
            __('Cache Timeout (in minutes)', 'rrze-faudir'),
            [$this, 'render_cache_timeout'],
            'rrze_faudir_settings_cache',
            'rrze_faudir_cache_section'
        );
   
        add_settings_field(
            'rrze_faudir_clear_cache',
            __('Clear All Cache', 'rrze-faudir'),
            [$this, 'render_clear_cache'],
            'rrze_faudir_settings_cache',
            'rrze_faudir_cache_section'
        );
        
   
    }

    /**
     * Define the settings navigation and the content associated with each stable URL key.
     *
     * @return array<string,array> Tab definitions in display order.
     */
    private function get_tabs(): array {
        return [
            'general' => [
                'label' => __('General', 'rrze-faudir'),
                'icon'  => 'admin-settings',
                'type'  => 'form',
                'group' => 'rrze_faudir_general',
                'pages' => [
                    'rrze_faudir_settings_general',   
                    'rrze_faudir_settings_error', 
                ],
                'after' => [$this, 'render_orgs_search_tab'],
            ],
            'contacts' => [
                'label'  => __('Search people', 'rrze-faudir'),
                'icon'   => 'search',
                'type'   => 'custom',
                'render' => [$this, 'render_contacts_tab'],
            ],
           
            'output' => [
                'label' => __('Person display', 'rrze-faudir'),
                'icon'  => 'groups',
                'type'  => 'form',
                'group' => 'rrze_faudir_general',
                'pages' => ['rrze_faudir_settings_shortcode'],
            ],
            'profile' => [
                'label' => __('Profile page', 'rrze-faudir'),
                'icon'  => 'id',
                'type'  => 'form',
                'group' => 'rrze_faudir_general',
                'pages' => ['rrze_faudir_settings_profilpage'],
            ],
            'org_output' => [
                'label' => __('Organizations and folders', 'rrze-faudir'),
                'icon'  => 'building',
                'type'  => 'form',
                'group' => 'rrze_faudir_general',
                'pages' => ['rrze_faudir_settings_org_shortcode'],
            ],
            'advanced' => [
                'label' => __('Advanced', 'rrze-faudir'),
                'icon'  => 'admin-tools',
                'type'  => 'form',
                'group' => 'rrze_faudir_admin',
                'pages' => [
                    'rrze_faudir_settings_advanced',
                    'rrze_faudir_settings_api',
                    'rrze_faudir_settings_cache'
                ],
                'after' => [$this, 'render_reset_box'],
            ],
        ];
    }

    /** Render the selected settings section after filtering tabs by user capability. */
    public function settings_page(): void {
        $tabs   = $this->get_tabs();
        
        // Wenn kein Admin: Advanced aus der Liste entfernen
        if ( ! current_user_can('manage_options') ) {
            unset($tabs['advanced']);
        }
        
        $active = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : array_key_first($tabs);
        if (!isset($tabs[$active])) {
            $active = array_key_first($tabs);
        }

        echo '<div class="wrap faudir-settings">';
        echo '<h1>' . esc_html__('FAUdir Settings', 'rrze-faudir') . '</h1>';

        $this->render_nav($tabs, $active);

        echo '<div class="tab-content">';
        $tab = $tabs[$active];

        if ($tab['type'] === 'form') {
            $this->render_settings_form($tab['group'], $tab['pages'], $tab['after'] ?? null);
        } elseif ($tab['type'] === 'custom' && is_callable($tab['render'])) {
            call_user_func($tab['render']);
        } else {
            echo '<p>' . esc_html__('Nothing to display.', 'rrze-faudir') . '</p>';
        }

        echo '</div></div>';
    }

    /**
     * Render page links so keyboard and screen reader users can identify the current section.
     *
     * @param array<string,array> $tabs   Sections available to the current user.
     * @param string              $active Key of the section displayed below the navigation.
     */
    private function render_nav(array $tabs, string $active): void {
        ?>
        <nav class="faudir-settings-nav" aria-label="<?php esc_attr_e('FAUdir Settings', 'rrze-faudir'); ?>">
            <ul>
                <?php foreach ($tabs as $key => $tab) :
                    $url = add_query_arg(['page' => 'rrze-faudir', 'tab' => $key], admin_url('options-general.php'));
                    ?>
                    <li>
                        <a href="<?php echo esc_url($url); ?>" <?php echo $active === $key ? 'aria-current="page"' : ''; ?>>
                            <span class="dashicons dashicons-<?php echo esc_attr($tab['icon']); ?>" aria-hidden="true"></span>
                            <span><?php echo esc_html($tab['label']); ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>
        <?php
    }

    private function render_settings_form(string $group, array $pages, ?callable $after = null): void {
        echo '<form action="options.php" method="post">';
        settings_fields($group);
        foreach ($pages as $page) {
            do_settings_sections($page);
            echo '<hr>';
        }
        submit_button();
        echo '</form>';
        if (is_callable($after)) {
            call_user_func($after);
        }
    }

    
    public function render_default_visible_copyrightmeta(): void {
        $checked = !empty($this->config->get('default_visible_copyrightmeta'));

        echo '<label>';
        echo '<input type="hidden" name="rrze_faudir_options[default_visible_copyrightmeta]" value="0">';
        echo '<input type="checkbox" name="rrze_faudir_options[default_visible_copyrightmeta]" value="1" ' . checked(true, $checked, false) . '>';
        echo ' <span>' . esc_html__('Show copyright information visibly (otherwise only as meta tag)', 'rrze-faudir') . '</span>';
        echo '</label>';
    }

    
     public function render_default_placeholder_image_with_signature(): void {
        $checked = !empty($this->config->get('default_placeholder_image_with_signature'));

        echo '<label>';
        echo '<input type="hidden" name="rrze_faudir_options[default_placeholder_image_with_signature]" value="0">';
        echo '<input type="checkbox" name="rrze_faudir_options[default_placeholder_image_with_signature]" value="1" ' . checked(true, $checked, false) . '>';
        echo ' <span>' . esc_html__('Show image placeholder', 'rrze-faudir') . '</span>';
        echo '</label>';
    }
    
    public function render_default_visible_bildunterschrift(): void {
        $checked = !empty($this->config->get('default_visible_bildunterschrift'));

        echo '<label>';
        echo '<input type="hidden" name="rrze_faudir_options[default_visible_bildunterschrift]" value="0">';
        echo '<input type="checkbox" name="rrze_faudir_options[default_visible_bildunterschrift]" value="1" ' . checked(true, $checked, false) . '>';
        echo ' <span>' . esc_html__('Show image caption (Bildunterschrift)', 'rrze-faudir') . '</span>';
        echo '</label>';
    }

    
    
    /**
     * Render the person search and keep its visibility guidance outside the AJAX results.
     */
    public function render_contacts_tab(): void {
        $fields = [
            'given-name'  => __('Given Name', 'rrze-faudir'),
            'family-name' => __('Family Name', 'rrze-faudir'),
            'email'       => __('Email', 'rrze-faudir'),
            'person-id'   => __('FAUdir ID', 'rrze-faudir'),
        ];
        ?>
        <div class="faudir-person-search">
            <form id="search-person-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="rrze_faudir_search_person">
                <?php wp_nonce_field('rrze_faudir_search_person', 'rrze_faudir_search_nonce'); ?>
                <fieldset aria-describedby="faudir-search-visibility faudir-search-help">
                    <legend class="screen-reader-text"><?php esc_html_e('Search Terms', 'rrze-faudir'); ?></legend>
                    <div class="faudir-person-search__notice" id="faudir-search-visibility">
                        <span class="dashicons dashicons-visibility" aria-hidden="true"></span>
                        <div>
                            <strong><?php esc_html_e('The search only finds people with a public FAUdir entry.', 'rrze-faudir'); ?></strong>
                            <p><?php esc_html_e('People whose entries are only visible after signing in will not appear here.', 'rrze-faudir'); ?></p>
                        </div>
                    </div>
                    <div class="faudir-person-search__fields">
                        <?php foreach ($fields as $id => $label) : ?>
                            <div>
                                <label for="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></label>
                                <input type="text" class="regular-text" id="<?php echo esc_attr($id); ?>"
                                    name="<?php echo esc_attr($id); ?>" <?php if ($id === 'email') echo 'inputmode="email"'; ?>>
                                <?php if ($id === 'given-name' || $id === 'family-name') : ?>
                                    <p class="faudir-person-search__validation" id="<?php echo esc_attr($id); ?>-error" hidden>
                                        <?php esc_html_e('Enter at least two characters.', 'rrze-faudir'); ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <p class="description" id="faudir-search-help">
                        <?php esc_html_e('One field is enough. If you fill in several fields, all criteria must match.', 'rrze-faudir'); ?>
                    </p>
                    <div class="faudir-person-search__actions">
                        <button type="submit" class="button button-primary" disabled>
                            <span class="dashicons dashicons-search" aria-hidden="true"></span>
                            <?php esc_html_e('Search people', 'rrze-faudir'); ?>
                        </button>
                        <span class="spinner" aria-hidden="true"></span>
                    </div>
                </fieldset>
            </form>
            <div class="faudir-person-search__status" role="status" aria-atomic="true"></div>
            <div id="contacts-list">
                <?php
                if (isset($_GET['search_results'])) {
                    echo wp_kses_post(urldecode(wp_unslash($_GET['search_results'])));
                }
                ?>
            </div>
        </div>
        <?php
    }

    /* -----------------------------
     * Custom-Tab: Organisationen suchen
     * ----------------------------- */
    public function render_orgs_search_tab(): void {
        // Aktuelle Default-Org (Anzeige + Löschen)
        $default_org = $this->config->get('default_organization');

        echo '<hr><h2>' . esc_html__('Organizations', 'rrze-faudir') . '</h2>';

        if ($default_org) {
            echo '<div id="default-organization">';
            echo '<h3>' . esc_html__('Current Default Organization', 'rrze-faudir') . '</h3>';
            echo '<p>' . esc_html__('This is the organization that will be used by default in shortcodes and blocks.', 'rrze-faudir') . '</p>';
            echo '<p><strong>' . esc_html__('Name', 'rrze-faudir') . ':</strong> ' . esc_html($default_org['name']) . '</p>';
            echo '<p><strong>' . esc_html__('Organization Number', 'rrze-faudir') . ':</strong> ' . esc_html($default_org['orgnr']) . '</p>';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline;">';
            wp_nonce_field('delete_default_organization');
            echo '<input type="hidden" name="action" value="delete_default_organization">';
            echo '<button type="submit" class="button button-secondary" onclick="return confirm(\'' . esc_js(__('Are you sure you want to delete the default organization?', 'rrze-faudir')) . '\');">';
            echo esc_html__('Delete Default Organization', 'rrze-faudir') . '</button></form>';
            echo '</div>';
        }

        // Such-Form + Ergebnis-Container (IDs bleiben gleich -> AJAX weiter funktionsfähig)
        echo '<h3>' . esc_html__('Search Organizations', 'rrze-faudir') . '</h3>';
        echo '<form id="search-org-form" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="rrze_faudir_search_org">';
        wp_nonce_field('rrze_faudir_search_org', 'rrze_faudir_search_org_nonce');
        echo '<table class="form-table"><tr>';
        echo '<th scope="row"><label for="org-search">' . esc_html__('Search Term', 'rrze-faudir') . '</label></th>';
        echo '<td><input type="text" id="org-search" name="org-search" class="regular-text" />';
        echo '<p class="description">' . esc_html__('Enter organization name or identifier', 'rrze-faudir') . '</p>';
        echo '</td></tr></table>';
        echo '<button type="submit" class="button button-primary">' . esc_html__('Search', 'rrze-faudir') . '</button>';
        echo '</form>';

        echo '<div id="organizations-list"></div>';
    }


    /* -----------------------------
     * Reset-Box (unter Advanced)
     * ----------------------------- */
    public function render_reset_box(): void {
        ?>
        <hr>
        <div class="danger-zone">
            <h3><?php echo esc_html__('Reset to Default Settings', 'rrze-faudir'); ?></h3>
            <p><?php echo esc_html__('Click the button below to reset all settings to their default values.', 'rrze-faudir'); ?></p>
            <button type="button" class="button button-secondary" id="reset-to-defaults-button">
                <?php echo esc_html__('Reset to Default Values', 'rrze-faudir'); ?>
            </button>
        </div>
        <script>
        (function($){
            $('#reset-to-defaults-button').on('click', function(){
                if (!confirm('<?php echo esc_js(__('Are you sure you want to reset all settings to their default values?', 'rrze-faudir')); ?>')) return;
                $.post(ajaxurl, {
                    action: 'rrze_faudir_reset_defaults',
                    security: '<?php echo esc_js(wp_create_nonce('rrze_faudir_reset_defaults_nonce')); ?>'
                }).done(function(resp){
                    if (resp && resp.success) {
                        alert('<?php echo esc_js(__('Settings have been reset to default values.', 'rrze-faudir')); ?>');
                        location.reload();
                    } else {
                        alert('<?php echo esc_js(__('Failed to reset settings. Please try again.', 'rrze-faudir')); ?>');
                    }
                });
            });
        })(jQuery);
        </script>
        <?php
    }

    /* -----------------------------
     * Section Callbacks
     * ----------------------------- */
    public function api_section_cb(): void {
        echo '<p>' . esc_html__('Configure the API settings for accessing the FAU person and institution directory.', 'rrze-faudir') . '</p>';
    }
    public function cache_section_cb(): void {
        echo '<p>' . esc_html__('Configure caching settings for the plugin.', 'rrze-faudir') . '</p>';
    }
    public function error_section_cb(): void {
        echo '<p>' . esc_html__('Handle error messages for invalid contact entries.', 'rrze-faudir') . '</p>';
    }
    public function shortcode_section_cb(): void {
        echo '<p>' . esc_html__('Configure the default fields for the output formats.', 'rrze-faudir') . '</p>';
    }
    public function profilpage_section_cb(): void {
        echo '<p>' . esc_html__('Configure the default output fields for the profile page of a single person.', 'rrze-faudir') . '</p>';
    }
    public function misc_section_cb(): void {
 //       echo '<p>' . esc_html__('Configure general settings.', 'rrze-faudir') . '</p>';
    }
    public function advanced_section_cb(): void {
        echo '<p>' . esc_html__('Configure other advanced settings.', 'rrze-faudir') . '</p>';
    }
    public function contacts_search_section_cb(): void {
        echo '<p>' . esc_html__('Search for FAU contacts by ID, name or email.', 'rrze-faudir') . '</p>';
    }
    public function org_search_section_cb(): void {
        echo '<p>' . esc_html__('Search for FAU organizations by name or identifier.', 'rrze-faudir') . '</p>';
    }

    /*
     * Renderer 
     */ 
    public function render_profilpage_output_fields(): void {
        $selected_fields = $this->config->getDefaultFieldlistByFormat('page', 'person');
        $available_fields = $this->config->getFieldsByFormat('page', 'person');
        $config_defaults = $this->config->getAll()['default_fields_byformat']['page'] ?? [];

        echo '<table class="faudir-attributs">';
        echo '<tr>';
        echo '<th>' . esc_html__('Output data', 'rrze-faudir') . '</th>';
        echo '<th>' . esc_html__('Default value', 'rrze-faudir') . '</th>';
        echo '</tr>';

        foreach ($available_fields as $field => $label) {
            $checked = in_array($field, $selected_fields, true);
            $is_default = in_array($field, $config_defaults, true);

            echo '<tr>';
            echo '<th><label for="' . esc_attr('rrze_faudir_profilpage_output_fields_' . $field) . '">';
            echo '<input type="checkbox" id="' . esc_attr('rrze_faudir_profilpage_output_fields_' . $field) . '" name="rrze_faudir_options[show_output_fields_person_page][]" value="' . esc_attr($field) . '" ' . checked($checked, true, false) . '>';
            echo esc_html($label) . '</label></th>';

            echo '<td>' . ($is_default ? esc_html__('Visible', 'rrze-faudir') : esc_html__('Invisible', 'rrze-faudir')) . '</td>';
            echo '</tr>';
        }

        echo '</table>';
        echo '<p class="description">' . esc_html__('Select the fields to display in the profile page of a single person.', 'rrze-faudir') . '</p>';
    }

    public function render_api_key(): void {
        if (FaudirUtils::isUsingNetworkKey()) {
            echo '<p>' . esc_html__('The API key is being used from the network installation.', 'rrze-faudir') . '</p>';
            return;
        }
        $apiKey  = $this->config->get('api_key');
        echo '<label><input type="text" name="rrze_faudir_options[api_key]" value="' . esc_attr($apiKey) . '" size="50">';
        echo '<p class="description">' . esc_html__('Enter your API key here.', 'rrze-faudir') . '</p></label>';
    }

    public function render_import_fau_person(): void {
        echo '<button type="button" class="button button-secondary" id="import-fau-person-button">' . esc_html__('Import contact entries from FAU Person', 'rrze-faudir') . '</button>';
        echo '<p class="description">' . esc_html__('Click the button to restart the import of contact entries from FAU Person. Notice, that this will only import contact entries, which refer to a public viewable person in FAUdir.', 'rrze-faudir') . '</p>';

        echo '<div id="rrze-faudir-modal" class="rrze-faudir-modal" aria-hidden="true">';
        echo '<div class="rrze-faudir-modal__backdrop" data-modal-close="1"></div>';
        echo '<div class="rrze-faudir-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="rrze-faudir-modal-title">';
        echo '<div class="rrze-faudir-modal__header">';
        echo '<h2 id="rrze-faudir-modal-title">' . esc_html__('Import result', 'rrze-faudir') . '</h2>';
        echo '<button type="button" class="button-link rrze-faudir-modal__close" data-modal-close="1" aria-label="' . esc_attr__('Close', 'rrze-faudir') . '">×</button>';
        echo '</div>';
        echo '<div class="rrze-faudir-modal__body"><div id="rrze-faudir-modal-content"></div></div>';
        echo '</div></div>';
    }



    /**
     * Show the minimum lifetime and scope of the shortcode and block output cache.
     */
    public function render_cache_timeout(): void {
        $min = Constants::TRANSIENT_CACHE_TIMEOUT;
        $value = max($min, (int) $this->config->get('cache_timeout'));
        ?>
        <input type="number" name="rrze_faudir_options[cache_timeout]" value="<?php echo esc_attr($value); ?>" min="<?php echo esc_attr($min); ?>"
            aria-label="<?php esc_attr_e('Cache Timeout (in minutes)', 'rrze-faudir'); ?>" aria-describedby="faudir-cache-timeout-help">
        <p class="description" id="faudir-cache-timeout-help">
            <?php
            printf(
                /* translators: %d: Minimum output cache lifetime in minutes. */
                esc_html__('This setting applies only to shortcode and block output (minimum %d minutes). The plugin renders individual profile pages on every request.', 'rrze-faudir'),
                $min
            );
            ?>
        </p>
        <?php
    }

    /**
     * Explain the separate API cache lifetimes and offer to clear both caches on this site.
     */
    public function render_clear_cache(): void {
        $times = Constants::TRANSIENT_TIMES;
        $jitter = Constants::TRANSIENT_JITTER_MINUTES;
        ?>
        <button type="button" class="button button-secondary" id="clear-cache-button" aria-describedby="faudir-clear-cache-help">
            <?php esc_html_e('Clear Cache Now', 'rrze-faudir'); ?>
        </button>
        <p class="description" id="faudir-clear-cache-help">
            <?php esc_html_e('Clears both the output cache and the FAUdir API cache for this site.', 'rrze-faudir'); ?>
        </p>
        <div class="notice notice-info inline">
            <p>
                <?php
                printf(
                    /* translators: 1, 2: Minimum and maximum minutes for people and contacts. 3, 4: Minimum and maximum minutes for organizations. */
                    esc_html__('The plugin caches data from the FAUdir API separately. It stores person and contact data for %1$d–%2$d minutes and organization data for %3$d–%4$d minutes.', 'rrze-faudir'),
                    $times['persons'], $times['persons'] + $jitter,
                    $times['organizations'], $times['organizations'] + $jitter
                );
                ?>
            </p>
            <p>
                <?php
                printf(
                    /* translators: %d: Cache lifetime in minutes for successful person searches with no matches. */
                    esc_html__('If a person search in the WordPress admin area succeeds but finds no matches, the plugin caches that result for %d minutes.', 'rrze-faudir'),
                    Constants::ADMIN_EMPTY_SEARCH_MINUTES
                );
                ?>
            </p>
        </div>
        <?php
    }

    public function render_error_message(): void {
        $checked = !empty($this->config->get('show_error_message'));

        echo '<label>';
        echo '<input type="hidden" name="rrze_faudir_options[show_error_message]" value="0">';
        echo '<input type="checkbox" name="rrze_faudir_options[show_error_message]" value="1" ' . checked(true, $checked, false) . '>';
        echo '<span>' . esc_html__('Show error messages for incorrect contact entries.', 'rrze-faudir') . '</span>';
        echo '</label>';
    }

    

   public function render_fallback_link_faudir(): void {
        $checked = !empty($this->config->get('fallback_link_faudir'));

        echo '<label>';
        echo '<input type="hidden" name="rrze_faudir_options[fallback_link_faudir]" value="0">';
        echo '<input type="checkbox" name="rrze_faudir_options[fallback_link_faudir]" value="1" ' . checked(true, $checked, false) . '>';
        echo '<span>' . esc_html__('On using profil links, fallback to the public faudir portal, if no local custom post is avaible.', 'rrze-faudir') . '</span>';
        echo '</label>';
    }


    public function render_displayname_fallback(): void {
        $checked = !empty($this->config->get('default_fallback_displayname'));

        echo '<label>';
        echo '<input type="hidden" name="rrze_faudir_options[default_fallback_displayname]" value="0">';
        echo '<input type="checkbox" name="rrze_faudir_options[default_fallback_displayname]" value="1" ' . checked(true, $checked, false) . '>';
        echo '<span>' . esc_html__('If neither the full name nor a name component (first and last name) is selected for display in a person output, show the full name.', 'rrze-faudir') . '</span>';
        echo '</label>';
    }
    
    public function render_jobtitle_format(): void {
        $value = sanitize_text_field((string) $this->config->get('jobtitle_format'));

        echo '<input type="text" name="rrze_faudir_options[jobtitle_format]" value="' . esc_attr($value) . '" size="50">';
        echo '<p class="description">' . esc_html__('Define the format of jobtitles.', 'rrze-faudir') . '<br>' .
            esc_html__('You might use the variables #orgname# (Name of the defined organisation), #functionlabel# (function label by FAUdir) and #alternatename# (short or alternative name for the organization) here and other strings, but no HTML or special chars.', 'rrze-faudir') . '</p>';
    }

    public function render_misc_section_message(): void {
        $value   = $this->config->get('redirect_archivpage_uri');

        echo '<label><input type="text" name="rrze_faudir_options[redirect_archivpage_uri]" value="' . esc_attr($value) . '" class="regular-text" placeholder="/">';
        echo '<p class="description">' . esc_html__('Optional: Path to a local page, which is used as index for all contact entries.', 'rrze-faudir') . '</p></label>';
    }

    public function render_person_slug(): void {
       $slug = sanitize_text_field((string) $this->config->get('person_slug'));

        echo '<label><input type="text" class="regular-text" id="rrze_faudir_person_slug" name="rrze_faudir_options[person_slug]" value="' . esc_attr($slug) . '" size="10">';
        echo '<p class="description">' . esc_html__('Enter the slug for the person post type.', 'rrze-faudir') . '</p></label>';
    }

    /** Render the site-wide portrait layout opt-in on the Advanced tab. */
    public function render_enable_profile_portrait(): void {
        $enabled = (int) $this->config->get('enable_profile_portrait') === 1;

        echo '<input type="hidden" name="rrze_faudir_options[enable_profile_portrait]" value="0">';
        echo '<label>';
        echo '<input type="checkbox" name="rrze_faudir_options[enable_profile_portrait]" value="1" aria-describedby="rrze-faudir-portrait-description" ' . checked(true, $enabled, false) . '>';
        echo ' ' . esc_html__('Show uncropped photos on FAU-Elemental profile pages', 'rrze-faudir');
        echo '</label>';
        echo '<p class="description" id="rrze-faudir-portrait-description">';
        echo esc_html__('Text wraps around the photo on wide screens. On smaller screens the photo appears below the name and position.', 'rrze-faudir');
        echo '</p>';
    }

    public function render_normalize_honorific_prefix(): void {
        $checked = !empty($this->config->get('default_normalize_honorificPrefix'));

        echo '<label>';
        echo '<input type="hidden" name="rrze_faudir_options[default_normalize_honorificPrefix]" value="0">';   
        echo '<input type="checkbox" name="rrze_faudir_options[default_normalize_honorificPrefix]" value="1" ' . checked(1, $checked, false) . ' />';
        echo ' <span>' . esc_html__('Use official short form of the academic degree', 'rrze-faudir') . '</span>';
        echo '</label>';
    }

    
    public function render_redirect_to_canonicals(): void {
        $checked = !empty($this->config->get('redirect_to_canonicals'));

        echo '<label>';
        echo '<input type="hidden" name="rrze_faudir_options[redirect_to_canonicals]" value="0">';
        echo '<input type="checkbox" name="rrze_faudir_options[redirect_to_canonicals]" value="1" ' . checked(true, $checked, false) . '>';
        echo ' <span>' . esc_html__('Use Canonical URL as target for personal links, if set in the person data', 'rrze-faudir') . '</span>';
        echo '</label>';
    }

    
    /* -----------------------------
     * Default-Ausgabefelder (Persons) – gefiltert (keine org-*)
     * ----------------------------- */
    public function render_default_output_fields(): void {
        $selected_fields = $this->config->getDefaultFieldlistByFormat('default', 'person');
        $available_fields = $this->config->getFieldsByFormat('default', 'person');
        $config_defaults = $this->config->getAll()['default_fields_byformat']['default'] ?? [];

        echo '<table class="faudir-attributs">';
        echo '<tr>';
        echo '<th>' . esc_html__('Output data', 'rrze-faudir') . '</th>';
        echo '<th>' . esc_html__('Fieldname for Show-Attribute in Shortcodes', 'rrze-faudir') . '</th>';
        echo '<th>' . esc_html__('Default value', 'rrze-faudir') . '</th>';
        echo '</tr>';

        foreach ($available_fields as $field => $label) {
            $checked = in_array($field, $selected_fields, true);
            $is_default = in_array($field, $config_defaults, true);

            echo '<tr>';
            echo '<th><label for="' . esc_attr('rrze_faudir_default_output_fields_' . $field) . '">';
            echo '<input type="checkbox" id="' . esc_attr('rrze_faudir_default_output_fields_' . $field) . '" name="rrze_faudir_options[show_output_fields_person_default][]" value="' . esc_attr($field) . '" ' . checked($checked, true, false) . '>';
            echo esc_html($label) . '</label></th>';
            echo '<td><code>' . esc_html($field) . '</code></td>';
            echo '<td>' . ($is_default ? esc_html__('Visible', 'rrze-faudir') : esc_html__('Invisible', 'rrze-faudir')) . '</td>';
            echo '</tr>';
        }

        echo '</table>';
        echo '<p class="description">' . esc_html__('Select the fields to display by default in shortcodes and blocks.', 'rrze-faudir') . '</p>';
    }

    /* -----------------------------
     * Default-Ausgabefelder (Orgs/Folders) – nur Felder, die in org-* Formaten vorkommen
     * ----------------------------- */
    public function render_default_output_org_fields(): void {
        $selected_fields = $this->config->getDefaultFieldlistByFormat('default', 'org');
        $available_fields = $this->config->getFieldsByFormat('default', 'org');
        $config_defaults = $this->config->getAll()['default_fields_byformat']['org-default'] ?? [];

        echo '<table class="faudir-attributs">';
        echo '<tr>';
        echo '<th>' . esc_html__('Output data', 'rrze-faudir') . '</th>';
        echo '<th>' . esc_html__('Fieldname for Show-Attribute in Shortcodes', 'rrze-faudir') . '</th>';
        echo '<th>' . esc_html__('Default value', 'rrze-faudir') . '</th>';
        echo '</tr>';

        foreach ($available_fields as $field => $label) {
            $checked = in_array($field, $selected_fields, true);
            $is_default = in_array($field, $config_defaults, true);

            echo '<tr>';
            echo '<th><label for="' . esc_attr('rrze_faudir_default_org_output_fields_' . $field) . '">';
            echo '<input type="checkbox" id="' . esc_attr('rrze_faudir_default_org_output_fields_' . $field) . '" name="rrze_faudir_options[show_output_fields_org_default][]" value="' . esc_attr($field) . '" ' . checked($checked, true, false) . '>';
            echo esc_html($label) . '</label></th>';
            echo '<td><code>' . esc_html($field) . '</code></td>';
            echo '<td>' . ($is_default ? esc_html__('Visible', 'rrze-faudir') : esc_html__('Invisible', 'rrze-faudir')) . '</td>';
            echo '</tr>';
        }

        echo '</table>';
        echo '<p class="description">' . esc_html__('Select the organization/folder fields to display by default in shortcodes and blocks.', 'rrze-faudir') . '</p>';
    }

    /* -----------------------------
     * Admin-Post/AJAX Handler
     * ----------------------------- */
    public function delete_default_organization(): void {
        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'rrze-faudir'));
        }
        check_admin_referer('delete_default_organization');

        $this->config->deleteOption('default_organization');

        wp_safe_redirect( add_query_arg(['page' => 'rrze-faudir', 'tab' => 'general', 'settings-updated' => 'true'], admin_url('options-general.php')) );
        exit;
    }

    /**
     * Restore this site's defaults when an administrator confirms the reset.
     */
    public function reset_defaults(): void {
        check_ajax_referer('rrze_faudir_reset_defaults_nonce', 'security');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions.', 'rrze-faudir'), 403);
        }

        $defaults = $this->config->getOverwriteableOptionDefaults();
        $defaults['version'] =  $this->config->getConfigVersion();

        $this->config->saveOptions($defaults);

        wp_send_json_success(__('Settings have been reset to default values.', 'rrze-faudir'));
    }

    /**
     * Retire this site's cached output and API responses and clean up database transients.
     */
    public function clear_cache(): void {
        global $wpdb;

        check_ajax_referer('rrze_faudir_clear_cache', 'security');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions.', 'rrze-faudir'), 403);
        }

        // An external object cache stores transients outside wp_options.
        Cache::invalidateApi();
        OutputCache::invalidate();
        $options = $wpdb->get_col($wpdb->prepare(
            "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            $wpdb->esc_like('_transient_' . Constants::TRANSIENT_PREFIX_BASE) . '%',
            $wpdb->esc_like('_transient_timeout_' . Constants::TRANSIENT_PREFIX_BASE) . '%'
        ));
        foreach ($options as $option_name) {
            if (!delete_option($option_name) && $wpdb->last_error !== '') {
                break;
            }
        }
        if ($wpdb->last_error !== '') {
            wp_send_json_error(__('Error clearing cache.', 'rrze-faudir'), 500);
        }

        do_action('rrze.log.info', 'FAUdir\\Settings (clear_cache): All faudir transients cleared.');
        wp_send_json_success(__('All FAUdir cache entries cleared successfully.', 'rrze-faudir'));
    }

    /*
     * Ajax request zur Durchführung des Imports aus FAU Person
     */
    public function import_fau_person(): void {
        check_ajax_referer('rrze_faudir_api_nonce', 'security');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions.', 'rrze-faudir'), 403);
        }
        if (!FaudirUtils::isFauPersonActive()) {
            wp_send_json_error(__('FAU Person plugin is not active.', 'rrze-faudir'));
        }
        $allowed_html = [
            'em'     => [],
            'strong' => [],
            'br'     => [],
            'code'   => [],
            'ul'   => [],
            'li'   => [],
        ];

        
        $migration = new Migration($this->config, $this->cpt);
        $result = $migration->importFromFauPerson();
        $textParts = [];

        if (!empty($result['imported_count'])) {
            $textParts[] = sprintf(
                _n('%d person was successfully imported from the FAU Person plugin.', '%d persons were successfully imported from the FAU Person plugin.', (int) $result['imported_count'], 'rrze-faudir'),
                (int) $result['imported_count']
            );
        
        
            $textParts[] = '<ul class="success">';
            foreach ((array) ($result['imported_list'] ?? []) as $line) {
                $textParts[] = '<li>' . wp_kses((string) $line, $allowed_html);
                $textParts[] = '</li>';
            }
            $textParts[] = '</ul>';
        }
        
        if (!empty($result['not_imported_count'])) {
            $textParts[] = sprintf(
                _n('%d person was not able to be imported from the FAU Person plugin.', '%d persons were not able to be imported from the FAU Person plugin.', (int) $result['not_imported_count'], 'rrze-faudir'),
                (int) $result['not_imported_count']
            );
        
            $textParts[] = '<ul class="error">';
            foreach ((array) ($result['not_imported_reasons'] ?? []) as $line) {
                $textParts[] = '<li>' . wp_kses((string) $line, $allowed_html);
                $textParts[] = '</li>';
            }
            $textParts[] = '</ul>';
        }
        wp_send_json_success([
            'text' => trim(implode("\n", $textParts)),
        ]);
    }
    
    
    /**
     * Return the search result markup, keeping failed requests distinct from valid empty lists.
     */
    public function search_person_ajax(): void {
        check_ajax_referer('rrze_faudir_api_nonce', 'security');
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Insufficient permissions.', 'rrze-faudir'), 403);
        }

        $personId = sanitize_text_field(wp_unslash($_POST['person_id'] ?? ''));
        $givenName = sanitize_text_field(wp_unslash($_POST['given_name'] ?? ''));
        $familyName = sanitize_text_field(wp_unslash($_POST['family_name'] ?? ''));
        $emailInput = sanitize_text_field(wp_unslash($_POST['email'] ?? ''));
        $email = sanitize_email($emailInput);
        if ($emailInput !== '' && $email === '') {
            wp_send_json_error(__('Please enter a valid email address.', 'rrze-faudir'));
        }
        if ($personId === '' && $givenName === '' && $familyName === '' && $email === '') {
            wp_send_json_error(__('Please enter at least one search term.', 'rrze-faudir'));
        }
        if (mb_strlen($givenName, 'UTF-8') === 1 || mb_strlen($familyName, 'UTF-8') === 1) {
            wp_send_json_error(__('Enter at least two characters.', 'rrze-faudir'));
        }

        $queryParts = [];
        if ($personId !== '') {
            $queryParts[] = 'identifier=' . $personId;
        }
        if ($givenName !== '') {
            $queryParts[] = 'givenName[ireg]=' . rawurlencode($givenName);
        }
        if ($familyName !== '') {
            $queryParts[] = 'familyName[ireg]=' . rawurlencode($familyName);
        }

        $api = new API($this->config);
        $workplaceFailed = false;
        if ($email !== '') {
            $workplaces = $api->searchContacts(1, 0, ['lq' => 'workplaces.mails[ireg]=' . $email]);
            $workplaceId = $workplaces['data'][0]['person']['identifier'] ?? null;
            $workplaceFailed = !$this->is_search_list($workplaces)
                || ($workplaces['data'] && (!is_string($workplaceId) || $workplaceId === ''));

            // A direct match is still useful if the workplace lookup was unavailable.
            $queryParts[] = !$workplaceFailed && $workplaceId
                ? 'identifier=' . $workplaceId
                : 'email[ireg]=' . $email;
        }

        $includeDefaultOrg = ($_POST['include_default_org'] ?? '') === '1';
        $defaultOrgIds = $this->config->get('default_organization')['ids'] ?? [];
        if ($includeDefaultOrg && $defaultOrgIds) {
            $queryParts[] = 'contacts.organization.identifier[reg]=^(' . implode('|', $defaultOrgIds) . ')$';
        }

        $response = $api->searchPersons(60, 0, ['lq' => implode('&', $queryParts)]);
        $error = __('The FAUdir search failed. Please try again later.', 'rrze-faudir');
        if (!$this->is_search_list($response) || ($workplaceFailed && !$response['data'])) {
            wp_send_json_error($error);
        }

        $people = $response['data'];
        foreach ($people as $key => $person) {
            $names = FaudirUtils::normalizeScalarOrArrayToList([$person['givenName'] ?? '', $person['familyName'] ?? '']);
            if (!is_string($person['identifier'] ?? null) || trim($person['identifier']) === ''
                || !$names || !is_array($person['contacts'] ?? [])) {
                wp_send_json_error($error);
            }
            $title = is_string($person['personalTitle'] ?? null) ? trim($person['personalTitle']) : '';
            $people[$key]['name'] = trim($title . ' ' . implode(' ', $names));
            $people[$key]['identifier'] = trim($person['identifier']);
            $people[$key]['contacts'] = FaudirUtils::filterContactsByCriteria(
                $person['contacts'] ?? [], $includeDefaultOrg, $defaultOrgIds, $email
            );
        }

        ob_start();
        if ($people) {
            $this->render_person_cards($people, $includeDefaultOrg);
        } else {
            $this->render_empty_person_search();
        }
        wp_send_json_success(ob_get_clean());
    }

    /**
     * Check both directory endpoints for a list without a reported API error.
     *
     * @param array|null $response Decoded directory response or null on transport failure.
     * @return bool Whether the list can be used to determine if there are matches.
     */
    private function is_search_list(?array $response): bool {
        return is_array($response['data'] ?? null) && array_is_list($response['data'])
            && empty($response['error']) && empty($response['errors']) && ($response['success'] ?? true) !== false;
    }

    /**
     * Offer search tips and the public directory without passing on any search terms.
     */
    private function render_empty_person_search(): void {
        $portal = trailingslashit($this->config->get('faudir-url')) . 'public';
        ?>
        <div class="faudir-person-search__empty">
            <h2><?php esc_html_e('No people found', 'rrze-faudir'); ?></h2>
            <p><?php esc_html_e('Check the spelling or try using fewer search fields.', 'rrze-faudir'); ?></p>
            <p><?php esc_html_e('Only people with a public FAUdir entry can be found here.', 'rrze-faudir'); ?></p>
            <a href="<?php echo esc_url($portal); ?>" target="_blank" rel="noopener noreferrer">
                <?php esc_html_e('Check in FAUdir', 'rrze-faudir'); ?>
                <span class="dashicons dashicons-external" aria-hidden="true"></span>
                <span class="screen-reader-text"><?php esc_html_e('(opens in a new tab)', 'rrze-faudir'); ?></span>
            </a>
        </div>
        <?php
    }

    /**
     * Render matches and only the publication or editing actions available to the current user.
     *
     * @param array[] $people Directory records with their filtered contacts.
     * @param bool $includeDefaultOrg Whether the search was restricted to the default organization.
     */
    private function render_person_cards(array $people, bool $includeDefaultOrg): void {
        $canPublish = $this->cpt->can_publish_new_person();
        $language = substr(determine_locale(), 0, 2);
        $posts = get_posts([
            'post_type' => $this->config->get('person_post_type'),
            'meta_key' => 'person_id',
            'meta_value' => array_map('strtolower', array_column($people, 'identifier')),
            'meta_compare' => 'IN',
            'posts_per_page' => -1,
            'update_post_term_cache' => false,
        ]);
        $existing = [];
        foreach ($posts as $post) {
            $existing[strtolower(trim(get_post_meta($post->ID, 'person_id', true)))] ??= $post;
        }
        ?>
        <div class="contacts-wrapper">
            <?php foreach ($people as $person) :
                $name = $person['name'];
                $emails = FaudirUtils::normalizeScalarOrArrayToList($person['email'] ?? null);
                $identifier = $person['identifier'];
                $post = $existing[strtolower($identifier)] ?? null;
                $editLink = $post ? get_edit_post_link($post, 'raw') : null;
                ?>
                <article class="contact-card">
                    <h3 class="contact-name"><?php echo esc_html($name); ?></h3>
                    <div class="contact-details">
                        <p><strong><?php esc_html_e('FAUdir ID', 'rrze-faudir'); ?></strong> <?php echo esc_html($identifier); ?></p>
                        <?php if ($emails) : ?>
                            <p><strong><?php esc_html_e('Email', 'rrze-faudir'); ?></strong> <?php echo esc_html(implode(', ', $emails)); ?></p>
                        <?php endif; ?>
                        <?php foreach ($person['contacts'] as $contact) :
                            $org = $contact['organization']['name'] ?? '';
                            $labels = $contact['functionLabel'] ?? [];
                            $role = $labels[$language] ?? $labels['en'] ?? $labels['de'] ?? '';
                            if ($org === '' && $role === '') {
                                continue;
                            }
                            ?>
                            <p><strong><?php esc_html_e('Organization', 'rrze-faudir'); ?></strong>
                                <?php echo esc_html($org && $role ? "$org ($role)" : ($org ?: $role)); ?>
                            </p>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($editLink || (!$post && $canPublish)) : ?>
                        <div class="contact-actions">
                            <?php if ($editLink) : ?>
                                <a class="edit-person button" href="<?php echo esc_url($editLink); ?>">
                                    <span class="dashicons dashicons-edit" aria-hidden="true"></span>
                                    <?php esc_html_e('Edit', 'rrze-faudir'); ?>
                                </a>
                            <?php else : ?>
                                <button type="button" class="add-person button" data-name="<?php echo esc_attr($name); ?>"
                                    data-id="<?php echo esc_attr($identifier); ?>" data-include-default-org="<?php echo (int) $includeDefaultOrg; ?>">
                                    <span class="dashicons dashicons-plus" aria-hidden="true"></span>
                                    <?php esc_html_e('Create and publish', 'rrze-faudir'); ?>
                                </button>
                                <p class="faudir-person-search__validation" role="alert"></p>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
        <?php
    }

    public function search_org_callback(): void {
        check_ajax_referer('rrze_faudir_api_nonce', 'security');

        $search_term = isset($_POST['search_term']) ? sanitize_text_field($_POST['search_term']) : '';
        if (empty($search_term)) {
            wp_send_json_error(__('Please enter a search term', 'rrze-faudir'));
            return;
        }

        $params = [];
        if (preg_match('/^\d+$/', $search_term)) {
            $params['orgnr'] = $search_term;
        } else {
            $params['q'] = $search_term;
        }

        $api      = new API($this->config);
        $response = $api->getOrgList(20, 0, $params);

        if (is_string($response)) {
            /* translators: 1: Error message */
            wp_send_json_error(sprintf(__('Error: %s', 'rrze-faudir'), $response));
            return;
        }

        $organizations = $response['data'] ?? [];
        if (empty($organizations)) {
            wp_send_json_error(__('No organizations found. Please try a different search term.', 'rrze-faudir'));
            return;
        }

        $output = '<div class="organizations-wrapper">';
        foreach ($organizations as $org) {
            $name       = esc_html($org['name']);
            $identifier = esc_html($org['identifier']);
            $disambiguatingDescription = !empty($org['disambiguatingDescription']) ? esc_html($org['disambiguatingDescription']) : '';

            $subOrganizations = $org['subOrganization'] ?? [];
            $identifiers = array_map(function ($subOrg) { return $subOrg['identifier']; }, $subOrganizations);
            $identifiers[] = $org['identifier'];

            $output .= '<div class="organization-card">';
            $output .= "<h2 class='organization-name'>{$name}</h2>";
            $output .= "<div class='organization-details'>";
            $output .= "<p><strong>" . __('Organization ID', 'rrze-faudir') . ":</strong> {$identifier}</p>";
            if (!empty($disambiguatingDescription)) {
                $output .= "<p><strong>" . __('Organization Number', 'rrze-faudir') . ":</strong> {$disambiguatingDescription}</p>";
            }
            if (!empty($org['parentOrganization'])) {
                $parent_name = esc_html($org['parentOrganization']['name']);
                $output .= "<p><strong>" . __('Parent Organization', 'rrze-faudir') . ":</strong> {$parent_name}</p>";
            }
            if (!empty($org['type'])) {
                $type = esc_html($org['type']);
                $output .= "<p><strong>" . __('Type', 'rrze-faudir') . ":</strong> {$type}</p>";
            }
            if (!empty($org['address'])) {
                $output .= "<div class='organization-address'><h3>" . __('Address', 'rrze-faudir') . "</h3>";
                if (!empty($org['address']['street'])) { $output .= "<p>" . esc_html($org['address']['street']) . "</p>"; }
                if (!empty($org['address']['zip']) || !empty($org['address']['city'])) {
                    $output .= "<p>" . esc_html($org['address']['zip'] ?? '') . " " . esc_html($org['address']['city'] ?? '') . "</p>";
                }
                if (!empty($org['address']['phone'])) { $output .= "<p><strong>" . __('Phone', 'rrze-faudir') . ":</strong> " . esc_html($org['address']['phone']) . "</p>"; }
                if (!empty($org['address']['mail']))  { $output .= "<p><strong>" . __('Email', 'rrze-faudir') . ":</strong> " . esc_html($org['address']['mail']) . "</p>"; }
                if (!empty($org['address']['url']))   { $output .= "<p><strong>" . __('Website', 'rrze-faudir') . ":</strong> <a href='" . esc_url($org['address']['url']) . "' target='_blank'>" . esc_html($org['address']['url']) . "</a></p>"; }
                $output .= "</div>";
            }
            $output .= "</div>";

            $output .= '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display: inline;">';
            $output .= wp_nonce_field('save_default_organization', '_wpnonce', true, false);
            $output .= '<input type="hidden" name="action" value="save_default_organization">';
            $output .= '<input type="hidden" name="org_ids" value="' . esc_attr(json_encode($identifiers)) . '">';
            $output .= '<input type="hidden" name="org_name" value="' . esc_attr($name) . '">';
            $output .= '<input type="hidden" name="org_nr" value="' . esc_attr($disambiguatingDescription) . '">';
            $output .= '<button type="submit" class="button button-primary">' . esc_html__('Save as Default Organization', 'rrze-faudir') . '</button>';
            $output .= '</form>';

            $output .= '</div>';
        }
        $output .= '</div>';

        wp_send_json_success($output);
    }

    /**
     * Save the selected organization and its sanitized identifiers for the current site.
     */
    public function save_default_organization(): void {
        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'rrze-faudir'));
        }
        check_admin_referer('save_default_organization');

        $org_ids = [];
        if (isset($_POST['org_ids'])) {
            $decoded = json_decode(stripslashes((string) $_POST['org_ids']), true);
            if (is_array($decoded)) {
                $org_ids = array_values(array_filter(array_map('sanitize_text_field', $decoded)));
            }
        }

        $org_name = isset($_POST['org_name']) ? sanitize_text_field($_POST['org_name']) : '';
        $org_nr   = isset($_POST['org_nr'])   ? sanitize_text_field($_POST['org_nr'])   : '';

        if (!empty($org_ids) && !empty($org_name)) {
            
           $this->config->setOption('default_organization', [
                'ids'   => $org_ids,
                'name'  => $org_name,
                'orgnr' => $org_nr,
            ]);

        }

        wp_safe_redirect( add_query_arg(['page' => 'rrze-faudir', 'tab' => 'general', 'settings-updated' => 'true'], admin_url('options-general.php')) );
        exit;
    }

    /**
     * Merge the submitted fields of the group authorized by WordPress into the saved site option.
     *
     * @param mixed $new_options Unslashed options.php form input, or null for a missing field.
     * @return array Previously stored settings with permitted, sanitized changes applied.
     */
    public function sanitize_options(mixed $new_options): array {
        global $option_page;
        $merged = $this->config->getRawOptions();
        $new_options = is_array($new_options) ? $new_options : [];

        if ($option_page === 'rrze_faudir_admin' && current_user_can('manage_options')) {
            if (isset($new_options['api_key'])) {
                $merged['api_key'] = sanitize_text_field($new_options['api_key']);
            }
            if (isset($new_options['person_slug']) && is_string($new_options['person_slug'])) {
                $merged['person_slug'] = sanitize_title($new_options['person_slug']);
            }
            if (isset($new_options['redirect_archivpage_uri']) && is_string($new_options['redirect_archivpage_uri'])) {
                $merged['redirect_archivpage_uri'] = esc_url_raw($new_options['redirect_archivpage_uri']);
            }
            if (isset($new_options['cache_timeout']) && is_scalar($new_options['cache_timeout'])) {
                $merged['cache_timeout'] = max(Constants::TRANSIENT_CACHE_TIMEOUT, (int) $new_options['cache_timeout']);
            }
            $checkboxes = ['enable_history', 'enable_profile_portrait'];
        } elseif ($option_page === 'rrze_faudir_general' && current_user_can('edit_posts')) {
            if (isset($new_options['jobtitle_format'])) {
                $merged['jobtitle_format'] = sanitize_text_field($new_options['jobtitle_format']);
            }
            foreach (['show_output_fields_person_default', 'show_output_fields_person_page', 'show_output_fields_org_default'] as $field) {
                if (isset($new_options[$field]) && is_array($new_options[$field])) {
                    $merged[$field] = array_values(array_unique(array_map('sanitize_text_field', $new_options[$field])));
                }
            }
            $checkboxes = [
                'fallback_link_faudir',
                'default_fallback_displayname',
                'show_error_message',
                'default_normalize_honorificPrefix',
                'redirect_to_canonicals',
                'default_visible_copyrightmeta',
                'default_visible_bildunterschrift',
                'default_placeholder_image_with_signature',
            ];
        } else {
            return $merged;
        }

        foreach ($checkboxes as $field) {
            if (array_key_exists($field, $new_options)) {
                $merged[$field] = empty($new_options[$field]) ? 0 : 1;
            }
        }

        return $merged;
    }

    /*
     * Aktiviert/deaktiviert History/Revisions für CPT
     */
    public function render_enable_history(): void {
        $checked = (int) $this->config->get('enable_history') === 1;
        
        echo '<label>';
        echo '<input type="hidden" name="rrze_faudir_options[enable_history]" value="0">';
        echo '<input type="checkbox" name="rrze_faudir_options[enable_history]" value="1" ' . checked(true, $checked, false) . '>';
        echo '<span>' . esc_html__('Enable change history and WordPress revisions for persons.', 'rrze-faudir') . '</span>';
        echo '</label>';

        echo '<p class="description">';
        echo esc_html__('If enabled, additional logging and revision handling is activated. This can slow down the block editor.', 'rrze-faudir');
        echo '</p>';
    }

    private function isHistoryEnabled(): bool {
        return (int) $this->config->get('enable_history') === 1;
    }

}
