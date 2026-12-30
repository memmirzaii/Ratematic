<?php
/**
 * Safe presentation adapter for the existing pricing calculator.
 *
 * @package FormulaPriceSync
 */

namespace FormulaPriceSync\Widgets;

use FormulaPriceSync\Engine\Calculator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Maps frontend inputs to the canonical calculator without duplicating formulas.
 */
final class Calculator_Presenter {

	/**
	 * Calculate a gold price using an existing rate snapshot.
	 *
	 * @param array $rates   Validated snapshot rates.
	 * @param array $input   User-configured calculator inputs.
	 * @return array
	 */
	public static function calculate( array $rates, array $input ): array {
		$rate_key = isset( $input['rate_key'] ) && is_string( $input['rate_key'] )
			? sanitize_key( $input['rate_key'] )
			: 'gold_18k';

		$source_types = array(
			'gold_18k' => 'gold_18k',
			'gold_24k' => 'gold_24k',
		);

		if ( ! isset( $source_types[ $rate_key ] ) ) {
			return self::error( 'unsupported_rate' );
		}

		if ( ! isset( $rates[ $rate_key ] ) || ! is_numeric( $rates[ $rate_key ] ) ) {
			return self::error( 'invalid_source_rate' );
		}

		$source_rate = (float) $rates[ $rate_key ];
		if ( ! is_finite( $source_rate ) || $source_rate <= 0 ) {
			return self::error( 'invalid_source_rate' );
		}

		$weight        = self::finite_input( $input, 'weight' );
		$wage_percent  = self::finite_input( $input, 'wage_percent' );
		$profit_percent = self::finite_input( $input, 'profit_percent' );

		if ( null === $weight || null === $wage_percent || null === $profit_percent ) {
			return self::error( 'invalid_input' );
		}

		$result = Calculator::calculate_price(
			array(
				'source_type'   => $source_types[ $rate_key ],
				'weight'        => $weight,
				'wage_percent'  => $wage_percent,
				'profit_percent' => $profit_percent,
				'tax_percent'   => Calculator::DEFAULT_TAX_PERCENT,
				'fixed_fee'     => 0,
			),
			$source_rate
		);

		$breakdown = isset( $result['breakdown'] ) && is_array( $result['breakdown'] )
			? $result['breakdown']
			: array();

		return array(
			'valid'       => empty( $breakdown['error'] ),
			'error'       => isset( $breakdown['error'] ) ? (string) $breakdown['error'] : '',
			'rate_key'    => $rate_key,
			'source_rate' => $source_rate,
			'weight'      => max( 0.0, $weight ),
			'raw_value'   => (float) ( $breakdown['raw_gold'] ?? 0.0 ),
			'wage_amount' => (float) ( $breakdown['wage_amount'] ?? 0.0 ),
			'profit_amount' => (float) ( $breakdown['profit_amount'] ?? 0.0 ),
			'final_price' => (float) ( $result['final_price'] ?? 0.0 ),
			'breakdown'   => $breakdown,
		);
	}

	/**
	 * Read one numeric input and reject non-numeric/non-finite values.
	 *
	 * Negative values are left to the canonical Calculator, which clamps
	 * percentages and weight to zero according to its existing contract.
	 *
	 * @param array  $input Input map.
	 * @param string $key   Input key.
	 * @return float|null
	 */
	private static function finite_input( array $input, string $key ): ?float {
		if ( ! array_key_exists( $key, $input ) || ! is_numeric( $input[ $key ] ) ) {
			return null;
		}

		$value = (float) $input[ $key ];
		return is_finite( $value ) ? $value : null;
	}

	/**
	 * Return a predictable safe error shape.
	 *
	 * @param string $code Error identifier.
	 * @return array
	 */
	private static function error( string $code ): array {
		return array(
			'valid'         => false,
			'error'         => $code,
			'rate_key'      => '',
			'source_rate'   => 0.0,
			'weight'        => 0.0,
			'raw_value'     => 0.0,
			'wage_amount'   => 0.0,
			'profit_amount' => 0.0,
			'final_price'   => 0.0,
			'breakdown'     => array( 'error' => $code ),
		);
	}
}
