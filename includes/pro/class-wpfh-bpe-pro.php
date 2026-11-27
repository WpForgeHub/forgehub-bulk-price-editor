<?php
/**
 * Pro Module for ForgeHub Bulk Price Editor.
 *
 * Provides:
 * 1. Variable Product & Variation bulk editing toggle
 * 2. Psychological price rounding rules (.99, .95, .90, .50, whole)
 * 3. One-click Rollback Snapshot of the latest bulk edit
 * 4. WP-Cron Scheduled Campaign Pricing (start & auto-revert at end time)
 *
 * @package ForgeHub_Bulk_Price_Editor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_BPE_Pro
 */
class WPFH_BPE_Pro {

	/**
	 * Option name for last rollback snapshot.
	 */
	const SNAPSHOT_OPTION = 'wpfh_bpe_last_snapshot';

	/**
	 * Option name for scheduled campaigns.
	 */
	const CAMPAIGNS_OPTION = 'wpfh_bpe_campaigns';

	/**
	 * WP-Cron hook name for campaign evaluation.
	 */
	const CRON_HOOK = 'wpfh_bpe_campaign_tick';

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_BPE_Pro|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_BPE_Pro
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
		add_filter( 'wpfh_bpe_round_price', array( $this, 'apply_rounding' ), 10, 2 );
		add_action( 'wpfh_bpe_after_bulk_apply', array( $this, 'save_snapshot' ), 10, 2 );
		add_action( 'wpfh_bpe_pro_filter_controls', array( $this, 'render_variation_toggle' ) );
		add_action( 'wpfh_bpe_pro_rule_controls', array( $this, 'render_rounding_control' ) );
		add_action( 'wpfh_bpe_pro_panels', array( $this, 'render_pro_panels' ) );

		add_action( 'wp_ajax_wpfh_bpe_rollback_snapshot', array( $this, 'ajax_rollback_snapshot' ) );
		add_action( 'wp_ajax_wpfh_bpe_schedule_campaign', array( $this, 'ajax_schedule_campaign' ) );
		add_action( 'wp_ajax_wpfh_bpe_delete_campaign', array( $this, 'ajax_delete_campaign' ) );

