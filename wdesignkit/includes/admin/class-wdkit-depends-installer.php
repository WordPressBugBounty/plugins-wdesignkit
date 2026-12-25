<?php
/**
 * The Plugin Installer Require of the Template.
 *
 * @link       https://posimyth.com/
 * @since      1.0.0
 *
 * @package    Wdesignkit
 */

/**Exit if accessed directly.*/
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Wdkit_Depends_Installer' ) ) {

	/**
	 * It is check plugin install or not when template import
	 *
	 * @since 1.0.0
	 */
	class Wdkit_Depends_Installer {
		/**
		 * Member Variable
		 *
		 * @var instance
		 */
		private static $instance;

		/**
		 *  Initiator
		 */
		public static function get_instance() {
			if ( ! isset( self::$instance ) ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		/**
		 * Initialize the class and set its properties.
		 *
		 * @since   1.0.0
		 */
		public function __construct() {
		}

		/**
		 * Plugins a WDesignKit template or kit may install or activate.
		 *
		 * Fixed list, keyed by WordPress.org slug (the plugin directory). A request can only
		 * pick from it; it can never name another plugin. Pro plugins are never downloaded,
		 * they are only activated when the user already installed them.
		 *
		 * @since 2.9.0
		 *
		 * @return string[] Plugin directory slugs.
		 */
		public static function allowed_plugins() {
			$allowed = array(
				'elementor',
				'elementor-pro',
				'the-plus-addons-for-elementor-page-builder',
				'theplus_elementor_addon',
				'the-plus-addons-for-block-editor',
				'the-plus-addons-for-block-editor-pro',
				'nexter-extension',
				'woocommerce',
				'contact-form-7',
				'sticky-header-effects-for-elementor',
				'advanced-custom-fields',
				'all-in-one-wp-security-and-firewall',
				'fluent-smtp',
				'seo-by-rank-math',
				'updraftplus',
				'wp-optimize',
			);

			/**
			 * Narrow the plugins WDesignKit may install or activate.
			 *
			 * Entries not in the default list are ignored, so this can only remove plugins.
			 *
			 * @param string[] $allowed Plugin directory slugs.
			 */
			$filtered = apply_filters( 'wdkit_allowed_dependency_plugins', $allowed );

			return array_values( array_intersect( $allowed, (array) $filtered ) );
		}

		/**
		 * Whether a plugin file (`dir/file.php`) belongs to an allowed dependency.
		 *
		 * @since 2.9.0
		 *
		 * @param string $plugin_file Plugin basename.
		 * @return bool
		 */
		public static function is_allowed_plugin_file( $plugin_file ) {
			$plugin_file = (string) $plugin_file;

			if ( '' === $plugin_file || 0 !== validate_file( $plugin_file ) || false === strpos( $plugin_file, '/' ) ) {
				return false;
			}

			$dir = strtok( $plugin_file, '/' );

			return in_array( $dir, self::allowed_plugins(), true );
		}

		/**
		 * Whether the current user may activate this plugin from a WDesignKit import.
		 *
		 * Activation is always for the current site only. On multisite a plugin marked
		 * "Network: true" can only be activated network wide, which WDesignKit never does,
		 * so it is refused and the user is told to ask a network admin.
		 *
		 * @since 2.9.0
		 *
		 * @param string $plugin_file Plugin basename.
		 * @return true|WP_Error
		 */
		public static function can_activate( $plugin_file ) {
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			if ( ! self::is_allowed_plugin_file( $plugin_file ) ) {
				return new WP_Error( 'wdkit_plugin_not_allowed', __( 'This plugin cannot be activated from WDesignKit.', 'wdesignkit' ) );
			}

			$installed = get_plugins();
			if ( ! isset( $installed[ $plugin_file ] ) ) {
				return new WP_Error( 'wdkit_plugin_missing', __( 'Plugin not installed.', 'wdesignkit' ) );
			}

			if ( ! current_user_can( 'activate_plugin', $plugin_file ) ) {
				return new WP_Error( 'wdkit_cannot_activate', __( 'You do not have permission to activate plugins on this site.', 'wdesignkit' ) );
			}

			if ( is_multisite() && is_network_only_plugin( $plugin_file ) ) {
				return new WP_Error( 'wdkit_network_only_plugin', __( 'This plugin can only be activated by a network administrator.', 'wdesignkit' ) );
			}

			return true;
		}

		/**
		 * Install Plugin For Template
		 *
		 * @since   1.0.0
		 *
		 * @param string $plugin_data this vlaue is plugin slug.
		 */
		public function wdkit_install_plugin( $plugin_data ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
			include_once ABSPATH . 'wp-admin/includes/plugin-install.php';

			$plugin_data = is_array( $plugin_data ) ? $plugin_data : array();
			$original    = isset( $plugin_data['original_slug'] ) ? sanitize_key( (string) $plugin_data['original_slug'] ) : '';
			$plugin_file = isset( $plugin_data['plugin_slug'] ) ? (string) $plugin_data['plugin_slug'] : '';

			// Only plugins from the fixed list, and the file must live in that plugin's folder.
			if ( ! in_array( $original, self::allowed_plugins(), true ) || 0 !== strpos( $plugin_file, $original . '/' ) || ! self::is_allowed_plugin_file( $plugin_file ) ) {
				return array(
					'p_id'    => ! empty( $plugin_data['p_id'] ) ? $plugin_data['p_id'] : '',
					'success' => false,
					'status'  => 'not_allowed',
					'message' => __( 'This plugin cannot be installed from WDesignKit.', 'wdesignkit' ),
				);
			}

			$plugin_data['original_slug'] = $original;
			$plugin_data['plugin_slug']   = $plugin_file;

			$all_plugins = get_plugins();
			$installed   = isset( $all_plugins[ $plugin_file ] );

			if ( isset( $plugin_data['freepro'] ) && 1 === (int) $plugin_data['freepro'] ) {
				if ( ! $installed ) {
					return array(
						'p_id'    => ! empty( $plugin_data['p_id'] ) ? $plugin_data['p_id'] : '',
						'success' => false,
						'status'  => 'pro_plugin',
						'message' => __( 'Pro Plugin', 'wdesignkit' ),
					);
				}
			}

			if ( $installed ) {
				$activate_status = $this->wdkit_activate_plugin( $plugin_data['plugin_slug'] );

				if ( is_wp_error( $activate_status ) ) {
					return array(
						'p_id'    => ! empty( $plugin_data['p_id'] ) ? $plugin_data['p_id'] : '',
						'success' => false,
						'status'  => $activate_status->get_error_code(),
						'message' => $activate_status->get_error_message(),
					);
				}

				$status = array(
					'p_id'    => ! empty( $plugin_data['p_id'] ) ? $plugin_data['p_id'] : '',
					'success' => true,
					'status'  => 'active',
				);
			} else {
				$status = array(
					'p_id'    => !empty( $plugin_data['p_id'] ) ? $plugin_data['p_id'] : '',
					'success' => false,
				);

				/* The AJAX gate only checks manage_options. A multisite sub-site admin holds
				 * that but not install_plugins, and DISALLOW_FILE_MODS is enforced only through
				 * this capability, so check it as the import runner and dependencies ability do. */
				if ( ! current_user_can( 'install_plugins' ) ) {
					$status['status']  = 'missing_install_plugins_capability';
					$status['message'] = __( 'You do not have permission to install plugins on this site.', 'wdesignkit' );

					return $status;
				}

				$plugin_api = plugins_api(
					'plugin_information',
					array(
						'slug'   => sanitize_key( wp_unslash( $plugin_data['original_slug'] ) ),
						'fields' => array(
							'sections' => false,
						),
					)
				);

				if ( is_wp_error( $plugin_api ) ) {
					$status['message'] = $plugin_api->get_error_message();
					return $status;
				}

				$status['plugin_name'] = $plugin_api->name;

				$skin     = new WP_Ajax_Upgrader_Skin();
				$upgrader = new Plugin_Upgrader( $skin );
				$result   = $upgrader->install( $plugin_api->download_link );
				if ( is_wp_error( $result ) ) {
					$status['status']  = $result->get_error_code();
					$status['message'] = $result->get_error_message();

					return $status;
				} elseif ( is_wp_error( $skin->result ) ) {
					$status['status']  = $skin->result->get_error_code();
					$status['message'] = $skin->result->get_error_message();

					return $status;
				} elseif ( $skin->get_errors()->has_errors() ) {
					$status['message'] = $skin->get_error_messages();

					return $status;
				} elseif ( is_null( $result ) ) {
					global $wp_filesystem;

					$status['status']  = 'unable_to_connect_to_filesystem';
					$status['message'] = __( 'Unable to connect to the filesystem. Please confirm your credentials.', 'wdesignkit' );

					if ( $wp_filesystem instanceof \WP_Filesystem_Base && is_wp_error( $wp_filesystem->errors ) && $wp_filesystem->errors->has_errors() ) {
						$status['message'] = esc_html( $wp_filesystem->errors->get_error_message() );
					}

					return $status;
				}

				$install_status  = install_plugin_install_status( $plugin_api );
				$activate_status = $this->wdkit_activate_plugin( $install_status['file'] );
			}

			if ( $activate_status && ! is_wp_error( $activate_status ) ) {
				$status['success'] = true;
				$status['status']  = 'active';
			}

			$status['slug'] = $plugin_data['original_slug'];

			return $status;
		}

		/**
		 * Active Plugin For Template
		 *
		 * @since   1.0.0
		 *
		 * @param string $plugin_file this vlaue is plugin slug.
		 */
		private function wdkit_activate_plugin( $plugin_file ) {

			$allowed = self::can_activate( $plugin_file );
			if ( is_wp_error( $allowed ) ) {
				return $allowed;
			}

			if ( is_plugin_inactive( $plugin_file ) ) {
				// Current site only: never network wide.
				$result = activate_plugin( $plugin_file, '', false );

				if ( is_wp_error( $result ) ) {
					return $result;
				} else {
					return true;
				}
			}

			return false;
		}
	}

	Wdkit_Depends_Installer::get_instance();
}