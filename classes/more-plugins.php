<?php
/**
 * "More Plugins": a page under the PDF Embed menu listing Lieusoft's other
 * WordPress plugins, each with its live demo and product page.
 *
 * Static on purpose: no remote calls, no images from other servers, and no
 * prices (a price printed into an installed plugin goes stale). Links carry
 * UTM tags so lieusoft.com can tell visits from this page apart.
 *
 * @package pdf-embed-viewer
 */
namespace PDFEV;

defined( 'ABSPATH' ) || exit;

class More_Plugins {

	const SLUG = 'pdfev-more-plugins';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
	}

	public function add_page() {
		add_submenu_page(
			'edit.php?post_type=pdfev_embed_viewer',
			__( 'More plugins from Lieusoft', 'pdf-embed-viewer' ),
			__( 'More Plugins', 'pdf-embed-viewer' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/** A lieusoft.com link with UTM tags naming this page and the product. */
	private function link( $url, $content ) {
		return add_query_arg(
			array(
				'utm_source'   => 'pdf-embed-viewer',
				'utm_medium'   => 'more-plugins',
				'utm_campaign' => 'cross-sell',
				'utm_content'  => sanitize_key( $content ),
			),
			$url
		);
	}

	private function plugins() {
		return array(
			array(
				'key'      => 'service-booking',
				'name'     => __( 'Service Booking', 'pdf-embed-viewer' ),
				'tag'      => __( 'For any service business', 'pdf-embed-viewer' ),
				'desc'     => __( 'Online booking for salons, spas, massage, repair shops, consultants and other appointment businesses.', 'pdf-embed-viewer' ),
				'features' => array(
					__( 'Branches, services & durations', 'pdf-embed-viewer' ),
					__( 'Calendar & time slots', 'pdf-embed-viewer' ),
					__( 'Full online booking flow', 'pdf-embed-viewer' ),
					__( 'Built on WooCommerce', 'pdf-embed-viewer' ),
				),
				'icon'     => '<rect x="4" y="5" width="16" height="15" rx="2"/><path d="M4 10h16M8 3v4M16 3v4"/>',
				'tone'     => 'green',
				'url'      => 'https://lieusoft.com/service-booking-plugin/',
				'demo'     => 'https://servicebooking.lieusoft.com/',
			),
			array(
				'key'      => 'doctor-appointment',
				'name'     => __( 'Doctor Appointment', 'pdf-embed-viewer' ),
				'tag'      => __( 'For clinics & hospitals', 'pdf-embed-viewer' ),
				'desc'     => __( 'Appointment booking for clinics and hospitals, with doctor schedules and patient records.', 'pdf-embed-viewer' ),
				'features' => array(
					__( 'Online booking', 'pdf-embed-viewer' ),
					__( 'Doctors & schedules', 'pdf-embed-viewer' ),
					__( 'Patient management', 'pdf-embed-viewer' ),
					__( 'Notifications', 'pdf-embed-viewer' ),
				),
				'icon'     => '<path d="M4 3h2M12 3h2M5 3v5a4 4 0 0 0 8 0V3"/><path d="M9 12v2.5a5.5 5.5 0 0 0 11 0V13"/><circle cx="20" cy="10.5" r="2.3"/>',
				'tone'     => 'purple',
				'url'      => 'https://lieusoft.com/doctor-appointment-plugin/',
				'demo'     => 'https://medbook.lieusoft.com/',
			),
			array(
				'key'      => 'tailor-order-management',
				'name'     => __( 'Tailor Order Management', 'pdf-embed-viewer' ),
				'tag'      => __( 'For tailor shops', 'pdf-embed-viewer' ),
				'desc'     => __( 'Run a tailor shop from one dashboard: orders, customer measurements, deliveries and payments.', 'pdf-embed-viewer' ),
				'features' => array(
					__( 'Orders & deliveries', 'pdf-embed-viewer' ),
					__( 'Customer measurements', 'pdf-embed-viewer' ),
					__( 'Items & fabrics', 'pdf-embed-viewer' ),
					__( 'Payments & reports', 'pdf-embed-viewer' ),
				),
				'icon'     => '<circle cx="6" cy="6" r="2.4"/><circle cx="6" cy="18" r="2.4"/><path d="M7.8 7.6 20 19M7.8 16.4 20 5"/>',
				'tone'     => 'orange',
				'url'      => 'https://lieusoft.com/tailor-order-management-plugin/',
				'demo'     => 'https://tailor.lieusoft.com/',
			),
		);
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tick = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>';
		?>
		<div class="wrap pdfev-embed-viewer pdfev-settings-page pdfev-more-plugins">
			<div class="pdfev-header">
				<span class="pdfev-header-icon dashicons dashicons-admin-plugins" aria-hidden="true"></span>
				<div class="pdfev-header-text">
					<h1><?php esc_html_e( 'More plugins from Lieusoft', 'pdf-embed-viewer' ); ?></h1>
					<p><?php esc_html_e( 'Built and supported by the team behind Flipbook PDF Viewer & Embedder. Try each one on its live demo first.', 'pdf-embed-viewer' ); ?></p>
				</div>
			</div>
			<span class="wp-header-end"></span>

			<div class="pdfev-mp-grid">
				<?php foreach ( $this->plugins() as $p ) : ?>
					<div class="pdfev-mp-card pdfev-mp-card--<?php echo esc_attr( $p['tone'] ); ?>">
						<div class="pdfev-mp-card__head">
							<span class="pdfev-mp-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><?php echo $p['icon']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG paths defined above ?></svg></span>
							<div>
								<h2><?php echo esc_html( $p['name'] ); ?></h2>
								<span class="pdfev-mp-tag"><?php echo esc_html( $p['tag'] ); ?></span>
							</div>
						</div>
						<p class="pdfev-mp-desc"><?php echo esc_html( $p['desc'] ); ?></p>
						<ul class="pdfev-mp-features">
							<?php foreach ( $p['features'] as $feature ) : ?>
								<li><?php echo $tick; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?><?php echo esc_html( $feature ); ?></li>
							<?php endforeach; ?>
						</ul>
						<div class="pdfev-mp-actions">
							<a class="pdfev-btn pdfev-btn-primary" href="<?php echo esc_url( $this->link( $p['demo'], $p['key'] ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Live demo', 'pdf-embed-viewer' ); ?></a>
							<a class="pdfev-btn pdfev-btn-secondary" href="<?php echo esc_url( $this->link( $p['url'], $p['key'] ) ); ?>" target="_blank" rel="noopener">
								<?php esc_html_e( 'Details', 'pdf-embed-viewer' ); ?>
								<span class="screen-reader-text"><?php echo esc_html( $p['name'] ); ?></span>
							</a>
						</div>
					</div>
				<?php endforeach; ?>
			</div>

			<div class="pdfev-mp-custom">
				<span class="dashicons dashicons-admin-tools" aria-hidden="true"></span>
				<div>
					<h2><?php esc_html_e( 'Need a custom plugin?', 'pdf-embed-viewer' ); ?></h2>
					<p><?php esc_html_e( "If none of these fit your workflow, we'll build one that does, or set any of them up for you.", 'pdf-embed-viewer' ); ?></p>
				</div>
				<a class="pdfev-btn pdfev-btn-secondary" href="mailto:info@lieusoft.com"><?php esc_html_e( 'Email us', 'pdf-embed-viewer' ); ?></a>
			</div>
		</div>
		<?php
	}
}

new More_Plugins();
