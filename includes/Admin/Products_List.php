<?php
/**
 * Products list: "BOGO" column and "BOGO enabled" filter.
 *
 * @package SaleMint\BOGO\Admin
 */

namespace SaleMint\BOGO\Admin;

defined( 'ABSPATH' ) || exit;

use SaleMint\BOGO\Rule;

/**
 * Class Products_List
 */
class Products_List {

	/**
	 * Query var used by the "BOGO enabled" filter.
	 *
	 * @since 1.0.0
	 */
	const FILTER_VAR = 'salemint_bogo';

	/**
	 * Style handle of the Products list stylesheet.
	 *
	 * @since 1.0.0
	 */
	const STYLE_HANDLE = 'salemint-bogo-admin-products-list';

	/**
	 * Products_List constructor.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function __construct() {
		add_filter( 'manage_edit-product_columns', array( $this, 'add_column' ), 20 );
		add_action( 'manage_product_posts_custom_column', array( $this, 'render_column' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( $this, 'render_filter' ), 20 );
		add_action( 'pre_get_posts', array( $this, 'apply_filter' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_styles' ) );
	}

	/**
	 * Load the column stylesheet on the Products list only.
	 *
	 * @param string $hook_suffix Current admin page.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function enqueue_styles( $hook_suffix ) {
		global $typenow;

		if ( 'edit.php' === $hook_suffix && 'product' === $typenow ) {
			wp_enqueue_style( self::STYLE_HANDLE );
		}
	}

	/**
	 * URL of the Products list filtered to BOGO-enabled products.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function get_filtered_url() {
		return add_query_arg(
			array(
				'post_type'      => 'product',
				self::FILTER_VAR => 'enabled',
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * Add the "BOGO" column before the date column.
	 *
	 * @param array $columns Column headers.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public function add_column( $columns ) {
		$label   = __( 'BOGO', 'salemint-buy-one-get-one-for-woocommerce' );
		$updated = array();

		foreach ( $columns as $key => $title ) {
			if ( 'date' === $key ) {
				$updated['salemint_bogo'] = $label;
			}

			$updated[ $key ] = $title;
		}

		if ( ! isset( $updated['salemint_bogo'] ) ) {
			$updated['salemint_bogo'] = $label;
		}

		return $updated;
	}

	/**
	 * Print the column value: "Global", "Custom 2+1" or nothing, with
	 * "Scheduled from 1 Dec" or "Ended" after it for an offer outside its dates.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Product ID.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render_column( $column, $post_id ) {
		if ( 'salemint_bogo' !== $column ) {
			return;
		}

		$settings = Rule::get_product_settings( wc_get_product( $post_id ) );

		if ( ! $settings ) {
			return;
		}

		if ( 'custom' === $settings['qty_source'] ) {
			$label = sprintf(
				/* translators: 1: buy quantity, 2: free quantity. */
				__( 'Custom %1$d+%2$d', 'salemint-buy-one-get-one-for-woocommerce' ),
				$settings['buy_qty'],
				$settings['free_qty']
			);
		} else {
			$label = __( 'Global', 'salemint-buy-one-get-one-for-woocommerce' );
		}

		$schedule = $this->get_schedule_label( $settings );

		echo esc_html( $label );

		if ( '' !== $schedule ) {
			echo '<br /><small class="salemint-bogo-schedule">' . esc_html( $schedule ) . '</small>';
		}
	}

	/**
	 * Get the schedule label: "Scheduled from 1 Dec", "Ended", or empty
	 * while the offer is running.
	 *
	 * @param array $settings Product settings from `Rule::get_product_settings()`.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	private function get_schedule_label( $settings ) {
		$status = Rule::get_schedule_status( $settings );

		if ( Rule::SCHEDULE_ENDED === $status ) {
			return __( 'Ended', 'salemint-buy-one-get-one-for-woocommerce' );
		}

		if ( Rule::SCHEDULE_SCHEDULED !== $status ) {
			return '';
		}

		$start  = $settings['start'];
		$format = $start->format( 'Y' ) === current_datetime()->format( 'Y' ) ? 'j M' : 'j M Y';

		return sprintf(
			/* translators: %s: start date, e.g. "1 Dec". */
			__( 'Scheduled from %s', 'salemint-buy-one-get-one-for-woocommerce' ),
			wp_date( $format, $start->getTimestamp(), wp_timezone() )
		);
	}

	/**
	 * Print the "BOGO" filter dropdown above the Products list.
	 *
	 * @param string $post_type Current post type.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render_filter( $post_type ) {
		if ( 'product' !== $post_type ) {
			return;
		}

		$current = $this->get_current_filter();
		?>
		<select name="<?php echo esc_attr( self::FILTER_VAR ); ?>">
			<option value=""><?php esc_html_e( 'Filter by BOGO', 'salemint-buy-one-get-one-for-woocommerce' ); ?></option>
			<option value="enabled" <?php selected( $current, 'enabled' ); ?>><?php esc_html_e( 'BOGO enabled', 'salemint-buy-one-get-one-for-woocommerce' ); ?></option>
		</select>
		<?php
	}

	/**
	 * Limit the Products list to BOGO-enabled products when filtered.
	 *
	 * @param \WP_Query $query Current query.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function apply_filter( $query ) {
		if ( ! $query->is_main_query() || 'product' !== $query->get( 'post_type' ) ) {
			return;
		}

		global $pagenow;

		if ( 'edit.php' !== $pagenow || 'enabled' !== $this->get_current_filter() ) {
			return;
		}

		$meta_query = $query->get( 'meta_query' );

		if ( ! is_array( $meta_query ) ) {
			$meta_query = array();
		}

		$meta_query[] = array(
			'key'   => Rule::META_ENABLED,
			'value' => 'yes',
		);

		$query->set( 'meta_query', $meta_query ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
	}

	/**
	 * Get the current filter value from the request.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	protected function get_current_filter() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
		return isset( $_GET[ self::FILTER_VAR ] ) ? sanitize_key( wp_unslash( $_GET[ self::FILTER_VAR ] ) ) : '';
	}
}