		add_action( self::CRON_HOOK, array( $this, 'process_scheduled_campaigns' ) );
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::CRON_HOOK );
		}
	}

	/**
	 * Apply psychological price rounding rule.
	 *
	 * @param float  $price    Computed raw price.
	 * @param string $rounding Rounding rule key.
	 * @return float
	 */
	public function apply_rounding( $price, $rounding ) {
		if ( $price <= 0 || 'none' === $rounding || '' === $rounding ) {
			return $price;
		}

		$floor = floor( $price );
		switch ( $rounding ) {
			case '99':
				return $floor + 0.99;
			case '95':
				return $floor + 0.95;
			case '90':
				return $floor + 0.90;
			case '50':
				return round( $price * 2 ) / 2;
			case 'whole':
				return (float) round( $price );
			default:
				return $price;
		}
	}

	/**
	 * Save rollback snapshot after each bulk edit.
	 *
	 * @param array $snapshot Pre-edit snapshot rows.
	 * @param int   $updated  Count of updated items.
	 * @return void
	 */
	public function save_snapshot( $snapshot, $updated ) {
		if ( empty( $snapshot ) || $updated <= 0 ) {
			return;
		}

		update_option(
			self::SNAPSHOT_OPTION,
			array(
				'created_at' => current_time( 'mysql' ),
				'count'      => count( $snapshot ),
				'items'      => $snapshot,
			),
			false
		);
	}

	/**
	 * Render Pro variation toggle inside Filter Bar.
	 *
	 * @return void
	 */
	public function render_variation_toggle() {
		?>
		<div class="wpfh-bpe-field wpfh-bpe-checkbox-field">
			<label for="wpfh-bpe-include-variations">
				<input type="checkbox" id="wpfh-bpe-include-variations" value="1" />
				<?php esc_html_e( 'Include Variable Product Variations (Pro)', 'forgehub-bulk-price-editor' ); ?>
			</label>
		</div>
		<?php
	}

	/**
	 * Render Pro rounding selector inside Bulk Rules card.
	 *
	 * @param array $settings Plugin settings.
	 * @return void
	 */
	public function render_rounding_control( $settings ) {
		$default = isset( $settings['default_rounding'] ) ? $settings['default_rounding'] : 'none';
		?>
		<div class="wpfh-bpe-field">
			<label for="wpfh-bpe-rounding"><?php esc_html_e( 'Price Rounding (Pro)', 'forgehub-bulk-price-editor' ); ?></label>
			<select id="wpfh-bpe-rounding">
				<option value="none" <?php selected( 'none', $default ); ?>><?php esc_html_e( 'No Rounding', 'forgehub-bulk-price-editor' ); ?></option>
				<option value="99" <?php selected( '99', $default ); ?>><?php esc_html_e( 'End with .99 (e.g. 19.99)', 'forgehub-bulk-price-editor' ); ?></option>
				<option value="95" <?php selected( '95', $default ); ?>><?php esc_html_e( 'End with .95 (e.g. 19.95)', 'forgehub-bulk-price-editor' ); ?></option>
				<option value="90" <?php selected( '90', $default ); ?>><?php esc_html_e( 'End with .90 (e.g. 19.90)', 'forgehub-bulk-price-editor' ); ?></option>
				<option value="50" <?php selected( '50', $default ); ?>><?php esc_html_e( 'Nearest .50', 'forgehub-bulk-price-editor' ); ?></option>
				<option value="whole" <?php selected( 'whole', $default ); ?>><?php esc_html_e( 'Nearest Whole Number', 'forgehub-bulk-price-editor' ); ?></option>
			</select>
		</div>
		<?php
	}

	/**
	 * Render Pro Rollback Snapshot & WP-Cron Scheduled Campaigns panels.
	 *
	 * @return void
	 */
	public function render_pro_panels() {
		$snapshot  = get_option( self::SNAPSHOT_OPTION, array() );
		$campaigns = get_option( self::CAMPAIGNS_OPTION, array() );
		if ( ! is_array( $campaigns ) ) {
			$campaigns = array();
		}
		?>
		<div class="wpfh-bpe-card wpfh-bpe-pro-card">
			<h2><?php esc_html_e( 'Pro: One-Click Rollback Snapshot', 'forgehub-bulk-price-editor' ); ?></h2>
			<?php if ( ! empty( $snapshot['items'] ) ) : ?>
				<p class="wpfh-bpe-meta">
					<?php
					printf(
						/* translators: 1: item count, 2: timestamp */
						esc_html__( 'Last snapshot captured %1$d items on %2$s.', 'forgehub-bulk-price-editor' ),
						(int) $snapshot['count'],
						esc_html( (string) $snapshot['created_at'] )
					);
					?>
				</p>
				<button type="button" id="wpfh-bpe-btn-rollback" class="button button-secondary">
					<?php esc_html_e( 'Rollback Last Bulk Edit', 'forgehub-bulk-price-editor' ); ?>
				</button>
			<?php else : ?>
				<p class="wpfh-bpe-meta">
					<?php esc_html_e( 'No snapshot recorded yet. A rollback snapshot is automatically saved before every bulk edit.', 'forgehub-bulk-price-editor' ); ?>
				</p>
			<?php endif; ?>
		</div>

		<div class="wpfh-bpe-card wpfh-bpe-pro-card">
			<h2><?php esc_html_e( 'Pro: Scheduled Campaign Pricing (WP-Cron)', 'forgehub-bulk-price-editor' ); ?></h2>
			<p class="wpfh-bpe-meta">
				<?php esc_html_e( 'Schedule the currently selected products and bulk rules to activate automatically at a start date and revert at an end date.', 'forgehub-bulk-price-editor' ); ?>
			</p>
			<div class="wpfh-bpe-grid wpfh-bpe-campaign-grid">
				<div class="wpfh-bpe-field">
					<label for="wpfh-bpe-camp-name"><?php esc_html_e( 'Campaign Name', 'forgehub-bulk-price-editor' ); ?></label>
					<input type="text" id="wpfh-bpe-camp-name" placeholder="<?php esc_attr_e( 'e.g. Black Friday 20% Off', 'forgehub-bulk-price-editor' ); ?>" />
				</div>
				<div class="wpfh-bpe-field">
					<label for="wpfh-bpe-camp-start"><?php esc_html_e( 'Start Date/Time (Site Time)', 'forgehub-bulk-price-editor' ); ?></label>
					<input type="datetime-local" id="wpfh-bpe-camp-start" />
				</div>
				<div class="wpfh-bpe-field">
					<label for="wpfh-bpe-camp-end"><?php esc_html_e( 'End Date/Time (Auto-Revert)', 'forgehub-bulk-price-editor' ); ?></label>
					<input type="datetime-local" id="wpfh-bpe-camp-end" />
				</div>
				<div class="wpfh-bpe-field wpfh-bpe-field-actions">
					<button type="button" id="wpfh-bpe-btn-schedule" class="button button-primary">
						<?php esc_html_e( 'Schedule Campaign', 'forgehub-bulk-price-editor' ); ?>
					</button>
				</div>
			</div>

			<?php if ( ! empty( $campaigns ) ) : ?>
				<div class="wpfh-bpe-table-wrap" style="margin-top:16px;">
					<table class="widefat striped wpfh-bpe-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Campaign', 'forgehub-bulk-price-editor' ); ?></th>
								<th><?php esc_html_e( 'Products', 'forgehub-bulk-price-editor' ); ?></th>
								<th><?php esc_html_e( 'Start', 'forgehub-bulk-price-editor' ); ?></th>
								<th><?php esc_html_e( 'End', 'forgehub-bulk-price-editor' ); ?></th>
								<th><?php esc_html_e( 'Status', 'forgehub-bulk-price-editor' ); ?></th>
								<th><?php esc_html_e( 'Action', 'forgehub-bulk-price-editor' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $campaigns as $cid => $camp ) : ?>
								<tr>
									<td><?php echo esc_html( $camp['name'] ); ?></td>
									<td><?php echo esc_html( (string) count( $camp['product_ids'] ) ); ?></td>
									<td><?php echo esc_html( $camp['start_at'] ); ?></td>
									<td><?php echo esc_html( $camp['end_at'] ); ?></td>
									<td><?php echo esc_html( ucfirst( $camp['status'] ) ); ?></td>
									<td>
										<button type="button" class="button button-link-delete wpfh-bpe-del-campaign" data-id="<?php echo esc_attr( $cid ); ?>">
											<?php esc_html_e( 'Remove', 'forgehub-bulk-price-editor' ); ?>
										</button>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * AJAX handler: Rollback last bulk edit snapshot.
	 *
	 * @return void
	 */
	public function ajax_rollback_snapshot() {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden.', 'forgehub-bulk-price-editor' ) ), 403 );
		}
		check_ajax_referer( 'wpfh_bpe_ajax_nonce', 'nonce' );

		$snapshot = get_option( self::SNAPSHOT_OPTION, array() );
		if ( empty( $snapshot['items'] ) || ! is_array( $snapshot['items'] ) ) {
			wp_send_json_error( array( 'message' => __( 'No rollback snapshot found.', 'forgehub-bulk-price-editor' ) ), 404 );
		}

		$restored = $this->restore_items( $snapshot['items'] );
		delete_option( self::SNAPSHOT_OPTION );

		wp_send_json_success(
			array(
				'restored' => $restored,
				'message'  => sprintf(
					/* translators: %d: number of restored products */
					_n(
						'Restored %d product to its previous prices and stock.',
						'Restored %d products to their previous prices and stock.',
						$restored,
						'forgehub-bulk-price-editor'
					),
					$restored
				),
			)
		);
	}

	/**
	 * Restore a list of snapshotted product rows.
	 *
	 * @param array $items Snapshot item rows.
	 * @return int Restored count.
	 */
	private function restore_items( $items ) {
		if ( ! WPFH_BPE_Engine::is_woocommerce_active() ) {
			return 0;
		}

		$restored   = 0;
		$parent_ids = array();

		foreach ( $items as $item ) {
			$product = wc_get_product( absint( $item['id'] ) );
			if ( ! $product instanceof WC_Product ) {
				continue;
			}

			if ( ! $product->is_type( 'variable' ) ) {
				$product->set_regular_price( (string) $item['regular_price'] );
				$product->set_sale_price( (string) $item['sale_price'] );
			}
			$product->set_manage_stock( ! empty( $item['manage_stock'] ) );
			if ( null !== $item['stock_qty'] && '' !== $item['stock_qty'] ) {
				$product->set_stock_quantity( (int) $item['stock_qty'] );
			}
			$product->set_stock_status( sanitize_key( (string) $item['stock_status'] ) );
			$product->save();
			wc_delete_product_transients( $product->get_id() );

			if ( $product->is_type( 'variation' ) && $product->get_parent_id() ) {
				$parent_ids[] = (int) $product->get_parent_id();
			}
			++$restored;
		}

		foreach ( array_unique( $parent_ids ) as $parent_id ) {
			if ( class_exists( 'WC_Product_Variable' ) ) {
				WC_Product_Variable::sync( $parent_id );
			}
			wc_delete_product_transients( $parent_id );
		}

		return $restored;
	}

	/**
	 * AJAX handler: Save a new scheduled campaign.
	 *
	 * @return void
	 */
	public function ajax_schedule_campaign() {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden.', 'forgehub-bulk-price-editor' ) ), 403 );
		}
		check_ajax_referer( 'wpfh_bpe_ajax_nonce', 'nonce' );

		$name        = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$start_at    = isset( $_POST['start_at'] ) ? sanitize_text_field( wp_unslash( $_POST['start_at'] ) ) : '';
		$end_at      = isset( $_POST['end_at'] ) ? sanitize_text_field( wp_unslash( $_POST['end_at'] ) ) : '';
		$raw_ids     = isset( $_POST['product_ids'] ) && is_array( $_POST['product_ids'] ) ? array_map( 'absint', wp_unslash( $_POST['product_ids'] ) ) : array();
		$product_ids = array_values( array_filter( array_unique( $raw_ids ) ) );

		if ( '' === $name || '' === $start_at || empty( $product_ids ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Campaign name, start date/time, and at least one selected product are required.', 'forgehub-bulk-price-editor' ) ),
				400
			);
		}

		$rules = array(
			'regular_mode'  => isset( $_POST['regular_mode'] ) ? sanitize_key( wp_unslash( $_POST['regular_mode'] ) ) : 'none',
			'regular_value' => isset( $_POST['regular_value'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['regular_value'] ) ) : 0.0,
			'sale_mode'     => isset( $_POST['sale_mode'] ) ? sanitize_key( wp_unslash( $_POST['sale_mode'] ) ) : 'none',
			'sale_value'    => isset( $_POST['sale_value'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['sale_value'] ) ) : 0.0,
			'stock_mode'    => isset( $_POST['stock_mode'] ) ? sanitize_key( wp_unslash( $_POST['stock_mode'] ) ) : 'none',
			'stock_value'   => isset( $_POST['stock_value'] ) ? (int) sanitize_text_field( wp_unslash( $_POST['stock_value'] ) ) : 0,
			'stock_status'  => isset( $_POST['stock_status'] ) ? sanitize_key( wp_unslash( $_POST['stock_status'] ) ) : '',
			'rounding'      => isset( $_POST['rounding'] ) ? sanitize_key( wp_unslash( $_POST['rounding'] ) ) : 'none',
		);

		$campaigns = get_option( self::CAMPAIGNS_OPTION, array() );
		if ( ! is_array( $campaigns ) ) {
			$campaigns = array();
		}

		$cid               = 'camp_' . wp_generate_password( 8, false, false );
		$campaigns[ $cid ] = array(
			'name'        => $name,
			'product_ids' => $product_ids,
			'rules'       => $rules,
			'start_at'    => $start_at,
			'end_at'      => $end_at,
			'status'      => 'scheduled',
			'snapshot'    => array(),
		);

		update_option( self::CAMPAIGNS_OPTION, $campaigns, false );

		wp_send_json_success(
			array(
				'id'      => $cid,
				'message' => __( 'Scheduled campaign saved.', 'forgehub-bulk-price-editor' ),
			)
		);
	}

	/**
	 * AJAX handler: Remove a scheduled campaign.
	 *
	 * @return void
	 */
	public function ajax_delete_campaign() {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden.', 'forgehub-bulk-price-editor' ) ), 403 );
		}
		check_ajax_referer( 'wpfh_bpe_ajax_nonce', 'nonce' );

		$cid       = isset( $_POST['campaign_id'] ) ? sanitize_key( wp_unslash( $_POST['campaign_id'] ) ) : '';
		$campaigns = get_option( self::CAMPAIGNS_OPTION, array() );
		if ( is_array( $campaigns ) && isset( $campaigns[ $cid ] ) ) {
			unset( $campaigns[ $cid ] );
			update_option( self::CAMPAIGNS_OPTION, $campaigns, false );
		}

		wp_send_json_success( array( 'message' => __( 'Scheduled campaign removed.', 'forgehub-bulk-price-editor' ) ) );
	}

	/**
	 * WP-Cron handler: Start due campaigns and revert ended campaigns.
	 *
	 * @return void
	 */
	public function process_scheduled_campaigns() {
		$campaigns = get_option( self::CAMPAIGNS_OPTION, array() );
		if ( ! is_array( $campaigns ) || empty( $campaigns ) || ! WPFH_BPE_Engine::is_woocommerce_active() ) {
			return;
		}

		$now     = (int) current_time( 'timestamp' );
		$engine  = WPFH_BPE_Engine::get_instance();
		$changed = false;

		foreach ( $campaigns as $cid => $camp ) {
			$start_ts = strtotime( $camp['start_at'] );
			$end_ts   = ! empty( $camp['end_at'] ) ? strtotime( $camp['end_at'] ) : 0;

			if ( 'scheduled' === $camp['status'] && $start_ts && $now >= $start_ts ) {
				$snap = array();
				foreach ( $camp['product_ids'] as $pid ) {
					$prod = wc_get_product( absint( $pid ) );
					if ( $prod instanceof WC_Product ) {
						$snap[] = array(
							'id'            => (int) $prod->get_id(),
							'regular_price' => (string) $prod->get_regular_price( 'edit' ),
							'sale_price'    => (string) $prod->get_sale_price( 'edit' ),
							'manage_stock'  => (bool) $prod->get_manage_stock(),
							'stock_qty'     => $prod->get_stock_quantity(),
							'stock_status'  => (string) $prod->get_stock_status(),
						);
					}
				}
				$diffs = $engine->compute_preview( $camp['product_ids'], $camp['rules'] );
				$engine->apply_diffs( $diffs );

				$campaigns[ $cid ]['snapshot'] = $snap;
				$campaigns[ $cid ]['status']   = 'active';
				$changed                       = true;
			} elseif ( 'active' === $camp['status'] && $end_ts && $now >= $end_ts ) {
				if ( ! empty( $camp['snapshot'] ) ) {
					$this->restore_items( $camp['snapshot'] );
				}
				$campaigns[ $cid ]['status'] = 'completed';
				$changed                     = true;
			}
		}

		if ( $changed ) {
			update_option( self::CAMPAIGNS_OPTION, $campaigns, false );
		}
	}
}
