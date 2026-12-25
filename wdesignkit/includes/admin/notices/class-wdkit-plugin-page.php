<?php
/**
 * The file that defines the core plugin class
 *
 * A class definition that includes attributes and functions used across both the
 * public-facing side of the site and the admin area.
 *
 * @link       https://posimyth.com/
 * @since      1.0.0
 *
 * @package    Wdesignkit
 * @subpackage Wdesignkit/includes
 */

/**Exit if accessed directly.*/
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Wdkit_Plugin_Page' ) ) {

	/**
	 * Wdkit_Plugin_Page
	 *
	 * @since 1.0.0
	 */
	class Wdkit_Plugin_Page {

		/**
		 * Singleton instance variable.
		 *
		 * @var instance|null The single instance of the class.
		 */
		private static $instance;

		/**
		 * Singleton instance getter method.
		 *
		 * @since 1.0.0
		 *
		 * @return self The single instance of the class.
		 */
		public static function get_instance() {
			if ( ! isset( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		/**
		 * Initializes the core functionalities of the plugin for admin users with 'manage_options' capability.
		 *
		 * This constructor method checks if the current user is in the WordPress admin dashboard
		 * and has the capability to manage options. If these conditions are met, it adds specific
		 * filters to enhance the plugin's functionality in the admin area.
		 *
		 * @since 1.0.0
		 */
		public function __construct() {
			// Add a filter to include a settings link for the plugin in the WordPress plugins page.
			add_filter( 'plugin_action_links_' . WDKIT_PBNAME, array( $this, 'wdkit_settings_pro_link' ) );

			// Add a filter to include additional links/meta for the plugin on the WordPress plugins page.
			add_filter( 'plugin_row_meta', array( $this, 'wdkit_extra_links_plugin_row_meta' ), 10, 2 );

			// Runs after the plugins list is sorted and before it is printed.
			add_action( 'pre_current_active_plugins', array( $this, 'wdkit_pro_row_after_free' ) );
		}

		/**
		 * Plugins screen: show the Pro add-on right below this plugin.
		 *
		 * WordPress sorts by name, which puts "WDesignKit Pro" first.
		 *
		 * @since 2.9.0
		 *
		 * @return void
		 */
		public function wdkit_pro_row_after_free() {
			global $wp_list_table;

			$pro = 'wdesignkit-pro/wdesignkit-pro.php';

			if ( ! is_object( $wp_list_table ) || empty( $wp_list_table->items ) || ! is_array( $wp_list_table->items ) ) {
				return;
			}

			$files = array_keys( $wp_list_table->items );
			$from  = array_search( $pro, $files, true );
			$to    = array_search( WDKIT_PBNAME, $files, true );

			if ( false === $from || false === $to || $from > $to ) {
				return;
			}

			$sorted = array();

			foreach ( $wp_list_table->items as $file => $data ) {
				if ( $pro === $file ) {
					continue;
				}

				$sorted[ $file ] = $data;

				if ( WDKIT_PBNAME === $file ) {
					$sorted[ $pro ] = $wp_list_table->items[ $pro ];
				}
			}

			$wp_list_table->items = $sorted;
		}

		/**
		 * Generates additional links for the plugin on the plugins page.
		 *
		 * This function modifies the plugin's action links by adding custom links for 'Settings' and 'Need Help?'
		 * to the existing list of links displayed on the WordPress plugins page.
		 *
		 * @since 1.0.0
		 *
		 * @param string[] $links An array containing the existing links for the plugin.
		 * @return string[] An updated array with additional custom links.
		 */
		public function wdkit_settings_pro_link( $links ) {

			$settings    = sprintf( '<a href="%s">%s</a>', admin_url( 'admin.php?page=wdesign-kit#/settings' ), __( 'Settings', 'wdesignkit' ) );
			$upgrade_pro = sprintf( '<a href="%s" target="_blank" rel="noopener noreferrer" style="font-weight: bold;">%s</a>', esc_url( 'https://wdesignkit.com/pricing?utm_source=wpbackend&utm_medium=pluginpage&utm_campaign=admin' ), __( 'Upgrade PRO', 'wdesignkit' ) );
			$need_help   = sprintf( '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>', esc_url( 'https://store.posimyth.com/get-support-wdesignkit' ), __( 'Need Help?', 'wdesignkit' ) );

			$links = (array) $links;

			$hide_docs = \Wdkit_Extension_Api::brand()['hide_docs'];

			// Nothing to upgrade to when the add-on runs or its licence is already active.
			if ( ! $hide_docs && ! \Wdkit_Extension_Api::is_pro_active() && ! \Wdkit_Extension_Api::has_valid_licence() ) {
				$links[] = $upgrade_pro;
			}

			$links[] = $settings;

			if ( ! $hide_docs ) {
				$links[] = $need_help;
			}

			return $links;
		}

		/**
		 * Adds extra links/meta to the plugin's row on the WordPress plugins page.
		 *
		 * @since 1.0.0
		 *
		 * @param string $plugin_meta return full array.
		 * @param string $plugin_file check path.
		 * @return array An updated array containing additional custom links/meta.
		 */
		public function wdkit_extra_links_plugin_row_meta( $plugin_meta = array(), $plugin_file = '' ) {

			if ( strpos( $plugin_file, WDKIT_PBNAME ) !== false ) {
				$hide_docs = \Wdkit_Extension_Api::brand()['hide_docs'];

				if ( ! $hide_docs ) {
					$new_links = array(
						'official-Website' => '<a href="' . esc_url( 'https://wdesignkit.com/?utm_source=wpbackend&utm_medium=pluginpage&utm_campaign=admin' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Official Website', 'wdesignkit' ) . '</a>',
						'docs'             => '<a href="' . esc_url( 'https://learn.wdesignkit.com/?utm_source=wpbackend&utm_medium=pluginpage&utm_campaign=admin' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'docs', 'wdesignkit' ) . '</a>',
						'video-tutorials'  => '<a href="' . esc_url( 'https://www.youtube.com/c/POSIMYTHInnovations/?sub_confirmation=1' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Video Tutorials', 'wdesignkit' ) . '</a>',
						'join-community'   => '<a href="' . esc_url( 'https://www.facebook.com/groups/wdesignkit' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Join Community', 'wdesignkit' ) . '</a>',
						'whats-new?'       => '<a href="' . esc_url( 'https://roadmap.wdesignkit.com/updates' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( "What's New?", 'wdesignkit' ) . '</a>',
						'request-feature'  => '<a href="' . esc_url( 'https://roadmap.wdesignkit.com/boards/feature-requests' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Request Feature', 'wdesignkit' ) . '</a>',
						'rate-stars'       => '<a href="' . esc_url( 'https://wordpress.org/support/plugin/wdesignkit/reviews/?utm_source=wdesignkit-plugin&utm_medium=plugins_page&utm_campaign=wdesignkit_2_7_2#new-post' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Rate 5 Stars', 'wdesignkit' ) . '</a>',
					);

					$plugin_meta = array_merge( $plugin_meta, $new_links );
				}

				if ( $hide_docs ) {
					foreach ( $plugin_meta as $key => $meta ) {
						if ( stripos( $meta, 'View details' ) !== false ) {
							unset( $plugin_meta[ $key ] );
						}
					}
				}
			}

			return $plugin_meta;
		}
	}

	Wdkit_Plugin_Page::get_instance();
}
