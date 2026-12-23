<?php
/**
 * @author Shahadat Hossain <raselsha@gmail.com>
 * @version 1.0.1
 * @since 1.0.9
 */
namespace PDFEV;
defined('ABSPATH') || exit;
class Template{

    public function __construct() {
        add_action('pdfev_template_archive_title', [$this,'template_archive_title']);
        add_action('pdfev_template_archive_view', [$this,'template_archive_view']);
        add_action('pdfev_template_archive_list', [$this,'template_archive_list']);
        add_action('pdfev_template_archive_grid', [$this,'template_archive_grid']);
        add_action('pdfev_template_archive_newsletter', [$this,'template_archive_newsletter']);
        add_action('pdfev_template_archive_ebook', [$this,'template_archive_ebook']);

        add_action('pdfev_template_single_header', [$this,'template_single_header']);
        // add_action('pdfev_template_book_reader', [$this,'template_single_book_reader']);
        add_action('pdfev_template_single_footer', [$this,'template_single_footer']);
    } 

    public function template_archive_view($atts){
        $template = get_option('pdfev_archive_template'); 
        $load_template = $template.'.php';
        require \PDFEV_Functions::load_template($load_template);  
    }

    public function template_archive_title(){
        ?>
        <h2><?php \PDFEV_Functions::archive_title(); ?></h2>
        <?php 
    }

    public static function get_archive_query($atts = [], $paged = 1) {
        $order = isset($atts['order']) && $atts['order'] !== '' ? strtoupper($atts['order']) : \PDFEV_Functions::get_post_order();
        $order = in_array($order, ['ASC', 'DESC'], true) ? $order : 'DESC';

        $args = array(
            'post_type'=> \PDFEV_Functions::get_cpt_name(),
            'post_status' => 'publish',
            // Respect the admin's manual drag-and-drop order (Page Attributes'
            // "Order" field, native to this hierarchical CPT) first, so PDFs
            // uploaded later can still be positioned next to the related ones
            // they belong with. Items nobody has manually reordered all share
            // menu_order 0, so `date` breaks ties among them — this keeps the
            // pre-existing "newest first" behavior for anyone who never touches
            // the Order field. `$order` (default DESC) only ever controls that
            // date tiebreaker, not the manual positions themselves.
            'orderby' => [ 'menu_order' => 'ASC', 'date' => $order ],
            'posts_per_page'=> isset($atts['limit']) && absint($atts['limit']) ? absint($atts['limit']) : get_option( 'posts_per_page' ),
            'paged' => $paged,
        );

        if ( ! empty( $atts['category'] ) ) {
            $field = 'slug';
            if ( is_numeric( $atts['category'] ) ) {
                $field = 'term_id';
            } elseif ( strpos( $atts['category'], ' ' ) !== false ) {
                $field = 'name';
            }

            $args['tax_query'] = array(
                array(
                    'taxonomy' => 'pdfev_category',
                    'field'    => $field,
                    'terms'    => $atts['category'],
                ),
            );
        }

        if ( ! empty( $atts['year'] ) ) {
            $args['date_query'] = array(
                array(
                    'year' => absint($atts['year']),
                ),
            );
        }

        return new \WP_Query($args);
    }

    public static function render_archive_list_items($WpQuery, $atts = []){
        if ( $WpQuery->have_posts() ) :
            while ( $WpQuery->have_posts() ) : $WpQuery->the_post();
                ?>
                <div class="list-item"<?php echo \PDFEV_Functions::item_lang_attrs(); ?>>
                    <div class="list-image">
                        <a href="<?php echo esc_url( get_permalink() ); ?>">
                            <?php the_post_thumbnail('medium'); ?>
                        </a>
                    </div>
                    <div class="list-content">
                        <h2><a href="<?php echo esc_url( get_permalink() ); ?>">
                            <?php echo esc_html( get_the_title() ); ?>
                        </a></h2>
                        <div class="list-description">
                            <?php echo esc_html( get_the_excerpt() ); ?>
                        </div>
                        <?php \PDFEV_Functions::archive_item_meta($atts); ?>
                        <div class="list-actions">
                            <?php \PDFEV_Functions::read_button($atts); ?>
                            <?php \PDFEV_Functions::download_button($atts); ?>
                        </div>
                    </div>
                </div>
                <?php
            endwhile;
            wp_reset_postdata();
        else:
            echo '<div class="pdfev-no-results">' . esc_html__( 'No PDF found', 'pdf-embed-viewer' ) . '</div>';
        endif;
    }

