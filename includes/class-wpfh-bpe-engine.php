<?php
/**
 * Core Bulk Price & Stock Query, Dry-Run Preview & Apply Engine.
 *
 * @package ForgeHub_Bulk_Price_Editor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_BPE_Engine
 */
class WPFH_BPE_Engine {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_BPE_Engine|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_BPE_Engine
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
		add_action( 'wp_ajax_wpfh_bpe_query_products', array( $this, 'ajax_query_products' ) );
		add_action( 'wp_ajax_wpfh_bpe_preview_changes', array( $this, 'ajax_preview_changes' ) );
		add_action( 'wp_ajax_wpfh_bpe_apply_changes', array( $this, 'ajax_apply_changes' ) );
	}

	/**
	 * Check whether WooCommerce product CRUD is active.
	 *
	 * @return bool
	 */
	public static function is_woocommerce_active() {
		return function_exists( 'wc_get_products' ) && function_exists( 'wc_get_product' );
	}

	/**
	 * Query products matching filters.
	 *
	 * @param array $filters Filter arguments.
	 * @return array
	 */
	public function query_products( $filters = array() ) {
		if ( ! self::is_woocommerce_active() ) {
			return array(
				'items'       => array(),
				'total'       => 0,
				'total_pages' => 1,
				'page'        => 1,
			);
		}

		$settings = WPFH_BPE_Settings::get_all();
		$per_page = isset( $filters['per_page'] ) ? absint( $filters['per_page'] ) : (int) $settings['per_page'];
		$per_page = max( 10, min( 200, $per_page ) );
		$page     = isset( $filters['page'] ) ? max( 1, absint( $filters['page'] ) ) : 1;

		$args = array(
			'status'   => array( 'publish', 'draft', 'private' ),
			'limit'    => $per_page,
			'page'     => $page,
			'paginate' => true,
			'orderby'  => 'ID',
			'order'    => 'DESC',
		);

		$category = isset( $filters['category'] ) ? sanitize_text_field( $filters['category'] ) : '';
		if ( '' !== $category ) {
			$args['category'] = array( $category );
		}

		$stock_status = isset( $filters['stock_status'] ) ? sanitize_key( $filters['stock_status'] ) : '';
		if ( in_array( $stock_status, array( 'instock', 'outofstock', 'onbackorder' ), true ) ) {
			$args['stock_status'] = $stock_status;
		}

		$product_type = isset( $filters['product_type'] ) ? sanitize_key( $filters['product_type'] ) : '';
		if ( in_array( $product_type, array( 'simple', 'variable', 'grouped', 'external' ), true ) ) {
			$args['type'] = $product_type;
		}

		$search = isset( $filters['search'] ) ? sanitize_text_field( $filters['search'] ) : '';
		if ( '' !== $search ) {
			$args['s'] = $search;
		}

		$results = wc_get_products( $args );
		$items   = array();

		$include_variations = ! empty( $filters['include_variations'] ) && wpfh_bpe_is_pro();

		if ( is_object( $results ) && ! empty( $results->products ) ) {
			foreach ( $results->products as $product ) {
				if ( ! $product instanceof WC_Product ) {
					continue;
				}

				$items[] = $this->format_product_row( $product, false );

				if ( $include_variations && $product->is_type( 'variable' ) ) {
					$child_ids = $product->get_children();
					foreach ( $child_ids as $child_id ) {
						$variation = wc_get_product( $child_id );
						if ( $variation instanceof WC_Product_Variation ) {
							$items[] = $this->format_product_row( $variation, true );
						}
					}
				}
			}
		}

		return array(
			'items'       => $items,
			'total'       => is_object( $results ) ? (int) $results->total : 0,
			'total_pages' => is_object( $results ) ? max( 1, (int) $results->max_num_pages ) : 1,
			'page'        => $page,
		);
	}

	/**
	 * Format a WC_Product into a clean array row for the editor table.
	 *
	 * @param WC_Product $product      Product instance.
	 * @param bool       $is_variation Whether this row is a variation.
	 * @return array
	 */
	public function format_product_row( $product, $is_variation = false ) {
		$cat_names = array();
		$parent_id = $is_variation ? $product->get_parent_id() : $product->get_id();
		$terms     = get_the_terms( $parent_id, 'product_cat' );
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$cat_names[] = $term->name;
			}
		}

		return array(
			'id'            => (int) $product->get_id(),
			'parent_id'     => $is_variation ? (int) $product->get_parent_id() : 0,
			'is_variation'  => (bool) $is_variation,
			'name'          => $product->get_name(),
			'sku'           => $product->get_sku(),
			'type'          => $product->get_type(),
			'categories'    => implode( ', ', $cat_names ),
			'regular_price' => (string) $product->get_regular_price( 'edit' ),
			'sale_price'    => (string) $product->get_sale_price( 'edit' ),
			'manage_stock'  => (bool) $product->get_manage_stock(),
			'stock_qty'     => null !== $product->get_stock_quantity() ? (int) $product->get_stock_quantity() : '',
			'stock_status'  => (string) $product->get_stock_status(),
			'edit_url'      => get_edit_post_link( $parent_id, 'raw' ),
		);
	}

	/**
	 * Compute numeric adjustment (price or stock).
	 *
	 * @param string|float $current  Current value (empty string if unset).
	 * @param string       $mode     Action mode: none|set|inc_pct|dec_pct|inc_fixed|dec_fixed|pct_off_regular|clear.
	 * @param float        $value    Rule operand.
	 * @param float        $base_reg Optional regular price base for pct_off_regular.
	 * @param string       $rounding Pro rounding rule (none|99|95|90|50|whole).
	 * @return string|null New formatted numeric string, empty string for clear, or null if unchanged.
	 */
	public function compute_price( $current, $mode, $value, $base_reg = 0.0, $rounding = 'none' ) {
		if ( 'none' === $mode || '' === $mode ) {
			return null;
		}
		if ( 'clear' === $mode ) {
			return '';
		}

		$is_empty = ( '' === (string) $current );
		if ( $is_empty && in_array( $mode, array( 'inc_pct', 'dec_pct', 'inc_fixed', 'dec_fixed' ), true ) ) {
			return null;
		}

		$current_num = (float) $current;
		$new_val     = $current_num;
		switch ( $mode ) {
			case 'set':
				$new_val = $value;
				break;
			case 'inc_pct':
				$new_val = $current_num * ( 1 + ( $value / 100 ) );
				break;
			case 'dec_pct':
				$new_val = $current_num * ( 1 - ( $value / 100 ) );
				break;
			case 'inc_fixed':
				$new_val = $current_num + $value;
				break;
			case 'dec_fixed':
				$new_val = $current_num - $value;
				break;
			case 'pct_off_regular':
				if ( $base_reg <= 0 ) {
					return null;
				}
				$new_val = $base_reg * ( 1 - ( $value / 100 ) );
				break;
			default:
				return null;
		}

		$settings = WPFH_BPE_Settings::get_all();
		if ( ! empty( $settings['prevent_negative'] ) && $new_val < 0 ) {
			$new_val = 0.0;
		}

		// Allow Pro rounding filter to refine computed price.
		$new_val = (float) apply_filters( 'wpfh_bpe_round_price', $new_val, $rounding );

		$decimals = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
		return number_format( (float) $new_val, $decimals, '.', '' );
	}

	/**
	 * Compute dry-run diff for selected product IDs and bulk rules.
	 *
	 * @param array $product_ids Selected product/variation IDs.
	 * @param array $rules       Bulk edit rules.
	 * @return array
	 */
	public function compute_preview( $product_ids, $rules ) {
		$diffs = array();
		if ( ! self::is_woocommerce_active() ) {
			return $diffs;
		}

		$reg_mode   = isset( $rules['regular_mode'] ) ? sanitize_key( $rules['regular_mode'] ) : 'none';
		$reg_val    = isset( $rules['regular_value'] ) ? (float) $rules['regular_value'] : 0.0;
		$sale_mode  = isset( $rules['sale_mode'] ) ? sanitize_key( $rules['sale_mode'] ) : 'none';
		$sale_val   = isset( $rules['sale_value'] ) ? (float) $rules['sale_value'] : 0.0;
		$stock_mode = isset( $rules['stock_mode'] ) ? sanitize_key( $rules['stock_mode'] ) : 'none';
		$stock_val  = isset( $rules['stock_value'] ) ? (int) $rules['stock_value'] : 0;
		$status_set = isset( $rules['stock_status'] ) ? sanitize_key( $rules['stock_status'] ) : '';
		$rounding   = isset( $rules['rounding'] ) ? sanitize_key( $rules['rounding'] ) : 'none';

		$settings = WPFH_BPE_Settings::get_all();

		foreach ( $product_ids as $pid ) {
			$pid     = absint( $pid );
			$product = wc_get_product( $pid );
			if ( ! $product instanceof WC_Product ) {
				continue;
			}

			// Variable parent products cannot hold direct single price unless editing variations in Pro.
			$is_variable_parent = $product->is_type( 'variable' );

			$old_reg    = (string) $product->get_regular_price( 'edit' );
			$old_sale   = (string) $product->get_sale_price( 'edit' );
			$old_qty    = null !== $product->get_stock_quantity() ? (int) $product->get_stock_quantity() : '';
			$old_status = (string) $product->get_stock_status();

			$new_reg    = $old_reg;
			$new_sale   = $old_sale;
			$new_qty    = $old_qty;
			$new_status = $old_status;

			if ( ! $is_variable_parent ) {
				$calc_reg = $this->compute_price( $old_reg, $reg_mode, $reg_val, 0.0, $rounding );
				if ( null !== $calc_reg ) {
					$new_reg = $calc_reg;
				}

				$base_reg  = '' !== $new_reg ? (float) $new_reg : (float) $old_reg;
				$calc_sale = $this->compute_price( $old_sale, $sale_mode, $sale_val, $base_reg, $rounding );
				if ( null !== $calc_sale ) {
					$new_sale = $calc_sale;
				}

				if ( ! empty( $settings['sale_below_regular'] ) && '' !== $new_sale && '' !== $new_reg && (float) $new_sale >= (float) $new_reg ) {
					$new_sale = '';
				}
			}

			if ( 'none' !== $stock_mode && '' !== $stock_mode ) {
				$curr_qty = '' === $old_qty ? 0 : (int) $old_qty;
				if ( 'set' === $stock_mode ) {
					$new_qty = max( 0, $stock_val );
				} elseif ( 'inc' === $stock_mode ) {
					$new_qty = max( 0, $curr_qty + $stock_val );
				} elseif ( 'dec' === $stock_mode ) {
					$new_qty = max( 0, $curr_qty - $stock_val );
				}
			}

			if ( in_array( $status_set, array( 'instock', 'outofstock', 'onbackorder' ), true ) ) {
				$new_status = $status_set;
			}

			$changed = ( $new_reg !== $old_reg )
				|| ( $new_sale !== $old_sale )
				|| ( (string) $new_qty !== (string) $old_qty )
				|| ( $new_status !== $old_status );

			$diffs[] = array(
				'id'           => $pid,
				'name'         => $product->get_name(),
				'type'         => $product->get_type(),
				'old_regular'  => $old_reg,
				'new_regular'  => $new_reg,
				'old_sale'     => $old_sale,
				'new_sale'     => $new_sale,
				'old_qty'      => $old_qty,
				'new_qty'      => $new_qty,
				'old_status'   => $old_status,
				'new_status'   => $new_status,
				'changed'      => $changed,
				'manage_stock' => ( 'none' !== $stock_mode && '' !== $stock_mode ) ? true : (bool) $product->get_manage_stock(),
			);
		}

		return $diffs;
	}

	/**
	 * Apply computed changes to WooCommerce products using HPOS-safe CRUD.
	 *
	 * @param array $diffs Computed diff rows from compute_preview().
	 * @return array Summary array with updated count and touched parent IDs.
	 */
	public function apply_diffs( $diffs ) {
		$updated    = 0;
		$parent_ids = array();
		$snapshot   = array();

		foreach ( $diffs as $row ) {
			if ( empty( $row['changed'] ) ) {
				continue;
			}

			$product = wc_get_product( absint( $row['id'] ) );
			if ( ! $product instanceof WC_Product ) {
				continue;
			}

			$snapshot[] = array(
				'id'            => (int) $product->get_id(),
				'regular_price' => (string) $product->get_regular_price( 'edit' ),
				'sale_price'    => (string) $product->get_sale_price( 'edit' ),
				'manage_stock'  => (bool) $product->get_manage_stock(),
				'stock_qty'     => $product->get_stock_quantity(),
				'stock_status'  => (string) $product->get_stock_status(),
			);

			if ( ! $product->is_type( 'variable' ) ) {
				if ( $row['new_regular'] !== $row['old_regular'] ) {
					$product->set_regular_price( $row['new_regular'] );
				}
				if ( $row['new_sale'] !== $row['old_sale'] ) {
					$product->set_sale_price( $row['new_sale'] );
				}
			}

			if ( (string) $row['new_qty'] !== (string) $row['old_qty'] ) {
				$product->set_manage_stock( true );
				$product->set_stock_quantity( (int) $row['new_qty'] );
			}

			if ( $row['new_status'] !== $row['old_status'] ) {
				$product->set_stock_status( $row['new_status'] );
			}

			$product->save();
			wc_delete_product_transients( $product->get_id() );

			if ( $product->is_type( 'variation' ) && $product->get_parent_id() ) {
				$parent_ids[] = (int) $product->get_parent_id();
			}

			++$updated;
		}

		// Sync variable parent price ranges after variation updates.
		$parent_ids = array_unique( $parent_ids );
		foreach ( $parent_ids as $parent_id ) {
			if ( class_exists( 'WC_Product_Variable' ) ) {
				WC_Product_Variable::sync( $parent_id );
			}
			wc_delete_product_transients( $parent_id );
		}

		if ( $updated > 0 ) {
			/**
			 * Fires after a bulk price/stock edit completes (used by Pro snapshot rollback).
			 *
			 * @param array $snapshot Pre-edit snapshot rows.
			 * @param int   $updated  Count of updated products.
			 */
			do_action( 'wpfh_bpe_after_bulk_apply', $snapshot, $updated );

			$nudge = WPFH_Bulk_Price_Editor::get_instance()->get_review_nudge();
			if ( $nudge ) {
				$nudge->record_success( 1 );
			}
		}

		return array(
			'updated' => $updated,
		);
	}

	/**
	 * Verify AJAX permission and nonce.
	 *
	 * @return void
	 */
	private function verify_ajax_request() {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to edit product prices.', 'forgehub-bulk-price-editor' ) ),
				403
			);
		}
		check_ajax_referer( 'wpfh_bpe_ajax_nonce', 'nonce' );
	}

	/**
	 * AJAX handler: Query filtered product list.
	 *
	 * @return void
	 */
	public function ajax_query_products() {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to edit product prices.', 'forgehub-bulk-price-editor' ) ),
				403
			);
		}
		check_ajax_referer( 'wpfh_bpe_ajax_nonce', 'nonce' );

		$filters = array(
			'category'           => isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : '',
			'stock_status'       => isset( $_POST['stock_status'] ) ? sanitize_key( wp_unslash( $_POST['stock_status'] ) ) : '',
			'product_type'       => isset( $_POST['product_type'] ) ? sanitize_key( wp_unslash( $_POST['product_type'] ) ) : '',
			'search'             => isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '',
			'page'               => isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 1,
			'per_page'           => isset( $_POST['per_page'] ) ? absint( $_POST['per_page'] ) : 50,
			'include_variations' => ! empty( $_POST['include_variations'] ) ? 1 : 0,
		);

		wp_send_json_success( $this->query_products( $filters ) );
	}

	/**
	 * Read and sanitize bulk rule parameters from POST.
	 *
	 * @return array
	 */
	private function read_post_rules() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce is verified by verify_ajax_request().
		$raw_ids     = isset( $_POST['product_ids'] ) && is_array( $_POST['product_ids'] ) ? array_map( 'absint', wp_unslash( $_POST['product_ids'] ) ) : array();
		$product_ids = array_values( array_filter( array_unique( $raw_ids ) ) );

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
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		return array( $product_ids, $rules );
	}

	/**
	 * AJAX handler: Dry-run change preview.
	 *
	 * @return void
	 */
	public function ajax_preview_changes() {
		$this->verify_ajax_request();

		list( $product_ids, $rules ) = $this->read_post_rules();
		if ( empty( $product_ids ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Please select at least one product to preview.', 'forgehub-bulk-price-editor' ) ),
				400
			);
		}

		$diffs         = $this->compute_preview( $product_ids, $rules );
		$changed_count = 0;
		foreach ( $diffs as $diff ) {
			if ( ! empty( $diff['changed'] ) ) {
				++$changed_count;
			}
		}

		wp_send_json_success(
			array(
				'diffs'         => $diffs,
				'changed_count' => $changed_count,
				'total_checked' => count( $diffs ),
			)
		);
	}

	/**
	 * AJAX handler: Apply bulk changes.
	 *
	 * @return void
	 */
	public function ajax_apply_changes() {
		$this->verify_ajax_request();

		list( $product_ids, $rules ) = $this->read_post_rules();
		if ( empty( $product_ids ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Please select at least one product to update.', 'forgehub-bulk-price-editor' ) ),
				400
			);
		}

		$diffs   = $this->compute_preview( $product_ids, $rules );
		$summary = $this->apply_diffs( $diffs );

		wp_send_json_success(
			array(
				'updated' => $summary['updated'],
				'message' => sprintf(
					/* translators: %d: number of updated products */
					_n(
						'Updated %d product successfully.',
						'Updated %d products successfully.',
						$summary['updated'],
						'forgehub-bulk-price-editor'
					),
					$summary['updated']
				),
			)
		);
	}
}
