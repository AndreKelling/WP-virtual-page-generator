<?php

if (!defined("ABSPATH")) {
    exit();
}

/**
 * Main plugin orchestrator for Virtual Page Generator.
 *
 * Responsibilities:
 * - Singleton instance management
 * - CPT registration
 * - Admin menu
 * - Wiring sub-components (Admin, Rewrite, PageData, Sitemaps, Blocks)
 * - Template resolution for virtual pages
 * - Block rendering
 */
class VirtualPageGenerator
{
    private static ?VirtualPageGenerator $instance = null;
    private string $plugin_file;
    private string $plugin_path;

    /** @var VPG_Admin */
    private $admin;

    /** @var VPG_Rewrite */
    private $rewrite;

    /** @var VPG_Page_Data */
    private $pageData;

    public static function get_instance(
        string $plugin_file = "",
    ): ?VirtualPageGenerator {
        if (null === self::$instance) {
            self::$instance = new self($plugin_file);
        }
        return self::$instance;
    }

    /**
     * Reset the singleton instance (primarily for testing).
     */
    public static function reset_instance(): void
    {
        self::$instance = null;
    }

    private function __construct(string $plugin_file)
    {
        $this->plugin_file = $plugin_file;
        $this->plugin_path = plugin_dir_path($plugin_file);

        // Initialize sub-components
        $this->admin = new VPG_Admin();
        $this->rewrite = new VPG_Rewrite();
        $this->pageData = new VPG_Page_Data($this->rewrite);

        // Core hooks
        add_action("init", [$this, "register_post_types"]);
        add_action("admin_menu", [$this, "add_admin_menu"]);
        add_action("template_redirect", [$this, "handle_virtual_page_status"], 0);
        add_filter("template_include", [$this, "handle_virtual_page"]);
        add_filter("pre_get_document_title", [$this, "filter_document_title"], 10);
        add_filter("document_title_parts", [$this, "filter_document_title_parts"], 10);
        add_filter("wp_title", [$this, "filter_wp_title"], 10, 3);
        add_filter("wp_robots", [$this, "filter_wp_robots"], 10);
        add_action("wp_head", [$this, "output_title_tag"], 1);
        add_action("wp_head", [$this, "output_meta_description"], 2);
        add_action("wp_head", [$this, "output_social_meta_tags"], 3);
        add_action("wp_head", [$this, "output_canonical_url"]);
        add_action("wp_head", [$this, "output_schema_json_ld"], 10);
        add_filter("get_canonical_url", [$this, "filter_canonical_url"], 10, 2);
        add_action("wp_sitemaps_init", [$this, "init_sitemaps"]);
        add_filter(
            "the_seo_framework_title",
            [$this, "filter_tsf_title"],
            10,
            2,
        );
        add_filter(
            "the_seo_framework_pro_title",
            [$this, "filter_tsf_title"],
            10,
            2,
        );
        add_filter(
            "the_seo_framework_title_from_custom_field",
            [$this, "filter_tsf_title"],
            10,
            2,
        );
        add_filter(
            "the_seo_framework_ogtitle_output",
            [$this, "filter_tsf_title"],
            10,
            2,
        );
        add_filter(
            "the_seo_framework_twittertitle_output",
            [$this, "filter_tsf_title"],
            10,
            2,
        );
        add_filter(
            "the_seo_framework_description_output",
            [$this, "filter_tsf_description"],
            10,
            2,
        );
        add_filter(
            "the_seo_framework_custom_field_description",
            [$this, "filter_tsf_description"],
            10,
            2,
        );
        add_filter(
            "the_seo_framework_generated_description",
            [$this, "filter_tsf_description"],
            10,
            2,
        );
        add_filter(
            "the_seo_framework_ogdescription_output",
            [$this, "filter_tsf_description"],
            10,
            2,
        );
        add_filter(
            "the_seo_framework_twitterdescription_output",
            [$this, "filter_tsf_description"],
            10,
            2,
        );
        add_filter(
            "the_seo_framework_robots_meta_array",
            [$this, "filter_tsf_robots_meta_array"],
            10,
            2,
        );
        add_filter(
            "the_seo_framework_robots_meta",
            [$this, "filter_tsf_robots_meta"],
            10,
            2,
        );
        add_filter(
            "the_seo_framework_sitemap_additional_urls",
            [$this, "add_to_tsf_sitemap"],
            10,
            2,
        );
        add_filter(
            "the_seo_framework_canonical_url",
            [$this, "filter_tsf_canonical_url"],
            10,
            2,
        );
        add_action("save_post_vpg_template", [$this, "refresh_tsf_sitemaps"]);
        add_action("save_post_vpg_service", [$this, "refresh_tsf_sitemaps"]);
        add_action("save_post_vpg_location", [$this, "refresh_tsf_sitemaps"]);
        add_action("deleted_post", [$this, "refresh_tsf_sitemaps_on_deletion"]);
        add_filter("rest_search_handlers", [$this, "register_search_handler"]);
        add_action("init", [$this, "register_blocks"]);

        register_activation_hook($this->plugin_file, [$this, "activate"]);
        register_deactivation_hook($this->plugin_file, [$this, "deactivate"]);
    }

