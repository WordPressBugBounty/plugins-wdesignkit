<?php
/**
 * Builds and writes Widget Builder widget files on the server.
 *
 * The Widget Builder sends only the widget definition (controls, HTML template with
 * placeholders, CSS and JavaScript as data). The PHP, JS and CSS files a builder loads are
 * generated here, by the plugin, from that definition. Code sent by the browser is never
 * written.
 *
 * @link       https://posimyth.com/
 * @since      2.9.0
 *
 * @package    Wdesignkit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Wdkit_Widget_Writer' ) ) {

	/**
	 * Generates widget files from a definition and writes them into the builder folder.
	 *
	 * @since 2.9.0
	 */
	class Wdkit_Widget_Writer {

		/**
		 * Generator class and file per builder.
		 *
		 * @var array
		 */
		const GENERATORS = array(
			'elementor'      => array( 'Wdkit_Generator_Elementor', 'class-wdkit-generator-elementor.php' ),
			'bricks'         => array( 'Wdkit_Generator_Bricks', 'class-wdkit-generator-bricks.php' ),
			'gutenberg'      => array( 'Wdkit_Generator_Gutenberg', 'class-wdkit-generator-gutenberg.php' ),
			'gutenberg_core' => array( 'Wdkit_Generator_Gutenberg_Core', 'class-wdkit-generator-gutenberg-core.php' ),
		);

		/**
		 * Output keys each generator returns, mapped to the file they become.
		 *
		 * @var array
		 */
		const FILE_KEYS = array(
			'elementor'      => array(
				'php' => 'elementor_php_file',
				'js'  => 'elementor_js',
				'css' => 'elementor_css',
			),
			'bricks'         => array(
				'php' => 'bricks_php_file',
				'js'  => 'bricks_js',
				'css' => 'bricks_css',
			),
			'gutenberg'      => array(
				'php'   => 'gutenberg_php_file',
				'js'    => 'gutenberg_js',
				'css'   => 'gutenberg_css',
				'index' => 'external_js_file',
			),
			'gutenberg_core' => array(
				'php'   => 'gutenberg_php_file',
				'js'    => 'gutenberg_js',
				'css'   => 'gutenberg_css',
				'index' => 'external_js_file',
			),
		);

		/**
		 * Load the generator for a builder.
		 *
		 * @param string $builder Builder slug.
		 * @return string|WP_Error Generator class name.
		 */
		public static function generator( $builder ) {
			if ( ! isset( self::GENERATORS[ $builder ] ) ) {
				return new WP_Error( 'wdkit_unknown_builder', __( 'Builder Type not found', 'wdesignkit' ) );
			}

			list( $class, $file ) = self::GENERATORS[ $builder ];

			if ( ! class_exists( $class ) ) {
				require_once WDKIT_INCLUDES . 'widget-builder/generator/' . $file;
			}

			return $class;
		}

		/**
		 * Decode a widget definition (the builder's json_file) into an array.
		 *
		 * @param string|array $definition JSON string or decoded array.
		 * @return array|WP_Error
		 */
		public static function decode( $definition ) {
			if ( is_array( $definition ) ) {
				return $definition;
			}

			$decoded = json_decode( (string) $definition, true );

			if ( ! is_array( $decoded ) || empty( $decoded['widget_data']['widgetdata'] ) ) {
				return new WP_Error( 'wdkit_bad_definition', __( 'The widget definition could not be read.', 'wdesignkit' ) );
			}

			return $decoded;
		}

		/**
		 * Whether the current user may save this widget's custom JavaScript.
		 *
		 * Custom widget JavaScript is treated like unfiltered HTML: only users WordPress already
		 * trusts with unfiltered HTML (administrators on a single site, super admins on a
		 * network) can add or change it.
		 *
		 * @param array  $widget        Decoded incoming definition.
		 * @param string $existing_path Path to the widget's current JSON, if any.
		 * @return true|WP_Error
		 */
		public static function check_custom_js( $widget, $existing_path = '' ) {
			$incoming = isset( $widget['Editor_data']['js'] ) ? trim( (string) $widget['Editor_data']['js'] ) : '';

			if ( '' === $incoming || current_user_can( 'unfiltered_html' ) ) {
				return true;
			}

			// Unchanged JavaScript an administrator added earlier may be kept.
			if ( '' !== $existing_path && is_readable( $existing_path ) ) {
				$existing = json_decode( (string) file_get_contents( $existing_path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.

				if ( is_array( $existing ) && isset( $existing['Editor_data']['js'] ) && trim( (string) $existing['Editor_data']['js'] ) === $incoming ) {
					return true;
				}
			}

			return new WP_Error( 'wdkit_custom_js_not_allowed', __( 'Custom JavaScript in a widget needs the "unfiltered_html" capability. Remove the JavaScript or ask an administrator to save this widget.', 'wdesignkit' ) );
		}

		/**
		 * Generate the files for a widget.
		 *
		 * @param string       $builder    Builder slug.
		 * @param string|array $definition Widget definition (json_file).
		 * @param array        $args       Generator arguments (call, old_folder).
		 * @return array|WP_Error Map of file type (php, js, css, index) to contents, plus file_name and folder_name.
		 */
		public static function generate( $builder, $definition, $args = array() ) {
			$class = self::generator( $builder );
			if ( is_wp_error( $class ) ) {
				return $class;
			}

			$widget = self::decode( $definition );
			if ( is_wp_error( $widget ) ) {
				return $widget;
			}

			$result = call_user_func( array( $class, 'generate' ), $widget, (array) $args );
			if ( is_wp_error( $result ) ) {
				return $result;
			}

			$files = array();
			foreach ( self::FILE_KEYS[ $builder ] as $type => $key ) {
				$files[ $type ] = isset( $result[ $key ] ) ? (string) $result[ $key ] : '';
			}

			$files['file_name']   = isset( $result['file_name'] ) ? (string) $result['file_name'] : '';
			$files['folder_name'] = isset( $result['folder_name'] ) ? (string) $result['folder_name'] : '';

			return $files;
		}

		/**
		 * Replace a widget's files in its folder.
		 *
		 * Every new file is written to a temporary name first. Only when all of them were
		 * written are they moved into place, each current file set aside first so that a move
		 * failing part way puts every one of them back; only then are the widget's other
		 * php/js/css (and json, when a new one is given) files removed. A failed write
		 * (read-only folder, full disk) leaves the working widget as it was.
		 *
		 * @param string      $builder   Builder slug.
		 * @param string      $dir       Absolute widget folder (already validated by the caller).
		 * @param string      $file_name File name without extension.
		 * @param array       $files     Output of generate().
		 * @param string|null $json      Definition JSON to store, or null to leave the JSON as is.
		 * @return true|WP_Error
		 */
		public static function write( $builder, $dir, $file_name, $files, $json = null ) {
			if ( ! function_exists( 'wdesignkit_path_inside_builder_dir' ) || ! wdesignkit_path_inside_builder_dir( $dir ) ) {
				return new WP_Error( 'wdkit_bad_path', __( 'Invalid widget path.', 'wdesignkit' ) );
			}

			include_once ABSPATH . 'wp-admin/includes/file.php';
			\WP_Filesystem();
			global $wp_filesystem;

			if ( ! $wp_filesystem ) {
				return new WP_Error( 'wdkit_no_filesystem', __( 'Unable to connect to the filesystem.', 'wdesignkit' ) );
			}

			$dir       = untrailingslashit( $dir );
			$base      = $dir . '/' . $file_name;
			$keep_json = ( null === $json );

			// Target path => contents, in the same cases the files were always written.
			$targets = array();

			if ( ! empty( $files['index'] ) ) {
				$targets[ "$dir/index.js" ] = (string) $files['index'];
			}

			if ( ! empty( $files['php'] ) ) {
				$targets[ "$base.php" ] = (string) $files['php'];
			}

			if ( ! $keep_json ) {
				$targets[ "$base.json" ] = (string) $json;
			}

			if ( ! empty( $files['css'] ) ) {
				$targets[ "$base.css" ] = (string) $files['css'];
			}

			// Gutenberg blocks always ship their editor script, even when empty.
			if ( ! empty( $files['js'] ) || isset( self::FILE_KEYS[ $builder ]['index'] ) ) {
				$targets[ "$base.js" ] = isset( $files['js'] ) ? (string) $files['js'] : '';
			}

			$failed = new WP_Error( 'wdkit_write_failed', __( 'The widget files could not be written.', 'wdesignkit' ) );
			// Hidden names with no .php in them, so a half-written file is never served or run.
			$prefix = "$dir/.wdkit-tmp-" . wp_generate_password( 8, false, false ) . '-';
			$listed = $wp_filesystem->dirlist( $dir, true, false );
			$listed = is_array( $listed ) ? $listed : array();

			// Temporary files an interrupted write left behind (a crash, a timeout). An hour
			// old at least, so a write still running for this widget is not disturbed.
			foreach ( $listed as $entry => $info ) {
				$stamp = isset( $info['lastmodunix'] ) ? (int) $info['lastmodunix'] : 0;

				if ( 0 === strpos( (string) $entry, '.wdkit-tmp-' ) && $stamp > 0 && $stamp < time() - HOUR_IN_SECONDS ) {
					$wp_filesystem->delete( "$dir/$entry", false, 'f' );
					unset( $listed[ $entry ] );
				}
			}

			$temps = array();

			foreach ( $targets as $target => $contents ) {
				$temp = $prefix . count( $temps );

				if ( ! $wp_filesystem->put_contents( $temp, $contents ) ) {
					foreach ( array_merge( $temps, array( $temp ) ) as $leftover ) {
						$wp_filesystem->delete( $leftover, false, 'f' );
					}

					return $failed;
				}

				$temps[ $target ] = $temp;
			}

			// Every new file is written. Set each current file aside before its replacement
			// moves in, so a move that fails part way can put every one of them back.
			$backups = array();
			$placed  = array();
			$ok      = true;

			foreach ( $temps as $target => $temp ) {
				if ( $wp_filesystem->exists( $target ) ) {
					$backup = $prefix . 'bak-' . count( $backups );

					if ( ! $wp_filesystem->move( $target, $backup, true ) ) {
						$ok = false;
						break;
					}

					// A rename keeps the old file's time; a fresh one keeps another write's
					// stale-temporary sweep from taking this backup for a leftover.
					$wp_filesystem->touch( $backup );

					$backups[ $target ] = $backup;
				}

				if ( ! $wp_filesystem->move( $temp, $target, true ) ) {
					$ok = false;
					break;
				}

				$placed[] = $target;
			}

			if ( ! $ok ) {
				foreach ( $placed as $target ) {
					$wp_filesystem->delete( $target, false, 'f' );
				}

				foreach ( $backups as $target => $backup ) {
					$wp_filesystem->move( $backup, $target, true );
				}

				foreach ( $temps as $leftover ) {
					if ( $wp_filesystem->exists( $leftover ) ) {
						$wp_filesystem->delete( $leftover, false, 'f' );
					}
				}

				return $failed;
			}

			foreach ( $backups as $backup ) {
				$wp_filesystem->delete( $backup, false, 'f' );
			}

			// The new files are in place: drop the widget's other code files (an old file name).
			foreach ( array_keys( $listed ) as $entry ) {
				$path = "$dir/$entry";
				$ext  = pathinfo( (string) $entry, PATHINFO_EXTENSION );

				if ( isset( $targets[ $path ] ) || ( isset( $listed[ $entry ]['type'] ) && 'f' !== $listed[ $entry ]['type'] ) ) {
					continue;
				}

				if ( in_array( $ext, array( 'js', 'css', 'php' ), true ) || ( 'json' === $ext && ! $keep_json ) ) {
					$wp_filesystem->delete( $path, false, 'f' );
				}
			}

			return true;
		}

		/**
		 * Store a widget definition and the files generated from it.
		 *
		 * Used when a definition arrives from something other than the Widget Builder (cloud
		 * download or pull, import), so the files always come from the plugin's own generator.
		 * The custom JavaScript rule of the Widget Builder applies, compared with the JSON the
		 * folder holds now, and nothing is changed unless every file can be written.
		 *
		 * @param string       $builder    Builder slug.
		 * @param string       $dir        Absolute widget folder.
		 * @param string       $file_name  File name without extension.
		 * @param string|array $definition Widget definition (JSON string or decoded array).
		 * @param array        $args       Generator arguments, plus optional existing_json: the
		 *                                 widget's current JSON when it lives elsewhere (a folder
		 *                                 being replaced under a new name).
		 * @return true|WP_Error
		 */
		public static function store( $builder, $dir, $file_name, $definition, $args = array() ) {
			$widget = self::decode( $definition );
			if ( is_wp_error( $widget ) ) {
				return $widget;
			}

			$dir = untrailingslashit( $dir );

			$existing = $dir . '/' . $file_name . '.json';
			if ( ! empty( $args['existing_json'] ) && ! is_readable( $existing ) ) {
				$existing = (string) $args['existing_json'];
			}
			unset( $args['existing_json'] );

			$allowed = self::check_custom_js( $widget, $existing );
			if ( is_wp_error( $allowed ) ) {
				return $allowed;
			}

			$writable = self::check_writable( $dir );
			if ( is_wp_error( $writable ) ) {
				return $writable;
			}

			$files = self::generate( $builder, $widget, $args );

			if ( is_wp_error( $files ) && 'wdkit_php_widget' === $files->get_error_code() ) {
				/**
				 * Files of a widget definition that carries author-written PHP.
				 *
				 * WDesignKit does not generate such a widget and refuses to store it, unless an
				 * add-on returns the files itself (array with php, js, css and optional index
				 * keys). The add-on must authorise the user and check the code before
				 * returning them.
				 *
				 * @since 2.9.0
				 *
				 * @param array|WP_Error|null $authored Files to write, or null when no add-on handles it.
				 * @param string              $builder  Builder slug.
				 * @param array               $widget   Decoded widget definition.
				 * @param array               $args     Generator arguments.
				 */
				$authored = apply_filters( 'wdkit_authored_definition_files', null, $builder, $widget, $args );

				if ( is_array( $authored ) || is_wp_error( $authored ) ) {
					$files = $authored;
				}
			}

			if ( is_wp_error( $files ) ) {
				return $files;
			}

			$json = is_array( $definition ) ? wp_json_encode( $definition, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : (string) $definition;

			return self::write( $builder, $dir, $file_name, $files, $json );
		}

		/**
		 * Move a widget's thumbnail from its temporary name into place.
		 *
		 * The JSON stored with the widget already names the local thumbnail. If the move
		 * fails, the temporary file is removed and the JSON gets its previous image back, so
		 * it never names a file that is not there.
		 *
		 * @param string $temp      Temporary thumbnail path.
		 * @param string $path      Final thumbnail path.
		 * @param string $json_file The widget's stored JSON file.
		 * @param string $previous  Image URL to restore in the JSON if the move fails.
		 * @return bool Whether the thumbnail is in place.
		 */
		public static function place_thumbnail( $temp, $path, $json_file, $previous ) {
			if ( @rename( $temp, $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- same folder, local uploads dir.
				return true;
			}

			wp_delete_file( $temp );

			$json = is_readable( $json_file ) ? json_decode( (string) file_get_contents( $json_file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.

			if ( is_array( $json ) && isset( $json['widget_data']['widgetdata'] ) && is_array( $json['widget_data']['widgetdata'] ) ) {
				$json['widget_data']['widgetdata']['w_image'] = (string) $previous;
				file_put_contents( $json_file, wp_json_encode( $json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- local uploads dir.
			}

			return false;
		}

		/**
		 * Whether PHP can write into a widget folder.
		 *
		 * On a host set up for the FTP or SSH filesystem method PHP itself may not be able to
		 * write the folder while WP_Filesystem still can, so the test only applies to the
		 * direct method.
		 *
		 * @param string $dir Absolute folder.
		 * @return true|WP_Error
		 */
		public static function check_writable( $dir ) {
			$via_ftp_or_ssh = ( defined( 'FS_METHOD' ) && 'direct' !== FS_METHOD ) || defined( 'FTP_HOST' );

			if ( is_dir( $dir ) && ( $via_ftp_or_ssh || wp_is_writable( $dir ) ) ) {
				return true;
			}

			return new WP_Error( 'wdkit_dir_not_writable', __( 'The WDesignKit widgets folder in your uploads directory is not writable. Allow the web server to write to it, then try again.', 'wdesignkit' ) );
		}
	}
}
