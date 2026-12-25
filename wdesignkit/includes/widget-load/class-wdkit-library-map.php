<?php
/**
 * Serve the libraries bundled in assets/vendor/ in place of their CDN copies.
 *
 * Widgets built with the widget builder store "external links" (Editor_Link) that the generated
 * widget PHP enqueues as `wdkit_ex_script_<id>` / `wd_css_ex_1_<id>` handles (and the older or
 * builder-specific prefixes listed in handle_prefixes()). When such a handle points at a known CDN
 * URL of a library that ships with the plugin, the local copy is printed instead, so the page makes
 * no request to that CDN. The builder's library picker inserts portable
 * `wdkit-lib://<lib>/<version>/<file>` URLs, which always resolve to the local copy.
 *
 * Only libraries under a GPL-compatible licence are bundled (see assets/vendor/README.md). Any other
 * URL, including GSAP, passes through unchanged: it is the widget author's own choice.
 *
 * @link       https://posimyth.com/
 * @since      2.8.7
 *
 * @package    Wdesignkit
 */

/**
 * Exit if accessed directly.
 * */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Wdkit_Library_Map' ) ) {

	/**
	 * Maps builder widget library URLs to the copies bundled with the plugin.
	 *
	 * @since 2.8.7
	 */
	class Wdkit_Library_Map {

		/**
		 * Portable URL scheme for bundled libraries: wdkit-lib://<lib>/<version>/<file>.
		 */
		const SCHEME = 'wdkit-lib://';

		/**
		 * Exact CDN URL (host + path, no scheme or query) => local path under assets/vendor/.
		 *
		 * @var array|null
		 */
		private static $cdn_table = null;

		/**
		 * Register the filters. They run everywhere a builder widget can print its libraries:
		 * the front end (including the Elementor and Bricks editor iframes) and the block editor.
		 *
		 * @since 2.8.7
		 */
		public static function init() {
			add_filter( 'script_loader_src', array( __CLASS__, 'filter_src' ), 10, 2 );
			add_filter( 'style_loader_src', array( __CLASS__, 'filter_src' ), 10, 2 );
			add_filter( 'wp_resource_hints', array( __CLASS__, 'filter_resource_hints' ), 10, 2 );
		}

		/**
		 * wp_resource_hints: WordPress adds a dns-prefetch hint for the host of every queued
		 * script and style, read from the registered src. Drop the hint for a CDN host whose only
		 * queued files are served from the bundled copies, so the page does not contact it.
		 *
		 * @since 2.8.7
		 *
		 * @param array  $urls          Hint URLs (strings or arrays with 'href').
		 * @param string $relation_type Hint relation.
		 *
		 * @return array
		 */
		public static function filter_resource_hints( $urls, $relation_type ) {
			if ( 'dns-prefetch' !== $relation_type || ! is_array( $urls ) ) {
				return $urls;
			}

			$mapped = array(); // Hosts of queued files that are served locally.
			$kept   = array(); // Hosts of queued files still loaded from there.
			foreach ( array( wp_scripts(), wp_styles() ) as $deps ) {
				if ( ! ( $deps instanceof WP_Dependencies ) || empty( $deps->queue ) ) {
					continue;
				}
				foreach ( $deps->queue as $handle ) {
					if ( empty( $deps->registered[ $handle ]->src ) || ! is_string( $deps->registered[ $handle ]->src ) ) {
						continue;
					}
					$src  = $deps->registered[ $handle ]->src;
					$host = wp_parse_url( $src, PHP_URL_HOST );
					if ( empty( $host ) ) {
						continue;
					}
					$host = strtolower( $host );
					if ( self::is_external_link_handle( $handle ) && '' !== self::resolve( $src ) ) {
						$mapped[ $host ] = true;
					} else {
						$kept[ $host ] = true;
					}
				}
			}

			$drop = array_diff_key( $mapped, $kept );
			if ( empty( $drop ) ) {
				return $urls;
			}

			foreach ( $urls as $key => $url ) {
				$href = is_array( $url ) ? ( isset( $url['href'] ) ? $url['href'] : '' ) : $url;
				$host = wp_parse_url( (string) $href, PHP_URL_HOST );
				if ( empty( $host ) && is_string( $href ) && false === strpos( $href, '/' ) ) {
					$host = $href;
				}
				if ( ! empty( $host ) && isset( $drop[ strtolower( $host ) ] ) ) {
					unset( $urls[ $key ] );
				}
			}

			return array_values( $urls );
		}

		/**
		 * Handle prefixes the widget builder writes for external links.
		 *
		 * - wdkit_ex_script_ : JS, Elementor and Gutenberg widgets (2.8.7+).
		 * - wd_ex_script_    : JS, widgets generated before 2.8.7.
		 * - wd_css_ex_       : CSS, Elementor, Gutenberg and Bricks widgets (wd_css_ex_1_<id>).
		 * - my_child_script_ : JS, Bricks widgets.
		 * - wdkit-ext-js- / wdkit-ext-css- : Gutenberg Core widgets.
		 *
		 * @since 2.8.7
		 *
		 * @return array
		 */
		public static function handle_prefixes() {
			$prefixes = array( 'wdkit_ex_script_', 'wd_ex_script_', 'wd_css_ex_', 'my_child_script_', 'wdkit-ext-js-', 'wdkit-ext-css-' );

			/**
			 * Filters the handle prefixes whose CDN URLs are swapped for bundled copies.
			 *
			 * @since 2.8.7
			 *
			 * @param array $prefixes Handle prefixes.
			 */
			return (array) apply_filters( 'wdkit_library_map_handle_prefixes', $prefixes );
		}

		/**
		 * Bundled libraries.
		 *
		 * Each version lists the folder under assets/vendor/, the JS/CSS files that can be loaded
		 * (relative to that folder) and the CDN folders that publish those same files under the same
		 * relative paths. A CDN URL maps only when it is exactly one of those folders plus one of
		 * those files.
		 *
		 * @since 2.8.7
		 *
		 * @return array
		 */
		public static function libraries() {
			// The CDN addresses below are lookup keys only: a widget that names one of them gets the
			// bundled file under assets/vendor/ instead. Nothing here is requested from these hosts.
			// phpcs:disable PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- CDN URLs are matched and replaced by local files, never loaded.
			$fa_files = array( 'css/all.min.css' );
			$fa_cdn   = function ( $version ) {
				return array(
					'cdnjs.cloudflare.com/ajax/libs/font-awesome/' . $version . '/',
					'cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@' . $version . '/',
					'unpkg.com/@fortawesome/fontawesome-free@' . $version . '/',
				);
			};

			return array(
				'fontawesome'    => array(
					'name'     => 'Font Awesome Free',
					'license'  => 'CC BY 4.0 (icons), SIL OFL 1.1 (fonts), MIT (code)',
					'versions' => array(
						'7.0.1' => array(
							'path'  => 'fontawesome/7.0.1',
							'files' => $fa_files,
							'cdn'   => $fa_cdn( '7.0.1' ),
						),
						'6.7.2' => array(
							'path'  => 'fontawesome',
							'files' => $fa_files,
							'cdn'   => $fa_cdn( '6.7.2' ),
						),
						'6.5.1' => array(
							'path'  => 'fontawesome/6.5.1',
							'files' => $fa_files,
							'cdn'   => $fa_cdn( '6.5.1' ),
						),
					),
				),
				'swiper'         => array(
					'name'     => 'Swiper',
					'license'  => 'MIT',
					'versions' => array(
						'11.2.10' => array(
							'path'  => 'swiper/11.2.10',
							'files' => array( 'swiper-bundle.min.js', 'swiper-bundle.min.css' ),
							// The unversioned jsDelivr URL serves the newest Swiper; the bundled 11.x stands in for it.
							'cdn'   => array(
								'cdn.jsdelivr.net/npm/swiper/',
								'cdn.jsdelivr.net/npm/swiper@11/',
								'cdn.jsdelivr.net/npm/swiper@11.2.10/',
								'unpkg.com/swiper@11/',
								'unpkg.com/swiper@11.2.10/',
								'cdnjs.cloudflare.com/ajax/libs/Swiper/11.2.10/',
							),
						),
						'5.4.5'   => array(
							'path'  => 'swiper/5.4.5',
							'files' => array( 'js/swiper.min.js', 'css/swiper.min.css' ),
							'cdn'   => array(
								'unpkg.com/swiper@5.4.5/',
								'cdn.jsdelivr.net/npm/swiper@5.4.5/',
								'cdnjs.cloudflare.com/ajax/libs/Swiper/5.4.5/',
							),
						),
					),
				),
				'slick-carousel' => array(
					'name'     => 'Slick Carousel',
					'license'  => 'MIT',
					'versions' => array(
						'1.8.1' => array(
							'path'  => 'slick-carousel/1.8.1',
							'files' => array( 'slick.min.js', 'slick.js', 'slick.css', 'slick-theme.css' ),
							'cdn'   => array(
								'cdnjs.cloudflare.com/ajax/libs/slick-carousel/1.8.1/',
								'cdn.jsdelivr.net/npm/slick-carousel@1.8.1/slick/',
								'unpkg.com/slick-carousel@1.8.1/slick/',
							),
						),
					),
				),
				'owl-carousel'   => array(
					'name'     => 'Owl Carousel 2',
					'license'  => 'MIT',
					'versions' => array(
						'2.3.4' => array(
							'path'  => 'owl-carousel/2.3.4',
							'files' => array( 'owl.carousel.min.js', 'owl.carousel.js', 'assets/owl.carousel.min.css', 'assets/owl.carousel.css', 'assets/owl.theme.default.min.css', 'assets/owl.theme.default.css', 'assets/owl.theme.green.min.css', 'assets/owl.theme.green.css' ),
							'cdn'   => array(
								'cdnjs.cloudflare.com/ajax/libs/OwlCarousel2/2.3.4/',
								'cdn.jsdelivr.net/npm/owl.carousel@2.3.4/dist/',
								'unpkg.com/owl.carousel@2.3.4/dist/',
							),
						),
					),
				),
				'lenis'          => array(
					'name'     => 'Lenis',
					'license'  => 'MIT',
					'versions' => array(
						'1.3.3' => array(
							'path'  => 'lenis/1.3.3',
							'files' => array( 'dist/lenis.min.js', 'dist/lenis.css' ),
							'cdn'   => array(
								'cdn.jsdelivr.net/npm/lenis@1.3.3/',
								'unpkg.com/lenis@1.3.3/',
							),
						),
					),
				),
				'split-type'     => array(
					'name'     => 'SplitType',
					'license'  => 'ISC',
					'versions' => array(
						'0.3.3' => array(
							'path'  => 'split-type/0.3.3',
							'files' => array( 'umd/index.min.js' ),
							'cdn'   => array(
								'unpkg.com/split-type@0.3.3/',
								'cdn.jsdelivr.net/npm/split-type@0.3.3/',
							),
						),
					),
				),
				'pdfjs'          => array(
					'name'     => 'PDF.js',
					'license'  => 'Apache-2.0',
					'versions' => array(
						'2.11.338' => array(
							'path'  => 'pdfjs/2.11.338',
							'files' => array( 'pdf.min.js', 'pdf.worker.min.js' ),
							'cdn'   => array(
								'cdnjs.cloudflare.com/ajax/libs/pdf.js/2.11.338/',
								'cdn.jsdelivr.net/npm/pdfjs-dist@2.11.338/build/',
								'unpkg.com/pdfjs-dist@2.11.338/build/',
							),
						),
					),
				),
				'tilt'           => array(
					'name'     => 'Tilt.js',
					'license'  => 'MIT',
					'versions' => array(
						'1.0.3' => array(
							'path'  => 'tilt/1.0.3',
							'files' => array( 'tilt.jquery.min.js', 'tilt.jquery.js' ),
							'cdn'   => array(
								'cdnjs.cloudflare.com/ajax/libs/tilt.js/1.0.3/',
							),
						),
					),
				),
			);
			// phpcs:enable PluginCheck.CodeAnalysis.Offloading.OffloadedContent
		}

		/**
		 * Exact URL table built from libraries(): 'host/path' => local path under assets/vendor/.
		 *
		 * @since 2.8.7
		 *
		 * @return array
		 */
		public static function cdn_table() {
			if ( null !== self::$cdn_table ) {
				return self::$cdn_table;
			}

			$table = array();
			foreach ( self::libraries() as $library ) {
				foreach ( $library['versions'] as $version ) {
					foreach ( $version['cdn'] as $prefix ) {
						foreach ( $version['files'] as $file ) {
							$table[ $prefix . $file ] = $version['path'] . '/' . $file;
						}
					}
				}
			}

			self::$cdn_table = $table;

			return $table;
		}

		/**
		 * URL of a file under assets/vendor/.
		 *
		 * @since 2.8.7
		 *
		 * @param string $local   Path under assets/vendor/.
		 * @param string $version Library version, used as the cache-busting query.
		 *
		 * @return string
		 */
		private static function local_url( $local, $version ) {
			return add_query_arg( 'ver', rawurlencode( $version ), WDKIT_ASSETS . 'vendor/' . $local );
		}

		/**
		 * Local URL for a wdkit-lib:// URL or a known CDN URL of a bundled library, '' otherwise.
		 *
		 * WordPress prefixes a src that is not http(s):// or // with the site URL before the
		 * loader filters run, so a wdkit-lib:// URL is found anywhere in the string.
		 *
		 * @since 2.8.7
		 *
		 * @param string $url Script or style URL.
		 *
		 * @return string
		 */
		public static function resolve( $url ) {
			$url = trim( (string) $url );
			if ( '' === $url ) {
				return '';
			}

			// Drop query string and fragment.
			$url = preg_replace( '/[?#].*$/s', '', $url );

			$pos = stripos( $url, self::SCHEME );
			if ( false !== $pos ) {
				return self::resolve_scheme( substr( $url, $pos + strlen( self::SCHEME ) ) );
			}

			if ( ! preg_match( '#^(?:https?:)?//([^/]+)(/.*)$#i', $url, $m ) ) {
				return '';
			}

			$key   = strtolower( $m[1] ) . $m[2];
			$table = self::cdn_table();
			if ( ! isset( $table[ $key ] ) ) {
				return '';
			}

			return self::local_url( $table[ $key ], self::version_of( $table[ $key ] ) );
		}

		/**
		 * Local URL for the part of a wdkit-lib:// URL after the scheme ('<lib>/<version>/<file>').
		 *
		 * @since 2.8.7
		 *
		 * @param string $rest Library, version and file.
		 *
		 * @return string
		 */
		private static function resolve_scheme( $rest ) {
			$parts = explode( '/', ltrim( (string) $rest, '/' ), 3 );
			if ( 3 !== count( $parts ) ) {
				return '';
			}

			list( $lib, $version, $file ) = $parts;
			$libraries                    = self::libraries();
			if ( empty( $libraries[ $lib ]['versions'][ $version ] ) ) {
				return '';
			}

			$entry = $libraries[ $lib ]['versions'][ $version ];
			if ( ! in_array( $file, $entry['files'], true ) ) {
				return '';
			}

			return self::local_url( $entry['path'] . '/' . $file, $version );
		}

		/**
		 * Library version of a local path under assets/vendor/.
		 *
		 * @since 2.8.7
		 *
		 * @param string $local Path under assets/vendor/.
		 *
		 * @return string
		 */
		private static function version_of( $local ) {
			foreach ( self::libraries() as $library ) {
				foreach ( $library['versions'] as $version => $entry ) {
					if ( 0 === strpos( $local, $entry['path'] . '/' ) && in_array( substr( $local, strlen( $entry['path'] ) + 1 ), $entry['files'], true ) ) {
						return (string) $version;
					}
				}
			}

			return WDKIT_VERSION;
		}

		/**
		 * Whether a handle was written by the widget builder for an external link.
		 *
		 * @since 2.8.7
		 *
		 * @param string $handle Script or style handle.
		 *
		 * @return bool
		 */
		public static function is_external_link_handle( $handle ) {
			$handle = (string) $handle;
			foreach ( self::handle_prefixes() as $prefix ) {
				if ( '' !== $prefix && 0 === strpos( $handle, (string) $prefix ) ) {
					return true;
				}
			}

			return false;
		}

		/**
		 * script_loader_src / style_loader_src: print the bundled copy for builder external links.
		 *
		 * @since 2.8.7
		 *
		 * @param string|false $src    Source URL.
		 * @param string       $handle Handle.
		 *
		 * @return string|false
		 */
		public static function filter_src( $src, $handle = '' ) {
			if ( ! is_string( $src ) || '' === $src || ! self::is_external_link_handle( $handle ) ) {
				return $src;
			}

			$local = self::resolve( $src );

			return '' !== $local ? $local : $src;
		}

		/**
		 * Data for the widget builder: the picker list and the tables its preview uses to resolve
		 * links the same way as this class.
		 *
		 * @since 2.8.7
		 *
		 * @return array
		 */
		public static function editor_data() {
			$libraries = array();
			$scheme    = array();
			foreach ( self::libraries() as $slug => $library ) {
				foreach ( $library['versions'] as $version => $entry ) {
					$files = array();
					foreach ( $entry['files'] as $file ) {
						$url            = self::SCHEME . $slug . '/' . $version . '/' . $file;
						$scheme[ $url ] = $entry['path'] . '/' . $file;

						// Non-minified duplicates and PDF.js's worker (loaded by pdf.min.js itself) stay
						// resolvable but are not offered in the picker.
						if ( false !== strpos( $file, '.worker.' ) ) {
							continue;
						}
						if ( ! preg_match( '/\.min\.(js|css)$/', $file ) && in_array( preg_replace( '/\.(js|css)$/', '.min.$1', $file ), $entry['files'], true ) ) {
							continue;
						}
						$files[] = array(
							'file' => $file,
							'type' => preg_match( '/\.css$/', $file ) ? 'css' : 'js',
							'url'  => $url,
						);
					}
					$libraries[] = array(
						'slug'    => $slug,
						'name'    => $library['name'],
						'version' => (string) $version,
						'license' => $library['license'],
						'files'   => $files,
					);
				}
			}

			return array(
				'base'      => WDKIT_ASSETS . 'vendor/',
				'libraries' => $libraries,
				'scheme'    => $scheme,
				'cdn'       => self::cdn_table(),
			);
		}
	}

	Wdkit_Library_Map::init();
}