    // ========================================================================
    // Lifecycle
    // ========================================================================

    public function activate(): void
    {
        $this->register_post_types();
        $this->rewrite->add_rewrite_rules();
        flush_rewrite_rules();
    }

    public function deactivate(): void
    {
        flush_rewrite_rules();
    }

    // ========================================================================
    // CPT Registration
    // ========================================================================

    public function register_post_types(): void
    {
        register_post_type("vpg_service", [
            "labels" => ["name" => "Services", "singular_name" => "Service"],
            "public" => true,
            "publicly_queryable" => false,
            "query_var" => false,
            "rewrite" => false,
            "show_in_menu" => "vpg-main",
            "show_in_nav_menus" => false,
            "supports" => ["title"],
            "has_archive" => false,
            "show_in_rest" => true,
        ]);

        register_post_type("vpg_location", [
            "labels" => ["name" => "Locations", "singular_name" => "Location"],
            "public" => true,
            "publicly_queryable" => false,
            "query_var" => false,
            "rewrite" => false,
            "show_in_menu" => "vpg-main",
            "show_in_nav_menus" => false,
            "supports" => ["title"],
            "has_archive" => false,
            "show_in_rest" => true,
        ]);

        register_post_type("vpg_template", [
            "labels" => [
                "name" => "Page Templates",
                "singular_name" => "Page Template",
            ],
            "public" => true,
            "publicly_queryable" => false,
            "query_var" => false,
            "rewrite" => false,
            "show_in_menu" => "vpg-main",
            "show_in_nav_menus" => false,
            "supports" => ["title", "editor", "excerpt"],
            "has_archive" => false,
            "show_in_rest" => true,
        ]);
    }

    // ========================================================================
    // Admin Menu
    // ========================================================================

    public function add_admin_menu(): void
    {
        add_menu_page(
            "Page Generator",
            "Page Generator",
            "edit_posts",
            "vpg-main",
            [$this, "render_generated_pages"],
            "dashicons-layout",
            25,
        );

        add_submenu_page(
            "vpg-main",
            "Generated Pages",
            "Generated Pages",
            "edit_posts",
            "vpg-main",
            [$this, "render_generated_pages"],
        );
    }

