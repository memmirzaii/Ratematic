<?php
/**
 * Public product price breakdown shortcode.
 *
 * @package FormulaPriceSync
 */

namespace FormulaPriceSync\Widgets;

use FormulaPriceSync\API\Rate_Snapshot_Store;
use FormulaPriceSync\Queue\Action_Scheduler_Handler;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Displays a product breakdown without creating new meta or persistence keys.
 */
final class Product_Price_Breakdown {

	/**
	 * Register the public shortcode.
	 *
	 * @return void
	 */
	public static function init(): void {
		if ( function_exists( 'add_shortcode' ) ) {
			add_shortcode( 'ratematic_price_breakdown', array( __CLASS__, 'render_shortcode' ) );
		}
	}

	/**
	 * Resolve which components may be exposed publicly.
	 *
	 * Sensitive business components are hidden unless explicitly enabled.
	 *
	 * @param array $attributes Shortcode attributes.
	 * @return array<string,bool>
	 */
	public static function visibility_options( array $attributes ): array {
		$defaults = array(
			'show_raw'       => 'yes',
			'show_wage'      => 'no',
			'show_profit'    => 'no',
			'show_tax'       => 'no',
			'show_fixed_fee' => 'no',
			'show_final'     => 'yes',
			'show_rate'      => 'yes',
		);

		$options = array();
		foreach ( $defaults as $key => $default ) {
			$value = isset( $attributes[ $key ] ) ? strtolower( (string) $attributes[ $key ] ) : $default;
			$options[ $key ] = 'yes' === $value;
		}
		return $options;
	}

