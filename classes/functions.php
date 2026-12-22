<?php

/**
 * @author Shahadat Hossain <raselsha@gmail.com>
 * @package pdf-embed-viewer
 * @version 1.0.2
 * @since 1.0.3
 */

use function ElementorProDeps\DI\get;

if( ! defined('ABSPATH') ) { die( "Don't access directly" ); }

if( ! class_exists('PDFEV_Functions') ){
    class PDFEV_Functions{
        
        public function __construct() {
            add_action( 'plugins_loaded', ['PDFEV_Functions','load_plugin_textdomain'] );  
            add_action( 'plugins_loaded', ['PDFEV_Functions','appsero_init_tracker'] ); 
            add_action( 'init', [$this,'pdfev_proxy']);
            add_action( 'wp_ajax_pdfev_load_more_archive', ['PDFEV_Functions','load_more_archive'] );
            add_action( 'wp_ajax_nopriv_pdfev_load_more_archive', ['PDFEV_Functions','load_more_archive'] );
            // Fresh nonce for pages served from a full-page cache after the
            // nonce printed into them has expired (frontend.js retries once).
            add_action( 'wp_ajax_pdfev_refresh_nonce', ['PDFEV_Functions','refresh_nonce'] );
            add_action( 'init', ['PDFEV_Functions','release_orphaned_lock'], 20 );
            add_action( 'wp_ajax_nopriv_pdfev_refresh_nonce', ['PDFEV_Functions','refresh_nonce'] );
        }

        function dummy_import(){
            settings_errors('my_plugin_notice');
        }

        function my_plugin_notice(){
            if ( ! current_user_can( 'activate_plugins' ) ) {
                return;
            }
            $screen = get_current_screen();
            if ( isset( $screen->id ) && $screen->id !== 'plugins' ) {
                return;
            }
            ?>
            <div class="notice notice-info is-dismissible">
                <p><?php echo sprintf( __( 'Thank you for activating PDF Embed Viewer! To get started, please visit the <a href="%s">settings page</a>.', 'pdf-embed-viewer' ), admin_url( 'edit.php?post_type=pdfev_embed_viewer&page=pdfev_settings' ) ); ?></p>
            </div>
            <?php
        }


        public function pdfev_proxy() {
            if (isset($_GET['pdfev_proxy'])) {
                $url = esc_url_raw(wp_unslash($_GET['pdfev_proxy']));

                if (! self::is_allowed_proxy_url($url)) {
                    status_header(403);
                    echo 'Invalid file type.';
                    exit;
                }

                $response = wp_remote_get($url, ['timeout' => 60]);

                if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
                    status_header(404);
                    echo 'PDF could not be loaded.';
                    exit;
                }

                $content_type = wp_remote_retrieve_header($response, 'content-type');
                if (stripos((string) $content_type, 'pdf') === false) {
                    status_header(415);
                    echo 'Remote file is not a PDF.';
                    exit;
                }

                header('Content-Type: application/pdf');
                header('Content-Disposition: inline; filename="proxy.pdf"');
                header('Accept-Ranges: bytes');
                echo wp_remote_retrieve_body($response);
                exit;
            }
        }

        /**
         * Only allow proxying http(s) URLs that end in .pdf (path, not query
         * string) and that don't resolve to a private/reserved/loopback IP,
         * to prevent the proxy from being used for SSRF against internal
         * services or cloud metadata endpoints.
         */
        public static function is_allowed_proxy_url($url) {
            $scheme = wp_parse_url($url, PHP_URL_SCHEME);
            $host   = wp_parse_url($url, PHP_URL_HOST);
            $path   = wp_parse_url($url, PHP_URL_PATH);

            if (empty($host) || ! in_array($scheme, ['http', 'https'], true)) {
                return false;
            }

            if (empty($path) || ! preg_match('/\.pdf$/i', $path)) {
                return false;
            }

            $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);

            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }

            return true;
        }

        public static function load_plugin_textdomain() {
            $plugin_dir = basename( dirname( __DIR__ ) ) . "/languages/";
			load_plugin_textdomain( 'pdf-embed-viewer', false, $plugin_dir );
        }

        /**
         * Cached Appsero\Client instance, so insights() isn't re-created on every call.
         * Used only for this plugin's own opt-in telemetry — licensing is handled
         * entirely by the separate pdf-embed-viewer-pro add-on's own Appsero project.
         *
         * @var \Appsero\Client|null
         */
        private static $appsero_client = null;

        /**
         * Get the shared Appsero client instance (memoized).
         *
         * @return \Appsero\Client
         */
        public static function get_appsero_client() {
            if ( self::$appsero_client ) {
                return self::$appsero_client;
            }

            if ( ! class_exists( 'Appsero\Client' ) ) {
                require_once PDFEV_Const_Path . 'vendor/appsero/src/Client.php';
            }

            // Pass the main plugin file (not __FILE__/this file) so Appsero's slug,
            // version lookup, and activation-hook registration resolve correctly.
            self::$appsero_client = new Appsero\Client( 'efdff7cb-2ab8-4e9a-a19f-9ca95f4a5b42', '3D Flipbook PDF Viewer & Embedder Plugin Activated!', PDFEV_Const_Path . 'pdf-embed-viewer.php' );

            return self::$appsero_client;
        }

        public static function appsero_init_tracker() {
            $client = self::get_appsero_client();
            $client->insights()->init();
        }

        public static function insert_media($file_path) {
            $attachment = PDFEV_Functions::does_attachment_exist(basename($file_path));
        
            if (empty($attachment)) {
                // Load required files
                require_once(ABSPATH . 'wp-admin/includes/file.php');
                require_once(ABSPATH . 'wp-admin/includes/media.php');
                require_once(ABSPATH . 'wp-admin/includes/image.php');
        
                // Read file content
                $filename = basename($file_path);
                $file_content = file_get_contents($file_path);
        
                if ($file_content === false) {
                    return 'Failed to read file content.';
                }
        
                // Upload a copy to WordPress uploads dir
                $upload = wp_upload_bits($filename, null, $file_content);
        
                if ($upload['error']) {
                    return 'Upload error: ' . $upload['error'];
                }
        
                // Create attachment
                $attachment = array(
                    'post_mime_type' => mime_content_type($upload['file']),
                    'post_title'     => sanitize_file_name(pathinfo($filename, PATHINFO_FILENAME)),
                    'post_content'   => '',
                    'post_status'    => 'inherit',
                );
        
                $attachment_id = wp_insert_attachment($attachment, $upload['file']);
                if (is_wp_error($attachment_id)) {
                    return 'Attachment insert failed: ' . $attachment_id->get_error_message();
                }
        
                // Generate and update metadata
                $attachment_data = wp_generate_attachment_metadata($attachment_id, $upload['file']);
                wp_update_attachment_metadata($attachment_id, $attachment_data);
        
                return [
                    'id'  => $attachment_id,
                    'url' => wp_get_attachment_url($attachment_id),
                    'filesize' => file_exists($file_path) ? filesize($file_path) : 0,
                ];
            }
        
            return $attachment;
        }
        
        public static function does_attachment_exist($filename) {
            global $wpdb;

            // Sanitize the filename
            $filename = sanitize_text_field($filename);

            // Query to find attachments based on the filename in the post meta
            $query = $wpdb->prepare(
                "SELECT p.ID 
                FROM $wpdb->posts p
                JOIN $wpdb->postmeta pm ON p.ID = pm.post_id
                WHERE p.post_type = 'attachment'
                AND pm.meta_key = '_wp_attached_file'
                AND pm.meta_value LIKE %s",
                '%' . $wpdb->esc_like($filename) . '%'
            );

            // Get the attachment ID
            $attachment_id = $wpdb->get_var($query);

            // If attachment ID is found, check if the file exists
            if ($attachment_id) {
                $attachment = array(
                    'id' => $attachment_id,
                    'url' => wp_get_attachment_url($attachment_id),
                );
                return $attachment;
            }
            return false;
        }

        public static function load_template($template_file){
            $archive_template = get_template_directory().'/template/style/'. $template_file;
            if( ! file_exists($archive_template)){
                $archive_template = get_template_directory().'/template/style/list.php';
                if( ! file_exists($archive_template)){
                    $archive_template = PDFEV_Const_Path . 'template/style/'. $template_file;
                    if( ! file_exists($archive_template)){
                        $archive_template = PDFEV_Const_Path . 'template/style/list.php';
                    }
                }
            }
            return $archive_template;
        }

        public static function shortcode_view($post_id, $atts = []){
            $link = \PDFEV_Functions::get_pdf_link($post_id);
            // Let an add-on (e.g. pdf-embed-viewer-pro) say "don't print a
            // working URL into this page's markup at all" — its JS then fetches
            // one on demand instead, so nothing in view-source/DOM inspection
            // is a link a copy/paste can reuse elsewhere.
            $is_protected = apply_filters('pdfev_pdf_is_protected', false, $post_id);
            $display_link = $is_protected ? '' : $link;
            $rtl = get_post_meta($post_id, 'pdfev_meta_rtl', true) === 'yes';
            $flipbook = get_option('pdfev_flipbook_status');
            $flipbook = $flipbook ? $flipbook : 'yes';
            ?>
            <div class="pdfev-embed-viewer">
                <?php if ( ! is_singular( PDFEV_Functions::get_cpt_name() ) ) : ?>
                    <?php do_action('pdfev_template_single_meta', $atts); ?>
                <?php endif; ?>
                <div class="pdfev-display-switcher">
                    <div class="toggle-button">
                        <?php
                        $show_view_switcher = get_option('pdfev_show_view_switcher');
                        $show_view_switcher = $show_view_switcher ? $show_view_switcher : 'yes';
                        if ( $show_view_switcher === 'yes' ) :
                        ?>
                        <a class="button btn pdfev-show-flipbook <?php echo esc_attr($flipbook=='yes'?'active':''); ?>"><i class="fas fa-book-open"></i> <?php _e('Flipbook','pdf-embed-viewer'); ?></a>
                        <a class="button btn pdfev-show-traditional <?php echo esc_attr($flipbook=='yes'?'':'active'); ?>"><i class="fas fa-book"></i> <?php _e('Traditional','pdf-embed-viewer'); ?></a>
                        <?php endif; ?>
                        <?php
                        if(!is_singular(PDFEV_Functions::get_cpt_name())):
                            PDFEV_Functions::download_button_single_page_view($post_id, $atts);
                        endif;
                        ?>
                    </div>
                    <div class="pdfev-3dbook-container" style="display: <?php echo esc_attr($flipbook=='yes'?'block':'none'); ?>;">
                        <div class="pdfev-3dbook-viewer" id="pdfev-3dbook-<?php echo esc_attr($post_id); ?>" data-id="<?php echo esc_attr($post_id); ?>" data-pdfev-url="<?php echo esc_attr($display_link); ?>" data-pdfev-rtl="<?php echo $rtl ? 'yes' : 'no'; ?>" <?php echo $is_protected ? 'data-pdfev-protected="yes" data-pdfev-size="' . absint( apply_filters( 'pdfev_pdf_size', 0, $post_id ) ) . '"' : ''; ?><?php echo self::viewer_download_attrs( $post_id, $atts ) . self::viewer_toc_attr( $post_id, $atts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>></div>
                        <?php if ( $is_protected ) : ?>
                        <script>
                        // Start downloading the protected PDF right away, while
                        // the viewer scripts are still loading (frontend.js picks
                        // this up instead of starting its own request).
                        (function () {
                            if (!window.fetch || !window.URLSearchParams) return;
                            var pre = window.__pdfevPrefetch = window.__pdfevPrefetch || {};
                            var id = <?php echo (int) $post_id; ?>;
                            if (pre[id]) return;
                            pre[id] = fetch(<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, {
                                method: 'POST', credentials: 'same-origin', cache: 'no-store',
                                body: new URLSearchParams({ action: 'pdfev_get_stream_token', ajaxnonce: <?php echo wp_json_encode( wp_create_nonce( 'pdf_ajax_nonce' ) ); ?>, post_id: id, inline: '1' })
                            }).catch(function () { return null; });
                        })();
                        </script>
                        <?php endif; ?>
                    </div>
                    <div class="pdfev-traditional-container" style="display: <?php echo esc_attr($flipbook=='yes'?'none':'block'); ?>;">
                        <?php
                        // Scroll reader: pages rendered by pdf.js onto canvas
                        // (assets/js/frontend.js → initScrollReaders), so it
                        // looks and works the same in every browser, phones
                        // included, and never exposes the browser's own PDF
                        // viewer with its Save/Print buttons.
                        ?>
                        <div class="pdfev-scroll-reader" data-id="<?php echo esc_attr($post_id); ?>" data-pdfev-url="<?php echo esc_attr($display_link); ?>" data-pdfev-rtl="<?php echo $rtl ? 'yes' : 'no'; ?>" <?php echo $is_protected ? 'data-pdfev-protected="yes"' : ''; ?><?php echo $rtl ? ' dir="rtl"' : ''; ?>>
                            <div class="pdfev-scroll-toolbar" role="toolbar" aria-label="<?php esc_attr_e('PDF reader', 'pdf-embed-viewer'); ?>">
                                <span class="pdfev-scroll-pageinfo" aria-live="polite"><span class="pdfev-scroll-current">1</span> / <span class="pdfev-scroll-total">&hellip;</span></span>
                                <span class="pdfev-scroll-tools">
                                    <button type="button" class="pdfev-scroll-btn" data-action="zoom-out" aria-label="<?php esc_attr_e('Zoom out', 'pdf-embed-viewer'); ?>"><i class="fas fa-search-minus" aria-hidden="true"></i></button>
                                    <span class="pdfev-scroll-zoom">100%</span>
                                    <button type="button" class="pdfev-scroll-btn" data-action="zoom-in" aria-label="<?php esc_attr_e('Zoom in', 'pdf-embed-viewer'); ?>"><i class="fas fa-search-plus" aria-hidden="true"></i></button>
                                    <button type="button" class="pdfev-scroll-btn" data-action="fit" aria-label="<?php esc_attr_e('Fit to width', 'pdf-embed-viewer'); ?>"><i class="fas fa-arrows-alt-h" aria-hidden="true"></i></button>
                                    <button type="button" class="pdfev-scroll-btn" data-action="fullscreen" aria-label="<?php esc_attr_e('Fullscreen', 'pdf-embed-viewer'); ?>"><i class="fas fa-expand" aria-hidden="true"></i></button>
                                </span>
                            </div>
                            <div class="pdfev-scroll-pages" tabindex="0">
                                <div class="pdfev-scroll-loading"><?php esc_html_e('Loading…', 'pdf-embed-viewer'); ?></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php
        }

        public static function get_cpt_name(){
            return 'pdfev_embed_viewer';
        }

        public static function get_post_order(){
            return 'DESC';
        }
        /**
         * get_pdf_link() will return the pdf link using pdf ID
         *
         * @param [int] $post_id
         * @return string
         * @example http://pdf.local/wp-content/uploads/2025/10/example.pdf
         */
        public static function get_pdf_link($post_id=null) {
            $post_id= $post_id??get_the_ID();
            $link = get_post_meta($post_id, 'pdfev_meta_pdf_url', true);
            $link = $link ?? '';

            if (empty($link)) return '';

            $site_host  = parse_url(home_url(), PHP_URL_HOST);
            $pdf_host   = parse_url($link, PHP_URL_HOST);

            // Remote → proxy it
            if ($pdf_host && $site_host !== $pdf_host) {
                return add_query_arg('pdfev_proxy', rawurlencode($link), home_url('/'));
            }

            // Let an add-on (e.g. pdf-embed-viewer-pro) replace the direct local URL
            // with a protected one (falls back to the direct URL below when no
            // add-on hooks in, or when it returns false for this post/file).
            $protected_link = apply_filters('pdfev_local_pdf_link', false, $post_id, $link);
            if ($protected_link) {
                return $protected_link;
            }

            // Local → return directly
            return esc_url_raw($link);
        }

        /**
         * pdf_link() will print the pdf link using pdf ID
         *
         * @param [int] $post_id
         * @return string
         * @example http://pdf.local/wp-content/uploads/2025/10/example.pdf
         */
        public static function pdf_link($post_id=null){
            $post_id= $post_id??get_the_ID();
            $link = self::get_pdf_link($post_id);
            echo esc_attr($link);
        }

        public static function archive_title(){
            $archive_title = get_option('pdfev_archive_title');
            if ( is_post_type_archive( 'pdfev_embed_viewer' ) ) {
                echo isset($archive_title) ? esc_html($archive_title) : '';
            }
        }

        public static function load_more_archive(){
            check_ajax_referer( 'pdf_ajax_nonce', 'ajaxnonce', true );

            $template = isset($_POST['template']) ? sanitize_text_field(wp_unslash($_POST['template'])) : 'list';
            $paged = isset($_POST['page']) ? absint($_POST['page']) : 1;
            $category = isset($_POST['category']) ? sanitize_text_field(wp_unslash($_POST['category'])) : '';
            $limit = isset($_POST['limit']) ? absint($_POST['limit']) : '';
            $order = isset($_POST['order']) ? sanitize_text_field(wp_unslash($_POST['order'])) : '';
            $read = isset($_POST['read']) ? sanitize_text_field(wp_unslash($_POST['read'])) : '';
            $download = isset($_POST['download']) ? sanitize_text_field(wp_unslash($_POST['download'])) : '';
            $show_description = isset($_POST['show_description']) ? sanitize_text_field(wp_unslash($_POST['show_description'])) : '';
            $show_author = isset($_POST['show_author']) ? sanitize_text_field(wp_unslash($_POST['show_author'])) : '';
            $show_publisher = isset($_POST['show_publisher']) ? sanitize_text_field(wp_unslash($_POST['show_publisher'])) : '';
            $show_year = isset($_POST['show_year']) ? sanitize_text_field(wp_unslash($_POST['show_year'])) : '';
            $show_edition = isset($_POST['show_edition']) ? sanitize_text_field(wp_unslash($_POST['show_edition'])) : '';
            $show_total_pages = isset($_POST['show_total_pages']) ? sanitize_text_field(wp_unslash($_POST['show_total_pages'])) : '';
            $show_filesize = isset($_POST['show_filesize']) ? sanitize_text_field(wp_unslash($_POST['show_filesize'])) : '';

            $atts = array(
                'category' => $category,
                'limit' => $limit,
                'order' => $order,
                'read' => $read,
                'download' => $download,
                'show_description' => $show_description,
                'show_author' => $show_author,
                'show_publisher' => $show_publisher,
                'show_year' => $show_year,
                'show_edition' => $show_edition,
                'show_total_pages' => $show_total_pages,
                'show_filesize' => $show_filesize,
            );

            $order = $order ? strtoupper( $order ) : self::get_post_order();
            $order = in_array( $order, [ 'ASC', 'DESC' ], true ) ? $order : 'DESC';

            $args = array(
                'post_type' => self::get_cpt_name(),
                'post_status' => 'publish',
                // Mirror get_archive_query()'s ordering exactly (menu_order first,
                // date as the tiebreaker) so "Load More" pagination never re-sorts
                // items relative to the page that loaded first. The newsletter
                // template paginates by year tab instead of this AJAX handler, so
                // it never reaches this branch.
                'orderby' => [ 'menu_order' => 'ASC', 'date' => $order ],
                'posts_per_page' => $limit ? $limit : get_option( 'posts_per_page' ),
                'paged' => $paged,
            );

            if ( ! empty( $category ) ) {
                $field = 'slug';
                if ( is_numeric( $category ) ) {
                    $field = 'term_id';
                } elseif ( strpos( $category, ' ' ) !== false ) {
                    $field = 'name';
                }

                $args['tax_query'] = array(
                    array(
                        'taxonomy' => 'pdfev_category',
                        'field' => $field,
                        'terms' => $category,
                    ),
                );
            }

            if ( ! empty( $year ) ) {
                $args['date_query'] = array(
                    array(
                        'year' => absint($year),
                    ),
                );
            }

            $query = new \WP_Query( $args );
            ob_start();

            switch ( $template ) {
                case 'list':
                    \PDFEV\Template::render_archive_list_items( $query, $atts );
                    break;
                case 'grid':
                    \PDFEV\Template::render_archive_grid_items( $query, $atts );
                    break;
                case 'ebook':
                    \PDFEV\Template::render_archive_ebook_items( $query, $atts );
                    break;
                case 'newsletter':
                    \PDFEV\Template::render_archive_newsletter_items( $query, $atts );
                    break;
                default:
                    \PDFEV\Template::render_archive_list_items( $query, $atts );
                    break;
            }

            $html = ob_get_clean();
            $has_more = $query->max_num_pages > $paged;
            wp_send_json_success(array(
                'html' => $html,
                'has_more' => $has_more,
                'next_page' => $paged,
            ));
        }

        public static function get_read_button($atts=[]){
            $reading_counter = isset($atts['reading_count']) && $atts['reading_count']!='' ? $atts['reading_count'] :  get_option('pdfev_reading_counter');
            ?>
            <a href="<?php the_permalink(); ?>" class="button btn read-btn"><?php echo self::icon('read'); ?> <?php echo esc_html__('Read','pdf-embed-viewer');?><?php if ($reading_counter == 'yes') : $views = (int) PDFEV_Functions::get_post_view(); ?> <span class="pdfev-count" title="<?php echo esc_attr(number_format_i18n($views)); ?>"><?php echo esc_html(self::compact_count($views)); ?></span><?php endif; ?></a>
            <?php
        }

        /**
         * Inline SVG icon (24px grid, 2px rounded strokes, colour from the
         * text). Drawn for this plugin; the presentation attributes sit on
         * the <svg> itself so a theme's `svg { fill: ... }` can't restyle it.
         * Static markup only, safe to echo.
         */
        public static function icon($name){
            $paths = [
                'read'     => '<path d="M12 6.5C9.6 5 6.5 4.5 3 5.2v13c3.5-.7 6.6-.2 9 1.3"/><path d="M12 6.5c2.4-1.5 5.5-2 9-1.3v13c-3.5-.7-6.6-.2-9 1.3"/><path d="M12 6.5v13"/>',
                'download' => '<path d="M12 4v11"/><path d="m7.5 10.5 4.5 4.5 4.5-4.5"/><path d="M4.5 19.5h15"/>',
                'user'     => '<circle cx="12" cy="8" r="3.5"/><path d="M5 20c.8-3.6 3.6-6 7-6s6.2 2.4 7 6"/>',
                'pages'    => '<path d="M14 3H7.5A2.5 2.5 0 0 0 5 5.5v13A2.5 2.5 0 0 0 7.5 21h9a2.5 2.5 0 0 0 2.5-2.5V8z"/><path d="M14 3v5h5"/><path d="M9 13h6M9 16.5h4"/>',
                'size'     => '<ellipse cx="12" cy="6" rx="7" ry="3"/><path d="M5 6v12c0 1.7 3.1 3 7 3s7-1.3 7-3V6"/><path d="M5 12c0 1.7 3.1 3 7 3s7-1.3 7-3"/>',
            ];
            if (!isset($paths[$name])) {
                return '';
            }
            return '<svg class="pdfev-icon pdfev-icon-' . $name . '" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[$name] . '</svg>';
        }

        /**
         * Short counter text for the Read/Download badges: 999, 1.2K, 98.8K,
         * 1.2M. Rounds down, so 999,999 shows 999.9K, never "1000K"; the
         * full number goes in the badge's title.
         */
        public static function compact_count($count){
            $count = max(0, (int) $count);
            if ($count < 1000) {
                return number_format_i18n($count);
            }
            foreach ([1000000000 => 'B', 1000000 => 'M', 1000 => 'K'] as $size => $suffix) {
                if ($count >= $size) {
                    $value = floor($count / $size * 10) / 10;
                    if ($value >= 100 || floor($value) == $value) {
                        return number_format_i18n(floor($value)) . $suffix;
                    }
                    return number_format_i18n($value, 1) . $suffix;
                }
            }
            return number_format_i18n($count);
        }

        public static function read_button($atts=[]){
            $check_read_archive  =  isset($atts['read']) && $atts['read'] != ''? $atts['read'] : get_option('pdfev_archive_read');
            if($check_read_archive == 'yes'): 
                self::get_read_button($atts);
            endif;
        }

        public static function get_post_view() {
            $meta_key = 'pdfev_meta_views_count';
            $count = get_post_meta(get_the_ID(), $meta_key, true);
            return $count ? $count : 0;
        }

        public static function get_download_count() {
            $count_key = 'pdfev_meta_downloads_count';
            $count = get_post_meta(get_the_ID(), $count_key, true);
            return $count ? $count : 0;
        }

        public static function get_download_button($atts=[]){
            $download_counter = isset($atts['downloading_count']) && $atts['downloading_count']!='' ? $atts['downloading_count'] : get_option('pdfev_download_counter');
            $post_id = isset($atts['post_id']) ? $atts['post_id'] : get_the_ID();

            // An add-on can forbid downloading this PDF altogether (e.g.
            // pdf-embed-viewer-pro's Lockdown mode) — then no button at all.
            if ( ! apply_filters( 'pdfev_download_allowed', true, $post_id ) ) {
                return;
            }

            $attrs = self::download_link_attrs($post_id);
        ?>
            <a class="button btn download-btn" href="<?php echo !empty($attrs['data_protected']) ? '#' : esc_url($attrs['href']); ?>" data-post-id="<?php echo esc_attr($post_id); ?>" <?php echo !empty($attrs['data_protected']) ? 'data-protected="yes"' : (!empty($attrs['download']) ? 'download="' . esc_attr($attrs['download']) . '"' : ''); ?>>
                <?php echo self::icon('download'); ?>
                <?php echo esc_html__('Download','pdf-embed-viewer'); ?>
                <?php if($download_counter=='yes'): $downloads = (int) self::get_download_count($post_id); ?>
                <span class="pdfev-count" title="<?php echo esc_attr(number_format_i18n($downloads)); ?>"><span class="pdfev-download-counter"><?php echo esc_html(self::compact_count($downloads)); ?></span></span>
                <?php endif; ?>
            </a>
        <?php
        }
        /**
         * How a Download link for this PDF works. Default (free tier): a
         * direct link with the browser `download` attribute. An add-on (e.g.
         * pdf-embed-viewer-pro) can override this via filter to render a
         * protected, on-demand-generated download link instead — see
         * pdfevCountDownload() in assets/js/frontend.js, which already reacts
         * generically to data-protected/response.download_url without knowing
         * why.
         *
         * @param int $post_id PDF post ID.
         * @return array { href, download, data_protected }
         */
        public static function download_link_attrs($post_id){
            return apply_filters('pdfev_download_button_attrs', [
                'href'           => esc_url(self::get_pdf_link($post_id)),
                'download'       => sanitize_title(get_the_title($post_id)),
                'data_protected' => false,
            ], $post_id);
        }

        /**
         * Data attributes for a flipbook viewer element, telling the viewer
         * toolbar's Download button (an add-on such as Pro switches it on)
         * whether this document offers downloads and how: the direct link
         * plus a file name, or "protected" when the link is minted on click
         * by the download-counter AJAX call. Same rules as this document's
         * own Download button (download_button_single_page_view()), so the
         * toolbar never offers a download the page itself doesn't. Empty when
         * downloads are off.
         *
         * @param int   $post_id        PDF post ID.
         * @param array $shortcode_atts Shortcode attributes (show_download).
         * @return string Escaped attributes, with a leading space, or ''.
         */
        public static function viewer_download_attrs($post_id, $shortcode_atts = []){
            $show_download = isset($shortcode_atts['show_download']) && $shortcode_atts['show_download'] !== ''
                ? $shortcode_atts['show_download']
                : get_post_meta( $post_id, 'pdfev_meta_download', true );
            if ( 'yes' !== $show_download || ! apply_filters( 'pdfev_download_allowed', true, $post_id ) ) {
                return '';
            }

            $attrs = self::download_link_attrs($post_id);
            if ( ! empty( $attrs['data_protected'] ) ) {
                return ' data-pdfev-download="protected"';
            }
            if ( empty( $attrs['href'] ) || '#' === $attrs['href'] ) {
                return '';
            }

            return ' data-pdfev-download="' . esc_url( $attrs['href'] ) . '"'
                . ( ! empty( $attrs['download'] ) ? ' data-pdfev-download-name="' . esc_attr( $attrs['download'] ) . '"' : '' );
        }

        /**
         * Data attribute asking the flipbook to open its bookmarks panel on
         * load. A toc_open shortcode attribute (yes/no) decides for that one
         * embed; otherwise it opens when this PDF's own switch or the
         * site-wide setting is on. The viewer script still only opens it when
         * the PDF actually has bookmarks and the viewer is wide enough.
         *
         * @param int   $post_id        PDF post ID.
         * @param array $shortcode_atts Shortcode attributes (toc_open).
         * @return string Attribute with a leading space, or ''.
         */
        public static function viewer_toc_attr($post_id, $shortcode_atts = []){
            if ( isset( $shortcode_atts['toc_open'] ) && in_array( $shortcode_atts['toc_open'], [ 'yes', 'no' ], true ) ) {
                $open = 'yes' === $shortcode_atts['toc_open'];
            } else {
                $open = 'yes' === get_post_meta( $post_id, 'pdfev_meta_toc_open', true ) || 'yes' === get_option( 'pdfev_toc_open' );
            }
            return $open ? ' data-pdfev-toc-open="yes"' : '';
        }

        public static function download_button($atts=[]){
            $check_download_archive  =  isset($atts['download']) && $atts['download'] != ''? $atts['download'] : get_option('pdfev_archive_download');
            if($check_download_archive == 'yes'): 
                self::get_download_button($atts);
            endif;
        }

        /**
         * $shortcode_atts['show_download'], if explicitly passed (e.g.
         * [pdfev_embed_viewer id="215" show_download="no"]), overrides this
         * post's own pdfev_meta_download metabox setting for just this one
         * embed — the same override-the-post-default pattern every other
         * show_* shortcode attribute already follows (see archive_item_meta
         * above). Falls back to the post meta when not passed, so existing
         * embeds with no show_download attribute keep behaving exactly as
         * before.
         */
        public static function download_button_single_page_view($post_id, $shortcode_atts = []){
            $show_download = isset($shortcode_atts['show_download']) && $shortcode_atts['show_download'] !== ''
                ? $shortcode_atts['show_download']
                : get_post_meta( $post_id, 'pdfev_meta_download', true );
            $atts['post_id'] = $post_id;
            if($show_download == 'yes'):
                self::get_download_button($atts);
            endif;
        }

        /**
         * $parts controls which pieces this prints — 'all' (default,
         * preserves every existing call site's behavior: author/pages/
         * filesize, then description, then publisher/year/edition, in that
         * fixed order) or 'description'/'meta' (meta = everything except
         * description) individually, so a template that wants description
         * positioned somewhere other than between the two meta blocks (e.g.
         * the grid template's title → description → cover → meta order) can
         * call this twice instead of fighting the combined block's fixed
         * internal order.
         */
        /**
         * The book details the settings (or shortcode attributes) switch on,
         * keyed by field, in display order: author, pages, filesize,
         * publisher, year, edition. Each is [ 'label' => ..., 'value' => ... ],
         * both already escaped for HTML. Shared by the archive meta line and
         * the grid card's hover details.
         */
        public static function meta_fields($atts = []){
            $show = function ($key) use ($atts) {
                return isset($atts[$key]) && $atts[$key] !== '' ? $atts[$key] : get_option('pdfev_' . $key);
            };
            $post_id = get_the_ID();
            $fields  = [];

            if ($show('show_author') === 'yes') {
                $terms = wp_get_post_terms($post_id, 'pdfev_author', ['fields' => 'names']);
                if (!empty($terms) && !is_wp_error($terms)) {
                    $fields['author'] = ['label' => esc_html__('Author', 'pdf-embed-viewer'), 'value' => esc_html(implode(', ', $terms))];
                }
            }
            if ($show('show_total_pages') === 'yes') {
                $total_pages = get_post_meta($post_id, 'pdfev_meta_total_pages', true);
                if (!empty($total_pages)) {
                    $fields['pages'] = ['label' => esc_html__('Pages', 'pdf-embed-viewer'), 'value' => esc_html($total_pages)];
                }
            }
            if ($show('show_filesize') === 'yes') {
                $size = get_post_meta($post_id, 'pdfev_meta_filesize', true);
                if (!empty($size)) {
                    $fields['filesize'] = ['label' => esc_html__('File size', 'pdf-embed-viewer'), 'value' => esc_html(PDFEV_Functions::convert_file_size($size))];
                }
            }
            if ($show('show_publisher') === 'yes') {
                $terms = wp_get_post_terms($post_id, 'pdfev_publisher', ['fields' => 'names']);
                if (!empty($terms) && !is_wp_error($terms)) {
                    $fields['publisher'] = ['label' => esc_html__('Publisher', 'pdf-embed-viewer'), 'value' => esc_html(implode(', ', $terms))];
                }
            }
            if ($show('show_year') === 'yes') {
                $year = get_post_meta($post_id, 'pdfev_meta_published_year', true);
                if (!empty($year)) {
                    $fields['year'] = ['label' => esc_html__('Year', 'pdf-embed-viewer'), 'value' => esc_html($year)];
                }
            }
            if ($show('show_edition') === 'yes') {
                $edition = get_post_meta($post_id, 'pdfev_meta_edition', true);
                if (!empty($edition)) {
                    $fields['edition'] = ['label' => esc_html__('Edition', 'pdf-embed-viewer'), 'value' => esc_html($edition)];
                }
            }
            return $fields;
        }

        public static function archive_item_meta($atts = [], $parts = 'all'){

            $show_description = isset($atts['show_description']) && $atts['show_description'] !== ''
                ? $atts['show_description']
                : get_option('pdfev_show_description');

            // Each entry carries both a pre-joined 'bullet' string (the
            // original "value1 • value2" line every non-grid caller still
            // gets) and a plain 'label'/'value' pair (grid's own row
            // layout, see the $parts === 'meta' branch below).
            $fields  = self::meta_fields($atts);
            $bullets = [
                'author'    => function ($v) { return sprintf('<span class="pdfev-meta-author">%s %s</span>', esc_html__('by', 'pdf-embed-viewer'), $v); },
                'pages'     => function ($v) { return sprintf('<span class="pdfev-meta-total-pages">%s</span>', $v . ' ' . esc_html__('Pages', 'pdf-embed-viewer')); },
                'filesize'  => function ($v) { return sprintf('<span class="pdfev-meta-filesize">%s</span>', $v); },
                'publisher' => function ($v) { return sprintf('<span class="pdfev-meta-publisher">%s</span>', $v); },
                'year'      => function ($v) { return sprintf('<span class="pdfev-meta-year">%s</span>', $v); },
                'edition'   => function ($v) { return sprintf('<span class="pdfev-meta-edition">%s</span>', $v); },
            ];
            $group1 = []; // author, pages, filesize
            $group2 = []; // publisher, year, edition
            foreach ($fields as $key => $field) {
                $row = $field + ['key' => $key, 'bullet' => $bullets[$key]($field['value'])];
                if (in_array($key, ['author', 'pages', 'filesize'], true)) {
                    $group1[] = $row;
                } else {
                    $group2[] = $row;
                }
            }

            // ✅ Output
            //
            // 'meta' is only ever passed by the grid template — every other
            // caller (list/newsletter/ebook/single-page) passes 'all' and
            // keeps the original bullet-joined line untouched, so this row
            // layout is grid-only.
            if ($parts === 'meta') {
                // Grid card's tag row: values only ("2026 · 10 Pages · 3.15 MB"),
                // the label kept as a tooltip/screen-reader hint.
                $rows = array_merge($group1, $group2);
                if (!empty($rows)) {
                    echo '<ul class="pdfev-archive-meta pdfev-archive-meta-tags">';
                    foreach ($rows as $row) {
                        $value = 'pages' === $row['key']
                            ? $row['value'] . ' ' . esc_html__('Pages', 'pdf-embed-viewer')
                            : $row['value'];
                        echo '<li title="' . esc_attr($row['label']) . '"><span class="screen-reader-text">' . $row['label'] . ': </span>' . $value . '</li>';
                    }
                    echo '</ul>';
                }
                return;
            }

            if ($parts !== 'description' && !empty($group1)) {
                echo '<div class="pdfev-archive-meta">' . implode(' • ', array_column($group1, 'bullet')) . '</div>';
            }

            if ($parts !== 'meta' && $show_description === 'yes') {
                $description = get_post_meta(get_the_ID(), 'pdfev_meta_description', true);
                if (!empty($description)) {
                    echo '<div class="pdfev-archive-description">' . wp_kses_post(wpautop($description)) . '</div>';
                }
            }

            if ($parts !== 'description' && !empty($group2)) {
                echo '<div class="pdfev-archive-meta">' . implode(' • ', array_column($group2, 'bullet')) . '</div>';
            }
        }

        
        /** Where "Back to overview" goes: the page set in Settings, else the PDF archive. */
        public static function back_to_archive_url(){
            $shortcode_page_url = get_option('pdfev_shortcode_page_url');
            return $shortcode_page_url == '' ? get_post_type_archive_link(PDFEV_Functions::get_cpt_name()) : home_url( '/' . $shortcode_page_url );
        }

        public static function back_to_archive(){
            $back_link = self::back_to_archive_url();
            ?>
                
                <a href="<?php echo esc_attr($back_link); ?>" class="back-button"><i class="fas fa-reply"></i> <?php _e('Back to overview','pdf-embed-viewer') ?></a>
               
            <?php
        }
        /**
         * lang/dir attributes for an RTL item's wrapper, so themes can pick
         * a script-appropriate font (e.g. Nastaliq for Urdu via :lang(ur)).
         * Only for posts flagged RTL; the language is guessed from the title:
         * Hebrew letters → he, Urdu letters (ٹ ڈ ڑ ں ہ ھ ے ۓ گ ک ی — the last two Persian-style kaf/yeh, never in Arabic) → ur,
         * any other Arabic script → ar. Returns '' for LTR posts.
         */
        /** Up to two initials for an avatar ("Mara Lindqvist" -> "ML"); first name only when several. */
        public static function initials($names){
            $first = trim(explode(',', wp_strip_all_tags(html_entity_decode((string) $names, ENT_QUOTES, 'UTF-8')))[0]);
            $words = preg_split('/\s+/u', $first, -1, PREG_SPLIT_NO_EMPTY);
            $out   = '';
            foreach (array_slice($words, 0, 2) as $word) {
                $out .= function_exists('mb_substr') ? mb_substr($word, 0, 1, 'UTF-8') : substr($word, 0, 1);
            }
            return function_exists('mb_strtoupper') ? mb_strtoupper($out, 'UTF-8') : strtoupper($out);
        }

        public static function item_lang_attrs($post_id = 0){
            $post_id = $post_id ? $post_id : get_the_ID();
            if (get_post_meta($post_id, 'pdfev_meta_rtl', true) !== 'yes') {
                return '';
            }
            $text = get_the_title($post_id) . ' ' . get_post_meta($post_id, 'pdfev_meta_description', true);
            if (preg_match('/\p{Hebrew}/u', $text)) {
                $lang = 'he';
            } elseif (preg_match('/[\x{0679}\x{0688}\x{0691}\x{06BA}\x{06C1}\x{06BE}\x{06D2}\x{06D3}\x{06AF}\x{06A9}\x{06CC}]/u', $text)) {
                $lang = 'ur';
            } elseif (preg_match('/\p{Arabic}/u', $text)) {
                $lang = 'ar';
            } else {
                return '';
            }
            // lang only: dir="rtl" on the whole item would also mirror the
            // card's kicker and button row; the text itself is set RTL in CSS.
            return ' lang="' . esc_attr($lang) . '"';
        }

        /**
         * Render an Elementor-built single PDF layout if there is one, and
         * say whether it did. Order: an Elementor Pro / Pro Elements Theme
         * Builder "Single" template for this post type, then the Elementor
         * template chosen in Settings → General (works with free Elementor).
         * Templates call this before falling back to the plugin's own layout.
         */
        public static function render_elementor_single(){
            if ( function_exists( 'elementor_theme_do_location' ) && elementor_theme_do_location( 'single' ) ) {
                return true;
            }
            $template_id = absint( get_option( 'pdfev_single_elementor_template' ) );
            if ( $template_id && did_action( 'elementor/loaded' ) && class_exists( '\\Elementor\\Plugin' )
                && get_post_type( $template_id ) === 'elementor_library' && get_post_status( $template_id ) === 'publish' ) {
                echo \Elementor\Plugin::instance()->frontend->get_builder_content_for_display( $template_id, true ); // phpcs:ignore WordPress.Security.EscapeOutput -- Elementor-rendered markup
                return true;
            }
            return false;
        }

        /**
         * The Pro add-on's Lockdown mode moves PDFs into uploads/pdfev-locked
         * and denies direct access there — only the add-on can serve them.
         * If the add-on isn't running (deactivated, deleted, folder renamed),
         * lift that deny so this plugin keeps working on its own like before.
         * Pro's activation puts the rule back when Lockdown is still selected.
         */
        public static function release_orphaned_lock(){
            if ( class_exists( 'PDFEV_Pro_Functions' ) ) {
                return;
            }
            $up = wp_upload_dir( null, false );
            if ( empty( $up['basedir'] ) ) {
                return;
            }
            $rules = trailingslashit( $up['basedir'] ) . 'pdfev-locked/.htaccess';
            if ( file_exists( $rules ) ) {
                wp_delete_file( $rules );
            }
        }

        public static function refresh_nonce(){
            nocache_headers();
            wp_send_json_success( [ 'nonce' => wp_create_nonce( 'pdf_ajax_nonce' ) ] );
        }

        public static function convert_file_size($bytes){
            $bytes = (float) $bytes;
            if ($bytes <= 0) {
                return '0 KB';
            }
            if ($bytes >= 1024 * 1024) {
                return number_format($bytes / (1024 * 1024), 2) . ' MB';
            }
            return number_format($bytes / 1024, 2) . ' KB';
        }
    }
    
    new PDFEV_Functions();
}