    public function render_generated_pages(): void
    {
        $services = get_posts([
            "post_type" => "vpg_service",
            "posts_per_page" => -1,
            "orderby" => "title",
            "order" => "ASC",
        ]);

        $locations = get_posts([
            "post_type" => "vpg_location",
            "posts_per_page" => -1,
            "orderby" => "title",
            "order" => "ASC",
        ]);

        $templates = get_posts([
            "post_type" => "vpg_template",
            "posts_per_page" => -1,
            "post_status" => "publish",
        ]);

        echo '<div class="wrap">';
        echo "<h1>Generated Virtual Pages</h1>";

        if (empty($services) || empty($locations)) {
            echo "<p>Please add at least one Service and one Location to generate pages.</p>";
            echo "</div>";
            return;
        }

        if (empty($templates)) {
            echo "<p>Please add at least one Page Template to generate pages.</p>";
            echo "</div>";
            return;
        }

        foreach ($templates as $template) {
            echo "<h2>Template: " . esc_html($template->post_title) . "</h2>";
            echo '<table class="wp-list-table widefat fixed striped" style="margin-bottom: 20px;">';
            echo "<thead>";
            echo "<tr>";
            echo "<th>Service</th>";
            echo "<th>Location</th>";
            echo "<th>URL</th>";
            echo "</tr>";
            echo "</thead>";
            echo "<tbody>";

            foreach ($services as $service) {
                foreach ($locations as $location) {
                    $url = $this->rewrite->get_virtual_url(
                        $template,
                        $service->post_name,
                        $location->post_name,
                    );
                    echo "<tr>";
                    echo "<td>" . esc_html($service->post_title) . "</td>";
                    echo "<td>" . esc_html($location->post_title) . "</td>";
                    echo '<td><a href="' .
                        esc_url($url) .
                        '" target="_blank">' .
                        esc_html($url) .
                        "</a></td>";
                    echo "</tr>";
                }
            }

            echo "</tbody>";
            echo "</table>";
        }
        echo "</div>";
    }

    // ========================================================================
    // Template Resolution
    // ========================================================================

    public function handle_virtual_page($template)
    {
        $template_id = get_query_var("vpg_template_id");
        $service_slug = get_query_var("vpg_service_slug");
        $location_slug = get_query_var("vpg_location_slug");

        if ($template_id || ($service_slug && $location_slug)) {
            $theme_template = locate_template([
                "virtual-page.php",
                "templates/virtual-page.php",
                "virtual-page-generator/virtual-page.php",
            ]);

            if ($theme_template) {
                return $theme_template;
            }

            return $this->plugin_path . "templates/virtual-page.php";
        }

        return $template;
    }

    // ========================================================================
    // Title, Canonical URL & SEO
    // ========================================================================

    /**
     * Output title tag in wp_head for virtual pages when theme does not support title-tag.
     */
    public function output_title_tag(): void
    {
        if (function_exists("current_theme_supports") && current_theme_supports("title-tag")) {
            return;
        }

        $data = $this->get_page_data();
        if (empty($data) || empty($data["title"])) {
            return;
        }

        echo '<title>' . esc_html($data["title"]) . '</title>' . "\n";
    }

    /**
     * Filter the document title for virtual pages.
     *
     * @param string $title
     * @return string
     */
    public function filter_document_title($title = "")
    {
        $data = $this->get_page_data();
        if (!empty($data) && !empty($data["title"])) {
            return $data["title"];
        }
        return $title;
    }

    /**
     * Filter document title parts for virtual pages.
     *
     * @param array<string, string> $title_parts
     * @return array<string, string>
     */
    public function filter_document_title_parts($title_parts = [])
    {
        $data = $this->get_page_data();
        if (!empty($data) && !empty($data["title"])) {
            if (!is_array($title_parts)) {
                $title_parts = [];
            }
            $title_parts["title"] = $data["title"];
        }
        return $title_parts;
    }

    /**
     * Filter wp_title for virtual pages.
     *
     * @param string $title
     * @param string $sep
     * @param string $seplocation
     * @return string
     */
    public function filter_wp_title($title = "", $sep = "", $seplocation = "")
    {
        $data = $this->get_page_data();
        if (!empty($data) && !empty($data["title"])) {
            return $data["title"];
        }
        return $title;
    }

    /**
     * Filter The SEO Framework title for virtual pages.
     *
     * @param string $title
     * @param mixed $id
     * @return string
     */
    public function filter_tsf_title($title = "", $id = 0)
    {
        $data = $this->get_page_data();
        if (!empty($data) && !empty($data["title"])) {
            return $data["title"];
        }
        return $title;
    }

