<?php
/**
 * Exit if accessed directly.
 *
 * @link       https://posimyth.com/
 * @since      1.0.0
 *
 * @package    Wdesignkit
 * @subpackage Wdesignkit/includes/elementor
 * */

/**
 * Exit if accessed directly.
 * */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Wdkit_Elementor_Files_Load' ) ) {

	/**
	 * This class used for only elementor widget load
	 *
	 * @since 1.0.0
	 */
	class Wdkit_Elementor_Files_Load {
		/**
		 * Instance
		 *
		 * @since 1.0.0
		 * @access private
		 * @static
		 * @var \Elementor_Test_Addon\Plugin The single instance of the class.
		 */
		private static $instance = null;

		/**
		 * Instance
		 *
		 * Ensures only one instance of the class is loaded or can be loaded.
		 *
		 * @since 1.0.0
		 * @static
		 * @return \Elementor_Test_Addon\Plugin An instance of the class.
		 */
		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		/**
		 * Constructor
		 *
		 * Perform some compatibility checks to make sure basic requirements are meet.
		 * If all compatibility checks pass, initialize the functionality.
		 *
		 * @since 1.0.0
		 */
		public function __construct() {
			add_action( 'elementor/init', array( $this, 'wdkit_init' ) );
		}

		/**
		 * Initialize
		 *
		 * Load the addons functionality only after Elementor is initialized.
		 *
		 * Fired by `elementor/init` action hook.
		 *
		 * @since 1.0.0
		 */
		public function wdkit_init() {
			require_once WDKIT_INCLUDES . 'widget-load/elementor/wb-controller.php';

			$this->wdkit_register_categories();
			add_action( 'elementor/widgets/register', array( $this, 'wdkit_register_widgets' ) );
		}

		/**
		 *
		 * Add elementor widgets list
		 *
		 * @since 1.0.0
		 *
		 * @param string $widgets_manager elementor widget structure.
		 */
		public function wdkit_register_widgets( $widgets_manager ) {
			if ( ! defined( 'WDKIT_BUILDER_PATH' ) || ! function_exists( 'wdesignkit_get_widget_registry' ) ) {
				return false;
			}

			foreach ( wdesignkit_get_widget_registry( 'elementor' ) as $entry ) {
				if ( ! file_exists( $entry['file'] ) ) {
					continue;
				}

				if ( ! Wdkit_Extension_Api::should_load_entry( $entry, 'elementor' ) ) {
					continue;
				}

				// Containment: a widget that does not parse is skipped rather than taking
				// every page of the site to HTTP 500. Kept in the loader rather than folded
				// into wdesignkit_get_widget_registry(), because that list is cached until
				// the widget tree is mutated while this verdict has to follow the PHP
				// file's own mtime — an FTP edit changes parseability without changing the
				// registry. Cached on that mtime, so a steady-state request parses nothing.
				if ( ! Wdkit_Widget_Load_Files::wdkit_php_loadable( $entry['file'] ) ) {
					continue;
				}

				// A file can parse and still fail when it runs, for example when it uses a
				// class that does not exist. That skips the one widget, not the whole site.
				try {
					require_once $entry['file'];

					if ( class_exists( $entry['class'] ) ) {
						$widgets_manager->register( new $entry['class']() );
					} else {
						Wdkit_Widget_Load_Files::wdkit_report_missing_class( $entry['file'], $entry['class'] );
					}
				} catch ( \Throwable $error ) {
					Wdkit_Widget_Load_Files::wdkit_report_load_error( $entry['file'], $error );
				}
			}

			Wdkit_Extension_Api::widgets_registered( 'elementor', $widgets_manager );
		}

		/**
		 *
		 * Add elementor categories list
		 *
		 * @since 1.0.0
		 */
		public function wdkit_register_categories() {
			$elementor = \Elementor\Plugin::$instance;

			$category_list = get_option( 'wkit_builder' );

			if ( ! empty( $category_list ) ) {
				foreach ( $category_list as $value ) {
					$elementor->elements_manager->add_category(
						$value,
						array(
							'title' => esc_html( $value ),
							'icon'  => 'fa fa-plug',
						)
					);
				}
			}
		}
	}

	Wdkit_Elementor_Files_Load::instance();
}
