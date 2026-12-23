<?php
namespace PDFEV;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Cached page-2 previews for the ebook shelf.
 *
 * The shelf's hover effect opens each cover onto the document's real page 2.
 * Rendering that in every visitor's browser means downloading every PDF on
 * the shelf, so it's done once instead: when someone who can edit the
 * document views a shelf, their browser renders the page (pdf.js is already
 * loaded there) and sends it here. It's re-encoded, kept as a small JPEG in
 * uploads/pdfev-previews/, and the shelf prints it like the cover.
 * Changing the document's PDF drops the old preview.
 */
class Page_Peek {

    const META      = 'pdfev_meta_peek';
    const DIR       = 'pdfev-previews';
    const MAX_BYTES = 1572864; // 1.5 MB
    const MAX_SIDE  = 2400;

    public function __construct() {
        add_action( 'wp_ajax_pdfev_save_peek', [ $this, 'ajax_save' ] );
        // update_metadata() only fires this when the value actually changes.
        add_action( 'update_post_meta', [ $this, 'on_pdf_meta_change' ], 10, 3 );
        add_action( 'deleted_post_meta', [ $this, 'on_pdf_meta_change' ], 10, 3 );
        add_action( 'before_delete_post', [ __CLASS__, 'forget' ] );
    }

    /**
     * URL of the document's cached preview, or '' if there is none.
     *
     * @param int $post_id
     * @return string
     */
    public static function get_url( $post_id ) {
        $file = get_post_meta( $post_id, self::META, true );
        if ( ! $file ) {
            return '';
        }
        $up = wp_upload_dir( null, false );
        if ( ! empty( $up['error'] ) ) {
            return '';
        }
        $file = basename( $file );
        if ( ! file_exists( trailingslashit( $up['basedir'] ) . self::DIR . '/' . $file ) ) {
            return '';
        }
        return trailingslashit( $up['baseurl'] ) . self::DIR . '/' . $file;
    }

    /**
     * Whether the current visitor's browser should render and send a preview.
     *
     * @param int $post_id
     * @return bool
     */
    public static function can_save( $post_id ) {
        return is_user_logged_in() && current_user_can( 'edit_post', $post_id );
    }

    /**
     * Delete a document's cached preview (file and meta).
     *
     * @param int $post_id
     */
    public static function forget( $post_id ) {
        $file = get_post_meta( $post_id, self::META, true );
        if ( ! $file ) {
            return;
        }
        $up = wp_upload_dir( null, false );
        if ( empty( $up['error'] ) ) {
            $path = trailingslashit( $up['basedir'] ) . self::DIR . '/' . basename( $file );
            if ( file_exists( $path ) ) {
                wp_delete_file( $path );
            }
        }
        delete_post_meta( $post_id, self::META );
    }

    public function on_pdf_meta_change( $meta_id, $post_id, $meta_key ) {
        if ( 'pdfev_meta_pdf_url' === $meta_key ) {
            self::forget( $post_id );
        }
    }

    /**
     * AJAX: store a rendered page-2 preview sent by an editor's browser.
     */
    public function ajax_save() {
        check_ajax_referer( 'pdf_ajax_nonce', 'ajaxnonce' );

        $post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
        if ( ! $post_id || 'pdfev_embed_viewer' !== get_post_type( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
            wp_send_json_error( null, 403 );
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- tmp path from PHP itself, checked with is_uploaded_file() and getimagesize() below.
        $tmp  = isset( $_FILES['peek']['tmp_name'] ) ? $_FILES['peek']['tmp_name'] : '';
        $size = isset( $_FILES['peek']['size'] ) ? (int) $_FILES['peek']['size'] : 0;
        if ( ! $tmp || ! is_uploaded_file( $tmp ) || $size <= 0 || $size > self::MAX_BYTES ) {
            wp_send_json_error( null, 400 );
        }

        $info = @getimagesize( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
        if ( ! $info || IMAGETYPE_JPEG !== $info[2] || $info[0] > self::MAX_SIDE || $info[1] > self::MAX_SIDE ) {
            wp_send_json_error( null, 400 );
        }

        $dir = self::dir();
        if ( ! $dir ) {
            wp_send_json_error( null, 500 );
        }

        // Re-encode rather than keep the uploaded bytes as they are.
        $editor = wp_get_image_editor( $tmp, [ 'mime_type' => 'image/jpeg' ] );
        if ( is_wp_error( $editor ) ) {
            wp_send_json_error( null, 500 );
        }
        $editor->set_quality( 82 );
        $name  = $post_id . '-' . strtolower( wp_generate_password( 10, false ) ) . '.jpg';
        $saved = $editor->save( $dir . '/' . $name, 'image/jpeg' );
        if ( is_wp_error( $saved ) ) {
            wp_send_json_error( null, 500 );
        }

        self::forget( $post_id );
        update_post_meta( $post_id, self::META, $name );

        wp_send_json_success( [ 'url' => self::get_url( $post_id ) ] );
    }

    /**
     * uploads/pdfev-previews, created on first use. '' on failure.
     *
     * @return string
     */
    private static function dir() {
        $up = wp_upload_dir();
        if ( ! empty( $up['error'] ) ) {
            return '';
        }
        $dir = trailingslashit( $up['basedir'] ) . self::DIR;
        if ( ! wp_mkdir_p( $dir ) ) {
            return '';
        }
        if ( ! file_exists( $dir . '/index.php' ) ) {
            file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
        }
        return $dir;
    }
}

new Page_Peek();