    /**
     * Output meta description tag in wp_head for virtual pages when no SEO plugin outputs it.
     */
    public function output_meta_description(): void
    {
        if (function_exists("tsf") || class_exists("The_SEO_Framework\Load") || defined("THE_SEO_FRAMEWORK_VERSION")) {
            return;
        }

        $data = $this->get_page_data();
        if (empty($data) || empty($data["description"])) {
            return;
        }

        echo '<meta name="description" content="' . esc_attr($data["description"]) . '" />' . "\n";
    }

    /**
     * Filter The SEO Framework description for virtual pages.
     *
     * @param string $description
     * @param mixed $id
     * @return string
     */
    public function filter_tsf_description($description = "", $id = 0)
    {
        $data = $this->get_page_data();
        if (!empty($data) && !empty($data["description"])) {
            return $data["description"];
        }
        return $description;
    }

    /**
     * Output canonical link tag in wp_head for virtual pages.
     */
    public function output_canonical_url(): void
    {
        $data = $this->get_page_data();
        if (empty($data) || empty($data["canonical_url"])) {
            return;
        }

        echo '<link rel="canonical" href="' . esc_url($data["canonical_url"]) . '" />' . "\n";
    }

    /**
     * Filter the canonical URL for virtual pages.
     *
     * @param string $canonical_url
     * @param WP_Post|int|null $post
     * @return string
     */
    public function filter_canonical_url($canonical_url, $post = null)
    {
        $data = $this->get_page_data();
        if (!empty($data) && !empty($data["canonical_url"])) {
            return $data["canonical_url"];
        }
        return $canonical_url;
    }

    /**
     * Filter The SEO Framework canonical URL for virtual pages.
     *
     * @param string $url
     * @param int $id
     * @return string
     */
    public function filter_tsf_canonical_url($url = "", $id = 0)
    {
        $data = $this->get_page_data();
        if (!empty($data) && !empty($data["canonical_url"])) {
            return $data["canonical_url"];
        }
        return $url;
    }

    /**
     * Handle HTTP status header and 404 state for virtual pages.
     */
    public function handle_virtual_page_status(): void
    {
        $template_id = get_query_var("vpg_template_id");
        $service_slug = get_query_var("vpg_service_slug");
        $location_slug = get_query_var("vpg_location_slug");

        if ($template_id || ($service_slug && $location_slug)) {
            $data = $this->get_page_data();
            global $wp_query;
            if (!empty($data)) {
                if (isset($wp_query) && is_object($wp_query)) {
                    $wp_query->is_404 = false;
                }
                if (function_exists("status_header")) {
                    status_header(200);
                }
            }
        }
    }

    /**
     * Filter WordPress core robots directives for virtual pages.
     *
     * @param array<string, bool|string> $robots
     * @return array<string, bool|string>
     */
    public function filter_wp_robots(array $robots = []): array
    {
        $data = $this->get_page_data();
        if (!empty($data)) {
            unset($robots["noindex"], $robots["nofollow"], $robots["noarchive"]);
            $robots["index"] = true;
            $robots["follow"] = true;
            $robots["max-image-preview"] = "large";
            $robots["max-snippet"] = -1;
            $robots["max-video-preview"] = -1;
        }
        return $robots;
    }

    /**
     * Filter The SEO Framework robots meta array for virtual pages.
     *
     * @param array<string, bool|string>|mixed $meta
     * @param mixed $id
     * @return array<string, bool|string>
     */
    public function filter_tsf_robots_meta_array($meta = [], $id = 0)
    {
        $data = $this->get_page_data();
        if (!empty($data)) {
            if (!is_array($meta)) {
                $meta = [];
            }
            $meta["noindex"] = false;
            $meta["nofollow"] = false;
            $meta["noarchive"] = false;
            $meta["index"] = true;
            $meta["follow"] = true;
            $meta["max-image-preview"] = "large";
            $meta["max-snippet"] = -1;
            $meta["max-video-preview"] = -1;
        }
        return $meta;
    }

    /**
     * Filter The SEO Framework robots meta string for virtual pages.
     *
     * @param string $robots
     * @param mixed $id
     * @return string
     */
    public function filter_tsf_robots_meta($robots = "", $id = 0)
    {
        $data = $this->get_page_data();
        if (!empty($data)) {
            return "index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1";
        }
        return $robots;
    }

