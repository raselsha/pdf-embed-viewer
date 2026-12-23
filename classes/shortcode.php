<?php
/**
 * @author Shahadat Hossain <raselsha@gmail.com>
 * @version 1.0.3
 * @since 1.0.3
 */
namespace PDFEV;

defined('ABSPATH') || exit;
class Shortcode{
    // Set true the moment either shortcode callback actually runs — the only
    // reliable signal when a shortcode is invoked via do_shortcode() in a
    // theme template (e.g. flipbook-theme's front-page.php hero demo)
    // rather than sitting in a post's saved post_content, which is the only
    // thing Enque_Style::frontend_style()'s own has_shortcode() check can
    // see ahead of time. See Enque_Style::late_frontend_style().
    public static $shortcode_used = false;

    public function __construct() {
        add_action('init', [$this,'register_shortcode']);
    }

    public function register_shortcode() {
        add_shortcode('pdfev_viewer', [$this,'archive_pdf_shortcode'] );
        add_shortcode('pdfev_embed_viewer', [$this,'single_pdf_shortcode'] );
    }

    public function single_pdf_shortcode($atts) {
        self::$shortcode_used = true;
        $atts = shortcode_atts(
            array(
                'id' => '',
                'show_description' => '',
                'show_author' => '',
                'show_publisher' => '',
                'show_year'           => 'yes',
                'show_edition'        => 'yes',
                'show_download'       => '',
                'toc_open'            => '',
            ),
            $atts,
            'pdfev_embed_viewer'
        );
        $post_id = intval($atts['id']);
        if(isset($post_id)){
            if ($post_id <= 0) {
                return;
            }
            else{
                ob_start();
                \PDFEV_Functions::shortcode_view($post_id, $atts);
                return ob_get_clean();
            }
        }
    }
    
    public function archive_pdf_shortcode($atts) {
        self::$shortcode_used = true;
        // Set default attributes and merge with user-provided attributes
        $atts = shortcode_atts(
            array(
                'template'  => 'grid',
                'category'  => '',
                'limit'     => '',
                'order'     => '',
                'read'      => '',
                'download'  => '',
                'reading_count' => '',
                'downloading_count' => '',
                'show_description' => '',
                'show_author' => '',
                'show_publisher' => '',
                'show_year'           => '',
                'show_edition'        => '',
                'show_total_pages'        => '',
                'show_filesize'        => '',
            ),
            $atts,
            'pdfev_viewer'
        );
        // Extract the attribute
        
        $template = sanitize_text_field($atts['template']);

        if(!empty($template)){
            ob_start();
            // Switch based on the option
            switch ($template) {
                case 'list':
                    do_action('pdfev_template_archive_list',$atts);
                    break;
        
                case 'grid':
                    do_action('pdfev_template_archive_grid',$atts);
                    break;
        
                case 'newsletter':
                    do_action('pdfev_template_archive_newsletter',$atts);
                    break;
        
                case 'ebook':
                    do_action('pdfev_template_archive_ebook',$atts);
                    break;
        
                default:
                    do_action('pdfev_template_archive_view',$atts);
                    break;
            }
            return ob_get_clean();
        }
        
    }
    
}

new \PDFEV\Shortcode();