    public static function render_archive_grid_items($WpQuery, $atts = []){
        if ( $WpQuery->have_posts() ) :
            // Running card number ("01 — Magazine"), continued across
            // load-more pages rather than restarting at 01 on each one.
            $per_page = (int) $WpQuery->get('posts_per_page');
            $paged    = max(1, (int) $WpQuery->get('paged'));
            $index    = $per_page > 0 ? ($paged - 1) * $per_page : 0;
            while ( $WpQuery->have_posts() ) : $WpQuery->the_post();
                $index++;
                $categories = wp_get_post_terms(get_the_ID(), 'pdfev_category', ['fields' => 'names']);
                $kicker     = !empty($categories) && !is_wp_error($categories) ? implode(' · ', array_slice($categories, 0, 2)) : __('PDF', 'pdf-embed-viewer');
                $cover_url  = get_the_post_thumbnail_url(get_the_ID(), 'large');
                $is_rtl     = get_post_meta(get_the_ID(), 'pdfev_meta_rtl', true) === 'yes';
                ?>
                <article class="grid-item<?php echo $is_rtl ? ' pdfev-item-rtl' : ''; ?>"<?php echo \PDFEV_Functions::item_lang_attrs(); ?>>
                    <div class="pdfev-card-head">
                        <p class="pdfev-card-kicker"><?php echo esc_html(sprintf('%02d', $index)); ?> &mdash; <?php echo esc_html($kicker); ?></p>
                        <h2><a href="<?php the_permalink(); ?>" title="<?php the_title_attribute(); ?>">
                            <?php echo esc_html(wp_html_excerpt(get_the_title(), 80, '...')); ?>
                        </a></h2>
                        <?php \PDFEV_Functions::archive_item_meta($atts, 'description'); ?>
                    </div>
                    <div class="pdfev-card-tags">
                        <?php \PDFEV_Functions::archive_item_meta($atts, 'meta'); ?>
                    </div>
                    <a class="image" href="<?php the_permalink(); ?>" title="<?php the_title_attribute(); ?>"<?php echo $cover_url ? ' style="--pdfev-cover:url(\'' . esc_url($cover_url) . '\')"' : ''; ?>>
                        <span class="pdfev-card-scene" aria-hidden="true"></span>
                        <span class="pdfev-card-dither" aria-hidden="true"></span>
                        <span class="pdfev-card-cover"><?php the_post_thumbnail('large'); ?></span>
                        <?php
                        // Hover details, laid out like a short chat over the cover:
                        // the author, a details card, pages/size tiles, then an
                        // "Open flipbook" reply.
                        // Only fields the settings switch on; the same values are in
                        // the card's tag row, so this layer is hidden from screen readers.
                        $peek     = \PDFEV_Functions::meta_fields($atts);
                        // Card heading: the publisher (the title is already above
                        // the image), falling back to the title when there is none.
                        $top_line = !empty($peek['publisher']) ? $peek['publisher']['value'] : esc_html(wp_html_excerpt(get_the_title(), 60, '…'));
                        $sub_line = implode(' · ', array_filter([
                            isset($peek['year']) ? $peek['year']['value'] : '',
                            isset($peek['edition']) ? $peek['edition']['value'] : '',
                        ]));
                        $initials = !empty($peek['author']) ? \PDFEV_Functions::initials($peek['author']['value']) : '';
                        ?>
                        <span class="pdfev-card-peek" aria-hidden="true">
                            <?php if (!empty($peek['author'])) : ?>
                                <span class="pdfev-peek-row">
                                    <?php // Initials read oddly in Arabic/Hebrew (e.g. two alifs): use a person icon there. ?>
                                    <span class="pdfev-peek-avatar"><?php if (preg_match('/[\p{Arabic}\p{Hebrew}]/u', $initials)) : echo \PDFEV_Functions::icon('user'); else : echo esc_html($initials); endif; ?></span>
                                    <span class="pdfev-peek-bubble"><small><?php echo $peek['author']['label']; ?></small><span class="pdfev-peek-name"><?php echo $peek['author']['value']; ?></span></span>
                                </span>
                            <?php endif; ?>
                            <?php if (!empty($peek['publisher']) || $sub_line !== '') : ?>
                                <span class="pdfev-peek-card">
                                    <?php if ($cover_url) : ?><span class="pdfev-peek-thumb"></span><?php endif; ?>
                                    <span class="pdfev-peek-info">
                                        <span class="pdfev-peek-top"><span><?php echo $top_line; ?></span></span>
                                        <?php if ($sub_line !== '') : ?>
                                            <span class="pdfev-peek-bottom"><span><?php echo $sub_line; ?></span></span>
                                        <?php endif; ?>
                                    </span>
                                </span>
                            <?php endif; ?>
                            <?php if (!empty($peek['pages']) || !empty($peek['filesize'])) : ?>
                                <?php // Pages and file size: their own row of small tiles. ?>
                                <span class="pdfev-peek-stats">
                                    <?php if (!empty($peek['pages'])) : ?>
                                        <span class="pdfev-peek-stat"><?php echo \PDFEV_Functions::icon('pages'); ?><b><?php echo esc_html(number_format_i18n((int) $peek['pages']['value'])); ?></b><small><?php echo $peek['pages']['label']; ?></small></span>
                                    <?php endif; ?>
                                    <?php if (!empty($peek['filesize'])) : ?>
                                        <span class="pdfev-peek-stat"><?php echo \PDFEV_Functions::icon('size'); ?><b><?php echo $peek['filesize']['value']; ?></b><small><?php echo $peek['filesize']['label']; ?></small></span>
                                    <?php endif; ?>
                                </span>
                            <?php endif; ?>
                            <span class="pdfev-peek-row pdfev-peek-row--end">
                                <span class="pdfev-peek-bubble pdfev-peek-cta"><?php esc_html_e('Open flipbook', 'pdf-embed-viewer'); ?> &rarr;</span>
                                <span class="pdfev-peek-avatar pdfev-peek-avatar--icon"><?php echo \PDFEV_Functions::icon('read'); ?></span>
                            </span>
                        </span>
                    </a>
                    <div class="action">
                        <?php \PDFEV_Functions::read_button($atts); ?>
                        <?php \PDFEV_Functions::download_button($atts); ?>
                    </div>
                </article>
                <?php
            endwhile;
            wp_reset_postdata();
        else:
            echo '<div class="pdfev-no-results">' . esc_html__( 'No PDF found', 'pdf-embed-viewer' ) . '</div>';
        endif;
    }