    /**
     * Output Open Graph and Twitter Card social metadata for virtual pages when no SEO plugin is active.
     */
    public function output_social_meta_tags(): void
    {
        if (
            function_exists("tsf") ||
            class_exists("The_SEO_Framework\\Load") ||
            defined("THE_SEO_FRAMEWORK_VERSION") ||
            defined("WPSEO_VERSION") ||
            defined("AIOSEO_VERSION")
        ) {
            return;
        }

        $data = $this->get_page_data();
        if (empty($data) || empty($data["title"])) {
            return;
        }

        $url = !empty($data["canonical_url"]) ? $data["canonical_url"] : ($data["url"] ?? "");
        $site_name = function_exists("get_bloginfo") ? get_bloginfo("name") : "";
        $locale = function_exists("get_locale") ? get_locale() : "de_DE";

        echo '<meta property="og:locale" content="' . esc_attr($locale) . '" />' . "\n";
        echo '<meta property="og:type" content="website" />' . "\n";
        echo '<meta property="og:title" content="' . esc_attr($data["title"]) . '" />' . "\n";
        if (!empty($data["description"])) {
            echo '<meta property="og:description" content="' . esc_attr($data["description"]) . '" />' . "\n";
        }
        if (!empty($url)) {
            echo '<meta property="og:url" content="' . esc_url($url) . '" />' . "\n";
        }
        if (!empty($site_name)) {
            echo '<meta property="og:site_name" content="' . esc_attr($site_name) . '" />' . "\n";
        }

        if (!empty($data["service_image_id"]) && function_exists("wp_get_attachment_image_url")) {
            $image_url = wp_get_attachment_image_url((int) $data["service_image_id"], "full");
            if ($image_url) {
                echo '<meta property="og:image" content="' . esc_url($image_url) . '" />' . "\n";
                echo '<meta name="twitter:image" content="' . esc_url($image_url) . '" />' . "\n";
            }
        }

        echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
        echo '<meta name="twitter:title" content="' . esc_attr($data["title"]) . '" />' . "\n";
        if (!empty($data["description"])) {
            echo '<meta name="twitter:description" content="' . esc_attr($data["description"]) . '" />' . "\n";
        }
    }

    /**
     * Output Schema.org JSON-LD structured data for virtual pages.
     */
    public function output_schema_json_ld(): void
    {
        $data = $this->get_page_data();
        if (empty($data) || empty($data["title"])) {
            return;
        }

        $canonical_url = !empty($data["canonical_url"]) ? $data["canonical_url"] : ($data["url"] ?? "");
        $site_url = function_exists("home_url") ? home_url("/") : "/";
        $site_name = function_exists("get_bloginfo") ? get_bloginfo("name") : "";

        $graph = [];

        $graph[] = [
            "@type" => "WebSite",
            "@id"   => $site_url . "#website",
            "url"   => $site_url,
            "name"  => $site_name,
        ];

        $webpage = [
            "@type"      => "WebPage",
            "@id"        => $canonical_url . "#webpage",
            "url"        => $canonical_url,
            "name"       => $data["title"],
            "isPartOf"   => [
                "@id" => $site_url . "#website",
            ],
            "breadcrumb" => [
                "@id" => $canonical_url . "#breadcrumb",
            ],
        ];
        if (!empty($data["description"])) {
            $webpage["description"] = $data["description"];
        }
        $graph[] = $webpage;

        $graph[] = [
            "@type"           => "BreadcrumbList",
            "@id"             => $canonical_url . "#breadcrumb",
            "itemListElement" => [
                [
                    "@type"    => "ListItem",
                    "position" => 1,
                    "name"     => !empty($site_name) ? $site_name : "Home",
                    "item"     => $site_url,
                ],
                [
                    "@type"    => "ListItem",
                    "position" => 2,
                    "name"     => $data["title"],
                    "item"     => $canonical_url,
                ],
            ],
        ];

        if (!empty($data["service"]) && is_object($data["service"])) {
            $service_entity = [
                "@type"       => "Service",
                "name"        => $data["service"]->post_title,
                "description" => !empty($data["service_text"])
                    ? (function_exists("wp_strip_all_tags")
                        ? wp_strip_all_tags($data["service_text"])
                        : strip_tags($data["service_text"]))
                    : (!empty($data["description"]) ? $data["description"] : ""),
                "provider"    => [
                    "@type" => "LocalBusiness",
                    "name"  => $site_name,
                    "url"   => $site_url,
                ],
            ];

            if (!empty($data["location"]) && is_object($data["location"])) {
                $service_entity["areaServed"] = [
                    "@type" => "AdministrativeArea",
                    "name"  => $data["location"]->post_title,
                ];
            }

            $graph[] = $service_entity;
        }

        $schema = [
            "@context" => "https://schema.org",
            "@graph"   => $graph,
        ];

        if (function_exists("apply_filters")) {
            $schema = apply_filters("vpg_schema_json_ld", $schema, $data);
        }

        if (empty($schema)) {
            return;
        }

        echo '<script type="application/ld+json">' . "\n";
        echo json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
        echo '</script>' . "\n";
    }

