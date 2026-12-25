<?php
/**
 * This file specifically loads JavaScript and CSS dependencies.
 *
 * @link       https://posimyth.com/
 * @since      1.0.0
 *
 * @package    Wdesignkit
 */

namespace wdkit\WdKit_enqueue;

use wdkit\Wdkit_Wdesignkit;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

if ( ! class_exists( 'Wdkit_Enqueue' ) ) {

	/**
	 * Here Enqueue all js and css script
	 */
	class Wdkit_Enqueue {
		/**
		 * Member Variable
		 *
		 * @var instance
		 */
		private static $instance;

		/**
		 * Member Variable
		 *
		 * @var staring wdkit_onbording_end
		 */
		public $wdkit_onbording_end = 'wkit_onbording_end';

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
		 * Return a fresh `wdkit_nonce` for the logged-in user (WDK-N5).
		 *
		 * Needs no nonce of its own: the point is to recover from an expired one. WordPress's
		 * logged-in auth cookie (SameSite) protects the request, the capability matches the
		 * `get_wdesignkit` handler, and a nonce is useless to anyone who is not this user.
		 *
		 * @return void
		 */
		public static function wdkit_refresh_nonce() {
			if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'content' => __( 'Insufficient permissions.', 'wdesignkit' ) ), 403 );
			}

			wp_send_json_success( array( 'nonce' => wp_create_nonce( 'wdkit_nonce' ) ) );
		}

		/**
		 * Initialize the class and set its properties.
		 *
		 * @since   1.0.0
		 */
		public function __construct() {
			add_action( 'admin_menu', array( $this, 'wdkit_admin_menu' ) );

			/* WDK-N5: hand an open wizard a fresh kit_nonce after the page's one expired.
			 * Static callback, so the extra instances class-api.php creates do not register it
			 * twice. Logged-in only (no wp_ajax_nopriv_). */
			add_action( 'wp_ajax_wdkit_refresh_nonce', array( __CLASS__, 'wdkit_refresh_nonce' ) );

			add_action( 'admin_enqueue_scripts', array( $this, 'wdkit_enqueue_styles_library' ), 10 );

			add_action( 'admin_enqueue_scripts', array( $this, 'wdkit_admin_scripts' ), 10, 1 );
			add_action( 'enqueue_block_editor_assets', array( $this, 'wdkit_admin_scripts' ), 10, 1 );

			/**
			 * wdkit_enqueue_styles() is deliberately NOT hooked to
			 * enqueue_block_editor_assets on its own.
			 *
			 * It used to be, with no screen check, so build/index.css — 970 KB, the
			 * whole dashboard app's stylesheet — loaded on every block-editor screen.
			 * On widgets.php, customize.php and site-editor.php that meant shipping
			 * the CSS with none of the JS it styles, so it could not have been doing
			 * anything.
			 *
			 * The screens that do need it already get it: wdkit_admin_scripts()
			 * calls wdkit_enqueue_styles() itself, on both this hook and
			 * admin_enqueue_scripts, behind its own allowlist. So the app's own
			 * screen and the post editor are unaffected.
			 */

			// Gutenberg editor styles
			add_action( 'enqueue_block_editor_assets', array( $this, 'wdkit_gutenberg_editor_style' ), 10 );

			if ( class_exists( '\Elementor\Plugin' ) ) {
				add_action( 'elementor/editor/before_enqueue_styles', array( $this, 'wdkit_elementor_editor_style' ) );
				add_action( 'elementor/editor/after_enqueue_styles', array( $this, 'wdkit_elementor_hide_help_tab' ) );
				add_action( 'elementor/preview/enqueue_styles', array( $this, 'wdkit_elementor_preview_style' ) );
				add_action( 'elementor/editor/before_enqueue_scripts', array( $this, 'wdkit_elementor_scripts' ) );
			}

			// Bricks editor styles
			add_action( 'wp_enqueue_scripts', array( $this, 'wdkit_bricks_editor_style' ), 10, 1 );
		}


		/**
		 * Enqueue the WDesignKit font library styles.
		 * 
		 * This function loads the custom font styles for the WDesignKit plugin,
		 * including the icon font definitions and styling.
		 * 
		 * @since 1.0.0
		 * @return void
		 */
		public function wdkit_enqueue_styles_library( $hook = '' ) {
			// Hooked on admin_enqueue_scripts with no screen check at all, so this loaded the icon
			// font on every wp-admin screen (ClickUp 86d41cnze). admin_enqueue_scripts passes the
			// screen hook as its first argument, so the same guard wdkit_admin_scripts() uses can
			// apply here. Kept as a separate handle from 'wdkit-library-preview' — both point at the
			// same stylesheet, and deduplicating the handles is a separate change.
			$is_nexter_page        = isset( $_GET['page'] ) && sanitize_key( wp_unslash( $_GET['page'] ) ) === 'nxt_code_snippets';
			$is_theme_builder_page = ( isset( $_GET['post_type'] ) && sanitize_key( wp_unslash( $_GET['post_type'] ) ) === 'nxt_builder' ) || ( isset( $_GET['page'] ) && in_array( sanitize_key( wp_unslash( $_GET['page'] ) ), array( 'nxt_builder', 'nexter_welcome' ), true ) );

			if ( ! in_array( $hook, array( 'toplevel_page_wdesign-kit', 'elementor', 'post-new.php', 'post.php' ), true ) && ! $is_nexter_page && ! $is_theme_builder_page ) {
				return;
			}

			wp_enqueue_style( 'wdkit-library', WDKIT_URL . 'assets/fonts/style.css', array(), WDKIT_VERSION, false );
		}

		/**
		 * This function is used to retrieve all post types in WordPress and store them in an array.
		 *
		 * @since   1.0.0
		 */
		public function wdkit_get_post_type_list() {
			$args = array(
				'public'  => true,
				'show_ui' => true,
			);

			$post_types = get_post_types( $args, 'objects' );
			$options    = array();
			foreach ( $post_types  as $post_type ) {
				$exclude = array( 'attachment' );
				if ( true === in_array( $post_type->name, $exclude, true ) ) {
					continue;
				}

				if ( ! empty( $post_type->name ) && ( 'post' === $post_type->name || 'page' === $post_type->name || 'elementor_library' === $post_type->name || 'nxt_builder' === $post_type->name ) ) {
					$options[ $post_type->name ] = $post_type->label;
				}
			}

			return $options;
		}

		/**
		 * Get Editor Use.
		 *
		 * @since   1.0.0
		 */
		protected function wdkit_use_editor() {
			global $current_screen;

			$editor = 'wdkit';

			$action = ! empty( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';

			if ( $current_screen && $current_screen->is_block_editor() ) {

				if ( array_key_exists( 'action', $_GET ) && isset( $action ) ) {
					if ( 'elementor' === $action ) {
						$editor = 'elementor';
					} elseif ( 'edit' === $action ) {
						$editor = 'gutenberg';
					}
				} else {
					$editor = 'gutenberg';
				}
			} elseif ( 'elementor' === $action ) {
					$editor = 'elementor';
			}

			return $editor;
		}

		/**
		 * Load Admin Scripts.
		 *
		 * @since   1.0.0
		 */
		public function wdkit_elementor_scripts() {
			$this->wdkit_admin_scripts( 'elementor' );
		}

		/**
		 * Elementor Editor Panel Style Loaded
		 */
		public function wdkit_elementor_editor_style() {
			wp_enqueue_style( 'wdkit-elementor-editor-css', WDKIT_URL . 'assets/css/elementor/wdkit_enqueue_editor_styles.css', array(), WDKIT_VERSION );

			// Hide the WDesignKit logo icon when branding hides WDesignKit's links.
			if ( \Wdkit_Extension_Api::brand()['hide_docs'] ) {
				wp_add_inline_style( 'wdkit-elementor-editor-css', '.elementor-element .icon i.tpae-wdkit-logo:after { display: none !important; }' );
			}
		}

		/**
		 * Bricks Editor Panel Style Loaded
		 */
		public function wdkit_bricks_editor_style() {
			// Only load in Bricks editor
			if ( function_exists( 'bricks_is_builder' ) && bricks_is_builder() ) {
				wp_enqueue_style( 'wdkit-bricks-editor-css', WDKIT_URL . 'assets/css/bricks/wdkit_enqueue_editor_styles.css', array(), WDKIT_VERSION );
				// Cross-domain copy/paste for Bricks is marked "Coming Soon" — do not enqueue yet.

				// Hide the WDesignKit logo icon when branding hides WDesignKit's links.
				if ( \Wdkit_Extension_Api::brand()['hide_docs'] ) {
					wp_add_inline_style( 'wdkit-bricks-editor-css', '.element-data .element-icon i.tpae-wdkit-logo:after { display: none !important; } .bricks-panel-controls .control-group[data-control-group*="Need"]{display:none!important;}' );
				}
			}
		}

		/**
		 * Gutenberg Editor Panel Style Loaded
		 */
		public function wdkit_gutenberg_editor_style() {
			wp_enqueue_style( 'wdkit-gutenberg-editor-css', WDKIT_URL . 'assets/css/gutenberg/wdkit_enqueue_editor_styles.css', array(), WDKIT_VERSION );
			$this->wdkit_cross_copy_paste_script( 'gutenberg' );

			// Hide the WDesignKit logo icon + Need Help panel when branding hides WDesignKit's links.
			if ( \Wdkit_Extension_Api::brand()['hide_docs'] ) {
				wp_add_inline_style( 'wdkit-gutenberg-editor-css', '.block-editor-block-types-list__list-item .block-editor-block-icon i.tpae-wdkit-logo:after, .tpgb-head-panel-tabs .components-panel__body.wdkit-panel-need-help { display: none !important; }' );
			}
		}

		/**
		 * Elementor Preview Style Loaded
		 *
		 *  @since  1.0.0
		 */
		public function wdkit_elementor_preview_style() {
			wp_enqueue_style( 'wdkit-elementor-editor-css', WDKIT_URL . 'assets/css/elementor/wdkit_enqueue_preview_styles.css', array(), WDKIT_VERSION );
		}

		/**
		 * Enqueue Scripts admin area.
		 *
		 * @since   1.0.0
		 *
		 * @param string $hook use for check page type.
		 */
		public function wdkit_admin_scripts( $hook ) {

			// Deliberately BEFORE the screen guard below: this 1.4 KB stylesheet contains nothing but
			// #adminmenu rules for the WDesignKit menu item, and the admin menu is rendered on every
			// admin screen. Gating it to WDesignKit's own screens leaves the menu icon unstyled
			// everywhere else — the masked-SVG ::before never applies, so the raw <img> shows through.
			// Do not "optimise" this into the guard (ClickUp 86d41cnze).
			wp_enqueue_style( 'wdkit-out-dashborad', WDKIT_URL . 'assets/css/dashborad/wdkit-dashborad.css', array(), WDKIT_VERSION, false );

			$page  = isset( $_GET['page'] )      ? sanitize_key( wp_unslash( $_GET['page'] ) )      : '';
			$ptype = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '';

			// Check if we're on a Nexter Extension page
			$is_nexter_page = isset( $_GET['page'] ) && sanitize_key( wp_unslash( $_GET['page'] ) ) === 'nxt_code_snippets';

			// Check if we're on a Theme Builder page (via post_type or page parameter)
			$is_theme_builder_page = ( isset( $_GET['post_type'] ) && sanitize_key( wp_unslash( $_GET['post_type'] ) ) === 'nxt_builder' ) || ( isset( $_GET['page'] ) && in_array( sanitize_key( wp_unslash( $_GET['page'] ) ), array( 'nxt_builder', 'nexter_welcome' ), true ) );

			if ( ! in_array( $hook, array( 'toplevel_page_wdesign-kit', 'elementor', 'post-new.php', 'post.php' ), true ) && !$is_nexter_page && !$is_theme_builder_page ) {
				return;
			}

			// Moved BELOW the screen guard: this is the 9 KB WDesignKit icon font, used only by
			// WDesignKit's own UI (no #adminmenu rules in it), yet it was enqueued on every wp-admin
			// screen — dashboard, posts list, media library, plugins page (ClickUp 86d41cnze).
			// The admin-menu stylesheet is NOT gated here; see the note at the top of this method.
			wp_enqueue_style( 'wdkit-library-preview', WDKIT_URL . 'assets/fonts/style.css', array(), WDKIT_VERSION, false );

			wp_enqueue_media();

			$this->wdkit_enqueue_scripts( $hook );
			$this->wdkit_enqueue_styles();
		}

		/**
		 * Enqueue Styles admin area.
		 *
		 * @since   1.0.0
		 */
		public function wdkit_enqueue_styles() {
			/**
			 * Version the stylesheet with the build hash (same as the app script) so a rebuilt
			 * bundle shipped under the same plugin version is not served from browser cache.
			 */
			$asset_file = WDKIT_PATH . 'build/index.min.asset.php';
			$asset      = file_exists( $asset_file ) ? require $asset_file : array();
			$style_ver  = ! empty( $asset['version'] ) ? $asset['version'] : WDKIT_VERSION;

			wp_enqueue_style( 'wdkit-editor-css', WDKIT_URL . 'build/index.css', array(), $style_ver );

			/**
			 * The build emits a right-to-left stylesheet (build/index-rtl.css) because the
			 * source CSS uses physical left/right properties. WordPress does not auto-load
			 * the -rtl variant; registering it here makes core swap in index-rtl.css on RTL
			 * locales (Arabic, Hebrew, Farsi, Urdu) so the admin layout mirrors correctly.
			 */
			wp_style_add_data( 'wdkit-editor-css', 'rtl', 'replace' );
		}

		/**
		 * Register the JavaScript for the admin area.
		 *
		 * @param string $hook give builder name.
		 * @since   1.0.0
		 */
		public function wdkit_enqueue_scripts( $hook ) {
			$asset_file  = WDKIT_PATH . 'build/index.min.asset.php';
			$asset       = file_exists( $asset_file ) ? require $asset_file : array( 'dependencies' => array( 'wp-i18n', 'wp-element', 'wp-components' ), 'version' => WDKIT_VERSION );

			/**
			 * JS translations catalog.
			 *
			 * The app ships as a large minified bundle (build/index.min.js) which
			 * `wp i18n make-pot` skips (all *.min.js are skipped) and could not parse
			 * within WordPress.org's budget anyway. build/wdk-i18n-strings.js is a
			 * small, readable catalog of every translatable JS string (generated from
			 * src/ by bin/generate-i18n-strings.js). WordPress.org extracts strings
			 * from it and builds the per-locale JSON keyed to this handle; loading it
			 * here populates the shared wp.i18n store so the whole React app is
			 * translated. It is a dependency of the app bundle so it (and its inline
			 * translation data) load first.
			 */
			$script_deps = $asset['dependencies'];
			if ( file_exists( WDKIT_PATH . 'build/wdk-i18n-strings.js' ) ) {
				wp_enqueue_script( 'wdkit-editor-i18n', WDKIT_URL . 'build/wdk-i18n-strings.js', array( 'wp-i18n' ), $asset['version'], array( 'in_footer' => true, 'strategy' => 'defer' ) );
				wp_set_script_translations( 'wdkit-editor-i18n', 'wdesignkit' );
				$script_deps = array_merge( $script_deps, array( 'wdkit-editor-i18n' ) );
			}

			// An add-on's script that adds JS filters must run before the app renders.
			$script_deps = \Wdkit_Extension_Api::app_script_dependencies( $script_deps );

			wp_enqueue_script( 'wdkit-editor-js', WDKIT_URL . 'build/index.min.js', $script_deps, $asset['version'], array( 'in_footer' => true, 'strategy' => 'defer' ) );
			wp_set_script_translations( 'wdkit-editor-js', 'wdesignkit' );

			$onbording_end = get_option( $this->wdkit_onbording_end );
			$brand         = \Wdkit_Extension_Api::brand();
			$dark_mode     = get_option( 'wdkit_dark_mode', 'light' );

			wp_localize_script(
				'wdkit-editor-js',
				'wdkitData',
				array(
					'ajax_url'                      => admin_url( 'admin-ajax.php' ),
					// Mirrors the PHP side's WP_DEBUG gate on its own import timing/diagnostic
					// error_log() calls, so the JS import flow's console diagnostics follow the
					// same convention instead of always printing in every visitor's console.
					'debug'                         => (bool) ( defined( 'WP_DEBUG' ) && WP_DEBUG ),
					'WDKIT_URL'                     => WDKIT_URL,
					'WDKIT_ASSETS'                  => WDKIT_ASSETS,
					'wdkit_server_url'              => WDKIT_SERVER_SITE_URL,
					'wdkit_site_api_url'            => WDKIT_SERVER_API_URL,
					'wdkit_wp_version'              => get_bloginfo( 'version' ),
					'home_url'                      => esc_url( home_url( '/' ) ),
					// Only admins can use any wdkit_nonce handler (all check manage_options), so others get none.
					'kit_nonce'                     => current_user_can( 'manage_options' ) ? wp_create_nonce( 'wdkit_nonce' ) : '',

					/* Kit Import engine switch. 'yes' => the wizard drives the PHP runner in four
					 * stage calls; anything else => it falls back to its original ~25-call
					 * orchestration, which is still fully present. Flip with the
					 * `wdkit_use_php_runner` filter.
					 *
					 * Deliberately 'yes'/'no' rather than a boolean. wp_localize_script() casts
					 * booleans to "1" and "", and while "" is falsy in JS, relying on that is the
					 * same PHP/JS truthiness trap that bites elsewhere in the importer — a switch
					 * that silently failed to switch OFF would be the worst outcome for a
					 * rollback path. An explicit string compares the same in both languages.
					 *
					 * Fully qualified: this file is namespaced, and an unqualified reference here
					 * resolved to wdkit\WdKit_enqueue\Wdkit_Import_Wizard and fatalled. */
					'use_php_runner'                => ( class_exists( '\\Wdkit_Import_Wizard' ) && \Wdkit_Import_Wizard::is_enabled() ) ? 'yes' : 'no',
					/* 'yes' when the runner will skip Nexter Blocks for blog posts (the site
					 * already has posts), so the Kit Import progress list does not show it as
					 * "Installing ..." and then drop it. Admins only, like kit_nonce: nobody
					 * else can run an import. A five-id query. */
					'post_limit_reached'            => ( current_user_can( 'manage_options' ) && class_exists( '\\Wdkit_Import_Posts' ) && \Wdkit_Import_Posts::over_existing_post_limit() ) ? 'yes' : 'no',
					'post_id'                       => get_the_ID(),
					'post_type'                     => get_post_type(),
					'text_domain'                   => WDKIT_TEXT_DOMAIN,
					'use_editor'                    => $this->wdkit_use_editor(),
					// Default Page Builder filter for the Theme Builder popup when the host passes none (Nexter dashboard).
					'theme_builder_default'         => did_action( 'elementor/loaded' ) ? '1001' : '1002', // Builder filter ids: 1001 Elementor, 1002 Gutenberg.
					'post_type_list'                => $this->wdkit_get_post_type_list(),
					'WDKIT_onbording_end'           => $onbording_end,
					/** Branding (see Wdkit_Extension_Api::brand()). */
					'brand'                         => $brand,
					/** Same branding in the field names older scripts read; false when nothing is rebranded. */
					'wdkit_white_label'             => \Wdkit_Extension_Api::legacy_brand(),
					'WDKIT_dark_mode'               => $dark_mode,
					/** Widget Builder — public URL only, no server filesystem paths */
					'WDKIT_SITE_URL'                => WDKIT_GET_SITE_URL,
					'WDKIT_DOC_URL'                 => WDKIT_DOCUMENT,
					'WDKIT_SERVER_PATH'             => WDKIT_SERVER_PATH,
					'WDKIT_VERSION'                 => WDKIT_VERSION,

					/** Libraries bundled in assets/vendor/: the widget builder's library picker and link resolver. */
					'wdkit_libraries'               => class_exists( '\\Wdkit_Library_Map' ) ? \Wdkit_Library_Map::editor_data() : array(),

					/** Add-on API version and what is installed (see Wdkit_Extension_Api). */
					'extension_api'                 => \Wdkit_Extension_Api::localize_data(),

					/** One-time in-app prompts: review request and the first-import "What next" panel. */
					'user_prompts'                  => class_exists( '\\Wdkit_User_Prompts' ) ? \Wdkit_User_Prompts::get_flags() : array(),

					'gutenberg_template'            => Wdkit_Wdesignkit::wdkit_is_compatible( 'gutenberg_template', 'template' ),

					/**
					 * Data Sharing switcher, Settings panel.
					 *
					 * Read as a SITE option — the consent is one answer per install, not per blog. The
					 * class guard matches the one in wdesignkit.php: on a white-labelled install, or when
					 * a sibling POSIMYTH plugin's SDK copy won the loader, the tracker class is never
					 * declared and the constant reference would fatal.
					 *
					 * Both references are root-namespaced. This file lives in wdkit\WdKit_enqueue while
					 * the SDK class is declared in the global namespace: a string class name is always
					 * global so the guard passed either way, but an unprefixed `Posimyth_Tracker_WDK::`
					 * resolves against THIS namespace and fatals on every admin page load.
					 */
					'wdkit_data_sharing'            => class_exists( '\Posimyth_Tracker_WDK' ) ? (bool) get_site_option( \Posimyth_Tracker_WDK::OPT_IN_OPTION, false ) : false,
					'wdkit_consent_nonce'           => wp_create_nonce( 'posimyth_consent_wdk' ),

					/**
					 * Whether the Data Sharing card may be shown at all.
					 *
					 * Tracks the tracker class rather than the white-label flag: a rebranded install now
					 * keeps the feature (see wdesignkit.php), so this is false only when the SDK genuinely
					 * failed to load — a sibling POSIMYTH plugin winning the loader with a diverged copy.
					 * Rendering a switch in that case would offer a save with no handler behind it.
					 *
					 * Separate from wdkit_data_sharing on purpose: that one is false both when sharing is
					 * off and when the feature is absent, which cannot tell the two apart.
					 */
					'wdkit_data_sharing_available'  => class_exists( '\Posimyth_Tracker_WDK' ),

					/**
					 * Reseller's product name, for the Data Sharing copy that would otherwise say
					 * "WDesignKit" on a plugin they have rebranded as their own.
					 */
					'wdkit_data_sharing_name'       => $brand['plugin_name'],

					/** help_link is the reseller's "hide POSIMYTH documentation links" switch. */
					'wdkit_data_sharing_docs'       => $brand['hide_docs'] ? '' : WDKIT_DOCUMENT . 'data-sharing/',
				)
			);

			/**Ace Editor files for Widget-builder */
			if ( 'toplevel_page_wdesign-kit' === $hook && Wdkit_Wdesignkit::wdkit_is_compatible( 'builder', 'widget' ) ) {
				wp_enqueue_script( 'widgetBuilder-script-editor-js', WDKIT_URL . 'assets/js/extra/ace.min.js', array( 'wp-element' ), WDKIT_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
				wp_enqueue_script( 'widgetBuilder-script-editor-cobalt', WDKIT_URL . 'assets/js/extra/theme-cobalt.js', array( 'wp-element' ), WDKIT_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
				// mode-php.min.js also defines ace/mode/html, ace/mode/css and
				// ace/mode/javascript — PHP highlighting embeds all three — so the
				// separate mode-html.js (60 KB) it replaces was duplicate module
				// definitions.
				wp_enqueue_script( 'widgetBuilder-script-editor-php', WDKIT_URL . 'assets/js/extra/mode-php.min.js', array( 'wp-element' ), WDKIT_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
			}

			if ( 'elementor' === $hook && Wdkit_Wdesignkit::wdkit_is_compatible( 'elementor_template', 'template' ) ) {
				wp_enqueue_script( 'wdkit-frontend-editor', WDKIT_ASSETS . 'js/main/elementor/elementor-editor.js', array( 'jquery', 'wp-i18n' ), WDKIT_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
				wp_set_script_translations( 'wdkit-frontend-editor', 'wdesignkit' );
				$this->wdkit_cross_copy_paste_script( 'elementor' );
			}
		}

		/**
		 * Enqueue cross-domain copy/paste support for active builders.
		 *
		 * @since 1.0.0
		 */
		public function wdkit_cross_copy_paste_script( $builder = '' ) {
			$settings = get_option( 'wkit_settings_panel', array() );
			$enabled  = array(
				'elementor' => ! empty( $settings['cross_copy_paste_elementor'] ) || ! empty( $settings['cross_copy_paste'] ),
				'gutenberg' => ! empty( $settings['cross_copy_paste_gutenberg'] ) || ! empty( $settings['cross_copy_paste'] ),
				// Bricks support is "Coming Soon" — force-disabled regardless of saved setting.
				'bricks'    => false,
			);

			if ( empty( array_filter( $enabled ) ) ) {
				return;
			}

			if ( ! empty( $builder ) && empty( $enabled[ $builder ] ) ) {
				return;
			}

			if ( wp_script_is( 'wdkit-cross-copy-paste', 'enqueued' ) ) {
				return;
			}

			$deps = array( 'wp-i18n' );
			// Gutenberg SlotFill needs these so the block toolbar's
			// "Options" menu can host our "WDesignKit Copy / Paste" items.
			if ( ! empty( $enabled['gutenberg'] ) ) {
				$deps[] = 'wp-plugins';
				$deps[] = 'wp-element';
				$deps[] = 'wp-components';
				$deps[] = 'wp-block-editor';
				$deps[] = 'wp-data';
				$deps[] = 'wp-blocks';
				$deps[] = 'wp-dom-ready';
			}

			wp_enqueue_script( 'wdkit-cross-copy-paste', WDKIT_ASSETS . 'js/main/wdkit-cross-copy-paste.js', $deps, WDKIT_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
			wp_set_script_translations( 'wdkit-cross-copy-paste', 'wdesignkit' );
			wp_localize_script(
				'wdkit-cross-copy-paste',
				'wdkitCrossCopyPaste',
				array(
					'enabled'   => true,
					'version'   => WDKIT_VERSION,
					'site'      => esc_url( home_url( '/' ) ),
					'builders'  => $enabled,
					// Direct AJAX access — the editor pages don't always
					// load the dashboard wdkitData global. Needed for the
					// wdkit_cp_check_widgets endpoint.
					'ajax_url'  => admin_url( 'admin-ajax.php' ),
					// WDesignKit dashboard (hash-router) page. Missing widgets
					// are installed by loading its /create/widget/:w_unique
					// route inside a hidden iframe.
					'dashboard_url' => admin_url( 'admin.php?page=wdesign-kit' ),
					// A copy-paste-only nonce (wdkit_cp_nonce): editors need it for the widget check and
					// media import, but must not receive the admin wdkit_nonce.
					'kit_nonce' => wp_create_nonce( 'wdkit_cp_nonce' ),
				)
			);
		}

		/**
		 * Add Menu Page WdKit.
		 *
		 * @since   1.0.0
		 */
		public function wdkit_admin_menu() {
			$capability = 'manage_options';

			$brand        = \Wdkit_Extension_Api::brand();
			$setting_name = $brand['plugin_name'];
			$setting_logo = $brand['menu_icon'];

			if ( current_user_can( $capability ) ) {
				$hook = add_menu_page( $setting_name, $setting_name, 'manage_options', 'wdesign-kit', array( $this, 'wdkit_menu_page_template' ), $setting_logo, 67 );
			}
		}

		/**
		 * Load wdkit page content.
		 *
		 * @since   1.0.0
		 */
		public function wdkit_menu_page_template() {
			echo '<div id="wdesignkit-app"></div>';
		}

		/**
		 * Hide "Need Help" tab in Elementor widgets section when white label is enabled
		 *
		 * @since   2.2.4
		 */
		public function wdkit_elementor_hide_help_tab() {
			if ( \Wdkit_Extension_Api::brand()['hide_docs'] ) {
				wp_add_inline_style(
					'elementor-editor',
					'.elementor-control.elementor-control-Need.Help.elementor-control-type-section{display:none!important;}'
				);
			}
		}
	}

	Wdkit_Enqueue::get_instance();
}