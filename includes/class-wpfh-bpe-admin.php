<?php
/**
 * Admin UI for ForgeHub Bulk Price Editor.
 *
 * @package ForgeHub_Bulk_Price_Editor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_BPE_Admin
 */
class WPFH_BPE_Admin {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_BPE_Admin|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_BPE_Admin
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Register Settings submenu page.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_options_page(
			__( 'ForgeHub Bulk Price Editor', 'forgehub-bulk-price-editor' ),
			__( 'Bulk Price Editor', 'forgehub-bulk-price-editor' ),
			'manage_options',
			'forgehub-bulk-price-editor',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register plugin settings.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'wpfh_bpe_settings_group',
			WPFH_BPE_Settings::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'WPFH_BPE_Settings', 'sanitize' ),
			)
		);
	}

	/**
	 * Enqueue admin CSS and JS with filemtime() cache-busting.
	 *
	 * @param string $hook Current admin screen hook.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( 'settings_page_forgehub-bulk-price-editor' !== $hook ) {
			return;
		}

		$css_path = WPFH_BPE_PATH . 'assets/wpfh-bpe-admin.css';
		$js_path  = WPFH_BPE_PATH . 'assets/wpfh-bpe-admin.js';

		wp_enqueue_style(
			'wpfh-bpe-admin',
			WPFH_BPE_URL . 'assets/wpfh-bpe-admin.css',
			array(),
			file_exists( $css_path ) ? (string) filemtime( $css_path ) : WPFH_BPE_VERSION
		);

		wp_enqueue_script(
			'wpfh-bpe-admin',
			WPFH_BPE_URL . 'assets/wpfh-bpe-admin.js',
			array(),
			file_exists( $js_path ) ? (string) filemtime( $js_path ) : WPFH_BPE_VERSION,
			true
		);

		$settings = WPFH_BPE_Settings::get_all();
		wp_localize_script(
			'wpfh-bpe-admin',
			'wpfhBpeData',
			array(
				'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
				'nonce'           => wp_create_nonce( 'wpfh_bpe_ajax_nonce' ),
				'isPro'           => wpfh_bpe_is_pro(),
				'perPage'         => (int) $settings['per_page'],
				'currencySymbol'  => function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '$',
				'i18n'            => array(
					'loading'        => __( 'Loading products...', 'forgehub-bulk-price-editor' ),
					'noProducts'     => __( 'No products matched your filters.', 'forgehub-bulk-price-editor' ),
					'selectOne'      => __( 'Select at least one product first.', 'forgehub-bulk-price-editor' ),
					'previewing'     => __( 'Calculating dry-run preview...', 'forgehub-bulk-price-editor' ),
					'applying'       => __( 'Applying bulk changes...', 'forgehub-bulk-price-editor' ),
					'confirmApply'   => __( 'Apply these price and stock changes to the selected products?', 'forgehub-bulk-price-editor' ),
					'noChanges'      => __( 'No product values would change with the current rules.', 'forgehub-bulk-price-editor' ),
					'requestFailed'  => __( 'Request failed. Please try again.', 'forgehub-bulk-price-editor' ),
					'rollbackDone'   => __( 'Rollback completed. Previous prices and stock were restored.', 'forgehub-bulk-price-editor' ),
					'campaignSaved'  => __( 'Scheduled campaign saved.', 'forgehub-bulk-price-editor' ),
					'campaignRemoved' => __( 'Scheduled campaign removed.', 'forgehub-bulk-price-editor' ),
				),
			)
		);
	}

	/**
	 * Render main admin page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings   = WPFH_BPE_Settings::get_all();
		$is_pro     = wpfh_bpe_is_pro();
		$woo_active = WPFH_BPE_Engine::is_woocommerce_active();
		$categories = array();
		if ( taxonomy_exists( 'product_cat' ) ) {
			$terms = get_terms(
				array(
					'taxonomy'   => 'product_cat',
					'hide_empty' => false,
				)
			);
			if ( is_array( $terms ) ) {
				$categories = $terms;
			}
		}
		?>
		<div class="wrap wpfh-bpe-wrap">
			<div class="wpfh-bpe-header">
				<div>
					<h1><?php esc_html_e( 'ForgeHub Bulk Price & Stock Editor', 'forgehub-bulk-price-editor' ); ?></h1>
					<p class="wpfh-bpe-subtitle">
						<?php esc_html_e( 'Filter WooCommerce products, preview exact price & stock diffs (dry-run), and apply updates safely with full HPOS compatibility.', 'forgehub-bulk-price-editor' ); ?>
					</p>
				</div>
				<span class="wpfh-bpe-badge <?php echo $is_pro ? 'wpfh-bpe-badge-pro' : 'wpfh-bpe-badge-free'; ?>">
					<?php echo $is_pro ? esc_html__( 'Pro Active', 'forgehub-bulk-price-editor' ) : esc_html__( 'Free Edition', 'forgehub-bulk-price-editor' ); ?>
				</span>
			</div>

			<?php if ( ! $woo_active ) : ?>
				<div class="notice notice-warning">
					<p><?php esc_html_e( 'WooCommerce is not active. Activate WooCommerce to query and bulk edit products.', 'forgehub-bulk-price-editor' ); ?></p>
				</div>
			<?php endif; ?>

			<div id="wpfh-bpe-feedback" class="wpfh-bpe-feedback" role="status" aria-live="polite" hidden></div>

			<!-- 1. Filter Bar -->
			<div class="wpfh-bpe-card">
				<h2><?php esc_html_e( '1. Filter Products', 'forgehub-bulk-price-editor' ); ?></h2>
				<div class="wpfh-bpe-grid wpfh-bpe-filter-grid">
					<div class="wpfh-bpe-field">
						<label for="wpfh-bpe-filter-cat"><?php esc_html_e( 'Category', 'forgehub-bulk-price-editor' ); ?></label>
						<select id="wpfh-bpe-filter-cat">
							<option value=""><?php esc_html_e( 'All Categories', 'forgehub-bulk-price-editor' ); ?></option>
							<?php foreach ( $categories as $cat ) : ?>
								<option value="<?php echo esc_attr( $cat->slug ); ?>"><?php echo esc_html( $cat->name ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>

					<div class="wpfh-bpe-field">
						<label for="wpfh-bpe-filter-stock"><?php esc_html_e( 'Stock Status', 'forgehub-bulk-price-editor' ); ?></label>
						<select id="wpfh-bpe-filter-stock">
							<option value=""><?php esc_html_e( 'All Stock Statuses', 'forgehub-bulk-price-editor' ); ?></option>
							<option value="instock"><?php esc_html_e( 'In Stock', 'forgehub-bulk-price-editor' ); ?></option>
							<option value="outofstock"><?php esc_html_e( 'Out of Stock', 'forgehub-bulk-price-editor' ); ?></option>
							<option value="onbackorder"><?php esc_html_e( 'On Backorder', 'forgehub-bulk-price-editor' ); ?></option>
						</select>
					</div>

					<div class="wpfh-bpe-field">
						<label for="wpfh-bpe-filter-type"><?php esc_html_e( 'Product Type', 'forgehub-bulk-price-editor' ); ?></label>
						<select id="wpfh-bpe-filter-type">
							<option value=""><?php esc_html_e( 'All Product Types', 'forgehub-bulk-price-editor' ); ?></option>
							<option value="simple"><?php esc_html_e( 'Simple', 'forgehub-bulk-price-editor' ); ?></option>
							<option value="variable"><?php esc_html_e( 'Variable', 'forgehub-bulk-price-editor' ); ?></option>
							<option value="grouped"><?php esc_html_e( 'Grouped', 'forgehub-bulk-price-editor' ); ?></option>
							<option value="external"><?php esc_html_e( 'External', 'forgehub-bulk-price-editor' ); ?></option>
						</select>
					</div>

					<div class="wpfh-bpe-field">
						<label for="wpfh-bpe-filter-search"><?php esc_html_e( 'Search Name / Keyword', 'forgehub-bulk-price-editor' ); ?></label>
						<input type="text" id="wpfh-bpe-filter-search" placeholder="<?php esc_attr_e( 'e.g. Hoodie, Bundle...', 'forgehub-bulk-price-editor' ); ?>" />
					</div>

					<?php
					/**
					 * Pro filter controls (e.g. Include Variations toggle).
					 */
					do_action( 'wpfh_bpe_pro_filter_controls' );
					?>

					<div class="wpfh-bpe-field wpfh-bpe-field-actions">
						<button type="button" id="wpfh-bpe-btn-filter" class="button button-primary">
							<?php esc_html_e( 'Load Products', 'forgehub-bulk-price-editor' ); ?>
						</button>
					</div>
				</div>
			</div>

			<!-- 2. Bulk Edit Rules -->
			<div class="wpfh-bpe-card">
				<h2><?php esc_html_e( '2. Bulk Edit Rules', 'forgehub-bulk-price-editor' ); ?></h2>
				<div class="wpfh-bpe-grid wpfh-bpe-rules-grid">
					<div class="wpfh-bpe-field">
						<label for="wpfh-bpe-reg-mode"><?php esc_html_e( 'Regular Price', 'forgehub-bulk-price-editor' ); ?></label>
						<select id="wpfh-bpe-reg-mode">
							<option value="none"><?php esc_html_e( 'No Change', 'forgehub-bulk-price-editor' ); ?></option>
							<option value="inc_pct"><?php esc_html_e( 'Increase by %', 'forgehub-bulk-price-editor' ); ?></option>
							<option value="dec_pct"><?php esc_html_e( 'Decrease by %', 'forgehub-bulk-price-editor' ); ?></option>
							<option value="inc_fixed"><?php esc_html_e( 'Increase by Fixed Amount', 'forgehub-bulk-price-editor' ); ?></option>
							<option value="dec_fixed"><?php esc_html_e( 'Decrease by Fixed Amount', 'forgehub-bulk-price-editor' ); ?></option>
							<option value="set"><?php esc_html_e( 'Set Fixed Price', 'forgehub-bulk-price-editor' ); ?></option>
						</select>
						<input type="number" step="0.01" id="wpfh-bpe-reg-value" placeholder="0.00" aria-label="<?php esc_attr_e( 'Regular price adjustment value', 'forgehub-bulk-price-editor' ); ?>" />
					</div>

					<div class="wpfh-bpe-field">
						<label for="wpfh-bpe-sale-mode"><?php esc_html_e( 'Sale Price', 'forgehub-bulk-price-editor' ); ?></label>
						<select id="wpfh-bpe-sale-mode">
							<option value="none"><?php esc_html_e( 'No Change', 'forgehub-bulk-price-editor' ); ?></option>
							<option value="pct_off_regular"><?php esc_html_e( 'Set % Off Regular Price', 'forgehub-bulk-price-editor' ); ?></option>
							<option value="inc_pct"><?php esc_html_e( 'Increase by %', 'forgehub-bulk-price-editor' ); ?></option>
							<option value="dec_pct"><?php esc_html_e( 'Decrease by %', 'forgehub-bulk-price-editor' ); ?></option>
							<option value="inc_fixed"><?php esc_html_e( 'Increase by Fixed Amount', 'forgehub-bulk-price-editor' ); ?></option>
							<option value="dec_fixed"><?php esc_html_e( 'Decrease by Fixed Amount', 'forgehub-bulk-price-editor' ); ?></option>
							<option value="set"><?php esc_html_e( 'Set Fixed Sale Price', 'forgehub-bulk-price-editor' ); ?></option>
							<option value="clear"><?php esc_html_e( 'Clear Sale Price', 'forgehub-bulk-price-editor' ); ?></option>
						</select>
						<input type="number" step="0.01" id="wpfh-bpe-sale-value" placeholder="0.00" aria-label="<?php esc_attr_e( 'Sale price adjustment value', 'forgehub-bulk-price-editor' ); ?>" />
					</div>

					<div class="wpfh-bpe-field">
						<label for="wpfh-bpe-stock-mode"><?php esc_html_e( 'Stock Quantity', 'forgehub-bulk-price-editor' ); ?></label>
						<select id="wpfh-bpe-stock-mode">
							<option value="none"><?php esc_html_e( 'No Change', 'forgehub-bulk-price-editor' ); ?></option>
							<option value="set"><?php esc_html_e( 'Set Stock Quantity', 'forgehub-bulk-price-editor' ); ?></option>
							<option value="inc"><?php esc_html_e( 'Increase Stock by', 'forgehub-bulk-price-editor' ); ?></option>
							<option value="dec"><?php esc_html_e( 'Decrease Stock by', 'forgehub-bulk-price-editor' ); ?></option>
						</select>
						<input type="number" step="1" id="wpfh-bpe-stock-value" placeholder="0" aria-label="<?php esc_attr_e( 'Stock quantity value', 'forgehub-bulk-price-editor' ); ?>" />
					</div>

					<div class="wpfh-bpe-field">
						<label for="wpfh-bpe-stock-status"><?php esc_html_e( 'Stock Status', 'forgehub-bulk-price-editor' ); ?></label>
						<select id="wpfh-bpe-stock-status">
							<option value=""><?php esc_html_e( 'No Change', 'forgehub-bulk-price-editor' ); ?></option>
							<option value="instock"><?php esc_html_e( 'In Stock', 'forgehub-bulk-price-editor' ); ?></option>
							<option value="outofstock"><?php esc_html_e( 'Out of Stock', 'forgehub-bulk-price-editor' ); ?></option>
							<option value="onbackorder"><?php esc_html_e( 'On Backorder', 'forgehub-bulk-price-editor' ); ?></option>
						</select>
					</div>

					<?php
					/**
					 * Pro rule controls (e.g. Psychological Price Rounding).
					 */
					do_action( 'wpfh_bpe_pro_rule_controls', $settings );
					?>
				</div>

				<div class="wpfh-bpe-action-bar">
					<button type="button" id="wpfh-bpe-btn-preview" class="button button-secondary">
						<?php esc_html_e( 'Preview Changes (Dry-Run)', 'forgehub-bulk-price-editor' ); ?>
					</button>
					<button type="button" id="wpfh-bpe-btn-apply" class="button button-primary">
						<?php esc_html_e( 'Apply Changes to Selected', 'forgehub-bulk-price-editor' ); ?>
					</button>
					<span id="wpfh-bpe-selected-count" class="wpfh-bpe-meta">
						<?php esc_html_e( '0 products selected', 'forgehub-bulk-price-editor' ); ?>
					</span>
				</div>
			</div>

			<!-- Dry-Run Preview Panel -->
			<div id="wpfh-bpe-preview-card" class="wpfh-bpe-card wpfh-bpe-preview-card" hidden>
				<div class="wpfh-bpe-card-head">
					<h2><?php esc_html_e( 'Dry-Run Change Preview (No Database Writes Yet)', 'forgehub-bulk-price-editor' ); ?></h2>
					<button type="button" id="wpfh-bpe-close-preview" class="button button-link"><?php esc_html_e( 'Hide Preview', 'forgehub-bulk-price-editor' ); ?></button>
				</div>
				<div id="wpfh-bpe-preview-summary" class="wpfh-bpe-meta"></div>
				<div class="wpfh-bpe-table-wrap">
					<table class="widefat striped wpfh-bpe-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Product', 'forgehub-bulk-price-editor' ); ?></th>
								<th><?php esc_html_e( 'Regular Price', 'forgehub-bulk-price-editor' ); ?></th>
								<th><?php esc_html_e( 'Sale Price', 'forgehub-bulk-price-editor' ); ?></th>
								<th><?php esc_html_e( 'Stock Qty', 'forgehub-bulk-price-editor' ); ?></th>
								<th><?php esc_html_e( 'Stock Status', 'forgehub-bulk-price-editor' ); ?></th>
							</tr>
						</thead>
						<tbody id="wpfh-bpe-preview-tbody"></tbody>
					</table>
				</div>
			</div>

			<!-- 3. Product Table -->
			<div class="wpfh-bpe-card">
				<div class="wpfh-bpe-card-head">
					<h2><?php esc_html_e( '3. Matching Products', 'forgehub-bulk-price-editor' ); ?></h2>
					<span id="wpfh-bpe-total-meta" class="wpfh-bpe-meta"></span>
				</div>
				<div class="wpfh-bpe-table-wrap">
					<table class="widefat striped wpfh-bpe-table" id="wpfh-bpe-products-table">
						<thead>
							<tr>
								<th class="check-column"><input type="checkbox" id="wpfh-bpe-select-all" aria-label="<?php esc_attr_e( 'Select all products', 'forgehub-bulk-price-editor' ); ?>" /></th>
								<th><?php esc_html_e( 'ID', 'forgehub-bulk-price-editor' ); ?></th>
								<th><?php esc_html_e( 'Product', 'forgehub-bulk-price-editor' ); ?></th>
								<th><?php esc_html_e( 'SKU', 'forgehub-bulk-price-editor' ); ?></th>
								<th><?php esc_html_e( 'Type', 'forgehub-bulk-price-editor' ); ?></th>
								<th><?php esc_html_e( 'Regular Price', 'forgehub-bulk-price-editor' ); ?></th>
								<th><?php esc_html_e( 'Sale Price', 'forgehub-bulk-price-editor' ); ?></th>
								<th><?php esc_html_e( 'Stock Qty', 'forgehub-bulk-price-editor' ); ?></th>
								<th><?php esc_html_e( 'Stock Status', 'forgehub-bulk-price-editor' ); ?></th>
							</tr>
						</thead>
						<tbody id="wpfh-bpe-products-tbody">
							<tr>
								<td colspan="9"><?php esc_html_e( 'Loading products...', 'forgehub-bulk-price-editor' ); ?></td>
							</tr>
						</tbody>
					</table>
				</div>
				<div class="wpfh-bpe-pagination" id="wpfh-bpe-pagination"></div>
			</div>

			<?php
			/**
			 * Pro Panels: One-Click Rollback Snapshot & WP-Cron Scheduled Campaigns.
			 */
			do_action( 'wpfh_bpe_pro_panels', $settings );
			?>

			<!-- 4. Safety Settings -->
			<div class="wpfh-bpe-card">
				<h2><?php esc_html_e( 'Safety & Editor Preferences', 'forgehub-bulk-price-editor' ); ?></h2>
				<form method="post" action="options.php">
					<?php settings_fields( 'wpfh_bpe_settings_group' ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="wpfh_bpe_per_page"><?php esc_html_e( 'Products Per Page', 'forgehub-bulk-price-editor' ); ?></label></th>
							<td>
								<input type="number" min="10" max="200" id="wpfh_bpe_per_page" name="<?php echo esc_attr( WPFH_BPE_Settings::OPTION_NAME ); ?>[per_page]" value="<?php echo esc_attr( (string) $settings['per_page'] ); ?>" class="small-text" />
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Price Guards', 'forgehub-bulk-price-editor' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( WPFH_BPE_Settings::OPTION_NAME ); ?>[prevent_negative]" value="1" <?php checked( 1, (int) $settings['prevent_negative'] ); ?> />
									<?php esc_html_e( 'Prevent negative prices (floor at 0.00)', 'forgehub-bulk-price-editor' ); ?>
								</label>
								<br />
								<label>
									<input type="checkbox" name="<?php echo esc_attr( WPFH_BPE_Settings::OPTION_NAME ); ?>[sale_below_regular]" value="1" <?php checked( 1, (int) $settings['sale_below_regular'] ); ?> />
									<?php esc_html_e( 'Auto-clear sale price if greater than or equal to regular price', 'forgehub-bulk-price-editor' ); ?>
								</label>
							</td>
						</tr>
					</table>
					<?php submit_button( __( 'Save Preferences', 'forgehub-bulk-price-editor' ) ); ?>
				</form>
			</div>

			<?php if ( ! $is_pro ) : ?>
				<p class="wpfh-bpe-calm-footer">
					<?php
					printf(
						/* translators: %s: link to WPForgeHub Pro & Priority Support */
						esc_html__( 'Need variation bulk editing, one-click rollback snapshots, scheduled campaigns, or priority support? %s', 'forgehub-bulk-price-editor' ),
						'<a href="' . esc_url( wpfh_bpe_get_upgrade_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Priority Support & Pro', 'forgehub-bulk-price-editor' ) . '</a>'
					);
					?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}
}