    // ========================================================================
    // Sitemaps
    // ========================================================================

    public function init_sitemaps(): void
    {
        if (class_exists("WP_Sitemaps_Provider")) {
            $provider = new VPG_Sitemap_Provider();
            wp_register_sitemap_provider("vpgpages", $provider);
        }
    }

    public function add_to_tsf_sitemap($custom_urls, $args)
    {
        $services = get_posts([
            "post_type" => "vpg_service",
            "posts_per_page" => -1,
        ]);

        $locations = get_posts([
            "post_type" => "vpg_location",
            "posts_per_page" => -1,
        ]);

        $templates = get_posts([
            "post_type" => "vpg_template",
            "posts_per_page" => -1,
            "post_status" => "publish",
        ]);

        foreach ($templates as $template) {
            foreach ($services as $service) {
                foreach ($locations as $location) {
                    $url = $this->rewrite->get_virtual_url(
                        $template,
                        $service->post_name,
                        $location->post_name,
                    );
                    $raw_lastmod = max(
                        $template->post_modified_gmt ?? "",
                        $service->post_modified_gmt ?? "",
                        $location->post_modified_gmt ?? "",
                    );
                    $lastmod = !empty($raw_lastmod) && $raw_lastmod !== "0000-00-00 00:00:00"
                        ? (function_exists("mysql2date")
                            ? mysql2date(DATE_W3C, $raw_lastmod, false)
                            : gmdate(DATE_W3C, strtotime($raw_lastmod . " GMT")))
                        : "";

                    $custom_urls[$url] = [
                        "lastmod" => $lastmod,
                    ];
                }
            }
        }

        return $custom_urls;
    }

    public function refresh_tsf_sitemaps(): void
    {
        if (class_exists("The_SEO_Framework\Sitemap\Registry")) {
            \The_SEO_Framework\Sitemap\Registry::refresh_sitemaps();
        }
    }

    public function refresh_tsf_sitemaps_on_deletion($post_id): void
    {
        $post_type = get_post_type($post_id);
        if (
            in_array($post_type, [
                "vpg_service",
                "vpg_location",
                "vpg_template",
            ])
        ) {
            $this->refresh_tsf_sitemaps();
        }
    }

    // ========================================================================
    // REST & Blocks
    // ========================================================================

    public function register_search_handler($handlers)
    {
        if (class_exists("WP_REST_Search_Handler")) {
            $handlers[] = new VPG_Search_Handler();
        }
        return $handlers;
    }

