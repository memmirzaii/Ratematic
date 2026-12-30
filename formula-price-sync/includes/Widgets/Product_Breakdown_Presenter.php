<?php
/**
 * Product price breakdown adapter backed by the canonical pricing engine.
 *
 * @package FormulaPriceSync
 */

namespace FormulaPriceSync\Widgets;

use FormulaPriceSync\Engine\Calculator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolve a product's existing meta against a stored snapshot and Calculator.
 */
final class Product_Breakdown_Presenter {

	/**
	 * Calculate a breakdown without creating new meta or persistence contracts.
	 *
	 * @param array $meta  Normalized existing product meta values.
	 * @param array $rates Existing validated snapshot rates.
	 * @return array
	 */
	public static function calculate( array $meta, array $rates ): array {
		$source_type = isset( $meta['source_type'] ) ? sanitize_key( (string) $meta['source_type'] ) : '';
		$rate_key = self::resolve_rate_key( $source_type, $meta, $rates );

		if ( '' === $rate_key || ! isset( $rates[ $rate_key ] ) || ! is_numeric( $rates[ $rate_key ] ) ) {
			return self::error( 'invalid_source_rate' );
		}

		$source_rate = (float) $rates[ $rate_key ];
		if ( ! is_finite( $source_rate ) || $source_rate <= 0 ) {
			return self::error( 'invalid_source_rate' );
		}

		$base = self::number_or_default( $meta, 'base_foreign_price', 0.0 );
		$wage = self::number_or_default( $meta, 'wage_percent', 0.0 );
		$profit = self::number_or_default( $meta, 'profit_percent', 0.0 );
		$tax = self::number_or_default( $meta, 'tax_percent', Calculator::DEFAULT_TAX_PERCENT );
		$fixed_fee = self::number_or_default( $meta, 'fixed_fee', 0.0 );

		if ( null === $base || null === $wage || null === $profit || null === $tax || null === $fixed_fee ) {
			return self::error( 'invalid_product_meta' );
		}

		$calculator_meta = array(
			'source_type'        => $source_type,
			'weight'             => $base,
			'base_foreign_price' => $base,
			'wage_percent'       => $wage,
			'profit_percent'     => $profit,
			'tax_percent'        => $tax,
			'tax_mode'           => isset( $meta['tax_mode'] ) ? sanitize_key( (string) $meta['tax_mode'] ) : 'total',
			'fixed_fee'           => $fixed_fee,
			'rounding_rule'       => isset( $meta['rounding_rule'] ) ? sanitize_key( (string) $meta['rounding_rule'] ) : 'none',
			'custom_formula'      => isset( $meta['custom_formula'] ) ? (string) $meta['custom_formula'] : '',
		);

		$result = Calculator::calculate_price( $calculator_meta, $source_rate );
		$breakdown = isset( $result['breakdown'] ) && is_array( $result['breakdown'] ) ? $result['breakdown'] : array();
		$raw_value = (float) ( $breakdown['raw_gold'] ?? $breakdown['base_rial'] ?? 0.0 );
		if ( 'custom_formula' === $source_type && ! array_key_exists( 'raw_gold', $breakdown ) && ! array_key_exists( 'base_rial', $breakdown ) ) {
			$raw_value = max( 0.0, $base ) * $source_rate;
		}

		return array(
			'valid'         => empty( $breakdown['error'] ),
			'error'         => isset( $breakdown['error'] ) ? (string) $breakdown['error'] : '',
			'source_type'   => $source_type,
			'rate_key'      => $rate_key,
			'source_rate'   => $source_rate,
			'raw_value'     => $raw_value,
			'wage_amount'   => (float) ( $breakdown['wage_amount'] ?? 0.0 ),
			'profit_amount' => (float) ( $breakdown['profit_amount'] ?? 0.0 ),
			'tax_amount'    => (float) ( $breakdown['tax_amount'] ?? 0.0 ),
			'fixed_fee'     => (float) ( $breakdown['fixed_fee'] ?? 0.0 ),
			'final_price'   => (float) ( $result['final_price'] ?? 0.0 ),
			'breakdown'     => $breakdown,
		);
	}

	/**
	 * Resolve the existing snapshot field for the selected pricing mode.
	 *
	 * @param string $source_type Existing source type.
	 * @param array  $meta        Existing product meta.
	 * @param array  $rates       Existing snapshot rates.
	 * @return string
	 */
	private static function resolve_rate_key( string $source_type, array $meta, array $rates ): string {
		switch ( $source_type ) {
			case 'gold_18k':
				return 'gold_18k';
			case 'gold_24k':
				return 'gold_24k';
			case 'coin':
				return 'coin';
			case 'currency':
				$currency = isset( $meta['currency_code'] ) ? sanitize_key( (string) $meta['currency_code'] ) : 'usd';
				return in_array( $currency, array( 'usd', 'eur' ), true ) ? $currency : '';
			case 'custom_formula':
				if ( isset( $rates['gold_18k'] ) && is_numeric( $rates['gold_18k'] ) && (float) $rates['gold_18k'] > 0 ) {
					return 'gold_18k';
				}
				return isset( $rates['usd'] ) && is_numeric( $rates['usd'] ) && (float) $rates['usd'] > 0 ? 'usd' : '';
			default:
				return '';
		}
	}

	/**
	 * Read a finite numeric value while preserving safe defaults for empty meta.
	 *
	 * @param array  $meta    Meta map.
	 * @param string $key     Meta key.
	 * @param float  $default Default value.
	 * @return float|null
	 */
	private static function number_or_default( array $meta, string $key, float $default ): ?float {
		if ( ! array_key_exists( $key, $meta ) || '' === $meta[ $key ] || null === $meta[ $key ] ) {
			return $default;
		}
		if ( ! is_numeric( $meta[ $key ] ) ) {
			return null;
		}

		$value = (float) $meta[ $key ];
		return is_finite( $value ) ? $value : null;
	}

	/**
	 * Return a consistent safe error shape.
	 *
	 * @param string $code Error identifier.
	 * @return array
	 */
	private static function error( string $code ): array {
		return array(
			'valid'         => false,
			'error'         => $code,
			'source_type'   => '',
			'rate_key'      => '',
			'source_rate'   => 0.0,
			'raw_value'     => 0.0,
			'wage_amount'   => 0.0,
			'profit_amount' => 0.0,
			'tax_amount'    => 0.0,
			'fixed_fee'     => 0.0,
			'final_price'   => 0.0,
			'breakdown'     => array( 'error' => $code ),
		);
	}
}
