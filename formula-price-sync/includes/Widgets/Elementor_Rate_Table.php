<?php
/**
 * Optional Elementor registration for the rate table widget.
 *
 * @package FormulaPriceSync
 */

namespace FormulaPriceSync\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers frontend assets and the Elementor rate table when Elementor exists.
 */
final class Elementor_Rate_Table {

	/**
	 * Register the widget integration without making Elementor a hard dependency.
	 *
	 * @return void
	 */
	public static function init(): void {
		// Elementor may load its main classes after plugins_loaded on some
		// installations. Retry at Elementor's own initialization boundary
		// instead of silently abandoning widget registration.
		if ( ! class_exists( \Elementor\Plugin::class ) || ! class_exists( \Elementor\Widget_Base::class ) ) {
			add_action( 'elementor/init', array( __CLASS__, 'init' ), 20 );
			return;
		}

		if ( function_exists( 'wp_register_style' ) && defined( 'FPS_URL' ) ) {
			wp_register_style(
				'fps-frontend',
				FPS_URL . 'assets/css/frontend.css',
				array(),
				defined( 'FPS_VERSION' ) ? FPS_VERSION : null
			);
		}

		if ( did_action( 'elementor/widgets/register' ) ) {
			$plugin = \Elementor\Plugin::instance();
			if ( isset( $plugin->widgets_manager ) ) {
				self::register_widget( $plugin->widgets_manager );
			}
			return;
		}

		add_action( 'elementor/widgets/register', array( __CLASS__, 'register_widget' ) );
	}

	/**
	 * Register the widget only if it is not already registered.
	 *
	 * @param object $widgets_manager Elementor widgets manager.
	 * @return void
	 */
	public static function register_widget( $widgets_manager ): void {
		if ( ! is_object( $widgets_manager ) || ! method_exists( $widgets_manager, 'register' ) ) {
			return;
		}

		$registered = array();
		if ( method_exists( $widgets_manager, 'get_widget_types' ) ) {
			$types = $widgets_manager->get_widget_types();
			$registered = is_array( $types ) ? $types : array();
		}

		if ( ! isset( $registered['fps-rate-table'] ) && class_exists( Rate_Table_Widget::class ) ) {
			$widgets_manager->register( new Rate_Table_Widget() );
		}

		if ( ! isset( $registered['fps-calculator'] ) && class_exists( Calculator_Widget::class ) ) {
			$widgets_manager->register( new Calculator_Widget() );
		}
	}
}