    public function register_blocks(): void
    {
        $block_file = $this->plugin_path . "assets/js/block.js";
        $version = file_exists($block_file) ? filemtime($block_file) : false;

        wp_register_script(
            "vpg-block-js",
            plugins_url("assets/js/block.js", $this->plugin_file),
            ["wp-blocks", "wp-element", "wp-components", "wp-data", "wp-block-editor"],
            $version,
        );

        register_block_type("vpg/services-by-location", [
            "api_version" => 3,
            "editor_script" => "vpg-block-js",
            "render_callback" => [$this, "render_service_list_block"],
            "attributes" => [
                "locationId" => [
                    "type" => "string",
                    "default" => "",
                ],
                "templateId" => [
                    "type" => "string",
                    "default" => "",
                ],
            ],
        ]);

        register_block_type("vpg/locations-by-service", [
            "api_version" => 3,
            "editor_script" => "vpg-block-js",
            "render_callback" => [$this, "render_location_list_block"],
            "attributes" => [
                "serviceId" => [
                    "type" => "string",
                    "default" => "",
                ],
                "templateId" => [
                    "type" => "string",
                    "default" => "",
                ],
            ],
        ]);
    }

    public function render_service_list_block($attributes): string
    {
        $location_val = !empty($attributes["locationId"]) ? trim((string) $attributes["locationId"]) : "";
        $template_id = !empty($attributes["templateId"]) ? (int) $attributes["templateId"] : 0;

        if ($location_val === "" || !$template_id) {
            return "<p>Please select a location and template in the block settings.</p>";
        }

        $location = null;
        if (is_numeric($location_val)) {
            $loc = get_post((int) $location_val);
            if ($loc && $loc->post_type === "vpg_location") {
                $location = $loc;
            }
        } elseif ($location_val !== "{{location}}") {
            $matching_locations = get_posts([
                "post_type" => "vpg_location",
                "title" => $location_val,
                "posts_per_page" => 1,
            ]);
            if (!empty($matching_locations)) {
                $location = $matching_locations[0];
            }
            if (empty($location)) {
                $matching_locations = get_posts([
                    "post_type" => "vpg_location",
                    "name" => sanitize_title($location_val),
                    "posts_per_page" => 1,
                ]);
                if (!empty($matching_locations)) {
                    $location = $matching_locations[0];
                }
            }
        }

        $template = get_post($template_id);

        if (!$location || !$template) {
            return "<p>Selected location or template not found.</p>";
        }

        $services = get_posts([
            "post_type" => "vpg_service",
            "posts_per_page" => -1,
            "orderby" => "title",
            "order" => "ASC",
        ]);

        if (empty($services)) {
            return "<p>No services found.</p>";
        }

        $wrapper_attributes = function_exists("get_block_wrapper_attributes")
            ? get_block_wrapper_attributes(["class" => "vpg-service-list"])
            : 'class="vpg-service-list"';

        $output = '<ul ' . $wrapper_attributes . '>';
        foreach ($services as $service) {
            $url = $this->rewrite->get_virtual_url(
                $template,
                $service->post_name,
                $location->post_name,
            );
            $title = str_replace(
                ["{{service}}", "{{location}}"],
                [$service->post_title, $location->post_title],
                $template->post_title,
            );
            $output .=
                '<li><a href="' .
                esc_url($url) .
                '">' .
                esc_html($title) .
                "</a></li>";
        }
        $output .= "</ul>";

        return $output;
    }

    public function render_location_list_block($attributes): string
    {
        $service_val = !empty($attributes["serviceId"]) ? trim((string) $attributes["serviceId"]) : "";
        $template_id = !empty($attributes["templateId"]) ? (int) $attributes["templateId"] : 0;

        if ($service_val === "" || !$template_id) {
            return "<p>Please select a service and template in the block settings.</p>";
        }

        $service = null;
        if (is_numeric($service_val)) {
            $svc = get_post((int) $service_val);
            if ($svc && $svc->post_type === "vpg_service") {
                $service = $svc;
            }
        } elseif ($service_val !== "{{service}}") {
            $matching_services = get_posts([
                "post_type" => "vpg_service",
                "title" => $service_val,
                "posts_per_page" => 1,
            ]);
            if (!empty($matching_services)) {
                $service = $matching_services[0];
            }
            if (empty($service)) {
                $matching_services = get_posts([
                    "post_type" => "vpg_service",
                    "name" => sanitize_title($service_val),
                    "posts_per_page" => 1,
                ]);
                if (!empty($matching_services)) {
                    $service = $matching_services[0];
                }
            }
        }

        $template = get_post($template_id);

        if (!$service || !$template) {
            return "<p>Selected service or template not found.</p>";
        }

        $locations = get_posts([
            "post_type" => "vpg_location",
            "posts_per_page" => -1,
            "orderby" => "title",
            "order" => "ASC",
        ]);

        if (empty($locations)) {
            return "<p>No locations found.</p>";
        }

        $wrapper_attributes = function_exists("get_block_wrapper_attributes")
            ? get_block_wrapper_attributes(["class" => "vpg-location-list"])
            : 'class="vpg-location-list"';

        $links = [];
        foreach ($locations as $location) {
            $url = $this->rewrite->get_virtual_url(
                $template,
                $service->post_name,
                $location->post_name,
            );
            $links[] =
                '<a href="' .
                esc_url($url) .
                '">' .
                esc_html($location->post_title) .
                '</a>';
        }

        if (count($links) === 1) {
            $list_content = $links[0];
        } else {
            $last_link = array_pop($links);
            $list_content = implode(", ", $links) . " und " . $last_link;
        }

        return '<div ' . $wrapper_attributes . '>' . $list_content . '</div>';
    }

