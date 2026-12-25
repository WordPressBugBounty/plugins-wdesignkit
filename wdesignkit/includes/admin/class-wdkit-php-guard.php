<?php
/**
 * Server-side guard for widget PHP code.
 *
 * The Widget Builder writes generated PHP into wp-content/uploads and the
 * builder loaders require_once those files on every request. That makes the
 * write path — not the browser — the place where the checks are enforced:
 *
 *   - lint()                     the file parses (in memory, no shell, no temp file)
 *   - scan()                     no code-execution primitives reached the file
 *   - check_generated_profile()  the file contains only what the generators emit
 *
 * Hand-written widget PHP (the PHP Editor) is not part of WDesignKit; saves
 * that carry it are refused unless an add-on accepts them through the
 * wdkit_authored_widget_files filter.
 *
 * @link       https://posimyth.com/
 * @since      2.6.4
 *
 * @package    Wdesignkit
 * @subpackage Wdesignkit/includes/admin
 */

/**
 * Exit if accessed directly.
 * */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Wdkit_Php_Guard' ) ) {

	/**
	 * Validates and gates widget PHP before it is written to disk.
	 *
	 * Error contract: every check returns WP_Error on failure and null on
	 * success. Callers convert that to the JSON envelope their boundary already
	 * uses ({ success, message, description }).
	 *
	 * Linting is in memory only (token_get_all with TOKEN_PARSE). Nothing here
	 * writes a temporary file or runs a shell command.
	 *
	 * @since 2.6.4
	 */
	class Wdkit_Php_Guard {

		/**
		 * Functions that hand the caller command execution or dynamic code
		 * loading. Rejected when called directly.
		 *
		 * Deliberately excludes file readers such as file_get_contents(): the
		 * Bricks generator emits it for the `svg` control type, and blocking a
		 * read primitive buys little once the code runs in-process anyway.
		 *
		 * @since 2.6.4
		 * @var array
		 */
		const BLOCKED_CALLS = array(
			'exec',
			'shell_exec',
			'system',
			'passthru',
			'proc_open',
			'proc_close',
			'proc_terminate',
			'proc_nice',
			'proc_get_status',
			'popen',
			'pcntl_exec',
			'pcntl_fork',
			'assert',
			'create_function',
			'dl',
			'putenv',
			'ini_set',
			'ini_alter',
			'ini_restore',
			'set_include_path',
			'extract',
			// Mail can pass sendmail flags that write a log file of the caller's choosing.
			'mail',
			'mb_send_mail',
			// Callback-taking functions whose callable is the last argument, so the
			// fixed-position check in INDIRECT_CALLS cannot read it. Unused by every
			// generator and live widget.
			'array_udiff',
			'array_udiff_assoc',
			'array_udiff_uassoc',
			'array_uintersect',
			'array_uintersect_assoc',
			'array_uintersect_uassoc',
			'array_diff_ukey',
			'array_diff_uassoc',
			'array_intersect_ukey',
			'array_intersect_uassoc',
			'mb_ereg_replace_callback',
		);

		/**
		 * Functions whose first job is to call something else by name.
		 *
		 * Blocking a name is useless against these: call_user_func( "sys"."tem" )
		 * never contains the token "system", so the blocklist above cannot see it.
		 * The indirection itself is the signal, so each of these is checked with
		 * callable_arg_is_readable() and refused unless the callable is something
		 * this pass can actually read and judge.
		 *
		 * Safe to be strict here: no live widget on this install and no generator
		 * in src/widget-builder emits any of these, so nothing legitimate is
		 * caught. A closure is still allowed, and its body is scanned by the same
		 * pass, so the useful cases keep working.
		 *
		 * @since 2.6.4
		 * @var array
		 */
		const INDIRECT_CALLS = array(
			'call_user_func'              => 0,
			'call_user_func_array'        => 0,
			'forward_static_call'         => 0,
			'forward_static_call_array'   => 0,
			'register_shutdown_function'  => 0,
			'register_tick_function'      => 0,
			'array_map'                   => 0,
			'set_error_handler'           => 0,
			'set_exception_handler'       => 0,
			'spl_autoload_register'       => 0,
			'ob_start'                    => 0,
			'preg_replace_callback_array' => 0,
			'array_filter'                => 1,
			'array_walk'                  => 1,
			'array_walk_recursive'        => 1,
			'array_reduce'                => 1,
			'usort'                       => 1,
			'uasort'                      => 1,
			'uksort'                      => 1,
			'preg_replace_callback'       => 1,
			'iterator_apply'              => 1,
			// Hook registration runs the callable later, so a string built at run
			// time here is the same bypass as call_user_func(). Generated widgets
			// only ever pass a plain string literal, which stays readable.
			'add_filter'                  => 1,
			'add_action'                  => 1,
			'add_shortcode'               => 1,
		);

		/**
		 * Filesystem primitives that let widget code write executable files.
		 *
		 * A web shell needs no blocked function name — file_put_contents() and a
		 * path is enough. Readers are deliberately absent: bricks_file.js emits
		 * file_get_contents() for the svg control type, and blocking a read
		 * primitive buys little once the code runs in-process anyway.
		 *
		 * Verified unused by all 71 live widgets and by every generator before
		 * being added.
		 *
		 * @since 2.6.4
		 * @var array
		 */
		const BLOCKED_FS_CALLS = array(
			'file_put_contents',
			'fopen',
			'fwrite',
			'fputs',
			'fputcsv',
			'unlink',
			'rename',
			'copy',
			'mkdir',
			'rmdir',
			'chmod',
			'chown',
			'chgrp',
			'symlink',
			'link',
			'touch',
			'move_uploaded_file',
			'tempnam',
			'ftruncate',
			'imagepng',
			'imagejpeg',
			'imagegif',
			'imagewebp',
			'imagebmp',
			'imagewbmp',
			'imagexbm',
			'gzopen',
			'gzwrite',
			'gzputs',
			'bzopen',
			'bzwrite',
		);

		/**
		 * Names refused wherever they appear as a class, method or variable.
		 *
		 * Member calls skip the function blocklists above ("foo->exec() is not
		 * the global exec()"), so these are the objects and methods that reach
		 * the same primitives without a blockable function name: callable
		 * wrappers (Closure::fromCallable, Reflection*), alternative file
		 * writers ($wp_filesystem->put_contents, SplFileObject) and code-loading
		 * extensions (Phar, FFI). Lowercase; compared case-insensitively.
		 *
		 * @since 2.6.5
		 * @var array
		 */
		const BLOCKED_NAMES = array(
			'fromcallable',
			'put_contents',
			'wp_filesystem',
			'splfileobject',
			'spltempfileobject',
			'ffi',
			'phar',
			'phardata',
			'ziparchive',
			'savehtmlfile',
		);

		/**
		 * Subset of BLOCKED_CALLS that is also rejected when it appears as an
		 * exact string literal.
		 *
		 * Catches the name where the call itself is not visible:
		 * $f = 'system'; $f(); · call_user_func( 'system', … ) ·
		 * array_map( 'system', … ). Compared after normalise_call_name() and
		 * stripcslashes(), so '\\system', ' system ' and "\\x73\\x79\\x73\\x74\\x65\\x6d"
		 * are matched too.
		 *
		 * Complements INDIRECT_CALLS rather than duplicating it: this list judges a
		 * callable whose name IS legible, while INDIRECT_CALLS refuses the cases
		 * where it is assembled at run time and no name can be read. Exact match
		 * only, so a label such as 'Operating system' still passes.
		 *
		 * @since 2.6.4
		 * @var array
		 */
		const BLOCKED_CALLABLE_STRINGS = array(
			'exec',
			'shell_exec',
			'system',
			'passthru',
			'proc_open',
			'popen',
			'pcntl_exec',
			'assert',
			'create_function',
			'eval',
		);

		/**
		 * Token types whose contents are data, not code, and must not be
		 * scanned. Skipping these is what stops a comment or a label from being
		 * reported as a forbidden call.
		 *
		 * @since 2.6.4
		 * @var array
		 */
		const DATA_TOKENS = array(
			T_COMMENT,
			T_DOC_COMMENT,
			T_INLINE_HTML,
			T_ENCAPSED_AND_WHITESPACE,
		);

		/**
		 * Option holding the recent PHP-write audit trail.
		 *
		 * @since 2.6.4
		 * @var string
		 */
		const WRITE_LOG_OPTION = 'wdkit_php_write_log';

		/**
		 * How many entries the audit trail keeps.
		 *
		 * Bounded on purpose: the option is a rolling window, not a permanent
		 * history. Anything that needs real retention should subscribe to the
		 * wdkit_php_written action and store it elsewhere.
		 *
		 * @since 2.6.4
		 * @var int
		 */
		const WRITE_LOG_MAX = 100;

		/**
		 * How long a passing inspect() verdict is reused, in seconds.
		 *
		 * Only has to outlive the gap between the editor's pre-save validate call
		 * and the save request that follows it — seconds apart. Kept short so a
		 * verdict is never reused long after it was made.
		 *
		 * @since 2.6.4
		 * @var int
		 */
		const INSPECT_CACHE_TTL = 300;

		/**
		 * Drop any cached copy of a freshly written PHP file.
		 *
		 * Widget PHP is written at runtime and then pulled in with require_once by
		 * the builder loaders, so a compiled copy in OPcache outlives the write.
		 * With the common opcache.revalidate_freq=2 the new code can execute up to
		 * two seconds late; on hosts tuned with opcache.validate_timestamps=0
		 * (Kinsta, WP Engine, Pantheon) it would never load at all until OPcache
		 * was reset manually. To the author that reads as "my edit did nothing".
		 *
		 * opcache_invalidate( ..., true ) forces the invalidation rather than
		 * asking OPcache to re-check the timestamp, so it works in both configs.
		 * clearstatcache() is needed too: the stat cache can serve a stale mtime
		 * for the same file within one request.
		 *
		 * @since 2.6.4
		 *
		 * @param string $file Absolute path of the file just written.
		 *
		 * @return void
		 */
		public static function invalidate_opcache( $file ) {
			$file = wp_normalize_path( (string) $file );

			if ( '' === $file ) {
				return;
			}

			clearstatcache( true, $file );

			// Can be disabled outright, or locked down with opcache.restrict_api.
			if ( function_exists( 'opcache_invalidate' ) && is_file( $file ) ) {
				@opcache_invalidate( $file, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}

		/**
		 * Everything that must happen after widget PHP is written to disk.
		 *
		 * Invalidation and the audit record live in one call on purpose. Both have
		 * to happen at every single write site, and a future write site that
		 * remembers one but not the other reintroduces a bug silently — which is
		 * how the missing opcache invalidation arose in the first place.
		 *
		 * The risk model for the PHP Editor is "a trusted administrator authors
		 * the code". Without a record of which account wrote which widget and
		 * when, that assumption cannot be checked after the fact — incident
		 * response becomes guesswork.
		 *
		 * Stores a content hash rather than the source: enough to prove whether a
		 * file changed and to correlate two writes, without copying author code
		 * into wp_options. The option is bounded and never autoloaded.
		 *
		 * @since 2.6.4
		 *
		 * @param string $file    Absolute path of the file just written.
		 * @param string $widget  Widget identifier (folder or file base name).
		 * @param string $code    The PHP source that was written.
		 * @param string $context Which path performed the write.
		 *
		 * @return void
		 */
		public static function after_php_write( $file, $widget, $code, $context = '' ) {
			self::invalidate_opcache( $file );

			$user_id = get_current_user_id();
			$hash    = hash( 'sha256', (string) $code );

			/**
			 * Fires after widget PHP has been successfully written to disk.
			 *
			 * Deliberately public: a feature that writes executable code should be
			 * observable by the site owner and by security plugins.
			 *
			 * @since 2.6.4
			 *
			 * @param int    $user_id Author of the write, 0 for an unattributed context.
			 * @param string $widget  Widget identifier.
			 * @param string $hash    sha256 of the written source.
			 * @param string $context Which path performed the write.
			 */
			do_action( 'wdkit_php_written', $user_id, $widget, $hash, $context );

			$log = get_option( self::WRITE_LOG_OPTION, array() );

			if ( ! is_array( $log ) ) {
				$log = array();
			}

			$log[] = array(
				'time'    => time(),
				'user'    => $user_id,
				'widget'  => (string) $widget,
				'hash'    => $hash,
				'context' => (string) $context,
				'bytes'   => strlen( (string) $code ),
			);

			if ( count( $log ) > self::WRITE_LOG_MAX ) {
				$log = array_slice( $log, - self::WRITE_LOG_MAX );
			}

			// autoload off — see the orphaned-transient cleanup in
			// class-wdkit-wdesignkit.php for why that matters here.
			update_option( self::WRITE_LOG_OPTION, $log, false );
		}

		/**
		 * Reduce a value to a single, safe path segment.
		 *
		 * Widget file and folder names arrive as attacker-controlled JSON and get
		 * concatenated into a filesystem path. sanitize_text_field() — which this
		 * replaces at those call sites — leaves "/" and ".." untouched and is
		 * documented as unsuitable for filenames.
		 *
		 * sanitize_file_name() would be the usual answer, but it also collapses
		 * runs of "-" and would silently rename existing widgets whose names
		 * contain consecutive spaces. This strips only what makes traversal
		 * possible, so every currently valid widget name survives byte-for-byte.
		 *
		 * @since 2.6.4
		 *
		 * @param string $value Untrusted value.
		 *
		 * @return string Safe single segment, or '' when nothing usable is left.
		 */
		public static function safe_segment( $value ) {
			$value = (string) $value;

			// Directory separators and null bytes: the traversal primitives.
			$value = str_replace( array( "\0", '/', '\\' ), '', $value );

			// Control characters, and any run of dots that could still walk up.
			$value = preg_replace( '/[\x00-\x1F\x7F]/', '', $value );
			$value = preg_replace( '/\.{2,}/', '.', $value );

			return trim( $value, " \t.\n\r" );
		}

		/**
		 * Is $path inside $base?
		 *
		 * String comparison on normalised paths, because the target directory
		 * often does not exist yet and realpath() would return false for it.
		 *
		 * @since 2.6.4
		 *
		 * @param string $base Directory that must contain $path.
		 * @param string $path Path to test.
		 *
		 * @return bool
		 */
		public static function path_within( $base, $path ) {
			$base = wp_normalize_path( trailingslashit( $base ) );
			$path = wp_normalize_path( (string) $path );

			return 0 === strpos( $path, $base );
		}

		/**
		 * Builder directories a widget may be written to.
		 *
		 * $widget_type becomes a directory name, so it is matched against this
		 * list rather than trusted from the posted JSON.
		 *
		 * @since 2.6.4
		 *
		 * @param string $builder Builder slug.
		 *
		 * @return bool
		 */
		public static function is_valid_builder( $builder ) {
			return in_array( $builder, array( 'elementor', 'gutenberg', 'gutenberg_core', 'bricks' ), true );
		}

		/**
		 * Read Editor_data.php out of a widget JSON string.
		 *
		 * @since 2.6.4
		 *
		 * @param string $json_file Raw widget JSON.
		 *
		 * @return string
		 */
		public static function php_from_json( $json_file ) {
			if ( empty( $json_file ) || ! is_string( $json_file ) ) {
				return '';
			}

			$decoded = json_decode( $json_file, true );

			if ( ! is_array( $decoded ) || ! isset( $decoded['Editor_data']['php'] ) ) {
				return '';
			}

			return (string) $decoded['Editor_data']['php'];
		}

		/**
		 * Does this widget JSON carry hand-written PHP?
		 *
		 * Keyed on the PHP itself, never on widgetdata.editor. That flag is UI
		 * state that arrives in caller-supplied JSON, so a request that declared
		 * editor "html" while still shipping authored PHP used to walk straight
		 * past the capability gate.
		 *
		 * The boilerplate comment block the editor seeds is not authored code,
		 * so a widget holding only that is treated as having none. Keeps the
		 * stricter capability check off widgets that never used the feature.
		 *
		 * @since 2.6.4
		 *
		 * @param string $json_file Raw widget JSON.
		 *
		 * @return bool
		 */
		public static function json_has_authored_php( $json_file ) {
			if ( empty( $json_file ) || ! is_string( $json_file ) ) {
				return false;
			}

			$decoded = json_decode( $json_file, true );

			if ( ! is_array( $decoded ) ) {
				return false;
			}

			$php = isset( $decoded['Editor_data']['php'] ) ? $decoded['Editor_data']['php'] : '';

			return '' !== self::strip_php_noise( (string) $php );
		}

		/**
		 * Is the widget set to the PHP Editor, whatever its pane holds?
		 *
		 * Only ever use this to send a save to the PHP Editor add-on, never to
		 * let one skip it: the caller controls the flag.
		 *
		 * @since 2.9.0
		 *
		 * @param string $json_file Raw widget JSON.
		 *
		 * @return bool
		 */
		public static function json_uses_php_editor( $json_file ) {
			$decoded = is_string( $json_file ) ? json_decode( $json_file, true ) : null;

			return isset( $decoded['widget_data']['widgetdata']['editor'] ) && 'php' === $decoded['widget_data']['widgetdata']['editor'];
		}

		/**
		 * Is this save authoring, changing or removing widget PHP?
		 *
		 * Both sides matter. The incoming JSON catches PHP being added, and the
		 * copy already on disk catches the reverse trick: flipping an existing
		 * PHP widget to editor "html" with an empty buffer would otherwise strip
		 * the gate off the very request that rewrites its executable file.
		 *
		 * @since 2.6.4
		 *
		 * @param string $incoming_json      Widget JSON being saved.
		 * @param string $existing_json_path Absolute path to the widget's current JSON.
		 *
		 * @return bool
		 */
		public static function touches_php( $incoming_json, $existing_json_path ) {
			if ( self::json_has_authored_php( $incoming_json ) ) {
				return true;
			}

			if ( empty( $existing_json_path ) || ! is_readable( $existing_json_path ) ) {
				return false;
			}

			$raw = file_get_contents( $existing_json_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

			return false !== $raw && self::json_has_authored_php( $raw );
		}

		/**
		 * Reduce PHP source to the code that actually does something, so an
		 * untouched boilerplate buffer is recognisable as empty.
		 *
		 * @since 2.6.4
		 *
		 * @param string $code PHP source.
		 *
		 * @return string
		 */
		public static function strip_php_noise( $code ) {
			$code = preg_replace( '/^\s*<\?php/', '', (string) $code );
			$code = preg_replace( '#/\*.*?\*/#s', '', (string) $code );
			$code = preg_replace( '#^\s*(//|\#).*$#m', '', (string) $code );

			return trim( (string) $code );
		}

		/**
		 * Token ids that can carry a function name in a call position.
		 *
		 * Since PHP 8.0 the tokenizer no longer emits T_STRING for a name written
		 * with any backslash: \exec is T_NAME_FULLY_QUALIFIED, Foo\exec is
		 * T_NAME_QUALIFIED and namespace\exec is T_NAME_RELATIVE. Matching only
		 * T_STRING therefore missed every one of them — and \exec() at the root
		 * namespace is exactly the global exec(), so one character defeated the
		 * whole blocklist.
		 *
		 * Built at runtime because the T_NAME_* constants do not exist before
		 * PHP 8.0; on PHP 7 those spellings tokenize as T_STRING anyway, so the
		 * shorter list is complete there.
		 *
		 * @since 2.6.4
		 *
		 * @return array
		 */
		private static function name_token_ids() {
			$ids = array( T_STRING );

			foreach ( array( 'T_NAME_FULLY_QUALIFIED', 'T_NAME_QUALIFIED', 'T_NAME_RELATIVE' ) as $constant ) {
				if ( defined( $constant ) ) {
					$ids[] = constant( $constant );
				}
			}

			return $ids;
		}

		/**
		 * Reduce a possibly-qualified function name to the name being called.
		 *
		 * \exec, \Foo\exec and namespace\exec all end in the segment that decides
		 * what runs, so the last one is what the blocklist has to see. Whitespace
		 * and quotes are trimmed too: ' system ' and '\\system' are the same
		 * callable to PHP once it resolves them.
		 *
		 * @since 2.6.4
		 *
		 * @param string $name Raw token text or string literal.
		 *
		 * @return string Lowercased final segment.
		 */
		private static function normalise_call_name( $name ) {
			$name = trim( (string) $name, " \t\n\r\0\x0B\"'" );
			$name = str_replace( '\\\\', '\\', $name );

			if ( false !== strpos( $name, '\\' ) ) {
				$parts = explode( '\\', $name );
				$name  = (string) end( $parts );
			}

			return strtolower( trim( $name ) );
		}

		/**
		 * Whether the call opened at $open has exactly one argument and does not
		 * unpack one with the spread operator.
		 *
		 * @param array $flat Flattened tokens from scan().
		 * @param int   $open Index of the call's opening parenthesis.
		 * @return bool
		 */
		private static function is_single_plain_arg( $flat, $open ) {
			$count = count( $flat );
			$depth = 0;
			$args  = 0;

			for ( $i = $open; $i < $count; $i++ ) {
				$text = $flat[ $i ]['text'];

				if ( '(' === $text || '[' === $text || '{' === $text ) {
					$depth++;
				} elseif ( ')' === $text || ']' === $text || '}' === $text ) {
					$depth--;

					if ( 0 === $depth ) {
						break;
					}
				} elseif ( 1 === $depth && ',' === $text ) {
					++$args;
				} elseif ( 1 === $depth && '...' === $text ) {
					return false;
				} elseif ( 1 === $depth && 0 === $args ) {
					$args = 1;
				}
			}

			return 1 === $args;
		}

		/**
		 * Can this pass read the callable being handed to an indirect call?
		 *
		 * "Readable" means the argument is one thing whose identity is fixed in the
		 * source: a single unconcatenated string literal, a closure or arrow
		 * function, or an array literal of them. A concatenation, a variable, a
		 * function call or a constant is built at run time and cannot be judged
		 * here — that is the bypass, so it is refused.
		 *
		 * A literal that names something blocked is caught separately by the
		 * BLOCKED_CALLABLE_STRINGS check, which also decodes escape forms, so this
		 * only has to answer "is it legible", not "is it safe".
		 *
		 * @since 2.6.4
		 *
		 * @param array $flat  Significant tokens.
		 * @param int   $open  Index of the opening parenthesis.
		 * @param int   $index Zero-based position of the callable argument. It is
		 *                     not always the first: preg_replace_callback, usort
		 *                     and array_filter all take theirs second, and checking
		 *                     the wrong one both misses the bypass and rejects
		 *                     innocent calls such as array_filter( $list ).
		 *
		 * @return bool
		 */
		private static function callable_arg_is_readable( $flat, $open, $index = 0 ) {
			$count = count( $flat );
			$depth = 0;
			$arg   = array();
			$at    = 0;

			for ( $i = $open; $i < $count; $i++ ) {
				$text = $flat[ $i ]['text'];

				if ( '(' === $text || '[' === $text ) {
					$depth++;

					if ( 1 === $depth && $i === $open ) {
						continue;
					}
				} elseif ( ')' === $text || ']' === $text ) {
					$depth--;

					if ( 0 === $depth ) {
						break;
					}
				} elseif ( ',' === $text && 1 === $depth ) {
					++$at;

					if ( $at > $index ) {
						break;
					}

					continue;
				}

				if ( $depth >= 1 && $at === $index ) {
					$arg[] = $flat[ $i ];
				}
			}

			// The argument was not supplied at all — array_filter( $list ) has no
			// callback, so there is no indirection to judge.
			if ( empty( $arg ) ) {
				return true;
			}

			// A closure or arrow function is legible: its body is scanned by the
			// same pass, so nothing hides inside it.
			foreach ( $arg as $token ) {
				if ( T_FUNCTION === $token['id'] || ( defined( 'T_FN' ) && T_FN === $token['id'] ) ) {
					return true;
				}
			}

			// Otherwise the whole argument must be exactly one string literal.
			if ( 1 === count( $arg ) && T_CONSTANT_ENCAPSED_STRING === $arg[0]['id'] ) {
				return true;
			}

			// array( $this, 'method' ) / [ $this, 'method' ] — a fixed object
			// callable, no name assembled at run time.
			$has_var    = false;
			$has_string = false;
			$has_other  = false;

			foreach ( $arg as $token ) {
				if ( T_VARIABLE === $token['id'] ) {
					$has_var = true;
				} elseif ( T_CONSTANT_ENCAPSED_STRING === $token['id'] ) {
					$has_string = true;
				} elseif ( in_array( $token['text'], array( 'array', '[', ']', '(', ')', ',' ), true ) ) {
					continue;
				} elseif ( T_STRING === $token['id'] && 'array' === strtolower( $token['text'] ) ) {
					continue;
				} else {
					$has_other = true;
				}
			}

			return $has_var && $has_string && ! $has_other;
		}

		/**
		 * Check that PHP source parses.
		 *
		 * Parse errors are compile-time failures: a try/catch inside render()
		 * cannot contain them, and the builder loaders require_once these files
		 * on every request, so an unparseable file is a site-wide fatal. This is
		 * the check that keeps one from being written.
		 *
		 * @since 2.6.4
		 *
		 * @param string $code PHP source, including the opening tag.
		 *
		 * @return WP_Error|null Null when valid, else the parse error.
		 */
		public static function lint( $code ) {
			$code = (string) $code;

			if ( '' === trim( $code ) ) {
				return null;
			}

			// Same line, so a reported line number is the author's line number.
			if ( strpos( ltrim( $code ), '<?php' ) !== 0 ) {
				$code = '<?php ' . $code;
			}

			// In-memory parse only: no temp file and no shell, the plugin never runs `php -l`.
			return self::lint_with_tokenizer( $code );
		}

		/**
		 * Lint via the tokenizer when no CLI binary is available.
		 *
		 * TOKEN_PARSE runs the real parser without executing anything.
		 *
		 * @since 2.6.4
		 *
		 * @param string $code PHP source.
		 *
		 * @return WP_Error|null
		 */
		private static function lint_with_tokenizer( $code ) {
			if ( ! function_exists( 'token_get_all' ) ) {
				// Nothing left to check with. Reported so the caller can decide,
				// rather than silently passing unverified code.
				return new WP_Error(
					'wdkit_php_no_validator',
					__( 'PHP validation is unavailable on this server.', 'wdesignkit' )
				);
			}

			try {
				@token_get_all( $code, TOKEN_PARSE ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			} catch ( \Throwable $e ) {
				// ParseError extends CompileError, so this catches both.
				$message = $e->getMessage();

				// Some messages already name a line ("Unclosed '{' on line 2");
				// appending another produced "on line 2 on line 5".
				if ( ! preg_match( '/\bon line \d+/', $message ) ) {
					/* translators: 1: error message, 2: line number */
					$message = sprintf( __( '%1$s on line %2$d', 'wdesignkit' ), $message, $e->getLine() );
				}

				return new WP_Error(
					'wdkit_php_parse_error',
					/* translators: %s: parse error message including its line number */
					sprintf( __( 'Parse error: %s', 'wdesignkit' ), $message )
				);
			}

			return null;
		}

		/**
		 * Is the exit at $i the generated file's "if ( ! defined( 'ABSPATH' ) )" guard?
		 *
		 * Matches both forms the generators write: with and without braces.
		 *
		 * @since 2.7.1
		 *
		 * @param array $flat Significant tokens, as built in scan().
		 * @param int   $i    Index of the T_EXIT token.
		 *
		 * @return bool
		 */
		private static function is_abspath_exit( $flat, $i ) {
			$j = $i - 1;

			if ( isset( $flat[ $j ] ) && '{' === $flat[ $j ]['text'] ) {
				--$j;
			}

			return $j >= 5
				&& ')' === $flat[ $j ]['text']
				&& ')' === $flat[ $j - 1 ]['text']
				&& T_CONSTANT_ENCAPSED_STRING === $flat[ $j - 2 ]['id']
				&& 'abspath' === self::normalise_call_name( $flat[ $j - 2 ]['text'] )
				&& '(' === $flat[ $j - 3 ]['text']
				&& 'defined' === self::normalise_call_name( $flat[ $j - 4 ]['text'] )
				&& '!' === $flat[ $j - 5 ]['text'];
		}

		/**
		 * Reject code-execution primitives.
		 *
		 * Token based on purpose. The previous regex approach matched inside
		 * comments and string literals — so a comment mentioning exec() was
		 * refused — while missing every indirection that matters. Working on
		 * tokens means only real code is inspected, and backticks, variable
		 * functions and variable variables become visible.
		 *
		 * @since 2.6.4
		 *
		 * @param string $code PHP source.
		 *
		 * @return WP_Error|null Null when clean, else what was rejected.
		 */
		public static function scan( $code ) {
			$code = (string) $code;

			if ( '' === trim( $code ) ) {
				return null;
			}

			// Fail closed: without the tokenizer nothing below can run, and
			// returning null would let lint() alone vouch for the code.
			if ( ! function_exists( 'token_get_all' ) ) {
				return new WP_Error( 'wdkit_php_no_scanner', __( 'PHP could not be checked because the PHP tokenizer extension is not available.', 'wdesignkit' ) );
			}

			if ( strpos( ltrim( $code ), '<?php' ) !== 0 ) {
				$code = "<?php\n" . $code;
			}

			$tokens = @token_get_all( $code ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

			if ( empty( $tokens ) ) {
				return null;
			}

			// Significant tokens only, so lookaround does not trip over
			// whitespace or comments.
			$flat = array();

			foreach ( $tokens as $token ) {
				if ( is_array( $token ) ) {
					if ( in_array( $token[0], self::DATA_TOKENS, true ) || T_WHITESPACE === $token[0] ) {
						continue;
					}

					$flat[] = array(
						'id'   => $token[0],
						'text' => $token[1],
					);

					continue;
				}

				$flat[] = array(
					'id'   => null,
					'text' => $token,
				);
			}

			$count     = count( $flat );
			$name_ids  = self::name_token_ids();

			for ( $i = 0; $i < $count; $i++ ) {
				$id   = $flat[ $i ]['id'];
				$text = $flat[ $i ]['text'];
				$next = isset( $flat[ $i + 1 ] ) ? $flat[ $i + 1 ]['text'] : '';
				$prev = isset( $flat[ $i - 1 ] ) ? $flat[ $i - 1 ]['id'] : null;

				// Resolved once per token, before any blocklist comparison reads it:
				// \exec, \Foo\exec and ' system ' all reduce to the name PHP will
				// actually call.
				$call_name = self::normalise_call_name( $text );

				// Backtick shell execution: `whoami`. Never matched by a
				// function-name blocklist, and the whole point of one.
				if ( null === $id && '`' === $text ) {
					return new WP_Error( 'wdkit_php_shell_exec', __( 'Shell execution with backticks is not permitted in widget code.', 'wdesignkit' ) );
				}

				if ( T_EVAL === $id ) {
					return new WP_Error( 'wdkit_php_eval', __( 'eval() is not permitted in widget code.', 'wdesignkit' ) );
				}

				// exit/die inside render() ends the whole page response after the
				// widget. The generated file's own ABSPATH guard is the one allowed use.
				if ( T_EXIT === $id && ! self::is_abspath_exit( $flat, $i ) ) {
					return new WP_Error( 'wdkit_php_exit', __( 'exit and die are not permitted in widget code — they stop the rest of the page from rendering. Use return instead.', 'wdesignkit' ) );
				}

				if ( in_array( $id, array( T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE ), true ) ) {
					return new WP_Error( 'wdkit_php_include', __( 'include/require is not permitted in widget code.', 'wdesignkit' ) );
				}

				// $handler(...) — the standard way around a name blocklist.
				if ( T_VARIABLE === $id && '(' === $next ) {
					return new WP_Error( 'wdkit_php_var_call', __( 'Calling a function through a variable is not permitted in widget code.', 'wdesignkit' ) );
				}

				// $$name / ${$name}
				if ( null === $id && '$' === $text ) {
					return new WP_Error( 'wdkit_php_var_var', __( 'Variable variables are not permitted in widget code.', 'wdesignkit' ) );
				}

				// Calling the result of an expression: ('sys'.'tem')('id'),
				// $map['fn']('id'), (Closure::fromCallable($x))('id'). The callee is
				// built at run time, so no name is there to blocklist. Casts such
				// as (int) are single tokens and never reach this branch.
				if ( null === $id && '(' === $text && $i > 0
					&& null === $flat[ $i - 1 ]['id'] && in_array( $flat[ $i - 1 ]['text'], array( ')', ']' ), true ) ) {
					return new WP_Error( 'wdkit_php_expr_call', __( 'Calling the result of an expression is not permitted in widget code.', 'wdesignkit' ) );
				}

				// Objects, methods and variables that reach the blocked primitives
				// without a blockable function name.
				//
				// Variables are author-chosen names ($reflection_color, $ffi), so only
				// $wp_filesystem - the one global that is itself a file writer - is
				// refused there. The reflection prefix is matched against classes
				// that actually exist, so a reflection_helper() function or a
				// REFLECTION_MODE constant is not mistaken for the Reflection API.
				if ( T_VARIABLE === $id || in_array( $id, $name_ids, true ) ) {
					$bare = strtolower( ltrim( self::normalise_call_name( $text ), '$' ) );

					$blocked = ( T_VARIABLE === $id )
						? 'wp_filesystem' === $bare
						: ( in_array( $bare, self::BLOCKED_NAMES, true )
							|| ( 0 === strpos( $bare, 'reflection' ) && class_exists( $bare, false ) ) );

					if ( $blocked ) {
						return new WP_Error(
							'wdkit_php_blocked_class',
							sprintf(
								/* translators: %s: PHP class, method or variable name */
								__( '%s is not permitted in widget code for security reasons.', 'wdesignkit' ),
								$text
							)
						);
					}
				}

				if ( in_array( $id, $name_ids, true ) && '(' === $next ) {
					// Method and static calls are namespaced, so foo->exec() is
					// not the global exec().
					$is_member = in_array(
						$prev,
						array_filter(
							array(
								T_OBJECT_OPERATOR,
								T_DOUBLE_COLON,
								T_FUNCTION,
								T_NEW,
								defined( 'T_NULLSAFE_OBJECT_OPERATOR' ) ? T_NULLSAFE_OBJECT_OPERATOR : null,
							),
							static function ( $value ) {
								return null !== $value;
							}
						),
						true
					);

					if ( ! $is_member && in_array( $call_name, self::BLOCKED_FS_CALLS, true ) ) {
						return new WP_Error(
							'wdkit_php_blocked_fs',
							sprintf(
								/* translators: %s: PHP function name */
								__( '%s() is not permitted in widget code — widget code must not write files.', 'wdesignkit' ),
								$text
							)
						);
					}

					if ( ! $is_member && in_array( $call_name, self::BLOCKED_CALLS, true ) ) {
						return new WP_Error(
							'wdkit_php_blocked_call',
							sprintf(
								/* translators: %s: PHP function name */
								__( '%s() is not permitted in widget code for security reasons.', 'wdesignkit' ),
								$text
							)
						);
					}

					// error_log() stays allowed because the generated render wrapper
					// logs with it, but only in its one-argument form: a message type
					// of 3 appends to any path, which writes a file. Spread arguments
					// hide the count, so they are refused too.
					if ( ! $is_member && 'error_log' === $call_name && ! self::is_single_plain_arg( $flat, $i + 1 ) ) {
						return new WP_Error(
							'wdkit_php_blocked_fs',
							__( 'error_log() may only be called with a message in widget code — widget code must not write files.', 'wdesignkit' )
						);
					}
				}

				// A function that takes a callable is a blocklist bypass unless the
				// callable is something this pass can actually read. Anything
				// assembled at runtime — "sys"."tem", $f, a hex-escaped literal —
				// is rejected on the indirection itself rather than on the name,
				// because the name is not knowable here.
				if ( in_array( $id, $name_ids, true ) && '(' === $next && ! $is_member
					&& isset( self::INDIRECT_CALLS[ $call_name ] )
					&& ! self::callable_arg_is_readable( $flat, $i + 1, self::INDIRECT_CALLS[ $call_name ] ) ) {
					return new WP_Error(
						'wdkit_php_indirect_call',
						sprintf(
							/* translators: %s: PHP function name */
							__( 'Passing a dynamically built callable to %s() is not permitted in widget code. Use a closure or a plain function name.', 'wdesignkit' ),
							$text
						)
					);
				}

				if ( T_CONSTANT_ENCAPSED_STRING === $id ) {
					// Compared decoded as well as raw: "\x73\x79\x73\x74\x65\x6d"
					// is the same callable as "system" once PHP reads it, and only
					// the raw source text reaches this point.
					$literal = self::normalise_call_name( $text );

					// Decode BEFORE normalise_call_name(): it treats "\" as a namespace
					// separator and keeps the last segment, so "\x73ystem" reached the
					// decoder as "x73ystem" and "\u{73}ystem" as "u{73}ystem" - the
					// escape was gone before anything could read it.
					$quote   = substr( $text, 0, 1 );
					$decoded = substr( $text, 1, -1 );

					if ( '"' === $quote ) {
						// stripcslashes() reads \x and octal but not \u{}.
						$decoded = preg_replace_callback(
							'/\\\\u\{([0-9a-fA-F]{1,6})\}/',
							static function ( $m ) {
								$cp = hexdec( $m[1] );

								return $cp < 128 ? chr( $cp ) : '?';
							},
							$decoded
						);
						$decoded = stripcslashes( $decoded );
					} else {
						// Single quotes only unescape \\ and \'.
						$decoded = str_replace( array( '\\\\', "\\'" ), array( '\\', "'" ), $decoded );
					}

					if ( in_array( self::normalise_call_name( $decoded ), self::BLOCKED_CALLABLE_STRINGS, true ) ) {
						return new WP_Error(
							'wdkit_php_blocked_callable',
							sprintf(
								/* translators: %s: PHP function name */
								__( 'Referencing %s as a callable is not permitted in widget code.', 'wdesignkit' ),
								$decoded
							)
						);
					}

					if ( in_array( $literal, self::BLOCKED_CALLABLE_STRINGS, true ) ) {
						return new WP_Error(
							'wdkit_php_blocked_callable',
							sprintf(
								/* translators: %s: PHP function name */
								__( 'Referencing %s as a callable is not permitted in widget code.', 'wdesignkit' ),
								$literal
							)
						);
					}
				}
			}

			return null;
		}

		/**
		 * Full check applied before PHP is written to disk.
		 *
		 * A pass is memoised against a hash of the exact bytes, because the builder
		 * calls wkit_validate_php on save and then wkit_create_widget inspects the
		 * identical source in the very next request — two forks of `php -l` for one
		 * verdict about one string.
		 *
		 * Safe to memoise because this is a pure function of the code: lint() parses
		 * it and scan() matches it against a static blocklist. Nothing here consults
		 * the user, the licence or the request; authorisation is checked by the
		 * caller on every save and never cached.
		 *
		 * The key carries WDKIT_VERSION, so an update that changes the blocklist or
		 * the linter invalidates every stored verdict rather than trusting one made
		 * by the previous release. Only passes are stored: a failure short-circuits
		 * in the tokenizer without forking, so there is nothing to save.
		 *
		 * @since 2.6.4
		 *
		 * @param string $code PHP source.
		 *
		 * @return WP_Error|null Null when the code is acceptable, else why not.
		 */
		public static function inspect( $code ) {
			// The guard file's mtime is part of the key, so a verdict cached under
			// older rules is not reused once the rules change.
			$key = 'wdkit_php_ok_' . hash( 'sha256', ( defined( 'WDKIT_VERSION' ) ? WDKIT_VERSION : '' ) . '|' . (string) filemtime( __FILE__ ) . '|' . (string) $code );

			if ( 'ok' === get_transient( $key ) ) {
				return null;
			}

			$error = self::lint( $code );

			if ( is_wp_error( $error ) ) {
				return $error;
			}

			$error = self::scan( $code );

			if ( is_wp_error( $error ) ) {
				return $error;
			}

			set_transient( $key, 'ok', self::INSPECT_CACHE_TTL );

			return null;
		}

		/**
		 * Option holding the generated-profile violation log.
		 *
		 * @since 2.7.1
		 * @var string
		 */
		const PROFILE_LOG_OPTION = 'wdkit_php_profile_log';

		/**
		 * Rolling window kept in PROFILE_LOG_OPTION.
		 *
		 * @since 2.7.1
		 * @var int
		 */
		const PROFILE_LOG_MAX = 100;

		/**
		 * Calls a builder-generated widget file is known to contain, lowercase.
		 *
		 * Taken from the live widgets that declare no hand-written PHP. The
		 * generator is client-side JS, so the server cannot regenerate the file;
		 * the alternative is to check that a file which claims to be generated
		 * stays inside what generators emit. Extend through the
		 * wdkit_generated_php_allowlist filter rather than editing this list.
		 *
		 * @since 2.7.1
		 * @var array
		 */
		const PROFILE_ALLOW = array(
			'functions' => array(
				'__', 'add_action', 'class_exists', 'defined', 'esc_attr', 'esc_html', 'esc_html__', 'esc_url',
				'error_log', 'explode', 'floatval', 'get_option', 'in_array', 'is_admin', 'is_array', 'is_ssl', 'method_exists', 'ob_end_clean',
				'ob_get_clean', 'ob_get_contents', 'ob_start', 'preg_replace', 'register_block_type',
				'sanitize_text_field', 'set_url_scheme', 'str_replace', 'strip_tags', 'strpos', 'strtoupper', 'trim',
				'uniqid', 'wp_enqueue_script', 'wp_enqueue_style', 'wp_json_encode', 'wp_kses_post',
				'wp_register_script', 'wp_register_style', 'wp_upload_dir',
			),
			'methods'   => array(
				'add_control', 'add_group_control', 'add_link_attributes', 'add_responsive_control',
				'end_controls_section', 'end_controls_tab', 'end_controls_tabs', 'get_builder_content_for_display',
				'get_controls', 'get_id', 'get_name', 'getline', 'getmessage', 'get_render_attribute_string', 'get_settings_for_display',
				'render_attributes', 'set_attribute', 'start_controls_section', 'start_controls_tab',
				'start_controls_tabs', 'wdk_senitize_js',
			),
			'static'    => array(
				'get_placeholder_image_src', 'get_type', 'render_icon', 'validate_html_tag', 'wdkit_elementor',
				'wdkit_get_templates',
			),
			'classes'   => array( 'repeater', 'elementor\\repeater' ),
		);

		/**
		 * How strictly a widget that declares no hand-written PHP is held to
		 * PROFILE_ALLOW: 'log' records violations and lets the save through,
		 * 'enforce' rejects it, 'off' skips the check. Filterable per site.
		 *
		 * Defaults to 'enforce': every file the generators emit stays inside the
		 * list (checked against all existing widgets of every builder), so a file
		 * that steps outside it carries hand-written PHP and is refused.
		 *
		 * @since 2.7.1
		 *
		 * @return string
		 */
		public static function profile_mode() {
			$mode = apply_filters( 'wdkit_generated_php_profile_mode', 'enforce' );

			return in_array( $mode, array( 'log', 'enforce', 'off' ), true ) ? $mode : 'enforce';
		}

		/**
		 * Names a generated-looking file uses that PROFILE_ALLOW does not cover.
		 *
		 * Member and static calls are included on purpose: the call-name
		 * blocklists skip them, and ( new WP_User( 1 ) )->add_role() or
		 * $wpdb->query() needs no blocked function at all.
		 *
		 * @since 2.7.1
		 *
		 * @param string $code PHP source.
		 *
		 * @return string[] Offending names, each prefixed by kind (fn:, method:, static:, new:).
		 */
		public static function profile_violations( $code ) {
			$code = (string) $code;

			if ( '' === trim( $code ) || ! function_exists( 'token_get_all' ) ) {
				return array();
			}

			$allow = apply_filters( 'wdkit_generated_php_allowlist', self::PROFILE_ALLOW );
			$names = self::name_token_ids();
			$flat  = array();

			foreach ( (array) @token_get_all( $code ) as $token ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( is_array( $token ) ) {
					if ( in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_INLINE_HTML ), true ) ) {
						continue;
					}

					$flat[] = array( $token[0], $token[1] );
				} else {
					$flat[] = array( null, $token );
				}
			}

			$member = array( T_OBJECT_OPERATOR );

			if ( defined( 'T_NULLSAFE_OBJECT_OPERATOR' ) ) {
				$member[] = T_NULLSAFE_OBJECT_OPERATOR;
			}

			$found = array();

			foreach ( $flat as $i => $tok ) {
				if ( ! in_array( $tok[0], $names, true ) ) {
					continue;
				}

				$prev = isset( $flat[ $i - 1 ] ) ? $flat[ $i - 1 ][0] : null;
				$name = strtolower( ltrim( $tok[1], '\\' ) );
				$next = isset( $flat[ $i + 1 ] ) ? $flat[ $i + 1 ][1] : '';

				if ( T_NEW === $prev ) {
					$kind = 'new';
					$set  = $allow['classes'];
				} elseif ( '(' !== $next || T_FUNCTION === $prev ) {
					continue;
				} elseif ( in_array( $prev, $member, true ) ) {
					$kind = 'method';
					$set  = $allow['methods'];
				} elseif ( T_DOUBLE_COLON === $prev ) {
					$kind = 'static';
					$set  = $allow['static'];
				} else {
					$kind = 'fn';
					$set  = $allow['functions'];
				}

				if ( ! in_array( $name, $set, true ) ) {
					$found[ $kind . ':' . $name ] = true;
				}
			}

			return array_keys( $found );
		}

		/**
		 * Hold a file that claims to be generated to what generators emit.
		 *
		 * Only meaningful when the widget JSON declares no hand-written PHP —
		 * callers check that first. In 'log' mode this never blocks: it records
		 * the widget and the names so the allowlist can be corrected from real
		 * saves.
		 *
		 * @since 2.7.1
		 *
		 * @param string $code   PHP about to be written.
		 * @param string $widget Widget folder name, for the log.
		 * @param string $source Where the save came from, for the log.
		 * @param bool   $strict Optional. Enforce whatever the site mode is.
		 *                       Default false.
		 *
		 * @return WP_Error|null Null to proceed; an error only in 'enforce' mode.
		 */
		public static function check_generated_profile( $code, $widget = '', $source = '', $strict = false ) {
			$mode = self::profile_mode();
			// A site that switched the check off keeps it off, even in strict mode.
			if ( $strict && 'off' !== $mode ) {
				$mode = 'enforce';
			}

			if ( 'off' === $mode ) {
				return null;
			}

			$violations = self::profile_violations( $code );

			if ( empty( $violations ) ) {
				return null;
			}

			$log   = get_option( self::PROFILE_LOG_OPTION, array() );
			$log   = is_array( $log ) ? $log : array();
			$log[] = array(
				'time'       => time(),
				'widget'     => sanitize_file_name( (string) $widget ),
				'source'     => sanitize_text_field( (string) $source ),
				'mode'       => $mode,
				'violations' => array_slice( $violations, 0, 20 ),
			);

			update_option( self::PROFILE_LOG_OPTION, array_slice( $log, -self::PROFILE_LOG_MAX ), false );

			do_action( 'wdkit_generated_php_profile_violation', $violations, $widget, $source, $mode );

			if ( 'enforce' !== $mode ) {
				return null;
			}

			return new WP_Error(
				'wdkit_php_profile',
				sprintf(
					/* translators: %s: comma-separated PHP names */
					__( 'This widget declares no custom PHP, but its generated file uses: %s.', 'wdesignkit' ),
					implode( ', ', array_slice( $violations, 0, 5 ) )
				)
			);
		}
	}
}
