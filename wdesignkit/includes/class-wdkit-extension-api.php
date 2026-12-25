<?php
/**
 * Extension API: the contract between WDesignKit and add-on plugins.
 *
 * WDesignKit ships on WordPress.org with every feature it contains fully
 * available. Optional add-ons (for example a separately distributed
 * "WDesignKit Pro") extend it only through the hooks documented here. Nothing
 * in this plugin is locked behind an add-on: this file only exposes extension
 * points, reports what is installed, and warns when versions do not match.
 *
 * PHP hooks
 * ---------
 * - action `wdkit_loaded( string $version, int $api_version )`
 *       Fired once every WDesignKit dependency is loaded. Add-ons bootstrap here.
 * - filter `wdkit_load_widget_entry( bool $load, array $entry, string $builder )`
 *       Whether WDesignKit itself loads a widget registry entry. `$entry` has
 *       `file`, `class`, `widget_id` and `editor` ('html' or 'php').
 * - action `wdkit_widgets_registered( string $builder, mixed $manager )`
 *       Fired after WDesignKit registered its widgets for a builder, so an add-on
 *       can register the entries it took over. `$manager` is the Elementor widgets
 *       manager for Elementor and null for the other builders.
 * - filter `wdkit_ability_files( string[] $files )`
 *       Ability definition files loaded on `wp_abilities_api_init`.
 * - filter `wdkit_extension_request_handlers( array $handlers )`
 *       Map of extra `get_wdesignkit` AJAX request types to callables. Built-in
 *       types always win. The nonce and the manage_options check run before any
 *       handler, exactly as for built-in types.
 * - filter `wdkit_app_script_dependencies( string[] $deps )`
 *       Script handles the admin app depends on, so an add-on's script that
 *       registers JS filters runs before the app renders.
 * - filter `wdkit_extension_localize_data( array $data )`
 *       Data exposed to the admin app as `wdkitData.extension_api`.
 * - filter `wdkit_branding( array $brand )`
 *       Product name, logo and link switches WDesignKit shows. See brand().
 *
 * - filter `wdkit_authored_widget_files( null|array|WP_Error $files, object $request, string $existing_json, string $builder )`
 *       WDesignKit generates every widget file itself and refuses to save a widget
 *       that carries author-written PHP. An add-on that takes responsibility for
 *       such widgets returns the files to write (php, js, css, index) or a WP_Error.
 * - filter `wdkit_authored_definition_files( null|array|WP_Error $files, string $builder, array $widget, array $args )`
 *       The same for a widget that arrives as a definition (import, pull and
 *       download abilities) instead of a Widget Builder save.
 * - filter `wdkit_site_licensed( bool $licensed )`
 *       Whether the licence is active on this site. Only decides what the admin app shows.
 * - action `wdkit_cloud_login()`
 *       Fired after a successful WDesignKit cloud sign-in.
 * - action `wdkit_licence_synced( array $licence )`
 *       Fired after the licence record received from the WDesignKit cloud was
 *       stored. `$licence` is the record exactly as stored.
 *
 * JS hooks (`wp.hooks`; full signatures in src/helper/extension-api.js)
 * --------------------------------------------------------------------
 * - filter `wdkit.widgetBuilder.editorTypes`     editor types offered when creating a widget.
 * - filter `wdkit.widgetBuilder.widgetMenuItems` extra items in a widget card menu.
 * - filter `wdkit.widgetBuilder.editorPanes`     extra code panes in the Widget Builder.
 * - filter `wdkit.widgetBuilder.authoredRender`  render body for a widget built by an add-on pane.
 * - action `wdkit.widgetBuilder.replaceInCode`   a control was removed or renamed.
 * - filter `wdkit.settings.cards`                extra cards on the Settings screen.
 * - `window.wdkitBuilderApi`                     versioned builder API on the widget list screen.
 *
 * @package wdesignkit
 * @since   2.9.0
 */

