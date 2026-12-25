<?php
/**
 * This file is used to load widget builder files and the builder.
 *
 * @link       https://posimyth.com/
 * @since      1.0.0
 *
 * @package    Wdesignkit
 */

/**
 * Exit if accessed directly.
 * */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use wdkit\Wdkit_Wdesignkit;

require_once __DIR__ . '/class-wdkit-widget-symbols.php';

if ( ! class_exists( 'Wdkit_Widget_Load_Files' ) ) {

	/**
	 * This class used for widget load
	 *
	 * @since 1.0.0
	 */
	class Wdkit_Widget_Load_Files {

		/**
		 *
		 * Ensures only one instance of the class is loaded or can be loaded.
		 *
		 * @var instance
		 * @since 1.0.0
		 */
		private static $instance = null;

		/**
		 * This instance is used to load class
		 *
		 * @since 1.0.0
		 */
		public static function instance() {

			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		/**
		 * This constructor is used to load builder files.
		 *
		 * @since 1.0.0
		 */
		public function __construct() {

			$this->wdkit_default_category();
			$this->wdkit_db_widgetlist();

			$this->wdkit_elementor_load();
			$this->wdkit_gutenberg_load();
			$this->wdkit_bricks_load();
			$this->wdkit_gutenberg_core_load();

			add_action( 'admin_notices', array( __CLASS__, 'wdkit_broken_widget_notice' ) );
		}

		/**
		 * Tell an administrator which widgets were skipped, and why.
		 *
		 * Skipping silently would trade a visible 500 for an invisible missing
		 * widget, which is worse to diagnose. Entries clear themselves: they follow
		 * the file, so fixing or deleting it removes it from the notice.
		 *
		 * @since 2.6.4
		 *
		 * @return void
		 */
		public static function wdkit_broken_widget_notice() {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			self::wdkit_read_meta_cache();

			$skipped = array();
			$in_use  = null;

			foreach ( self::$meta_cache as $key => $entry ) {
				if ( ! isset( $entry['loadable'] ) || ( $entry['loadable'] && empty( $entry['error'] ) ) ) {
					continue;
				}

				$in_use = null === $in_use ? self::wdkit_files_in_use() : $in_use;

				if ( ! isset( $in_use[ $key ] ) ) {
					continue;
				}

				$entry = self::wdkit_php_state( trailingslashit( WDKIT_BUILDER_PATH ) . $key );

				if ( null === $entry ) {
					continue;
				}

				if ( ! $entry['loadable'] ) {
					$skipped[ $key ] = __( 'its PHP contains a syntax error.', 'wdesignkit' );
				} elseif ( ! empty( $entry['error'] ) ) {
					$skipped[ $key ] = $entry['error'];
				}
			}

			if ( empty( $skipped ) ) {
				return;
			}

			$items = '';

			foreach ( $skipped as $key => $reason ) {
				$items .= sprintf( '<li><code>%s</code>: %s</li>', esc_html( $key ), esc_html( $reason ) );
			}

			printf(
				'<div class="notice notice-error"><p><strong>%s</strong> %s</p><ul>%s</ul></div>',
				esc_html__( 'WDesignKit:', 'wdesignkit' ),
				esc_html(
					sprintf(
						/* translators: %d: number of widgets that failed to load */
						_n(
							'%d widget was skipped because its PHP could not be loaded. The rest of the site is unaffected; edit the widget to fix it.',
							'%d widgets were skipped because their PHP could not be loaded. The rest of the site is unaffected; edit them to fix.',
							count( $skipped ),
							'wdesignkit'
						),
						count( $skipped )
					)
				),
				$items // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
			);
		}

		/**
		 * This function is called to load Elementor files, categories, and everything needed for WDesignKit to build with Elementor.
		 *
		 * @since 1.0.0
		 */
		public function wdkit_elementor_load() {
			if ( Wdkit_Wdesignkit::wdkit_is_compatible( 'elementor', 'widget' ) ) {
				require_once WDKIT_INCLUDES . 'widget-load/elementor/class-wdkit-elementor-files-load.php';
			}
		}

		/**
		 * This function is called to load Gutenberg files, categories, and everything needed for WDesignKit to build with Gutenberg.
		 *
		 * @since 1.0.0
		 */
		public function wdkit_gutenberg_load() {
			if ( ! Wdkit_Wdesignkit::wdkit_is_compatible( 'gutenberg', 'widget' ) ) {
				return;
			}

			if ( self::wdkit_needs_block_widgets() ) {
				require_once WDKIT_INCLUDES . 'widget-load/gutenberg/class-wdkit-gutenberg-files-load.php';
			}
		}

		/**
		 * Option holding the cached widget metadata. Never autoloaded.
		 *
		 * @since 2.6.4
		 */
		const META_CACHE_OPTION = 'wdkit_widget_meta_cache';

		/**
		 * Cached widget metadata for this request, or null before it is read.
		 *
		 * @var array|null
		 */
		private static $meta_cache = null;

		/**
		 * Whether anything was added to the cache and it needs writing back.
		 *
		 * @var bool
		 */
		private static $meta_dirty = false;

		/**
		 * Widget files handed to a loader in this request => whether loading failed.
		 *
		 * @var array<string,bool>
		 */
		private static $load_failed = array();

		/**
		 * Read the stored metadata once per request.
		 *
		 * @since 2.9.0
		 *
		 * @return void
		 */
		private static function wdkit_read_meta_cache() {
			if ( null !== self::$meta_cache ) {
				return;
			}

			$stored           = get_option( self::META_CACHE_OPTION, array() );
			self::$meta_cache = is_array( $stored ) ? $stored : array();

			// Priority 1 so this runs before anything that might end the request.
			add_action( 'shutdown', array( __CLASS__, 'wdkit_flush_widget_meta' ), 1 );
		}

		/**
		 * A widget file's path relative to the builder directory.
		 *
		 * @since 2.9.0
		 *
		 * @param string $path Absolute path.
		 *
		 * @return string
		 */
		private static function wdkit_meta_key( $path ) {
			return ltrim( str_replace( wp_normalize_path( WDKIT_BUILDER_PATH ), '', wp_normalize_path( $path ) ), '/' );
		}

		/**
		 * Read a widget's publish_type and widget_id without re-parsing its JSON.
		 *
		 * All four loaders were calling wp_json_file_decode() on every widget on
		 * every request to pull out exactly these two short strings. Measured on a
		 * 71-widget install that is 4 MB of JSON read and parsed per front-end
		 * request, and it grows linearly with the widget count.
		 *
		 * Keyed on the file's own mtime, which is what makes this safe. There is no
		 * flush-on-save call anywhere, so no write path can be forgotten and no
		 * entry can go stale: touching a widget's JSON changes its mtime, which
		 * misses the cache and re-reads. That matters here because the previous
		 * attempt at caching this — the autoloaded wdkit_registered_widgets_*
		 * transients this release had to clean up — relied on explicit invalidation
		 * and rotted into dead rows holding absolute paths.
		 *
		 * Keys are paths relative to WDKIT_BUILDER_PATH for the same reason: an
		 * absolute path is wrong the moment the site is moved.
		 *
		 * @since 2.6.4
		 *
		 * @param string $json_path Absolute path to a widget's JSON.
		 *
		 * @return array|null Keys publish_type and widget_id, or null when unreadable.
		 */
		public static function wdkit_widget_meta( $json_path ) {
			self::wdkit_read_meta_cache();

			$mtime = @filemtime( $json_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

			if ( false === $mtime ) {
				return null;
			}

			$key = self::wdkit_meta_key( $json_path );

			if ( isset( self::$meta_cache[ $key ]['mtime'] ) && (int) self::$meta_cache[ $key ]['mtime'] === (int) $mtime ) {
				return self::$meta_cache[ $key ];
			}

			$json = wp_json_file_decode( $json_path );

			$entry = array(
				'mtime'        => (int) $mtime,
				'publish_type' => ! empty( $json->widget_data->widgetdata->publish_type ) ? (string) $json->widget_data->widgetdata->publish_type : '',
				'widget_id'    => ! empty( $json->widget_data->widgetdata->widget_id ) ? (string) $json->widget_data->widgetdata->widget_id : '',
			);

			self::$meta_cache[ $key ] = $entry;
			self::$meta_dirty         = true;

			return $entry;
		}

		/**
		 * Note a widget that was skipped because its PHP failed while loading.
		 *
		 * The reason is kept with the widget's metadata, so the notice above can show it
		 * to an administrator. Developers also get a warning with WP_DEBUG on.
		 *
		 * @since 2.9.0
		 *
		 * @param string            $php_path Widget PHP file.
		 * @param \Throwable|string $error    What it threw, or the reason.
		 *
		 * @return void
		 */
		public static function wdkit_report_load_error( $php_path, $error ) {
			$message = $error instanceof \Throwable ? $error->getMessage() : (string) $error;
			$message = function_exists( 'mb_substr' ) ? mb_substr( $message, 0, 300 ) : substr( $message, 0, 300 );
			$key     = self::wdkit_meta_key( $php_path );

			self::wdkit_read_meta_cache();
			self::$load_failed[ $key ] = true;

			if ( isset( self::$meta_cache[ $key ] ) && ( ! isset( self::$meta_cache[ $key ]['error'] ) || self::$meta_cache[ $key ]['error'] !== $message ) ) {
				self::$meta_cache[ $key ]['error'] = $message;
				self::$meta_dirty                  = true;
			}

			if ( function_exists( 'wp_trigger_error' ) ) {
				wp_trigger_error( '', sprintf( 'WDesignKit skipped the widget file %1$s: %2$s', basename( $php_path ), $message ), E_USER_WARNING );
			}
		}

		/**
		 * Can this widget's PHP be included without taking the site down?
		 *
		 * Containment, not validation — the write paths are where bad PHP is meant
		 * to be refused. This is the backstop for a file that got onto disk some
		 * other way: an FTP edit, a restored backup, a half-finished deploy, a cloud
		 * download, or a write path that predates the guard. The loaders require_once
		 * every published widget on every request, and neither a parse error nor a
		 * name that is declared twice can be caught by the try/catch around the
		 * include, so one such file takes the whole site to HTTP 500 — front end
		 * included.
		 *
		 * @since 2.6.4
		 *
		 * @param string $php_path Absolute path to a widget's PHP file.
		 *
		 * @return bool True when safe to include.
		 */
		public static function wdkit_php_loadable( $php_path ) {
			$state = self::wdkit_php_state( $php_path );

			if ( null === $state || ! $state['loadable'] ) {
				return false;
			}

			foreach ( $state['declared'] as $symbol => $checks ) {
				if ( ! Wdkit_Widget_Symbols::is_taken( $symbol, $checks ) ) {
					continue;
				}

				// Its own names exist once the file has been loaded; that is not a clash.
				if ( in_array( realpath( $php_path ), get_included_files(), true ) ) {
					break;
				}

				self::wdkit_report_load_error(
					$php_path,
					sprintf(
						/* translators: %s: PHP function or class name */
						__( '"%s" is already declared by other code on this site. Give it a different name.', 'wdesignkit' ),
						$symbol
					)
				);

				return false;
			}

			self::$load_failed += array( self::wdkit_meta_key( $php_path ) => false );

			return true;
		}

		/**
		 * Note a widget whose file does not declare the class it should register.
		 *
		 * A file that does declare it, but left early (say, because WooCommerce is not active),
		 * is not broken and is skipped quietly.
		 *
		 * @since 2.9.0
		 *
		 * @param string $php_path   Widget PHP file, already loaded.
		 * @param string $class_name Class the widget should have.
		 *
		 * @return void
		 */
		public static function wdkit_report_missing_class( $php_path, $class_name ) {
			$state = self::wdkit_php_state( $php_path );

			if ( null === $state || isset( $state['declared'][ strtolower( $class_name ) ] ) ) {
				return;
			}

			/* translators: %s: PHP class name */
			self::wdkit_report_load_error( $php_path, sprintf( __( 'the class "%s" was not found in the file.', 'wdesignkit' ), $class_name ) );
		}

		/**
		 * Widget files the loaders handle on this site, by meta cache key.
		 *
		 * Leaves out unpublished widgets and those of a builder that is off or not active.
		 *
		 * @since 2.9.0
		 *
		 * @return array<string,bool>
		 */
		private static function wdkit_files_in_use() {
			$files = array();

			if ( ! function_exists( 'wdesignkit_get_widget_registry' ) ) {
				return $files;
			}

			$builders = array(
				'elementor'      => did_action( 'elementor/loaded' ),
				'gutenberg'      => true,
				'gutenberg_core' => true,
				'bricks'         => class_exists( 'Bricks\Elements' ),
			);

			foreach ( $builders as $builder => $active ) {
				if ( ! $active || ! Wdkit_Wdesignkit::wdkit_is_compatible( $builder, 'widget' ) ) {
					continue;
				}

				foreach ( wdesignkit_get_widget_registry( $builder ) as $entry ) {
					// The Pro add-on loads the widgets this plugin leaves to it.
					if ( Wdkit_Extension_Api::should_load_entry( $entry, $builder ) || Wdkit_Extension_Api::is_pro_active() ) {
						$files[ self::wdkit_meta_key( $entry['file'] ) ] = true;
					}
				}
			}

			return $files;
		}

		/**
		 * What is known about a widget's PHP file, read once per change of the file.
		 *
		 * token_get_all( TOKEN_PARSE ) rather than the full guard: it runs
		 * in-process in well under a millisecond, where lint() may fork `php -l`.
		 * This runs on front-end requests, so forking is not an option. It catches
		 * parse errors, which is what usually produces the 500; the rarer compile
		 * errors that only `php -l` sees are the write path's job.
		 *
		 * Keyed on mtime in the same cache as the widget metadata, so a steady-state
		 * request does one filemtime() per widget and parses nothing.
		 *
		 * @since 2.9.0
		 *
		 * @param string $php_path Absolute path to a widget's PHP file.
		 *
		 * @return array|null Keys mtime, loadable, declared and maybe error; null when unreadable.
		 */
		private static function wdkit_php_state( $php_path ) {
			self::wdkit_read_meta_cache();

			$mtime = @filemtime( $php_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

			if ( false === $mtime ) {
				return null;
			}

			$key = self::wdkit_meta_key( $php_path );

			if ( isset( self::$meta_cache[ $key ]['mtime'], self::$meta_cache[ $key ]['loadable'], self::$meta_cache[ $key ]['declared'] )
				&& (int) self::$meta_cache[ $key ]['mtime'] === (int) $mtime ) {
				return self::$meta_cache[ $key ];
			}

			$loadable = true;
			$declared = array();

			if ( function_exists( 'token_get_all' ) ) {
				$source = file_get_contents( $php_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

				if ( false === $source ) {
					return null;
				}

				try {
					@token_get_all( $source, TOKEN_PARSE ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					$declared = Wdkit_Widget_Symbols::declared( $source );
				} catch ( \Throwable $e ) {
					$loadable = false;
				}
			}

			self::$meta_cache[ $key ] = array(
				'mtime'    => (int) $mtime,
				'loadable' => $loadable,
				'declared' => $declared,
			);
			self::$meta_dirty         = true;

			return self::$meta_cache[ $key ];
		}

		/**
		 * Write the metadata cache back, once, only when something changed.
		 *
		 * Also drops entries whose file has gone, so a site that churns widgets
		 * cannot grow this option without bound. That sweep only runs on a request
		 * that already had a cache miss, so a steady-state request does no extra
		 * filesystem work and no write at all.
		 *
		 * @since 2.6.4
		 *
		 * @return void
		 */
		public static function wdkit_flush_widget_meta() {
			// A widget that failed before and loaded this time is fine again.
			foreach ( self::$load_failed as $key => $failed ) {
				if ( ! $failed && isset( self::$meta_cache[ $key ]['error'] ) ) {
					unset( self::$meta_cache[ $key ]['error'] );
					self::$meta_dirty = true;
				}
			}

			if ( ! self::$meta_dirty || ! is_array( self::$meta_cache ) ) {
				return;
			}

			$base = trailingslashit( wp_normalize_path( WDKIT_BUILDER_PATH ) );

			foreach ( array_keys( self::$meta_cache ) as $key ) {
				if ( ! is_file( $base . $key ) ) {
					unset( self::$meta_cache[ $key ] );
				}
			}

			self::$meta_dirty = false;

			update_option( self::META_CACHE_OPTION, self::$meta_cache, false );
		}

		/**
		 * Can a block widget be needed by this request?
		 *
		 * Both block loaders scan the builder directory and wp_json_file_decode()
		 * one JSON per widget, so running them on a request that can never render
		 * or edit a block is pure cost — measured on this install as a scan on
		 * /robots.txt, /wp-json/ and admin-ajax alike.
		 *
		 * Deliberately NOT gated on wp_doing_ajax() / wp_is_json_request(). Blocks
		 * have to be registered on init for the REST API too: the block editor
		 * fetches /wp/v2/block-types, and dynamic blocks are rendered through REST.
		 * Skipping REST would break the editor, not just slow it down.
		 *
		 * @since 2.6.4
		 *
		 * @return bool
		 */
		private static function wdkit_needs_block_widgets() {
			// Frontend (and REST, which is not is_admin()): always load so
			// register_block_type() runs and the style/script handles attached to
			// each widget (wp_register_style, render_callback) are enqueued
			// correctly on public pages.
			if ( ! is_admin() ) {
				return true;
			}

			// Skip Elementor editor — $_GET['action'] is set before plugins_loaded
			// and is the most reliable way to detect the Elementor edit screen.
			if ( isset( $_GET['action'] ) && 'elementor' === sanitize_key( wp_unslash( $_GET['action'] ) ) ) {
				return false;
			}

			// Admin: whitelist pages where the block editor can be active.
			// $pagenow is set by WordPress before plugins_loaded — no timing issues,
			// no dependency on post-type registration. Covers all CPTs including
			// ACF-registered ones. Bricks and other builders are excluded automatically
			// because they do not use these pages. admin-ajax.php is excluded too.
			global $pagenow;
			$block_editor_pages = array( 'post.php', 'post-new.php', 'widgets.php', 'customize.php' );

			return in_array( $pagenow, $block_editor_pages, true );
		}

		/**
		 * This function is called to load Gutenberg Core files, categories, and everything needed for WDesignKit to build with Gutenberg.
		 *
		 * @since 1.2.5
		 */
		public function wdkit_gutenberg_core_load() {
			if ( ! Wdkit_Wdesignkit::wdkit_is_compatible( 'gutenberg_core', 'widget' ) ) {
				return;
			}

			// Same lifecycle as the Gutenberg loader above, so the same gate: this
			// one registers core blocks plus an editor-only block category and
			// enqueue_block_editor_assets, none of which any other admin screen
			// can use. It was running its full scan on every request.
			if ( self::wdkit_needs_block_widgets() ) {
				require_once WDKIT_INCLUDES . 'widget-load/gutenberg_core/class-wdkit-gutenberg-core-files-load.php';
			}
		}

		/**
		 * This function is called to load Bricks files, categories, and everything needed for WDesignKit to build with bricks.
		 *
		 * @since 1.0.0
		 */
		public function wdkit_bricks_load() {
			if ( Wdkit_Wdesignkit::wdkit_is_compatible( 'bricks', 'widget' ) ) {
				require_once WDKIT_INCLUDES . 'widget-load/bricks/class-wdkit-bricks-files-load.php';
			}
		}

		/**
		 * Set widget Default Category as WDesignKit
		 *
		 * @since 1.0.0
		 */
		public function wdkit_default_category() {
			$category_list = get_option( 'wkit_builder' );

			$final_category = array( 'WDesignKit' );
			if ( ! empty( $category_list ) && ! in_array( 'WDesignKit', $category_list, true ) ) {
				$final_category = array_merge( $final_category, $category_list );

				update_option( 'wkit_builder', $final_category );
			} elseif ( ! is_array( $category_list ) && empty( $category_list ) ) {
				do_action( 'wdkit_admin_create_default' );
			}
		}

		/**
		 * Store default widget list
		 *
		 * @since 1.0.19
		 */
		public function wdkit_db_widgetlist(){

			$get_db_widget = get_option( 'wkit_deactivate_widgets', [] );

			if ( empty( $get_db_widget ) ) {

				add_option( 'wkit_deactivate_widgets', [], '', 'yes' );
			}
		}
	}

	Wdkit_Widget_Load_Files::instance();
}