    // ========================================================================
    // Public API — delegates to sub-components
    // ========================================================================

    /**
     * Get the rewrite component (for URL generation).
     */
    public function get_rewrite(): VPG_Rewrite
    {
        return $this->rewrite;
    }

    /**
     * Alias for backward compatibility: generates a virtual URL.
     *
     * @param WP_Post $template
     * @param string $service_slug
     * @param string $location_slug
     * @return string|null
     */
    public function get_virtual_url(
        WP_Post $template,
        string $service_slug,
        string $location_slug,
    ): ?string {
        return $this->rewrite->get_virtual_url($template, $service_slug, $location_slug);
    }

    /**
     * Set or reset current virtual page data (useful for testing or manual overrides).
     *
     * @param array<string, mixed>|null $data
     */
    public function set_page_data(?array $data): void
    {
        $this->pageData->set_data($data);
    }

    /**
     * Get data for current virtual page context.
     *
     * @return array<string, mixed>|null
     */
    public function get_page_data(): ?array
    {
        return $this->pageData->get_data();
    }

    /**
     * Reset the page data cache (useful for testing).
     */
    public function reset_page_data(): void
    {
        $this->pageData->reset();
    }
}

// ========================================================================
// Global helper functions
// ========================================================================

if (!function_exists("vpg_get_page_data")) {
    /**
     * Retrieve virtual page data for the current request.
     *
     * @return array<string, mixed>|null
     */
    function vpg_get_page_data(): ?array
    {
        return VirtualPageGenerator::get_instance()?->get_page_data();
    }
}

if (!function_exists("vpg_get_virtual_page_data")) {
    /**
     * Alias of vpg_get_page_data.
     *
     * @return array<string, mixed>|null
     */
    function vpg_get_virtual_page_data(): ?array
    {
        return VirtualPageGenerator::get_instance()?->get_page_data();
    }
}

if (!function_exists("vpg_get_title")) {
    /**
     * Retrieve title for the current virtual page.
     *
     * @return string|null
     */
    function vpg_get_title(): ?string
    {
        $data = vpg_get_page_data();
        return $data["title"] ?? null;
    }
}

if (!function_exists("vpg_get_description")) {
    /**
     * Retrieve meta description for the current virtual page.
     *
     * @return string|null
     */
    function vpg_get_description(): ?string
    {
        $data = vpg_get_page_data();
        return $data["description"] ?? null;
    }
}

if (!function_exists("vpg_get_meta_description")) {
    /**
     * Retrieve meta description for the current virtual page.
     *
     * @return string|null
     */
    function vpg_get_meta_description(): ?string
    {
        return vpg_get_description();
    }
}

if (!function_exists("vpg_get_canonical_url")) {
    /**
     * Retrieve canonical URL for the current virtual page.
     *
     * @return string|null
     */
    function vpg_get_canonical_url(): ?string
    {
        $data = vpg_get_page_data();
        return $data["canonical_url"] ?? null;
    }
}