    public static function render_archive_ebook_items($WpQuery, $atts = []){
        if ( $WpQuery->have_posts() ) :
            while ( $WpQuery->have_posts() ) : $WpQuery->the_post();
                // The hover effect swings the cover open like a physical book —
                // hinged on the left by default (LTR). An RTL document's cover
                // physically opens from the right, so the animation mirrors
                // per-item to match, same pdfev_meta_rtl flag the single-view
                // reader and its Previous/Next arrows already key off of.
                $is_rtl = get_post_meta( get_the_ID(), 'pdfev_meta_rtl', true ) === 'yes';
                ?>
                <div class="grid-item"<?php echo \PDFEV_Functions::item_lang_attrs(); ?>>
                    <a href="<?php the_permalink(); ?>">
                        <?php
                        // data-pdfev-src feeds the hover preview below (frontend.js
                        // renders this document's actual page 2 into the .pages
                        // panel via pdf.js) — get_pdf_link() already resolves to the
                        // same-origin proxy for cross-origin files, so pdf.js's own
                        // fetch never hits a CORS wall here. A protected file (an
                        // add-on's Hide File URL / Lockdown) prints no URL at all:
                        // the preview fetches its bytes through the same on-demand
                        // protected request the viewer uses, by post ID.
                        $pdf_id        = get_the_ID();
                        $pdf_protected = apply_filters( 'pdfev_pdf_is_protected', false, $pdf_id );
                        $pdf_src       = $pdf_protected ? '' : \PDFEV_Functions::get_pdf_link( $pdf_id );
                        ?>
                        <div class="image<?php echo $is_rtl ? ' pdfev-book-rtl' : ''; ?>" data-pdfev-id="<?php echo (int) $pdf_id; ?>"<?php echo $pdf_protected ? ' data-pdfev-protected="yes"' : ' data-pdfev-src="' . esc_url( $pdf_src ) . '"'; ?>>
                            <div class="book">
                                <div class="front-cover">
                                    <?php the_post_thumbnail('medium'); ?>
                                </div>
                            </div>
                            <div class="pages">
                                <span class="pdfev-peek-spinner" aria-hidden="true"></span>
                            </div>
                        </div>
                    </a>
                    <div class="content">
                        <h2><a href="<?php the_permalink(); ?>">
                        <?php
                            $title = get_the_title(); 
                            $trimmed_title = wp_html_excerpt($title, 80, '...');
                            echo esc_html($trimmed_title);
                        ?>
                        </a></h2>
                        <?php \PDFEV_Functions::archive_item_meta($atts); ?>
                        <div class="action">
                            <?php \PDFEV_Functions::read_button($atts); ?>
                            <?php \PDFEV_Functions::download_button($atts); ?>
                        </div>
                    </div>
                </div>
                <?php
            endwhile;
            wp_reset_postdata();
        else:
            echo '<div class="pdfev-no-results">' . esc_html__( 'No PDF found', 'pdf-embed-viewer' ) . '</div>';
        endif;
    }

