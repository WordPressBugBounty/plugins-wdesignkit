<?php
/**
 * Skip WDesignKit widget libraries that another plugin already loads.
 *
 * Builder widgets enqueue their external JS as `wd_ex_script_<random>` handles. When another
 * plugin (Animation Addons, Happy Addons, ...) already loads GSAP, a second gsap.min.js replaces
 * window.gsap / window.ScrollTrigger, so ScrollSmoother and the widget end up on different
 * instances and pinned sections jitter. Handles never match across plugins, so WordPress cannot
 * dedupe this on its own.
 *
 * Detection reads registered script file names only. GSAP that comes from an import map, an ES
 * module, inline code or a bundle with another name (vendor.js) is not seen; plugins and themes
 * can declare it with the `wdkit_dedupe_provided_libraries` or `wdkit_dedupe_library_handles` filters.
 *
 * @link       https://posimyth.com/
 * @since      2.8.3
 *
 * @package    Wdesignkit
 */

/**
 * Exit if accessed directly.
 * */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Wdkit_Script_Dedupe' ) ) {

	/**
	 * Drops duplicate external library handles added by builder widgets.
	 *
	 * @since 2.8.3
	 */
	class Wdkit_Script_Dedupe {

		/**
		 * Handle prefix the widget builder uses for external JS links.
		 */
		const WDK_PREFIX = 'wd_ex_script_';

		/**
		 * Original src of WDK handles reduced to their inline code, so later passes still see them.
		 *
		 * @var array
		 */
		private static $stripped = array();

		/**
		 * Register the filter on the frontend only (this includes the Elementor preview iframe).
		 *
		 * @since 2.8.3
		 */
		public static function init() {
			if ( is_admin() ) {
				return;
			}

			add_filter( 'print_scripts_array', array( __CLASS__, 'dedupe' ), 20 );
		}

		/**
		 * Library files that must exist only once per page, keyed by file name without `.min.js`.
		 *
		 * @since 2.8.3
		 *
		 * @return array
		 */
		private static function libraries() {
			$libraries = array(
				'gsap',
				'scrolltrigger',
				'scrollsmoother',
				'scrolltoplugin',
				'splittext',
				'draggable',
				'flip',
				'observer',
				'motionpathplugin',
				'textplugin',
				'customease',
				'inertiaplugin',
				'drawsvgplugin',
				'morphsvgplugin',
			);

			/**
			 * Filters the library file names WDesignKit loads only once per page.
			 *
			 * @since 2.8.3
			 *
			 * @param array $libraries Lowercase file names without `.min.js` / `.js`.
			 */
			return (array) apply_filters( 'wdkit_dedupe_script_libraries', $libraries );
		}

		/**
		 * Library key for a registered handle, or '' when it is not a tracked library.
		 *
		 * @since 2.8.3
		 *
		 * @param WP_Scripts $wp_scripts Scripts registry.
		 * @param string     $handle     Script handle.
		 * @param array      $libraries  Tracked library keys.
		 *
		 * @return string
		 */
		private static function library_key( $wp_scripts, $handle, $libraries ) {
			if ( empty( $wp_scripts->registered[ $handle ] ) ) {
				return '';
			}

			$src = isset( self::$stripped[ $handle ] ) ? self::$stripped[ $handle ] : $wp_scripts->registered[ $handle ]->src;
			if ( empty( $src ) ) {
				return '';
			}

			$path = wp_parse_url( (string) $src, PHP_URL_PATH );
			if ( empty( $path ) ) {
				return '';
			}

			return self::match_key( self::file_name( $path ), $libraries );
		}

		/**
		 * Normalised file name of a URL path.
		 *
		 * @since 2.8.3
		 *
		 * @param string $path URL path.
		 *
		 * @return string
		 */
		private static function file_name( $path ) {
			return self::normalize( basename( $path ) );
		}

		/**
		 * Normalised library name: gsap-3.12.5.min.js, gsap@3.12.5 and scroll-trigger.min.js become
		 * gsap, gsap and scrolltrigger.
		 *
		 * @since 2.8.3
		 *
		 * @param string $file File name.
		 *
		 * @return string
		 */
		private static function normalize( $file ) {
			$file = strtolower( (string) $file );
			$file = preg_replace( '/\.(m|c)?js$/', '', $file );
			$file = preg_replace( '/[.\-_]min$/', '', $file );
			$file = preg_replace( '/[.\-_@]v?\d+(\.\d+)*([.\-](alpha|beta|rc)\.?\d*)?$/', '', $file );
			$file = preg_replace( '/[.\-_](min|umd|esm|latest)$/', '', $file );
			$file = preg_replace( '/[.\-_](min|umd|esm|latest)$/', '', $file );

			return preg_replace( '/[^a-z0-9]/', '', $file );
		}

		/**
		 * Library key for a normalised file name, or ''.
		 *
		 * @since 2.8.3
		 *
		 * @param string $file      Normalised file name.
		 * @param array  $libraries Tracked library keys.
		 *
		 * @return string
		 */
		private static function match_key( $file, $libraries ) {
			return in_array( $file, $libraries, true ) ? $file : '';
		}

		/**
		 * Whether a handle was added by a builder widget.
		 *
		 * @since 2.8.3
		 *
		 * @param string $handle Script handle.
		 *
		 * @return bool
		 */
		private static function is_wdk( $handle ) {
			return 0 === strpos( $handle, self::WDK_PREFIX );
		}

		/**
		 * Whether another plugin's handle really is GSAP. Core and GSAP-only plugin names
		 * (ScrollTrigger, ScrollSmoother, ...) count by name; generic names such as observer.js,
		 * flip.js, draggable.js, split-text.js or text-plugin.js need "gsap" in their URL or a dependency on a gsap core handle.
		 *
		 * @since 2.8.3
		 *
		 * @param WP_Scripts $wp_scripts Scripts registry.
		 * @param string     $handle     Script handle.
		 * @param string     $key        Library key of the handle.
		 *
		 * @return bool
		 */
		private static function is_gsap_source( $wp_scripts, $handle, $key ) {
			if ( ! in_array( $key, array( 'observer', 'flip', 'draggable', 'splittext', 'textplugin' ), true ) ) {
				return true;
			}

			$script = $wp_scripts->registered[ $handle ];
			if ( false !== stripos( (string) $script->src, 'gsap' ) ) {
				return true;
			}

			foreach ( (array) $script->deps as $dep ) {
				// gsap-core.js has no CSSPlugin, so it is not a 'gsap' provider, but plugins on it are GSAP.
				if ( '' !== self::library_key( $wp_scripts, (string) $dep, array( 'gsap', 'gsapcore' ) ) ) {
					return true;
				}
			}

			return false;
		}

		/**
		 * Script group of a queued handle: 0 head, 1 footer.
		 *
		 * @since 2.8.3
		 *
		 * @param WP_Scripts $wp_scripts Scripts registry.
		 * @param string     $handle     Script handle.
		 *
		 * @return int
		 */
		private static function group( $wp_scripts, $handle ) {
			if ( isset( $wp_scripts->groups[ $handle ] ) ) {
				return (int) $wp_scripts->groups[ $handle ];
			}

			return (int) $wp_scripts->get_data( $handle, 'group' );
		}

		/**
		 * Whether a handle carries inline code or localized data that would be lost if it was dropped.
		 *
		 * @since 2.8.3
		 *
		 * @param WP_Scripts $wp_scripts Scripts registry.
		 * @param string     $handle     Script handle.
		 *
		 * @return bool
		 */
		private static function has_inline( $wp_scripts, $handle ) {
			foreach ( array( 'before', 'after', 'data' ) as $key ) {
				if ( ! empty( $wp_scripts->get_data( $handle, $key ) ) ) {
					return true;
				}
			}

			return false;
		}

		/**
		 * Kept WDK GSAP plugins (ScrollTrigger, ...) next to another plugin's core would mix versions.
		 * Use the other plugin's own registered copy of the same plugin, or else load the WDK copy
		 * from the CDN at the other core's version. Only called when no WDK core prints.
		 *
		 * @since 2.8.3
		 *
		 * @param WP_Scripts $wp_scripts Scripts registry.
		 * @param array      $kept       Handles to print, in final order.
		 * @param string     $core       The other plugin's GSAP core handle.
		 * @param array      $libraries  Tracked library keys.
		 *
		 * @return array
		 */
		private static function match_core( $wp_scripts, $kept, $core, $libraries ) {
			/**
			 * Filters whether WDK GSAP plugins follow the GSAP core version another plugin loads.
			 *
			 * @since 2.8.3
			 *
			 * @param bool $match Default true.
			 */
			if ( ! apply_filters( 'wdkit_dedupe_match_core_version', true ) ) {
				return $kept;
			}

			$version = null;
			foreach ( $kept as $i => $handle ) {
				$handle = (string) $handle;
				$key    = self::library_key( $wp_scripts, $handle, $libraries );
				if ( ! self::is_wdk( $handle ) || '' === $key || 'gsap' === $key || self::has_inline( $wp_scripts, $handle ) ) {
					continue;
				}

				$group = self::group( $wp_scripts, $handle );
				$own   = self::registered_copy( $wp_scripts, $key, $libraries, $kept, $i, $group );
				if ( '' !== $own ) {
					$wp_scripts->groups[ $own ] = $group;
					$kept[ $i ]                 = $own;
					continue;
				}

				// Bonus plugins (SplitText, ...) changed their API in 3.13; leave them as they are.
				$file = in_array( $key, array( 'scrollsmoother', 'splittext', 'inertiaplugin', 'drawsvgplugin', 'morphsvgplugin' ), true ) ? '' : self::cdn_file( $key );
				$src  = (string) $wp_scripts->registered[ $handle ]->src;
				if ( '' === $file || ! preg_match( '#^(https?:)?//(cdnjs\.cloudflare\.com|cdn\.jsdelivr\.net|unpkg\.com)/.*gsap#i', $src ) ) {
					continue;
				}

				if ( null === $version ) {
					$version = self::core_version( $wp_scripts, $core );
				}
				if ( '' !== $version ) {
					$wp_scripts->registered[ $handle ]->src = 'https://cdn.jsdelivr.net/npm/gsap@' . $version . '/dist/' . $file . '.min.js';
					$wp_scripts->registered[ $handle ]->ver = null;
				}
			}

			return $kept;
		}

		/**
		 * Another plugin's registered (not necessarily enqueued) copy of a GSAP plugin that can take
		 * position $i: every dependency printed already or earlier in $kept in the same pass or before,
		 * and no defer/async strategy. '' when there is none.
		 *
		 * @since 2.8.3
		 *
		 * @param WP_Scripts $wp_scripts Scripts registry.
		 * @param string     $key        Library key.
		 * @param array      $libraries  Tracked library keys.
		 * @param array      $kept       Handles to print, in final order.
		 * @param int        $i          Position the copy would take.
		 * @param int        $group      Script group of that position.
		 *
		 * @return string
		 */
		private static function registered_copy( $wp_scripts, $key, $libraries, $kept, $i, $group ) {
			$done   = (array) $wp_scripts->done;
			$before = array_slice( $kept, 0, $i );
			foreach ( $wp_scripts->registered as $handle => $script ) {
				$handle = (string) $handle;
				if ( self::is_wdk( $handle ) || in_array( $handle, $done, true ) || in_array( $handle, $kept, true ) ) {
					continue;
				}
				if ( $key !== self::library_key( $wp_scripts, $handle, $libraries ) || ! self::is_gsap_source( $wp_scripts, $handle, $key ) ) {
					continue;
				}
				if ( $wp_scripts->get_data( $handle, 'strategy' ) ) {
					continue;
				}

				$ready = true;
				foreach ( (array) $script->deps as $dep ) {
					if ( in_array( $dep, $done, true ) ) {
						continue;
					}
					if ( ! in_array( $dep, $before, true ) || self::group( $wp_scripts, $dep ) > $group ) {
						$ready = false;
						break;
					}
				}
				if ( $ready ) {
					return $handle;
				}
			}

			return '';
		}

		/**
		 * Version of a GSAP core handle: the banner of a local file first, then a CDN or file-name
		 * version (gsap@3.14.1, /gsap/3.14.1/, gsap-3.14.1.min.js). '' when unknown.
		 *
		 * @since 2.8.3
		 *
		 * @param WP_Scripts $wp_scripts Scripts registry.
		 * @param string     $handle     GSAP core handle.
		 *
		 * @return string
		 */
		private static function core_version( $wp_scripts, $handle ) {
			$src  = (string) $wp_scripts->registered[ $handle ]->src;
			$path = (string) wp_parse_url( $src, PHP_URL_PATH );
			$host = wp_parse_url( $src, PHP_URL_HOST );
			$base = (string) wp_parse_url( content_url(), PHP_URL_PATH );

			if ( '' !== $path && '' !== $base && 0 === strpos( $path, $base . '/' ) && ( empty( $host ) || wp_parse_url( content_url(), PHP_URL_HOST ) === $host ) ) {
				$file = WP_CONTENT_DIR . substr( $path, strlen( $base ) );
				if ( false === strpos( $file, '..' ) && is_readable( $file ) ) {
					$banner = (string) file_get_contents( $file, false, null, 0, 300 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
					if ( preg_match( '/GSAP\s+(3\.\d+\.\d+)\s/', $banner, $m ) ) {
						return $m[1];
					}
				}
			}

			if ( preg_match( '#gsap@(3\.\d+\.\d+)(/|$)#i', $path, $m ) || preg_match( '#/gsap/(3\.\d+\.\d+)/[^/]+$#i', $path, $m ) || preg_match( '#/gsap[.\-_@]v?(3\.\d+\.\d+)(\.min)?\.js$#i', $path, $m ) ) {
				return $m[1];
			}

			return '';
		}

		/**
		 * GSAP dist file name of a library key, or ''.
		 *
		 * @since 2.8.3
		 *
		 * @param string $key Library key.
		 *
		 * @return string
		 */
		private static function cdn_file( $key ) {
			$files = array(
				'scrolltrigger'    => 'ScrollTrigger',
				'scrollsmoother'   => 'ScrollSmoother',
				'scrolltoplugin'   => 'ScrollToPlugin',
				'splittext'        => 'SplitText',
				'draggable'        => 'Draggable',
				'flip'             => 'Flip',
				'observer'         => 'Observer',
				'motionpathplugin' => 'MotionPathPlugin',
				'textplugin'       => 'TextPlugin',
				'customease'       => 'CustomEase',
				'inertiaplugin'    => 'InertiaPlugin',
				'drawsvgplugin'    => 'DrawSVGPlugin',
				'morphsvgplugin'   => 'MorphSVGPlugin',
			);

			return isset( $files[ $key ] ) ? $files[ $key ] : '';
		}

		/**
		 * Library keys a printed or queued handle provides: declared via filter, GSAP's all.js
		 * bundle (every library), or the one key of its file name.
		 *
		 * @since 2.8.3
		 *
		 * @param WP_Scripts $wp_scripts Scripts registry.
		 * @param string     $handle     Script handle.
		 * @param array      $libraries  Tracked library keys.
		 * @param array      $declared   Handle => keys from the wdkit_dedupe_library_handles filter.
		 * @param bool       $is_wdk     Whether the handle is a WDK one.
		 *
		 * @return array
		 */
		private static function provided_keys( $wp_scripts, $handle, $libraries, $declared, $is_wdk ) {
			if ( ! $is_wdk && isset( $declared[ $handle ] ) ) {
				return array_values( array_intersect( array_map( 'strtolower', array_map( 'strval', (array) $declared[ $handle ] ) ), $libraries ) );
			}

			$key = self::library_key( $wp_scripts, $handle, $libraries );
			if ( '' !== $key ) {
				return ( $is_wdk || self::is_gsap_source( $wp_scripts, $handle, $key ) ) ? array( $key ) : array();
			}

			// gsap/dist/all.js bundles the core and the public plugins; the former Club plugins
			// (ScrollSmoother, SplitText, ...) only since 3.13, so they count only for a known 3.13+ file.
			if ( ! $is_wdk && ! empty( $wp_scripts->registered[ $handle ]->src ) ) {
				$path = (string) wp_parse_url( (string) $wp_scripts->registered[ $handle ]->src, PHP_URL_PATH );
				if ( 'all' === self::file_name( $path ) && false !== stripos( $path, 'gsap' ) ) {
					$version = self::core_version( $wp_scripts, $handle );
					if ( '' !== $version && version_compare( $version, '3.13.0', '>=' ) ) {
						return $libraries;
					}
					return array_values( array_diff( $libraries, array( 'scrollsmoother', 'splittext', 'inertiaplugin', 'drawsvgplugin', 'morphsvgplugin' ) ) );
				}
			}

			return array();
		}

		/**
		 * Print only a WDK handle's inline code and localized data: WordPress skips the file when
		 * the source is empty.
		 *
		 * @since 2.8.3
		 *
		 * @param WP_Scripts $wp_scripts Scripts registry.
		 * @param string     $handle     Script handle.
		 */
		private static function strip( $wp_scripts, $handle ) {
			if ( ! isset( self::$stripped[ $handle ] ) ) {
				self::$stripped[ $handle ] = $wp_scripts->registered[ $handle ]->src;
			}
			$wp_scripts->registered[ $handle ]->src = false;
		}

		/**
		 * Give stripped WDK handles their file back.
		 *
		 * @since 2.8.3
		 *
		 * @param WP_Scripts $wp_scripts Scripts registry.
		 * @param array      $handles    Script handles.
		 */
		private static function restore( $wp_scripts, $handles ) {
			foreach ( $handles as $handle ) {
				$handle = (string) $handle;
				if ( isset( self::$stripped[ $handle ] ) ) {
					$wp_scripts->registered[ $handle ]->src = self::$stripped[ $handle ];
					unset( self::$stripped[ $handle ] );
				}
			}
		}

		/**
		 * Remove WDK library handles when the same library is already printed or about to be, and
		 * make sure the other plugin's copy prints where the WDK copy would have.
		 *
		 * @since 2.8.3
		 *
		 * @param array $to_do Handles about to be printed.
		 *
		 * @return array
		 */
		public static function dedupe( $to_do ) {
			global $wp_scripts;

			if ( ! is_array( $to_do ) || ! ( $wp_scripts instanceof WP_Scripts ) ) {
				return $to_do;
			}

			$libraries = self::libraries();
			if ( empty( $libraries ) ) {
				return $to_do;
			}

			$done = (array) $wp_scripts->done;

			/**
			 * Filters the libraries already provided on the page in a way WDesignKit cannot see,
			 * e.g. GSAP bundled into a theme file, an ES module or an import map.
			 *
			 * @since 2.8.3
			 *
			 * @param array $provided Library keys such as 'gsap' or 'scrolltrigger'.
			 */
			// Value: script group the library prints in (-1 printed already, 0 head, 1 footer).
			$provided = array_fill_keys( array_map( 'strtolower', array_map( 'strval', (array) apply_filters( 'wdkit_dedupe_provided_libraries', array() ) ) ), -1 );

			/**
			 * Filters other plugins' handles that load GSAP in a file WDesignKit cannot recognise by name,
			 * e.g. a vendor.js bundle. Map each handle to the library keys it provides.
			 *
			 * @since 2.8.3
			 *
			 * @param array $handles Handle => array of keys, e.g. array( 'my-vendor' => array( 'gsap', 'scrolltrigger' ) ).
			 */
			$declared = (array) apply_filters( 'wdkit_dedupe_library_handles', array() );

			$foreign = array(); // Non-WDK GSAP handles in this batch.
			$core    = '';      // Another plugin's GSAP core; the last one printed wins window.gsap.
			foreach ( array_merge( $done, $to_do ) as $handle ) {
				$handle = (string) $handle;
				$is_wdk = self::is_wdk( $handle );
				$queued = ! in_array( $handle, $done, true );
				if ( $is_wdk && $queued ) {
					continue;
				}
				// A WDK handle stripped to inline-only printed no file, so it provides nothing.
				if ( $is_wdk && isset( self::$stripped[ $handle ] ) ) {
					continue;
				}
				// A deferred or async copy runs after blocking widget JS, so it cannot replace a WDK
				// copy, whether it is queued now or already printed in the head.
				if ( ! $is_wdk && $wp_scripts->get_data( $handle, 'strategy' ) ) {
					continue;
				}
				foreach ( self::provided_keys( $wp_scripts, $handle, $libraries, $declared, $is_wdk ) as $key ) {
					$group            = $queued ? self::group( $wp_scripts, $handle ) : -1;
					$provided[ $key ] = isset( $provided[ $key ] ) ? min( $provided[ $key ], $group ) : $group;
					if ( ! $is_wdk && $queued ) {
						$foreign[ $handle ] = true;
					}
					if ( ! $is_wdk && 'gsap' === $key ) {
						$core = $handle;
					}
				}
			}

			$kept      = array();
			$anchor    = -1;    // Position in $kept where the first dropped WDK library would have printed.
			$wdk_core  = false; // Whether a WDK GSAP core file still prints.
			foreach ( $to_do as $handle ) {
				$key = self::library_key( $wp_scripts, (string) $handle, $libraries );
				if ( self::is_wdk( (string) $handle ) && '' !== $key ) {
					// Only a copy that prints in the same pass or earlier can replace this one.
					$group = self::group( $wp_scripts, (string) $handle );
					if ( isset( $provided[ $key ] ) && $provided[ $key ] <= $group ) {
						if ( $anchor < 0 ) {
							$anchor = count( $kept );
						}
						if ( ! self::has_inline( $wp_scripts, (string) $handle ) ) {
							continue;
						}
						// Keep only its inline code and localized data: WordPress prints those
						// without a file when the source is empty.
						self::strip( $wp_scripts, (string) $handle );
						$kept[] = $handle;
						continue;
					}
					self::restore( $wp_scripts, array( (string) $handle ) );
					// First WDK copy wins; later widgets reuse it.
					$provided[ $key ] = isset( $provided[ $key ] ) ? min( $provided[ $key ], $group ) : $group;
					if ( 'gsap' === $key ) {
						$wdk_core = true;
					}
				}
				$kept[] = $handle;
			}

			if ( $anchor >= 0 && ! empty( $foreign ) ) {
				$moved = self::move_up( $wp_scripts, $kept, $anchor, $foreign );
				if ( null === $moved ) {
					// The other copy cannot print before the widget JS: keep the WDK copies as in 2.8.2.
					self::restore( $wp_scripts, $to_do );
					return $to_do;
				}
				$kept = $moved;
			}

			if ( '' !== $core && ! $wdk_core ) {
				$kept = self::match_core( $wp_scripts, $kept, $core, $libraries );
			}

			return $kept;
		}

		/**
		 * Another plugin's GSAP printing after the dropped WDK copy would leave widget JS without it.
		 * Move those handles, with the not yet printed scripts they need, up to that slot in their own
		 * order. Returns null when a handle's chain includes a WDK script, so it cannot move.
		 *
		 * @since 2.8.3
		 *
		 * @param WP_Scripts $wp_scripts Scripts registry.
		 * @param array      $kept       Handles to print.
		 * @param int        $anchor     Slot of the first dropped WDK copy.
		 * @param array      $foreign    Other plugins' GSAP handles, as keys.
		 *
		 * @return array|null
		 */
		private static function move_up( $wp_scripts, $kept, $anchor, $foreign ) {
			$head = array_slice( $kept, 0, $anchor );
			$move = array();
			$tail = array();
			foreach ( array_slice( $kept, $anchor ) as $handle ) {
				if ( ! isset( $foreign[ $handle ] ) ) {
					$tail[] = $handle;
					continue;
				}

				// Scripts in $tail this handle needs, directly or through other deps.
				$need  = array();
				$queue = (array) $wp_scripts->registered[ $handle ]->deps;
				while ( $queue ) {
					$dep = (string) array_shift( $queue );
					if ( isset( $need[ $dep ] ) || ! in_array( $dep, $tail, true ) ) {
						continue;
					}
					$need[ $dep ] = true;
					if ( isset( $wp_scripts->registered[ $dep ] ) ) {
						$queue = array_merge( $queue, (array) $wp_scripts->registered[ $dep ]->deps );
					}
				}

				$blocked = false;
				foreach ( array_keys( $need ) as $dep ) {
					if ( self::is_wdk( $dep ) ) {
						$blocked = true;
						break;
					}
				}
				if ( $blocked ) {
					return null;
				}

				$rest = array();
				foreach ( $tail as $queued ) {
					if ( isset( $need[ $queued ] ) ) {
						$move[] = $queued;
					} else {
						$rest[] = $queued;
					}
				}
				$tail   = $rest;
				$move[] = $handle;
			}

			return array_merge( $head, $move, $tail );
		}
	}

	Wdkit_Script_Dedupe::init();
}