/** If this file is called directly, abort. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Wdkit_Extension_Api' ) ) {

	/**
	 * Extension API for WDesignKit add-ons.
	 *
	 * @since 2.9.0
	 */
	final class Wdkit_Extension_Api {

		/**
		 * Version of the hook contract above. Bumped only when a hook changes in a
		 * way an add-on has to know about. Adding a new hook does not bump it.
		 */
		const API_VERSION = 1;

		/**
		 * Oldest WDesignKit Pro release that understands this API.
		 */
		const MIN_PRO_VERSION = '1.0.0';

		/**
		 * Where customers download WDesignKit Pro: their POSIMYTH store account.
		 */
		const PRO_DOWNLOAD_URL = 'https://store.posimyth.com/login/?utm_source=wpbackend&utm_medium=admin&utm_campaign=proaddon';

		/**
		 * Editor modes a widget can be built in.
		 */
		const EDITOR_HTML = 'html';
		const EDITOR_PHP  = 'php';

		/**
		 * Wire up the hooks this class owns. Called once from the plugin bootstrap.
		 *
		 * @since 2.9.0
		 *
		 * @return void
		 */
		public static function init() {
			add_action( 'admin_notices', array( __CLASS__, 'compatibility_notice' ) );
			add_action( 'network_admin_notices', array( __CLASS__, 'compatibility_notice' ) );
			add_action( 'admin_notices', array( __CLASS__, 'php_widgets_notice' ) );
			add_action( 'admin_notices', array( __CLASS__, 'pro_missing_notice' ) );
			add_action( 'wp_ajax_wdkit_dismiss_php_widgets_notice', array( __CLASS__, 'dismiss_php_widgets_notice' ) );
		}

		/**
		 * Announce that WDesignKit is fully loaded.
		 *
		 * @since 2.9.0
		 *
		 * @return void
		 */
		public static function fire_loaded() {
			if ( did_action( 'wdkit_loaded' ) ) {
				return;
			}

			do_action( 'wdkit_loaded', WDKIT_VERSION, self::API_VERSION );
		}

		/**
		 * Whether a WDesignKit Pro add-on is active.
		 *
		 * Used only for version checks and messaging. No WDesignKit feature is
		 * enabled or disabled by this.
		 *
		 * @since 2.9.0
		 *
		 * @return bool
		 */
		public static function is_pro_active() {
			return defined( 'WDKIT_PRO_VERSION' );
		}

		/**
		 * Whether the stored licence record says the WDesignKit licence is valid.
		 *
		 * Used only to tell a licence holder where to get the add-on.
		 *
		 * @since 2.9.0
		 *
		 * @return bool
		 */
		public static function has_valid_licence() {
			$licence = get_option( 'wdkit_licence_data', array() );

			if ( ! is_array( $licence ) || empty( $licence['success'] ) || ! isset( $licence['license'] ) || 'valid' !== $licence['license'] ) {
				return false;
			}

			$expires = isset( $licence['expires'] ) && is_scalar( $licence['expires'] ) ? trim( (string) $licence['expires'] ) : '';
			$expires = '' === $expires || 'lifetime' === strtolower( $expires ) ? false : strtotime( $expires );

			return false === $expires || $expires >= time();
		}

		/**
		 * Whether the licence is active on this site, for the admin app.
		 *
		 * Sent with the account data, so the screens do not have to work it out from the record of
		 * the signed-in account: the site's licence can belong to another account.
		 *
		 * @since 2.9.0
		 *
		 * @return bool
		 */
		public static function is_site_licensed() {
			/** Filters whether the licence is active on this site. */
			return (bool) apply_filters( 'wdkit_site_licensed', self::has_valid_licence() );
		}

		/**
		 * How the current user can get the add-on running, when a licence is active
		 * but the add-on is not.
		 *
		 * @since 2.9.0
		 *
		 * @return array installed (bool), url (string, not escaped) and label.
		 */
		public static function pro_setup() {
			$file = 'wdesignkit-pro/wdesignkit-pro.php';

			if ( ! file_exists( WP_PLUGIN_DIR . '/' . $file ) ) {
				return array(
					'installed' => false,
					'url'       => self::PRO_DOWNLOAD_URL,
					'label'     => __( 'Download it from your POSIMYTH account', 'wdesignkit' ),
				);
			}

			$url = '';

			if ( current_user_can( 'activate_plugin', $file ) ) {
				$url = add_query_arg(
					array(
						'action'   => 'activate',
						'plugin'   => rawurlencode( $file ),
						'_wpnonce' => wp_create_nonce( 'activate-plugin_' . $file ),
					),
					self_admin_url( 'plugins.php' )
				);
			}

			return array(
				'installed' => true,
				'url'       => $url,
				'label'     => __( 'Activate the add-on', 'wdesignkit' ),
			);
		}

		/**
		 * Text shown to a licence holder whose add-on is not running.
		 *
		 * @since 2.9.0
		 *
		 * @param bool $installed Whether the add-on is installed.
		 * @return string
		 */
		private static function pro_missing_text( $installed ) {
			$brand = self::brand();
			$name  = $brand['is_rebranded'] ? $brand['plugin_name'] : 'WDesignKit';

			if ( $installed ) {
				/* translators: %s: plugin name. */
				return sprintf( __( 'Your %s Pro licence is active, but the Pro add-on is not. Pro features stay off until you activate it.', 'wdesignkit' ), $name );
			}

			/* translators: %s: plugin name. */
			return sprintf( __( 'Your %s Pro licence is active, but the Pro add-on is not installed. Pro features stay off until you install and activate it.', 'wdesignkit' ), $name );
		}

		/**
		 * Plugins screen: tell a licence holder that the add-on is missing. WDesignKit's
		 * own screens show the same message inside the app.
		 *
		 * @since 2.9.0
		 *
		 * @return void
		 */
		public static function pro_missing_notice() {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

			if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'manage_options' ) ) {
				return;
			}

			if ( self::is_pro_active() || ! self::has_valid_licence() || self::brand()['hide_licence_tab'] ) {
				return;
			}

			$setup = self::pro_setup();
			$link  = '' === $setup['url'] ? '' : sprintf(
				' <a href="%1$s"%2$s>%3$s</a>',
				esc_url( $setup['url'] ),
				$setup['installed'] ? '' : ' target="_blank" rel="noopener noreferrer"',
				esc_html( $setup['label'] )
			);

			echo '<div class="notice notice-warning wdkit-own-notice"><p>' . esc_html( self::pro_missing_text( $setup['installed'] ) ) . wp_kses_post( $link ) . '</p></div>';
		}

		/**
		 * Active WDesignKit Pro version, or an empty string.
		 *
		 * @since 2.9.0
		 *
		 * @return string
		 */
		public static function pro_version() {
			if ( ! self::is_pro_active() ) {
				return '';
			}

			$version = (string) constant( 'WDKIT_PRO_VERSION' );

			return preg_match( '/^\d+(\.\d+){0,3}([.-][0-9A-Za-z.-]+)?$/', $version ) ? $version : '';
		}

		/**
		 * API version the active add-on was built against (defaults to 1).
		 *
		 * @since 2.9.0
		 *
		 * @return int
		 */
		public static function pro_required_api() {
			return defined( 'WDKIT_PRO_REQUIRES_API' ) ? absint( constant( 'WDKIT_PRO_REQUIRES_API' ) ) : 1;
		}

		/**
		 * Compatibility problem between this plugin and the active add-on.
		 *
		 * @since 2.9.0
		 *
		 * @return string '' when compatible, 'pro_outdated' or 'free_outdated' otherwise.
		 */
		public static function compatibility_problem() {
			if ( ! self::is_pro_active() ) {
				return '';
			}

			$pro_version = self::pro_version();

			if ( '' === $pro_version || version_compare( $pro_version, self::MIN_PRO_VERSION, '<' ) ) {
				return 'pro_outdated';
			}

			if ( self::pro_required_api() > self::API_VERSION ) {
				return 'free_outdated';
			}

			return '';
		}

		/**
		 * Explain a version mismatch, on the Plugins screen and WDesignKit's own screen only.
		 *
		 * @since 2.9.0
		 *
		 * @return void
		 */
		public static function compatibility_notice() {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}

			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			$ids    = array( 'plugins', 'plugins-network', 'toplevel_page_wdesign-kit' );

			if ( ! $screen || ! in_array( $screen->id, $ids, true ) ) {
				return;
			}

			$problem = self::compatibility_problem();
			$link    = '';

			if ( 'pro_outdated' === $problem ) {
				// Not for a white label's client, nor for a sub-site admin, who cannot upload plugins.
				$no_link = self::brand()['hide_licence_tab'] || ( is_multisite() && ! current_user_can( 'manage_network_plugins' ) );
				$link    = $no_link ? '' : sprintf(
					' <a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
					esc_url( self::PRO_DOWNLOAD_URL ),
					esc_html__( 'Download it from your POSIMYTH account', 'wdesignkit' )
				);
				$message = sprintf(
					/* translators: %s: minimum WDesignKit Pro version. */
					__( 'WDesignKit Pro is out of date for this version of WDesignKit. Update WDesignKit Pro to %s or later. Your widgets and settings are kept.', 'wdesignkit' ),
					self::MIN_PRO_VERSION
				);
			} elseif ( 'free_outdated' === $problem ) {
				$message = __( 'WDesignKit Pro needs a newer version of WDesignKit. Update WDesignKit from the Plugins screen. Your widgets and settings are kept.', 'wdesignkit' );
			} else {
				return;
			}

			printf(
				'<div class="notice notice-warning wdkit-own-notice"><p>%1$s%2$s</p></div>',
				esc_html( $message ),
				$link // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			);
		}

		/**
		 * Editor mode stored in a widget's JSON definition.
		 *
		 * @since 2.9.0
		 *
		 * @param object|array|null $json_data Decoded widget JSON.
		 * @return string self::EDITOR_PHP or self::EDITOR_HTML.
		 */
		public static function widget_editor_mode( $json_data ) {
			$json_data = is_array( $json_data ) ? json_decode( wp_json_encode( $json_data ) ) : $json_data;
			$editor    = isset( $json_data->widget_data->widgetdata->editor ) ? $json_data->widget_data->widgetdata->editor : '';

			return self::EDITOR_PHP === sanitize_key( (string) $editor ) ? self::EDITOR_PHP : self::EDITOR_HTML;
		}

		/**
		 * Whether WDesignKit loads this widget registry entry itself.
		 *
		 * Widgets built with the PHP Editor are not loaded by WDesignKit: they run
		 * author-written PHP, which the WordPress.org plugin does not execute. Their
		 * files stay untouched in uploads/wdesignkit so an add-on can load them.
		 *
		 * @since 2.9.0
		 *
		 * @param array  $entry   Registry entry from wdesignkit_get_widget_registry().
		 * @param string $builder Builder slug.
		 * @return bool
		 */
		public static function should_load_entry( $entry, $builder ) {
			if ( ! is_array( $entry ) ) {
				return false;
			}

			$entry = wp_parse_args(
				$entry,
				array(
					'file'      => '',
					'class'     => '',
					'widget_id' => '',
					'editor'    => self::EDITOR_HTML,
				)
			);

			$load = self::EDITOR_PHP !== $entry['editor'];

			return (bool) apply_filters( 'wdkit_load_widget_entry', $load, $entry, sanitize_key( (string) $builder ) );
		}

		/**
		 * Number of widgets on this site that were built with the PHP Editor.
		 *
		 * @since 2.9.0
		 *
		 * @return int
		 */
		public static function php_widget_count() {
			if ( ! function_exists( 'wdesignkit_get_widget_registry' ) ) {
				return 0;
			}

			$count = 0;

			foreach ( array( 'elementor', 'gutenberg', 'gutenberg_core', 'bricks' ) as $builder ) {
				foreach ( wdesignkit_get_widget_registry( $builder ) as $entry ) {
					if ( isset( $entry['editor'] ) && self::EDITOR_PHP === $entry['editor'] ) {
						++$count;
					}
				}
			}

			return $count;
		}

		/**
		 * Tell sites with PHP Editor widgets that those widgets now need the add-on.
		 *
		 * Shown only on the Plugins screen and WDesignKit's own screen, only to
		 * administrators, and only while it applies: it goes away by itself once the
		 * add-on is active or the widgets are removed.
		 *
		 * @since 2.9.0
		 *
		 * @return void
		 */
		public static function php_widgets_notice() {
			if ( self::is_pro_active() || ! current_user_can( 'manage_options' ) ) {
				return;
			}

			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

			if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'toplevel_page_wdesign-kit' ), true ) ) {
				return;
			}

			$count = self::php_widget_count();

			if ( $count < 1 ) {
				return;
			}

			// Dismissed by this user for this many widgets (or more). A new PHP widget shows it again.
			if ( (int) get_user_meta( get_current_user_id(), 'wdkit_php_widgets_notice_dismissed', true ) >= $count ) {
				return;
			}

			$url   = WDKIT_SERVER_SITE_URL . 'pricing/';
			$label = __( 'Get WDesignKit Pro', 'wdesignkit' );

			// A licence holder already has it: point at the add-on, not at the pricing page.
			if ( self::has_valid_licence() ) {
				$setup = self::pro_setup();
				$url   = '' === $setup['url'] ? self_admin_url( 'plugins.php' ) : $setup['url'];
				$label = $setup['label'];
			}

			printf(
				'<div class="notice notice-warning is-dismissible wdkit-own-notice wdkit-php-widgets-notice" data-nonce="%s"><p>%s <a href="%s" target="_blank" rel="noopener noreferrer">%s</a></p></div>',
				esc_attr( wp_create_nonce( 'wdkit_dismiss_php_widgets_notice' ) ),
				esc_html(
					sprintf(
						/* translators: %d: number of widgets built with the PHP Editor. */
						_n(
							'%d widget on this site was built with the PHP Editor. PHP widgets now run with the WDesignKit Pro add-on, so it is not shown on your pages until the add-on is active. The widget and its settings are kept.',
							'%d widgets on this site were built with the PHP Editor. PHP widgets now run with the WDesignKit Pro add-on, so they are not shown on your pages until the add-on is active. The widgets and their settings are kept.',
							$count,
							'wdesignkit'
						),
						$count
					)
				),
				esc_url( $url ),
				esc_html( $label )
			);

			// WordPress only hides a dismissible notice; remember the dismissal so it stays hidden.
			wp_print_inline_script_tag(
				"document.addEventListener('click',function(e){var b=e.target.closest('.wdkit-php-widgets-notice .notice-dismiss');if(!b){return;}var n=b.closest('.wdkit-php-widgets-notice'),d=new FormData();d.append('action','wdkit_dismiss_php_widgets_notice');d.append('nonce',n.getAttribute('data-nonce'));fetch(" . wp_json_encode( admin_url( 'admin-ajax.php' ) ) . ",{method:'POST',credentials:'same-origin',body:d});});"
			);
		}

		/**
		 * AJAX: remember that the current user dismissed the PHP widgets notice.
		 *
		 * Stores the widget count at the time, so the notice comes back only when more
		 * PHP widgets are added.
		 *
		 * @since 2.9.0
		 *
		 * @return void
		 */
		public static function dismiss_php_widgets_notice() {
			check_ajax_referer( 'wdkit_dismiss_php_widgets_notice', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( null, 403 );
			}

			update_user_meta( get_current_user_id(), 'wdkit_php_widgets_notice_dismissed', self::php_widget_count() );

			wp_send_json_success();
		}

		/**
		 * Let add-ons register what they took over, once WDesignKit is done with a builder.
		 *
		 * @since 2.9.0
		 *
		 * @param string $builder Builder slug.
		 * @param mixed  $manager Elementor widgets manager, or null.
		 * @return void
		 */
		public static function widgets_registered( $builder, $manager = null ) {
			do_action( 'wdkit_widgets_registered', sanitize_key( (string) $builder ), $manager );
		}

		/**
		 * Ability definition files after add-on filtering.
		 *
		 * Only readable `.php` files inside the plugins or must-use plugins folder
		 * survive, so a bad filter result cannot reach require_once.
		 *
		 * @since 2.9.0
		 *
		 * @param string[] $files Ability files found by WDesignKit.
		 * @return string[]
		 */
		public static function ability_files( $files ) {
			$files = apply_filters( 'wdkit_ability_files', (array) $files );

			if ( ! is_array( $files ) ) {
				return array();
			}

			$roots = array();

			foreach ( array( WP_PLUGIN_DIR, WPMU_PLUGIN_DIR ) as $root ) {
				$real = realpath( $root );

				if ( false !== $real ) {
					$roots[] = trailingslashit( wp_normalize_path( $real ) );
				}
			}

			$clean = array();

			foreach ( $files as $file ) {
				if ( ! is_string( $file ) || '.php' !== substr( $file, -4 ) || ! is_file( $file ) || ! is_readable( $file ) ) {
					continue;
				}

				$real = realpath( $file );

				if ( false === $real ) {
					continue;
				}

				$real = wp_normalize_path( $real );

				foreach ( $roots as $root ) {
					if ( 0 === strpos( $real, $root ) ) {
						$clean[] = $real;
						break;
					}
				}
			}

			return array_values( array_unique( $clean ) );
		}

		/**
		 * Callable registered by an add-on for an extra AJAX request type.
		 *
		 * @since 2.9.0
		 *
		 * @param string $type Sanitized request type.
		 * @return callable|null
		 */
		public static function request_handler( $type ) {
			$type     = sanitize_key( (string) $type );
			$handlers = apply_filters( 'wdkit_extension_request_handlers', array() );

			if ( '' === $type || ! is_array( $handlers ) || empty( $handlers[ $type ] ) ) {
				return null;
			}

			return is_callable( $handlers[ $type ] ) ? $handlers[ $type ] : null;
		}

		/**
		 * Script handles the admin app depends on.
		 *
		 * @since 2.9.0
		 *
		 * @param string[] $deps Dependencies WDesignKit needs itself.
		 * @return string[]
		 */
		public static function app_script_dependencies( $deps ) {
			$deps     = (array) $deps;
			$filtered = apply_filters( 'wdkit_app_script_dependencies', $deps );

			if ( ! is_array( $filtered ) ) {
				return $deps;
			}

			// Our own dependencies are never dropped, and every extra one must be registered.
			foreach ( $filtered as $handle ) {
				if ( is_string( $handle ) && '' !== $handle && ! in_array( $handle, $deps, true ) && wp_script_is( $handle, 'registered' ) ) {
					$deps[] = $handle;
				}
			}

			return $deps;
		}

		/**
		 * Branding WDesignKit shows: product name, logo and which links/notices appear.
		 *
		 * WDesignKit itself always shows its own branding. An add-on can rebrand it
		 * through the `wdkit_branding` filter; every value it returns is sanitized
		 * here, and unknown keys are dropped.
		 *
		 * Keys:
		 * - plugin_name, plugin_desc, developer_name (text)
		 * - website_url, plugin_logo, menu_icon (URL; menu_icon falls back to plugin_logo, then the WDesignKit icon)
		 * - hide_docs              hide WDesignKit documentation/help links and logos in editors
		 * - hide_notices           hide WDesignKit news and promotional notices
		 * - hide_licence_tab       hide the licence screen
		 * - hide_rollback          hide the add-on's version rollback screen
		 * - hide_branding_settings hide the add-on's branding screen
		 * - is_rebranded           a custom name, description, logo, author or URL is set
		 *
		 * @since 2.9.0
		 *
		 * @return array
		 */
		public static function brand() {
			$defaults = array(
				'plugin_name'            => 'WDesignKit',
				'plugin_desc'            => '',
				'developer_name'         => '',
				'website_url'            => '',
				'plugin_logo'            => '',
				'menu_icon'              => '',
				'hide_docs'              => false,
				'hide_notices'           => false,
				'hide_licence_tab'       => false,
				'hide_rollback'          => false,
				'hide_branding_settings' => false,
				'is_rebranded'           => false,
			);

			$filtered = apply_filters( 'wdkit_branding', $defaults );
			$filtered = is_array( $filtered ) ? $filtered : array();
			$brand    = array();

			foreach ( $defaults as $key => $default ) {
				$value = array_key_exists( $key, $filtered ) ? $filtered[ $key ] : $default;

				if ( is_bool( $default ) ) {
					$brand[ $key ] = is_scalar( $value ) && rest_sanitize_boolean( $value );
				} elseif ( in_array( $key, array( 'website_url', 'plugin_logo', 'menu_icon' ), true ) ) {
					$brand[ $key ] = is_string( $value ) ? esc_url_raw( $value ) : '';
				} elseif ( 'plugin_desc' === $key ) {
					$brand[ $key ] = is_scalar( $value ) ? sanitize_textarea_field( (string) $value ) : '';
				} else {
					$brand[ $key ] = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
				}
			}

			if ( '' === trim( $brand['plugin_name'] ) ) {
				$brand['plugin_name'] = $defaults['plugin_name'];
			}

			if ( '' === $brand['menu_icon'] ) {
				$brand['menu_icon'] = '' !== $brand['plugin_logo'] ? $brand['plugin_logo'] : WDKIT_ASSETS . 'images/svg/logo-icon.svg';
			}

			return $brand;
		}

		/**
		 * Branding in the shape older admin scripts read (`wdkitData.wdkit_white_label`).
		 *
		 * False when nothing is rebranded or switched, which is what those scripts saw
		 * before any branding was saved.
		 *
		 * @since 2.9.0
		 *
		 * @return array|false
		 */
		public static function legacy_brand() {
			$brand = self::brand();

			if ( ! $brand['is_rebranded'] && ! $brand['hide_docs'] && ! $brand['hide_notices'] && ! $brand['hide_licence_tab'] && ! $brand['hide_rollback'] && ! $brand['hide_branding_settings'] ) {
				return false;
			}

			return array(
				'plugin_name'    => $brand['is_rebranded'] ? $brand['plugin_name'] : '',
				'plugin_desc'    => $brand['plugin_desc'],
				'developer_name' => $brand['developer_name'],
				'website_url'    => $brand['website_url'],
				'plugin_logo'    => $brand['plugin_logo'],
				'help_link'      => $brand['hide_docs'],
				'plugin_news'    => $brand['hide_notices'],
				'licence_tab'    => $brand['hide_licence_tab'],
				'rollback_tab'   => $brand['hide_rollback'],
				'force_disable'  => $brand['hide_branding_settings'],
			);
		}

		/**
		 * Data exposed to the admin app as wdkitData.extension_api.
		 *
		 * @since 2.9.0
		 *
		 * @return array
		 */
		public static function localize_data() {
			$data = array(
				'api_version' => self::API_VERSION,
				'pro'         => array(
					'active'     => self::is_pro_active(),
					'version'    => self::pro_version(),
					'compatible' => '' === self::compatibility_problem(),
				),
			);

			if ( ! self::is_pro_active() ) {
				$setup       = self::pro_setup();
				$data['pro'] = array_merge(
					$data['pro'],
					$setup,
					array(
						'licensed' => self::has_valid_licence(),
						'message'  => self::pro_missing_text( $setup['installed'] ),
					)
				);
			}

			$filtered = apply_filters( 'wdkit_extension_localize_data', $data );

			return is_array( $filtered ) ? $filtered : $data;
		}
	}

	Wdkit_Extension_Api::init();
}
