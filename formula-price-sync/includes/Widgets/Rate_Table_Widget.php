<?php
/**
 * Elementor widget for displaying an existing persisted rate snapshot.
 *
 * @package FormulaPriceSync
 */

namespace FormulaPriceSync\Widgets;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Widget_Base;
use FormulaPriceSync\API\Rate_Snapshot_Store;
use FormulaPriceSync\Queue\Action_Scheduler_Handler;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( Widget_Base::class ) ) {
	return;
}

/**
 * Renders rates from the latest queue-run snapshot without fetching providers.
 */
final class Rate_Table_Widget extends Widget_Base {

	/**
	 * Allowed snapshot rate keys and their labels.
	 *
	 * @var array<string,string>
	 */
	private const RATE_LABELS = array(
		'usd'      => 'دلار آمریکا',
		'eur'      => 'یورو',
		'gold_18k' => 'طلای ۱۸ عیار',
		'gold_24k' => 'طلای ۲۴ عیار',
		'coin'     => 'سکه امامی',
	);

	/**
	 * Elementor widget identifier.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'fps-rate-table';
	}

	/**
	 * Editor title.
	 *
	 * @return string
	 */
	public function get_title() {
		return esc_html__( 'جدول نرخ ارز و طلا', 'formula-price-sync' );
	}

	/**
	 * Editor icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-table';
	}

	/**
	 * Elementor category.
	 *
	 * @return array
	 */
	public function get_categories() {
		return array( 'general' );
	}

	/**
	 * Enqueued frontend stylesheet.
	 *
	 * @return array
	 */
	public function get_style_depends() {
		return array( 'fps-frontend' );
	}

	/**
	 * Configure content and style controls.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$this->start_controls_section(
			'content_section',
			array(
				'label' => esc_html__( 'محتوا', 'formula-price-sync' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'rates',
			array(
				'label'       => esc_html__( 'نرخ‌های قابل نمایش', 'formula-price-sync' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'options'     => self::RATE_LABELS,
				'default'     => array( 'usd', 'eur', 'gold_18k', 'coin' ),
				'label_block' => true,
			)
		);

		$this->add_control(
			'show_change',
			array(
				'label'        => esc_html__( 'نمایش درصد تغییر', 'formula-price-sync' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'بله', 'formula-price-sync' ),
				'label_off'    => esc_html__( 'خیر', 'formula-price-sync' ),
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'در صورت وجود دادهٔ تغییر در Snapshot، درصد تغییر نمایش داده می‌شود.', 'formula-price-sync' ),
			)
		);

		$this->add_control(
			'show_meta',
			array(
				'label'        => esc_html__( 'نمایش منبع و زمان به‌روزرسانی', 'formula-price-sync' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'بله', 'formula-price-sync' ),
				'label_off'    => esc_html__( 'خیر', 'formula-price-sync' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'theme',
			array(
				'label'   => esc_html__( 'قالب رنگی', 'formula-price-sync' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'light',
				'options' => array(
					'light' => esc_html__( 'روشن', 'formula-price-sync' ),
					'dark'  => esc_html__( 'تیره', 'formula-price-sync' ),
				),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'style_section',
			array(
				'label' => esc_html__( 'استایل', 'formula-price-sync' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'typography',
				'selector' => '{{WRAPPER}} .fps-rate-table',
			)
		);

		$this->add_responsive_control(
			'item_spacing',
			array(
				'label'      => esc_html__( 'فاصله بین ردیف‌ها', 'formula-price-sync' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 48,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 12,
				),
				'selectors'  => array(
					'{{WRAPPER}} .fps-rate-table__row + .fps-rate-table__row' => 'margin-top: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Render rates from the most recent queue-run snapshot.
	 *
	 * No provider is called from this method; it renders the latest saved snapshot.
	 *
	 * @return void
	 */
	protected function render() {
		$run_summary = Action_Scheduler_Handler::get_latest_run_health_summary();
		$snapshot_id = is_array( $run_summary ) ? (string) ( $run_summary['snapshot_id'] ?? '' ) : '';

		if ( ! preg_match( '/^fpss_[a-f0-9]{48}$/', $snapshot_id ) ) {
			$this->render_empty_message( __( 'هنوز نرخ معتبری برای نمایش ثبت نشده است.', 'formula-price-sync' ) );
			return;
		}

		$rates = Rate_Snapshot_Store::get_rates( $snapshot_id );
		if ( empty( $rates ) ) {
			$this->render_empty_message( __( 'Snapshot نرخ معتبر در دسترس نیست.', 'formula-price-sync' ) );
			return;
		}

		$settings = $this->get_settings_for_display();
		$selected = isset( $settings['rates'] ) && is_array( $settings['rates'] )
			? $settings['rates']
			: array( 'usd', 'eur', 'gold_18k', 'coin' );

		$theme_class = 'dark' === ( $settings['theme'] ?? 'light' )
			? ' fps-rate-table--dark'
			: '';

		echo '<div class="fps-rate-table' . esc_attr( $theme_class ) . '" dir="rtl">';
		$rendered = 0;

		foreach ( $selected as $rate_key ) {
			if (
				! is_string( $rate_key )
				|| ! isset( self::RATE_LABELS[ $rate_key ], $rates[ $rate_key ] )
				|| ! is_numeric( $rates[ $rate_key ] )
			) {
				continue;
			}

			echo '<div class="fps-rate-table__row">';
			echo '<span class="fps-rate-table__name">' . esc_html( self::RATE_LABELS[ $rate_key ] ) . '</span>';
			echo '<span class="fps-rate-table__value">' . esc_html( number_format_i18n( (float) $rates[ $rate_key ], 0 ) ) . '</span>';

			$change_key = $rate_key . '_change';
			if (
				'yes' === ( $settings['show_change'] ?? '' )
				&& isset( $rates[ $change_key ] )
				&& is_numeric( $rates[ $change_key ] )
			) {
				echo '<span class="fps-rate-table__change">' . esc_html( number_format_i18n( (float) $rates[ $change_key ], 2 ) ) . '%</span>';
			}

			echo '</div>';
			++$rendered;
		}

		if ( 0 === $rendered ) {
			echo '<p class="fps-rate-table__empty">' . esc_html__( 'برای نمایش، نرخ معتبری انتخاب نشده است.', 'formula-price-sync' ) . '</p>';
		}

		if ( 'yes' === ( $settings['show_meta'] ?? 'yes' ) ) {
			echo '<div class="fps-rate-table__meta">';
			echo '<span>' . esc_html__( 'منبع:', 'formula-price-sync' ) . ' ' . esc_html( (string) ( $rates['source'] ?? 'نامشخص' ) ) . '</span>';

			if ( ! empty( $rates['timestamp'] ) ) {
				$date_format = (string) get_option( 'date_format', 'Y-m-d' );
				$time_format = (string) get_option( 'time_format', 'H:i' );
				echo '<span>' . esc_html( wp_date( $date_format . ' ' . $time_format, (int) $rates['timestamp'] ) ) . '</span>';
			}
			echo '</div>';
		}

		echo '</div>';
	}

	/**
	 * Render a safe fallback when no public rate data may be shown.
	 *
	 * @param string $message Already translated message.
	 * @return void
	 */
	private function render_empty_message( string $message ): void {
		echo '<div class="fps-rate-table fps-rate-table--empty" dir="rtl">';
		echo esc_html( $message );
		echo '</div>';
	}
}