    public static function render_archive_newsletter_items($WpQuery, $atts = []){
        if ( $WpQuery->have_posts() ) :
            while ( $WpQuery->have_posts() ) : $WpQuery->the_post();
                ?>
                <tr<?php echo \PDFEV_Functions::item_lang_attrs(); ?>>
                    <td><?php the_time('F'); ?></td>
                    <td>
                        <a href="<?php the_permalink(); ?>"><?php the_title();?></a>
                        <?php \PDFEV_Functions::archive_item_meta($atts); ?>
                    </td>
                    <td style="text-align: end;">
                        <?php \PDFEV_Functions::read_button($atts); ?>
                        <?php \PDFEV_Functions::download_button($atts); ?>
                    </td>
                </tr>
                <?php
            endwhile;
            wp_reset_postdata();
        endif;
    }

    public static function render_load_more_button($atts, $paged, $max_pages, $template = 'grid'){
        if ( $max_pages <= $paged ) {
            return;
        }

        $next_page = $paged + 1;
        $year = isset($atts['year']) ? sanitize_text_field($atts['year']) : '';
        ?>
        <div class="pdfev-load-more-wrap">
            <button type="button" class="button btn pdfev-load-more-button" 
                data-template="<?php echo esc_attr($template); ?>"
                data-next-page="<?php echo esc_attr($next_page); ?>"
                data-category="<?php echo esc_attr($atts['category'] ?? ''); ?>"
                data-limit="<?php echo esc_attr($atts['limit'] ?? ''); ?>"
                data-order="<?php echo esc_attr($atts['order'] ?? ''); ?>"
                data-read="<?php echo esc_attr($atts['read'] ?? ''); ?>"
                data-download="<?php echo esc_attr($atts['download'] ?? ''); ?>"
                data-show-description="<?php echo esc_attr($atts['show_description'] ?? ''); ?>"
                data-show-author="<?php echo esc_attr($atts['show_author'] ?? ''); ?>"
                data-show-publisher="<?php echo esc_attr($atts['show_publisher'] ?? ''); ?>"
                data-show-year="<?php echo esc_attr($atts['show_year'] ?? ''); ?>"
                data-show-edition="<?php echo esc_attr($atts['show_edition'] ?? ''); ?>"
                data-show-total-pages="<?php echo esc_attr($atts['show_total_pages'] ?? ''); ?>"
                data-show-filesize="<?php echo esc_attr($atts['show_filesize'] ?? ''); ?>"
                data-year="<?php echo esc_attr($year); ?>"
            >
                <?php echo esc_html__( 'Load More', 'pdf-embed-viewer' ); ?>
            </button>
        </div>
        <?php
    }