	/**
	 * Render the shortcode in a simple-product context.
	 *
	 * Variable products are intentionally unsupported in this version because
	 * their per-variation meta/rate behavior needs a dedicated explicit contract.
	 *
	 * @param array|string $attributes Shortcode attributes.
	 * @return string
	 */
	public static function render_shortcode( $attributes = array() ): string {
		if ( function_exists( 'wp_enqueue_style' ) && defined( 'FPS_URL' ) && defined( 'FPS_VERSION' ) ) {
			wp_enqueue_style( 'fps-frontend', FPS_URL . 'assets/css/frontend.css', array(), FPS_VERSION );
		}

		$attributes = is_array( $attributes ) ? $attributes : array();
		$visibility = self::visibility_options( $attributes );
		$product_id = self::current_product_id();

		if ( $product_id <= 0 || ! function_exists( 'get_post_type' ) || 'product' !== get_post_type( $product_id ) ) {
			return '';
		}

		if ( ! function_exists( 'wc_get_product' ) ) {
			return '';
		}
		$product = wc_get_product( $product_id );
		if ( ! is_object( $product ) ) {
			return '';
		}

		if ( method_exists( $product, 'is_type' ) && ! $product->is_type( 'simple' ) ) {
			return self::message( __( 'تفکیک قیمت در این نسخه فقط برای محصولات ساده فعال است.', 'formula-price-sync' ) );
		}

		if ( 'yes' !== (string) get_post_meta( $product_id, '_fps_enable', true ) ) {
			return '';
		}

		$summary = Action_Scheduler_Handler::get_latest_run_health_summary();
		$snapshot_id = is_array( $summary ) ? (string) ( $summary['snapshot_id'] ?? '' ) : '';
		if ( ! preg_match( '/^fpss_[a-f0-9]{48}$/', $snapshot_id ) ) {
			return self::message( __( 'نرخ ذخیره‌شده‌ای برای محاسبه در دسترس نیست.', 'formula-price-sync' ) );
		}

		$rates = Rate_Snapshot_Store::get_rates( $snapshot_id );
		if ( empty( $rates ) ) {
			return self::message( __( 'Snapshot نرخ معتبر نیست؛ بعداً دوباره تلاش کنید.', 'formula-price-sync' ) );
		}

		$meta = array(
			'source_type'        => get_post_meta( $product_id, '_fps_source_type', true ),
			'currency_code'      => get_post_meta( $product_id, '_fps_currency_code', true ),
			'base_foreign_price' => get_post_meta( $product_id, '_fps_base_foreign_price', true ),
			'wage_percent'       => get_post_meta( $product_id, '_fps_wage_percent', true ),
			'profit_percent'     => get_post_meta( $product_id, '_fps_profit_percent', true ),
			'tax_percent'        => metadata_exists( 'post', $product_id, '_fps_tax_percent' ) ? (float) get_post_meta( $product_id, '_fps_tax_percent', true ) : 9,
			'tax_mode'           => get_post_meta( $product_id, '_fps_tax_mode', true ),
			'fixed_fee'          => get_post_meta( $product_id, '_fps_fixed_fee', true ),
			'rounding_rule'       => get_post_meta( $product_id, '_fps_rounding_rule', true ),
			'custom_formula'      => get_post_meta( $product_id, '_fps_custom_formula', true ),
		);

		$result = Product_Breakdown_Presenter::calculate( $meta, $rates );
		if ( empty( $result['valid'] ) ) {
			return self::message( __( 'اطلاعات محصول یا نرخ مبنا برای محاسبه معتبر نیست.', 'formula-price-sync' ) );
		}

		$output = '<section class="fps-price-breakdown" dir="rtl">';
		if ( $visibility['show_rate'] ) {
			$output .= '<div class="fps-price-breakdown__rate"><span>' . esc_html__( 'نرخ مبنا', 'formula-price-sync' ) . '</span><strong>' . esc_html( number_format_i18n( $result['source_rate'], 0 ) ) . ' ' . esc_html__( 'ریال', 'formula-price-sync' ) . '</strong></div>';
			if ( ! empty( $rates['timestamp'] ) ) {
				$output .= '<p class="fps-price-breakdown__updated">' . esc_html__( 'آخرین به‌روزرسانی:', 'formula-price-sync' ) . ' ' . esc_html( wp_date( get_option( 'date_format', 'Y-m-d' ) . ' ' . get_option( 'time_format', 'H:i' ), (int) $rates['timestamp'] ) ) . '</p>';
			}
		}

		$output .= '<dl class="fps-price-breakdown__items">';
		if ( $visibility['show_raw'] ) {
			$output .= self::amount_row( __( 'ارزش خام', 'formula-price-sync' ), $result['raw_value'] );
		}
		if ( $visibility['show_wage'] && array_key_exists( 'wage_amount', $result['breakdown'] ) ) {
			$output .= self::amount_row( __( 'اجرت', 'formula-price-sync' ), $result['wage_amount'] );
		}
		if ( $visibility['show_profit'] && array_key_exists( 'profit_amount', $result['breakdown'] ) ) {
			$output .= self::amount_row( __( 'سود', 'formula-price-sync' ), $result['profit_amount'] );
		}
		if ( $visibility['show_tax'] && array_key_exists( 'tax_amount', $result['breakdown'] ) ) {
			$output .= self::amount_row( __( 'مالیات', 'formula-price-sync' ), $result['tax_amount'] );
		}
		if ( $visibility['show_fixed_fee'] && array_key_exists( 'fixed_fee', $result['breakdown'] ) ) {
			$output .= self::amount_row( __( 'هزینه ثابت', 'formula-price-sync' ), $result['fixed_fee'] );
		}
		$output .= '</dl>';

		if ( $visibility['show_final'] ) {
			$output .= '<div class="fps-price-breakdown__final"><span>' . esc_html__( 'قیمت نهایی', 'formula-price-sync' ) . '</span><strong>' . esc_html( number_format_i18n( $result['final_price'], 0 ) ) . ' ' . esc_html__( 'ریال', 'formula-price-sync' ) . '</strong></div>';
		}
		$output .= '</section>';

		return $output;
	}

	/**
	 * Resolve the current post ID without assuming a global post exists.
	 *
	 * @return int
	 */
	private static function current_product_id(): int {
		if ( function_exists( 'get_the_ID' ) ) {
			return absint( get_the_ID() );
		}
		if ( isset( $GLOBALS['post']->ID ) ) {
			return absint( $GLOBALS['post']->ID );
		}
		return 0;
	}

	/**
	 * Render a labeled amount.
	 *
	 * @param string $label Label.
	 * @param float  $value Amount in Rial.
	 * @return string
	 */
	private static function amount_row( string $label, float $value ): string {
		return '<div class="fps-price-breakdown__row"><dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( number_format_i18n( $value, 0 ) ) . ' ' . esc_html__( 'ریال', 'formula-price-sync' ) . '</dd></div>';
	}

	/**
	 * Render a safe fallback message.
	 *
	 * @param string $message Message.
	 * @return string
	 */
	private static function message( string $message ): string {
		return '<div class="fps-price-breakdown fps-price-breakdown--empty" dir="rtl">' . esc_html( $message ) . '</div>';
	}
}
