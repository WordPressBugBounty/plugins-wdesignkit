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

namespace wdkit;

/**
 * Exit if accessed directly.
 * */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Wdkit_Wdesignkit' ) ) {

	/**
	 * It is wdesignkit Main Class
	 *
	 * @since 1.0.0
	 */
	class Wdkit_Wdesignkit {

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
		 * Define the core functionality of the plugin.
		 */
		public function __construct() {
			/**Dont Move File Used For Create OWN WDkit Hooks*/
			require_once WDKIT_INCLUDES . 'admin/class-wdkit-data-hooks.php';

			register_activation_hook( WDKIT_FILE, array( __CLASS__, 'wdkit_activation' ) );
			register_deactivation_hook( WDKIT_FILE, array( __CLASS__, 'wdkit_deactivation' ) );

			add_action( 'plugins_loaded', array( $this, 'wdkit_plugin_loaded' ) );
			// The licence record is written by the add-on too, with update_option() and no autoload
			// argument, which adds a new row autoloaded. Turn it off whenever the row is created.
			add_action( 'add_option_wdkit_licence_data', array( __CLASS__, 'wdkit_licence_added_autoload_off' ) );

			add_action( 'admin_notices', array( __CLASS__, 'wdkit_abilities_optin_notice' ) );
			add_action( 'admin_init', array( __CLASS__, 'wdkit_dismiss_abilities_notice' ) );
		}

		/**
		 * Check Setting Panal switch On off
		 *
		 * @since 1.0.0
		 *
		 * @param string $type check builder type.
		 * @param mixed  $features_manager Optional. The features manager instance or additional settings. Default is an empty string.
		 */
		public static function wdkit_is_compatible( $type, $features_manager = '' ) {
			$wkit_settings_panel = get_option( 'wkit_settings_panel', false );

			if ( empty( $wkit_settings_panel ) ) {
				do_action( 'wdkit_admin_create_default' );

				return false;
			}

			$builder  = ! empty( $wkit_settings_panel['builder'] ) ? $wkit_settings_panel['builder'] : false;
			$template = ! empty( $wkit_settings_panel['template'] ) ? $wkit_settings_panel['template'] : false;
			$code_snippet = ! empty( $wkit_settings_panel['code_snippet'] ) ? $wkit_settings_panel['code_snippet'] : false;
			$b_d_type = false;
			if ( 'elementor' === $type ) {
				$b_d_type = ! empty( $wkit_settings_panel['elementor_builder'] ) ? $wkit_settings_panel['elementor_builder'] : false;
			} elseif ( 'gutenberg' === $type ) {
				$b_d_type = ! empty( $wkit_settings_panel['gutenberg_builder'] ) ? $wkit_settings_panel['gutenberg_builder'] : false;
			} elseif ( 'bricks' === $type ) {
				$b_d_type = ! empty( $wkit_settings_panel['bricks_builder'] ) ? $wkit_settings_panel['bricks_builder'] : false;
			} elseif ( 'gutenberg_core' === $type ) {
				// Core builder is on by default, so a settings row saved before the key existed counts as on.
				$b_d_type = isset( $wkit_settings_panel['gutenberg_core_builder'] ) ? $wkit_settings_panel['gutenberg_core_builder'] : true;
			} elseif ( 'builder' === $type ) {
				$b_d_type = $builder;
			} elseif ( 'template' === $type ) {
				$b_d_type = ! empty( $wkit_settings_panel['template'] ) ? $wkit_settings_panel['template'] : false;
			} elseif ( 'gutenberg_template' === $type ) {
				$b_d_type = ! empty( $wkit_settings_panel['gutenberg_template'] ) ? $wkit_settings_panel['gutenberg_template'] : false;
			} elseif ( 'elementor_template' === $type ) {
				$b_d_type = ! empty( $wkit_settings_panel['elementor_template'] ) ? $wkit_settings_panel['elementor_template'] : false;
			} elseif ( 'code_snippet' === $type ) {
				$b_d_type = ! empty( $wkit_settings_panel['code_snippet'] ) ? $wkit_settings_panel['code_snippet'] : false;
			} else {
				$b_d_type = false;
			}

			if ( 'widget' === $features_manager && empty( $builder ) || empty( $b_d_type ) ) {
				return false;
			} elseif ( 'template' === $features_manager && empty( $template ) || empty( $b_d_type ) ) {
				return false;
			} elseif ( 'code_snippet' === $features_manager && empty( $code_snippet ) || empty( $b_d_type ) ) {
				return false;
			}

			return true;
		}

		/**
		 * Plugin Activation.
		 *
		 * @return void
		 */
		public static function wdkit_activation() {
			self::wdkit_protect_builder_dir();

			do_action( 'wdkit_admin_create_default' );

			if ( function_exists( 'wdesignkit_harden_builder_dir' ) && defined( 'WDKIT_BUILDER_PATH' ) ) {
				wdesignkit_harden_builder_dir( WDKIT_BUILDER_PATH );
			}

			// Rebuild the widget registry from disk on every activation. The cache never expires, so
			// anything that changed the builder directory while this plugin was inactive — a version
			// rollback that writes widget files without knowing about the cache, a migration, an
			// uploads restore, a direct FTP edit — otherwise left a stale cache authoritative with
			// no self-healing path (ClickUp 86d41cd1z). The cache key also carries WDKIT_VERSION, so
			// a version change orphans the previous entry; this covers same-version reactivation.
			if ( function_exists( 'wdesignkit_invalidate_widget_registry' ) ) {
				foreach ( array( 'elementor', 'gutenberg', 'gutenberg_core', 'bricks' ) as $builder_slug ) {
					wdesignkit_invalidate_widget_registry( $builder_slug );
				}
			}

			// Collect the registry caches belonging to OTHER versions while we are here. The line
			// above only clears the current version's keys — by design, since those are the ones that
			// might be stale. The old versions' keys were never deleted by anything, so each release
			// left one permanent row per builder in wp_options (verified: twelve rows across three
			// versions on a twice-upgraded site). Activation is the natural place for the sweep: it is
			// the one moment the plugin knows the version may just have changed.
			if ( function_exists( 'wdesignkit_purge_stale_widget_registries' ) ) {
				wdesignkit_purge_stale_widget_registries();
			}

			// Scheduling belongs here rather than in the request path (ClickUp 86d41cp05).
			if ( function_exists( 'wdesignkit_schedule_widget_trash_purge' ) ) {
				wdesignkit_schedule_widget_trash_purge();
			}

			/*
			 * Report this activation to the analytics hub, and stamp the install time.
			 *
			 * The SDK's `activated_plugin` listener cannot see a plugin's OWN activation: WordPress has
			 * already fired `plugins_loaded` before it includes the plugin file, so the plugins_loaded
			 * callback in wdesignkit.php never runs this request, Posimyth_Tracker_WDK::init() never
			 * registers, and nothing is listening when `activated_plugin` fires. Deactivation worked
			 * (the plugin IS loaded there) while activation silently reported nothing — and because
			 * on_deactivate() clears the activate-reported flag, every deactivate/reactivate cycle lost
			 * one activation from the hub's count for good. on_self_activate() is the SDK's documented
			 * entry point for exactly this, and it is consent-gated like every other event.
			 *
			 * The subclass has to be required by hand here for the same reason: the plugins_loaded
			 * callback that normally requires it does not run during this request. The shared base is
			 * already loaded — posimyth_sdk_register() in wdesignkit.php loads immediately when
			 * plugins_loaded has already fired.
			 *
			 * The leading backslash is required and is not decoration: this file declares
			 * `namespace wdkit` and the SDK class is global, so without it PHP resolves the call as
			 * `wdkit\Posimyth_Tracker_WDK` and fatals — exactly as documented in wdkit_deactivation()
			 * below. The class_exists() guard does not protect against that, because its argument is a
			 * string and strings are always read as fully qualified.
			 */
			$wdkit_tracker = WDKIT_PATH . 'includes/posimyth-sdk/class-posimyth-tracker-wdk.php';
			if ( is_readable( $wdkit_tracker ) ) {
				require_once $wdkit_tracker;
			}

			if ( class_exists( 'Posimyth_Tracker_WDK' ) ) {
				\Posimyth_Tracker_WDK::on_self_activate();
			}
		}

		/**
		 * Deny HTTP access to the directory the builder writes executable PHP into.
		 *
		 * Defence in depth, not the primary control. The builder loaders require
		 * these files server-side, so the real gate is the write-path validation in
		 * Wdkit_Php_Guard — this only stops the generated .php being fetched
		 * directly over HTTP.
		 *
		 * Two caveats worth being honest about:
		 *
		 *  - .htaccess is inert on Nginx, which is a large share of hosts. The
		 *    equivalent location rule is documented in readme.txt; there is nothing
		 *    a plugin can write to the filesystem that Nginx will read.
		 *  - Generated widget files already carry an ABSPATH guard and exit when
		 *    loaded directly, so this closes a gap that was mostly theoretical.
		 *
		 * file_put_contents() rather than WP_Filesystem(): the latter wants
		 * credentials that are not available during activation.
		 *
		 * @since 2.6.4
		 *
		 * @return void
		 */
		public static function wdkit_protect_builder_dir() {
			$dir = WDKIT_BUILDER_PATH;

			if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
				return;
			}

			// The rules, and when to rewrite them, live in wdesignkit_harden_builder_dir().
			if ( ! function_exists( 'wdesignkit_harden_builder_dir' ) ) {
				require_once WDKIT_INCLUDES . 'abilities/class-wdk-ability-main.php';
			}

			if ( function_exists( 'wdesignkit_harden_builder_dir' ) ) {
				wdesignkit_harden_builder_dir( $dir );
				return;
			}

			$index = trailingslashit( $dir ) . 'index.php';

			if ( ! file_exists( $index ) ) {
				file_put_contents( $index, "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}

		/**
		 * Plugin deactivation.
		 *
		 * @return void
		 */
		public static function wdkit_deactivation() {
			/* wkit_white_label is not touched here: White Label belongs to the WDesignKit Pro
			 * add-on, which owns and removes that option. Deleting it whenever WDesignKit was
			 * switched off erased a reseller's branding. */

			// Import poll from before 2.9.0, when the import queue was part of WDesignKit.
			wp_clear_scheduled_hook( 'wdkit_import_poll_jobs' );

			/*
			 * Stop the analytics heartbeat.
			 *
			 * Posimyth_Tracker_WDK::init() schedules a weekly `posimyth_heartbeat_wdk` event. Without
			 * this, deactivating the plugin leaves that event in WordPress forever — firing against a
			 * hook with no listener and showing up in every cron listing. Deactivation only, never
			 * uninstall: purge_state() in uninstall.php handles the stored options, and calling that
			 * here would wipe consent every time someone toggled the plugin off.
			 *
			 * The leading backslash is required and is not decoration. This file declares
			 * `namespace wdkit`, and the SDK class is global — without it PHP resolves the call as
			 * `wdkit\Posimyth_Tracker_WDK` and fatals on deactivation. The class_exists() guard above
			 * does NOT catch that: its argument is a string, which is always read as fully qualified,
			 * so the guard passed and the very next line died.
			 */
			if ( class_exists( 'Posimyth_Tracker_WDK' ) ) {
				\Posimyth_Tracker_WDK::unschedule();
			}

			// Widget-trash purge cron, added on release. Unrelated to the heartbeat above — both are
			// scheduled by this plugin, so deactivation has to clear both or the survivor is orphaned.
			$timestamp = wp_next_scheduled( 'wdesignkit_purge_widget_trash_cron' );
			if ( $timestamp ) {
				wp_unschedule_event( $timestamp, 'wdesignkit_purge_widget_trash_cron' );
			}

			// One-off import follow-ups (image sideload, thumbnail regeneration, front-end warm-up).
			// Cleared by hook name, which also removes the events scheduled with arguments; left
			// in place they would fire against a hook nothing listens to any more.
			foreach ( array( 'wdkit_async_sideload_page_images', 'wdkit_regenerate_import_thumbnails', 'wdkit_warm_imported_front' ) as $hook ) {
				wp_unschedule_hook( $hook );
			}
		}

		/**
		 * Files load plugin loaded.
		 *
		 * @return void
		 */
		public function wdkit_plugin_loaded() {
			$this->load_textdomain();
			// Before wdkit_maybe_upgrade(): it tells an existing install from a fresh one by
			// the version flag that wdkit_maybe_upgrade() writes.
			self::wdkit_migrate_addon_split();
			self::wdkit_licence_autoload_off();
			$this->wdkit_maybe_upgrade();
			$this->wdkit_load_dependencies();
		}

		/**
		 * One-time cleanup that runs after the plugin version changes.
		 *
		 * @since 2.6.4
		 *
		 * @return void
		 */
		private function wdkit_maybe_upgrade() {
			if ( WDKIT_VERSION === get_option( 'wdkit_cleanup_version' ) ) {
				return;
			}

			$this->wdkit_delete_orphaned_widget_manifests();

			// Drop the widget metadata cache on every version change. Entries are
			// mtime-keyed so they cannot go stale on their own, but a release that
			// changes the entry shape would otherwise read the old one back.
			delete_option( 'wdkit_widget_meta_cache' );
			delete_option( 'wdkit_broken_widgets' );

			// Also on update, not just activation: activation never fires again for
			// a site that is already running the plugin, so an install predating
			// this would otherwise never get the directory hardened.
			self::wdkit_protect_builder_dir();

			self::wdkit_delete_legacy_ai_sessions();

			// Stored with autoload off — a flag that tracks autoload cleanup has no
			// business being autoloaded itself.
			update_option( 'wdkit_cleanup_version', WDKIT_VERSION, false );
		}

		/**
		 * One-time: stop autoloading the stored licence record.
		 *
		 * The licence record holds the account's name and email and is read only in wp-admin
		 * (banners, licence checks), yet it was autoloaded on every request, front end
		 * included. New writes store it with autoload off, but update_option() leaves an
		 * existing row's flag alone while the value is unchanged, so it is turned off here
		 * once (QA SEC-L-02). Keyed on its own flag, not on the plugin version, so it runs on
		 * sites already on this version too.
		 *
		 * @since 2.8.6
		 *
		 * @return void
		 */
		public static function wdkit_licence_autoload_off() {
			if ( '1' === get_option( 'wdkit_licence_autoload_off' ) ) {
				return;
			}

			$licence = get_option( 'wdkit_licence_data', false );

			if ( false !== $licence ) {
				if ( function_exists( 'wp_set_option_autoload' ) ) {
					wp_set_option_autoload( 'wdkit_licence_data', false );
				} elseif ( delete_option( 'wdkit_licence_data' ) ) {
					// WordPress before 6.4 can set autoload only when the row is added.
					add_option( 'wdkit_licence_data', $licence, '', 'no' );
				}
			}

			// Read on every request, so the flag itself stays autoloaded.
			update_option( 'wdkit_licence_autoload_off', '1', true );
		}

		/**
		 * Keeps a newly added licence record out of autoload, whoever wrote it.
		 *
		 * @since 2.8.6
		 *
		 * @return void
		 */
		public static function wdkit_licence_added_autoload_off() {
			if ( function_exists( 'wp_set_option_autoload' ) ) {
				wp_set_option_autoload( 'wdkit_licence_data', false );
				return;
			}

			// WordPress before 6.4: flip the flag on the row and drop the stale alloptions copy.
			global $wpdb;

			$wpdb->update( $wpdb->options, array( 'autoload' => 'no' ), array( 'option_name' => 'wdkit_licence_data' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			wp_cache_delete( 'alloptions', 'options' );
		}

		/**
		 * One-time migration for 2.9.0, when administrative features moved to the add-on.
		 *
		 * Runs once per site, keyed on its own flag rather than on the version, so it also
		 * runs on sites that were already on a 2.9.0 build.
		 *
		 * - Abilities became opt-in. A site that explicitly saved the switch keeps its
		 *   choice. A site that never saved it gets it saved as off, and administrators
		 *   see a one-time notice on the WDesignKit screen.
		 * - The import queue for wdesignkit.com moved to the add-on and needs an opt-in
		 *   there. Its poll is unscheduled and its registration dropped, so the site stops
		 *   contacting wdesignkit.com for it. The add-on registers again after the opt-in.
		 *
		 * @since 2.9.0
		 *
		 * @return void
		 */
		public static function wdkit_migrate_addon_split() {
			if ( '1' === get_option( 'wdkit_addon_split_migrated' ) ) {
				return;
			}

			$settings = get_option( 'wkit_settings_panel', false );

			$existing_install = false !== get_option( 'wdkit_cleanup_version', false ) || is_array( $settings );

			/* An existing install that never saved the switch had abilities on by default.
			 * Save it as off (a missing key already reads as off) and tell the administrator
			 * once. A fresh install never had them on and needs no notice. */
			if ( $existing_install && ! ( is_array( $settings ) && array_key_exists( 'abilities', $settings ) ) ) {
				if ( is_array( $settings ) ) {
					$settings['abilities'] = false;
					update_option( 'wkit_settings_panel', $settings );
				}

				update_option( 'wdkit_abilities_optin_notice', '1', false );
			}

			wp_clear_scheduled_hook( 'wdkit_import_poll_jobs' );

			// The add-on's copy of the queue keeps these only after its own opt-in.
			if ( ! defined( 'WDKIT_PRO_VERSION' ) || '1' !== get_option( 'wdkit_pro_remote_import_enabled', '0' ) ) {
				foreach ( array( 'wdkit_import_poll_token', 'wdkit_import_poll_user', 'wdkit_import_active_job', 'wdk_poll_token', 'wdkit_import_next_claim_at', 'wdkit_import_wake_nonce', 'wdkit_import_tidy_done' ) as $option ) {
					delete_option( $option );
				}

				delete_transient( 'wdkit_import_admin_poll' );
				delete_transient( 'wdkit_import_register_backoff' );
				delete_transient( 'wdkit_import_wake_throttle' );
			}

			update_option( 'wdkit_addon_split_migrated', '1', false );
		}

		/**
		 * One-time notice: abilities are now off until an administrator turns them on.
		 *
		 * Only on the WDesignKit screen, only for administrators, only once per site.
		 *
		 * @since 2.9.0
		 *
		 * @return void
		 */
		public static function wdkit_abilities_optin_notice() {
			if ( '1' !== get_option( 'wdkit_abilities_optin_notice' ) || ! current_user_can( 'manage_options' ) ) {
				return;
			}

			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

			if ( ! $screen || 'toplevel_page_wdesign-kit' !== $screen->id ) {
				return;
			}

			$dismiss = wp_nonce_url( add_query_arg( 'wdkit_dismiss_abilities_notice', '1', admin_url( 'admin.php?page=wdesign-kit' ) ), 'wdkit_dismiss_abilities_notice' );

			printf(
				'<div class="notice notice-info"><p>%s</p><p><a href="%s">%s</a></p></div>',
				esc_html__( 'WDesignKit abilities (the actions AI assistants can run on this site over MCP) are now off until you turn them on. To use them, go to Settings > Features Manager and switch on Abilities.', 'wdesignkit' ),
				esc_url( $dismiss ),
				esc_html__( 'Dismiss', 'wdesignkit' )
			);
		}

		/**
		 * Dismiss the abilities notice for good.
		 *
		 * @since 2.9.0
		 *
		 * @return void
		 */
		public static function wdkit_dismiss_abilities_notice() {
			if ( ! isset( $_GET['wdkit_dismiss_abilities_notice'] ) || ! current_user_can( 'manage_options' ) ) {
				return;
			}

			check_admin_referer( 'wdkit_dismiss_abilities_notice' );

			delete_option( 'wdkit_abilities_optin_notice' );

			wp_safe_redirect( admin_url( 'admin.php?page=wdesign-kit' ) );
			exit;
		}

		/**
		 * Remove the AI payload files written by versions before 2.8.7.
		 *
		 * AI import payloads used to be JSON files under {builder dir}/ai-sessions/{session}/.
		 * They are transients now, so any folder left by an abandoned session is deleted here.
		 *
		 * @since 2.8.7
		 *
		 * @return void
		 */
		private static function wdkit_delete_legacy_ai_sessions() {
			if ( ! defined( 'WDKIT_BUILDER_PATH' ) ) {
				return;
			}

			$dir = trailingslashit( WDKIT_BUILDER_PATH ) . 'ai-sessions';
			if ( ! is_dir( $dir ) ) {
				return;
			}

			global $wp_filesystem;
			if ( empty( $wp_filesystem ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
				WP_Filesystem();
			}

			if ( ! empty( $wp_filesystem ) ) {
				$wp_filesystem->delete( $dir, true, 'd' );
			}
		}

		/**
		 * Remove the widget-manifest transients left behind by an earlier version.
		 *
		 * _transient_wdkit_registered_widgets_{builder} was written with autoload on
		 * and no expiry, so the rows load on every request and never age out. No
		 * shipping code reads or writes them any more, and the payload is a list of
		 * absolute filesystem paths that is wrong the moment a site is moved.
		 *
		 * delete_option() rather than delete_transient(): these are plain autoloaded
		 * rows, so the value has to come out of wp_options whether or not an external
		 * object cache is in play. The timeout row is removed too in case a variant
		 * was written with an expiry.
		 *
		 * @since 2.6.4
		 *
		 * @return void
		 */
		private function wdkit_delete_orphaned_widget_manifests() {
			$builders = array( 'elementor', 'bricks', 'gutenberg', 'gutenberg_core' );

			foreach ( $builders as $builder ) {
				delete_option( '_transient_wdkit_registered_widgets_' . $builder );
				delete_option( '_transient_timeout_wdkit_registered_widgets_' . $builder );
			}
		}

		/**
		 * Load Text Domain.
		 * On WP 6.7+ core auto-loads translations via the plugin header; the
		 * manual call is only needed for WP 6.0–6.6.
		 */
		public function load_textdomain() {
			if ( version_compare( get_bloginfo( 'version' ), '6.7', '<' ) ) {
				load_plugin_textdomain( 'wdesignkit', false, WDKIT_BDNAME . '/languages/' );
			}
		}

		/**
		 * Load the required dependencies for this plugin.
		 *
		 * - Wdesignkit_Admin. Defines all hooks for the admin area.
		 * - Wdesignkit_Public. Defines all hooks for the public side of the site.
		 *
		 * @since    1.0.0
		 */
		private function wdkit_load_dependencies() {

			// Hook contract for add-ons. Loaded first so every file below can call it.
			require_once WDKIT_INCLUDES . 'class-wdkit-extension-api.php';

			require_once WDKIT_INCLUDES . 'admin/notices/class-wdkit-notice-main.php';

			require_once WDKIT_INCLUDES . 'admin/hooks/class-wdkit-dashboard-main.php';

			require_once WDKIT_INCLUDES . 'admin/class-wdkit-enqueue.php';
			require_once WDKIT_INCLUDES . 'admin/class-wdesignkit-data-query.php';
			require_once WDKIT_INCLUDES . 'admin/class-wdkit-depends-installer.php';

			// PHP importer service layer. Class definitions only - registers no hooks and
			// instantiates nothing, so this is inert until something calls it. The browser
			// importer does not, and its AJAX path is unchanged.
			require_once WDKIT_INCLUDES . 'admin/import/import-load.php';

			// Must load before widget-load-files.php: the Gutenberg/Gutenberg Core loaders
			// register their widgets synchronously in their own constructor (not on a later
			// hook), so wdesignkit_get_widget_registry() has to already be defined by the
			// time widget-load-files.php requires and instantiates them below.
			require_once WDKIT_INCLUDES . 'abilities/class-wdk-ability-main.php';

			// Updates (including auto-updates) never fire the activation hook, so the registry sweep
			// there misses them. Run it once per version on the first admin request after an update.
			add_action(
				'admin_init',
				static function () {
					if ( WDKIT_VERSION === get_option( 'wdkit_registry_swept_version' ) ) {
						return;
					}
					if ( function_exists( 'wdesignkit_purge_stale_widget_registries' ) ) {
						wdesignkit_purge_stale_widget_registries();
					}
					update_option( 'wdkit_registry_swept_version', WDKIT_VERSION, false );
				}
			);

			// WordPress 7.1 ability execution lifecycle hooks. Inert on older versions
			// (the hook names simply do not exist), so it is loaded unconditionally.
			require_once WDKIT_INCLUDES . 'abilities/class-wdk-ability-lifecycle.php';

			require_once WDKIT_INCLUDES . 'widget-load/widget-load-files.php';
			require_once WDKIT_INCLUDES . 'widget-load/class-wdkit-script-dedupe.php';
			// Serves bundled copies (assets/vendor/) for wdkit-lib:// and known CDN library URLs of builder widgets.
			require_once WDKIT_INCLUDES . 'widget-load/class-wdkit-library-map.php';
			require_once WDKIT_INCLUDES . 'widget-load/dynamic-listing/dynamic-listing.php';

			// Everything is loaded: add-ons can bootstrap now.
			\Wdkit_Extension_Api::fire_loaded();
		}

	}

	Wdkit_Wdesignkit::get_instance();
}