    public function template_archive_list($atts=[]){
    ?>
    <div class="pdfev-embed-viewer">
        <div class="archive-list-style">
            <div class="pdfev-load-more-items">
                <?php
                    $paged = ( get_query_var( 'paged' ) ) ? get_query_var( 'paged' ) : 1;
                    $WpQuery = self::get_archive_query($atts, $paged);
                ?>
                <?php self::render_archive_list_items($WpQuery, $atts); ?>
            </div>
            <?php self::render_load_more_button($atts, $paged, $WpQuery->max_num_pages, 'list'); ?>
        </div>
    </div>
    <?php 
    }

    public function template_archive_grid($atts=[]){
    ?>
    <div class="pdfev-embed-viewer">
        <div class="archive-grid-style">
            <div class="pdfev-load-more-items">
                <?php
                    $paged = ( get_query_var( 'paged' ) ) ? get_query_var( 'paged' ) : 1;
                    $WpQuery = self::get_archive_query($atts, $paged);
                ?>
                <?php self::render_archive_grid_items($WpQuery, $atts); ?>
            </div>
            <?php self::render_load_more_button($atts, $paged, $WpQuery->max_num_pages, 'grid'); ?>
        </div>
    </div>
    <?php 
    }

    public function template_archive_newsletter($atts=[]){
        $years =  \PDFEV\CPT::get_posts_years_array();
        // Unique tab ids when more than one newsletter archive is on a page.
        static $newsletter_instance = 0;
        $newsletter_instance++;
        $uid = $newsletter_instance > 1 ? '-' . $newsletter_instance : '';
    ?>
    <div class="pdfev-embed-viewer">
        <?php if($years): ?>
            <div class="archive-newsletter-style pdfev-load-more-items">
                <ul class="tabs">
                    <?php 
                        foreach($years as $year): ?>
                            <li class="tab <?php echo esc_attr($year==gmdate('Y')?'active':''); ?>" data-tab-target="#year-<?php echo esc_attr($year . $uid);?>" ><?php echo esc_attr($year);?></li>
                    <?php endforeach; ?>
                </ul>
                <div class="tabs-content" >
                    <?php foreach($years as $year): ?>
                        <table  class="<?php echo esc_attr($year==gmdate('Y')?'active':''); ?>" data-tab-content  id="year-<?php echo esc_attr($year . $uid);?>">
                            <thead>
                                <tr>         					    			
                                    <th width="10%"><?php echo esc_html__('Month','pdf-embed-viewer') ?></th>
                                    <th width="50%"><?php echo esc_html__('Title','pdf-embed-viewer') ?></th>
                                    <th width="40%" style="text-align: end;"></th>
                                </tr>
                            </thead>
                            <?php
                                $paged = ( get_query_var( 'paged' ) ) ? get_query_var( 'paged' ) : 1;
                                $args = array(
                                'post_type'=> \PDFEV_Functions::get_cpt_name(),
                                'order' => isset($atts['order'])? $atts['order'] : \PDFEV_Functions::get_post_order(),
                                'post_status' => 'publish',
                                'posts_per_page'=> isset($atts['limit'])? $atts['limit'] : get_option( 'posts_per_page' ),
                                'paged' => $paged,
                                'date_query' => array(
                                    array(
                                        'year'  => $year,
                                    ),
                                ),
                            );
                            if ( ! empty( $atts['category'] ) ) {
                                $field = 'slug';
                                if ( is_numeric( $atts['category'] ) ) {
                                    $field = 'term_id';
                                } elseif ( strpos( $atts['category'], ' ' ) !== false ) {
                                    $field = 'name';
                                }

                                $args['tax_query'] = array(
                                    array(
                                        'taxonomy' => 'pdfev_category',
                                        'field'    => $field,
                                        'terms'    => $atts['category'],
                                    ),
                                );
                            }
                            $WpQuery = new \WP_Query($args);    
                                while ( $WpQuery->have_posts() ) :
                                    $WpQuery->the_post();
                                    ?>
                                    <tr<?php echo \PDFEV_Functions::item_lang_attrs(); ?>>
                                        <td><?php the_time('F'); ?></td>
                                        <td>
                                            <a href="<?php the_permalink(); ?>"><?php the_title();?></a>
                                            <?php \PDFEV_Functions::archive_item_meta($atts); ?>
                                        </td>
                                        <td  style="text-align: end;">
                                            <?php \PDFEV_Functions::read_button($atts); ?>
                                            <?php \PDFEV_Functions::download_button($atts); ?>
                                        </td>

                                    </tr>
                            <?php endwhile; ?>
                            
                        </table>
                        <?php self::render_load_more_button(array_merge($atts, ['year' => $year]), $paged, $WpQuery->max_num_pages, 'newsletter'); ?>
                    
                    <?php endforeach; ?>
                        
                </div>
                
            </div>
        <?php else: ?>
            <h2><?php echo esc_html('No data found','pdf-embed-viewer'); ?></h2>
        <?php endif; ?>
    </div>
    <?php
    }

    public function template_archive_ebook($atts=[]){
    ?>
    <div class="pdfev-embed-viewer">
        <div class="archive-ebook-style">
            <div class="pdfev-load-more-items">
                <?php
                    $paged = ( get_query_var( 'paged' ) ) ? get_query_var( 'paged' ) : 1;
                    $WpQuery = self::get_archive_query($atts, $paged);
                ?>
                <?php self::render_archive_ebook_items($WpQuery, $atts); ?>
            </div>
            <?php self::render_load_more_button($atts, $paged, $WpQuery->max_num_pages, 'ebook'); ?>
        </div>
    </div>
    <?php
    }

    //===================== single view ==================
    /**
     * Single PDF page header: a small "Back to overview" link, the title,
     * description and a meta row (author, pages, size, publisher, year,
     * edition — whatever Book Details switches on), with the Download button
     * beside them. Previous/Next live below the book, in the footer.
     * Keeps the old .header / .action / .pdfev-single-title classes so
     * existing site CSS still finds them.
     */
    public function template_single_header(){
        $post_id     = get_the_ID();
        // Settings → General → "Show Description" covers single views too.
        $description = get_option('pdfev_show_description') === 'yes'
            ? get_post_meta($post_id, 'pdfev_meta_description', true)
            : '';
        $meta = [];
        foreach (\PDFEV_Functions::meta_fields() as $key => $field) {
            $meta[] = 'pages' === $key
                ? esc_html(sprintf(_n('%s page', '%s pages', (int) $field['value'], 'pdf-embed-viewer'), number_format_i18n((int) $field['value'])))
                : $field['value']; // already escaped by meta_fields()
        }
        ?>
        <header class="header pdfev-single-head"<?php echo \PDFEV_Functions::item_lang_attrs($post_id); // phpcs:ignore WordPress.Security.EscapeOutput -- built with esc_attr() ?>>
            <a class="pdfev-single-back" href="<?php echo esc_url(\PDFEV_Functions::back_to_archive_url()); ?>"><span aria-hidden="true">&larr;</span> <?php esc_html_e('Back to overview', 'pdf-embed-viewer'); ?></a>
            <div class="pdfev-single-row">
                <div class="pdfev-single-title">
                    <h1><?php the_title(); ?></h1>
                    <?php if ( ! empty( $description ) ) : ?>
                        <div class="pdfev-single-description"><?php echo wp_kses_post( wpautop( $description ) ); ?></div>
                    <?php endif; ?>
                    <?php if ( $meta ) : ?>
                        <ul class="pdfev-single-meta">
                            <?php foreach ( $meta as $item ) : ?>
                                <li><span><?php echo $item; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above ?></span></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
                <div class="action pdfev-single-actions">
                    <?php \PDFEV_Functions::download_button_single_page_view($post_id); ?>
                </div>
            </div>
        </header>
        <?php
    }
    public function template_single_book_reader(){
        $post_id = get_the_ID();
        $link = \PDFEV_Functions::get_pdf_link($post_id);
        $is_protected = apply_filters('pdfev_pdf_is_protected', false, $post_id);
        $display_link = $is_protected ? '' : $link;
        $rtl = get_post_meta($post_id, 'pdfev_meta_rtl', true) === 'yes';
        $flipbook = get_option('pdfev_flipbook_status');
        $flipbook = $flipbook ? $flipbook : 'yes';
    ?>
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
            </div>
            <div class="pdfev-3dbook-container" style="display: <?php echo esc_attr($flipbook=='yes'?'block':'none'); ?>;">
                <div class="pdfev-3dbook-viewer" id="pdfev-3dbook-<?php echo esc_attr($post_id); ?>" data-id="<?php echo esc_attr($post_id); ?>" data-pdfev-url="<?php echo esc_attr($display_link); ?>" data-pdfev-rtl="<?php echo $rtl ? 'yes' : 'no'; ?>" <?php echo $is_protected ? 'data-pdfev-protected="yes"' : ''; ?><?php echo \PDFEV_Functions::viewer_download_attrs( $post_id ) . \PDFEV_Functions::viewer_toc_attr( $post_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>></div>
            </div>
            <div class="pdfev-traditional-container" style="display: <?php echo esc_attr($flipbook=='yes'?'none':'block'); ?>;">
                <iframe class="pdf-viewer" data-id="<?php echo esc_attr($post_id); ?>" src="<?php echo esc_attr($display_link); ?>" <?php echo $is_protected ? 'data-pdfev-protected="yes"' : ''; ?> frameborder="0"></iframe>
            </div>
        </div>
    <?php
    }

    /**
     * Previous / Next below the book, as two cards showing the other PDFs'
     * titles. For an RTL document, "forward" reads right-to-left — Previous
     * points the way the pages turn backward (right) and Next the way they
     * turn forward (left), the mirror of the LTR default, and each arrow sits
     * on its own side of the label.
     */
    public function template_single_footer(){
        $prev = get_previous_post();
        $next = get_next_post();
        if ( ! $prev && ! $next ) {
            return;
        }
        $rtl = get_post_meta(get_the_ID(), 'pdfev_meta_rtl', true) === 'yes';
        if ($rtl) {
            $prev_label = esc_html__('Previous','pdf-embed-viewer').' <span aria-hidden="true">&rarr;</span>';
            $next_label = '<span aria-hidden="true">&larr;</span> '.esc_html__('Next','pdf-embed-viewer');
        } else {
            $prev_label = '<span aria-hidden="true">&larr;</span> '.esc_html__('Previous','pdf-embed-viewer');
            $next_label = esc_html__('Next','pdf-embed-viewer').' <span aria-hidden="true">&rarr;</span>';
        }
    ?>
        <nav class="navigation pdfev-single-pager" aria-label="<?php esc_attr_e('More PDFs', 'pdf-embed-viewer'); ?>">
            <?php if ( $prev ) : ?>
                <a class="pdfev-pager-link pdfev-pager-prev" href="<?php echo esc_url( get_permalink( $prev ) ); ?>">
                    <span class="pdfev-pager-label"><?php echo $prev_label; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above ?></span>
                    <span class="pdfev-pager-title"><?php echo esc_html( get_the_title( $prev ) ); ?></span>
                </a>
            <?php else : ?>
                <span></span>
            <?php endif; ?>
            <?php if ( $next ) : ?>
                <a class="pdfev-pager-link pdfev-pager-next" href="<?php echo esc_url( get_permalink( $next ) ); ?>">
                    <span class="pdfev-pager-label"><?php echo $next_label; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above ?></span>
                    <span class="pdfev-pager-title"><?php echo esc_html( get_the_title( $next ) ); ?></span>
                </a>
            <?php endif; ?>
        </nav>
    <?php
    }
}
new \PDFEV\Template();
