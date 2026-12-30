<?php
/**
 * Server-side generator for Elementor widgets built with the WDesignKit Widget Builder.
 *
 * Builds the widget PHP / JS / CSS files from the widget definition (the saved json_file),
 * exactly as the browser generator (src/widget-builder/file-creation/elementor_file.js) did,
 * so the save handler never has to trust code strings posted by the browser.
 *
 * Every value taken from the widget definition is escaped for the place it lands in the
 * generated PHP: single quoted strings, double quoted strings, identifiers, bare literals
 * and comments. The user HTML template only ever ends up inside a single quoted string.
 *
 * @package wdesignkit
 * @since   2.8.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Wdkit_Generator_Elementor' ) ) {

	/**
	 * Elementor widget file generator.
	 *
	 * @since 2.8.7
	 */
	class Wdkit_Generator_Elementor {

		/**
		 * Stands for JavaScript `undefined` (a missing key) while porting the browser logic.
		 *
		 * @var string
		 */
		const UNDEF = "\0wdkit-undefined\0";

		/**
		 * Text domain used in the generated widget.
		 *
		 * @var string
		 */
		const TEXTDOMAIN = 'wdesignkit';

		/**
		 * Decoded widget definition (json_file).
		 *
		 * @var array
		 */
		private $widget = array();

		/**
		 * The widget_data.widgetdata member.
		 *
		 * @var array
		 */
		private $wd = array();

		/**
		 * Generator arguments.
		 *
		 * @var array
		 */
		private $args = array();

		/**
		 * Render HTML being built (inside a single quoted PHP string).
		 *
		 * @var string
		 */
		private $data = '';

		/**
		 * Render code built from repeater loops.
		 *
		 * @var string
		 */
		private $php_variable = '';

		/**
		 * Render code for the variables a repeater item needs, keyed by repeater name.
		 *
		 * @var array
		 */
		private $repeater_variable = array();

		/**
		 * Render code for the top level variables.
		 *
		 * @var string
		 */
		private $php_variable_validation = '';

		/**
		 * Loop controls (repeater, gallery, select2, ...).
		 *
		 * @var array
		 */
		private $loopvar = array();

		/**
		 * Control types used in the render.
		 *
		 * @var array
		 */
		private $controls_array = array();

		/**
		 * Dynamic listing control types used.
		 *
		 * @var array
		 */
		private $dynamic_controller = array();

		/**
		 * Whether the wdk_senitize_js() helper is needed.
		 *
		 * @var bool
		 */
		private $wdk_sanitizer = false;

		/**
		 * Generate the Elementor widget files from a widget definition.
		 *
		 * @since 2.8.7
		 *
		 * @param array $widget Decoded json_file: section_data, widget_data, Editor_Link, Editor_data{html,css,js,...}.
		 * @param array $args   'call' => 'import'|'add'|'update'|'sync' (default 'import'), 'old_folder' => string,
		 *                      'version' => plugin version (default WDKIT_VERSION), 'plugin_url' => plugin URL
		 *                      (default WDKIT_URL), 'uid' => optional callable( int $length ) returning a random id, 0 = number (tests).
		 * @return array|WP_Error Keys elementor_php_file, elementor_js, elementor_css, file_name, folder_name.
		 */
		public static function generate( array $widget, array $args = array() ) {
			$args = array_merge(
				array(
					'call'       => 'import',
					'old_folder' => '',
					'version'    => defined( 'WDKIT_VERSION' ) ? WDKIT_VERSION : '',
					'plugin_url' => defined( 'WDKIT_URL' ) ? WDKIT_URL : '',
					'uid'        => null,
				),
				$args
			);

			$generator = new self();

			try {
				return $generator->build( $widget, $args );
			} catch ( Exception $e ) {
				return new WP_Error( 'wdkit_generator_failed', $e->getMessage() );
			}
		}

		/* ------------------------------------------------------------------
		 * JavaScript value semantics (the generator is a port of browser code).
		 * ------------------------------------------------------------------ */

		/**
		 * Optional chaining read: $o?.a?.b. Returns self::UNDEF when a step is missing.
		 *
		 * @param mixed $value  Start value.
		 * @param mixed ...$path Keys.
		 * @return mixed
		 */
		private static function g( $value, ...$path ) {
			foreach ( $path as $key ) {
				if ( is_array( $value ) && ( is_int( $key ) || is_string( $key ) ) && array_key_exists( $key, $value ) ) {
					$value = $value[ $key ];
				} elseif ( is_string( $value ) && self::UNDEF !== $value && is_int( $key ) ) {
					$chars = self::chars( $value );
					if ( ! isset( $chars[ $key ] ) ) {
						return self::UNDEF;
					}
					$value = $chars[ $key ];
				} else {
					return self::UNDEF;
				}
			}
			return $value;
		}

		/**
		 * Whether a value is undefined.
		 *
		 * @param mixed $value Value.
		 * @return bool
		 */
		private static function is_undef( $value ) {
			return self::UNDEF === $value;
		}

		/**
		 * Whether a PHP array stands for a JavaScript array (not an object).
		 *
		 * @param mixed $value Value.
		 * @return bool
		 */
		private static function is_list( $value ) {
			if ( ! is_array( $value ) ) {
				return false;
			}
			$i = 0;
			foreach ( $value as $k => $unused ) {
				if ( $k !== $i ) {
					return false;
				}
				++$i;
			}
			return true;
		}

		/**
		 * Split a UTF-8 string into characters.
		 *
		 * @param string $text Text.
		 * @return array
		 */
		private static function chars( $text ) {
			$chars = preg_split( '//u', (string) $text, -1, PREG_SPLIT_NO_EMPTY );
			return false === $chars ? str_split( (string) $text ) : $chars;
		}

		/**
		 * JavaScript `.length`.
		 *
		 * @param mixed $value Value.
		 * @return mixed
		 */
		private static function len( $value ) {
			if ( self::is_list( $value ) ) {
				return count( $value );
			}
			if ( is_string( $value ) && self::UNDEF !== $value ) {
				$length = 0;
				foreach ( self::chars( $value ) as $char ) {
					$length += ( strlen( $char ) >= 4 ) ? 2 : 1;
				}
				return $length;
			}
			return self::UNDEF;
		}

		/**
		 * JavaScript truthiness.
		 *
		 * @param mixed $value Value.
		 * @return bool
		 */
		private static function truthy( $value ) {
			if ( self::UNDEF === $value || null === $value ) {
				return false;
			}
			if ( is_bool( $value ) ) {
				return $value;
			}
			if ( is_int( $value ) ) {
				return 0 !== $value;
			}
			if ( is_float( $value ) ) {
				return ! is_nan( $value ) && 0.0 !== $value;
			}
			if ( is_string( $value ) ) {
				return '' !== $value;
			}
			return true;
		}

		/**
		 * JavaScript String( value ).
		 *
		 * @param mixed $value Value.
		 * @return string
		 */
		private static function s( $value ) {
			if ( self::UNDEF === $value ) {
				return 'undefined';
			}
			if ( null === $value ) {
				return 'null';
			}
			if ( is_bool( $value ) ) {
				return $value ? 'true' : 'false';
			}
			if ( is_int( $value ) ) {
				return (string) $value;
			}
			if ( is_float( $value ) ) {
				return self::num_str( $value );
			}
			if ( is_string( $value ) ) {
				return $value;
			}
			if ( self::is_list( $value ) ) {
				$out = array();
				foreach ( $value as $item ) {
					$out[] = ( null === $item || self::UNDEF === $item ) ? '' : self::s( $item );
				}
				return implode( ',', $out );
			}
			return '[object Object]';
		}

		/**
		 * JavaScript number to string.
		 *
		 * @param float $num Number.
		 * @return string
		 */
		private static function num_str( $num ) {
			if ( is_nan( $num ) ) {
				return 'NaN';
			}
			if ( is_infinite( $num ) ) {
				return $num > 0 ? 'Infinity' : '-Infinity';
			}
			if ( floor( $num ) === $num && abs( $num ) < 1e21 ) {
				$out = sprintf( '%.0f', $num );
				return '-0' === $out ? '0' : $out;
			}
			$out = (string) wp_json_encode( $num );
			if ( preg_match( '/^(-?)(\d+)(?:\.(\d+))?e([+-]?)(\d+)$/i', $out, $m ) ) {
				$mantissa = $m[2] . ( ( isset( $m[3] ) && '' !== $m[3] && '0' !== $m[3] ) ? '.' . $m[3] : '' );
				$out      = $m[1] . $mantissa . 'e' . ( '-' === $m[4] ? '-' : '+' ) . $m[5];
			}
			return $out;
		}

		/**
		 * JavaScript Number( value ).
		 *
		 * @param mixed $value Value.
		 * @return float|int
		 */
		private static function to_number( $value ) {
			if ( self::UNDEF === $value ) {
				return NAN;
			}
			if ( null === $value ) {
				return 0;
			}
			if ( is_bool( $value ) ) {
				return $value ? 1 : 0;
			}
			if ( is_int( $value ) || is_float( $value ) ) {
				return $value;
			}
			if ( is_array( $value ) ) {
				return self::to_number( self::s( $value ) );
			}
			$text = self::js_trim( (string) $value );
			if ( '' === $text ) {
				return 0;
			}
			if ( preg_match( '/^[+-]?(\d+\.?\d*|\.\d+)([eE][+-]?\d+)?$/', $text ) ) {
				return (float) $text;
			}
			if ( preg_match( '/^0[xX][0-9a-fA-F]+$/', $text ) ) {
				return (float) hexdec( substr( $text, 2 ) );
			}
			if ( preg_match( '/^([+-]?)Infinity$/', $text, $m ) ) {
				return '-' === $m[1] ? -INF : INF;
			}
			return NAN;
		}

		/**
		 * JavaScript String.prototype.trim().
		 *
		 * @param string $text Text.
		 * @return string
		 */
		private static function js_trim( $text ) {
			$ws  = '[\x{0009}-\x{000D}\x{0020}\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]';
			$out = preg_replace( '/^' . $ws . '+|' . $ws . '+$/u', '', (string) $text );
			return null === $out ? trim( (string) $text ) : $out;
		}

		/**
		 * JavaScript abstract equality (==).
		 *
		 * @param mixed $a Left.
		 * @param mixed $b Right.
		 * @return bool
		 */
		private static function loose_eq( $a, $b ) {
			$a_nullish = ( self::UNDEF === $a || null === $a );
			$b_nullish = ( self::UNDEF === $b || null === $b );
			if ( $a_nullish || $b_nullish ) {
				return $a_nullish && $b_nullish;
			}
			if ( is_array( $a ) && is_array( $b ) ) {
				return false;
			}
			if ( is_array( $a ) ) {
				$a = self::s( $a );
			}
			if ( is_array( $b ) ) {
				$b = self::s( $b );
			}
			if ( is_string( $a ) && is_string( $b ) ) {
				return $a === $b;
			}
			if ( is_bool( $a ) && is_bool( $b ) ) {
				return $a === $b;
			}
			$x = self::to_number( $a );
			$y = self::to_number( $b );
			if ( is_nan( (float) $x ) || is_nan( (float) $y ) ) {
				return false;
			}
			return (float) $x === (float) $y;
		}

		/**
		 * JavaScript strict equality (===).
		 *
		 * @param mixed $a Left.
		 * @param mixed $b Right.
		 * @return bool
		 */
		private static function strict_eq( $a, $b ) {
			if ( ( is_int( $a ) || is_float( $a ) ) && ( is_int( $b ) || is_float( $b ) ) ) {
				return (float) $a === (float) $b;
			}
			if ( is_array( $a ) || is_array( $b ) ) {
				return false;
			}
			return $a === $b;
		}

		/**
		 * JavaScript a || b.
		 *
		 * @param mixed $a Left.
		 * @param mixed $b Right.
		 * @return mixed
		 */
		private static function js_or( $a, $b ) {
			return self::truthy( $a ) ? $a : $b;
		}

		/**
		 * JavaScript String.prototype.replace / replaceAll with a string pattern,
		 * including the special replacement patterns ($$, $&, $`, $').
		 *
		 * @param string $subject     Subject.
		 * @param string $search      Search string.
		 * @param string $replacement Replacement.
		 * @param bool   $all         Replace every match.
		 * @return string
		 */
		private static function js_replace( $subject, $search, $replacement, $all = false ) {
			$subject = (string) $subject;
			$search  = (string) $search;
			$out     = '';
			$offset  = 0;
			$step    = strlen( $search );

			while ( true ) {
				$pos = ( '' === $search ) ? ( $offset <= strlen( $subject ) ? $offset : false ) : strpos( $subject, $search, $offset );
				if ( false === $pos ) {
					break;
				}
				$out .= substr( $subject, $offset, $pos - $offset ) . self::js_substitution( (string) $replacement, $subject, $pos, $search );
				if ( '' === $search ) {
					if ( $pos < strlen( $subject ) ) {
						$char = self::chars( substr( $subject, $pos, 4 ) );
						$out .= $char[0];
						$pos += strlen( $char[0] );
					} else {
						$pos += 1;
					}
					$offset = $pos;
				} else {
					$offset = $pos + $step;
				}
				if ( ! $all ) {
					break;
				}
			}

			if ( $offset <= strlen( $subject ) ) {
				$out .= substr( $subject, $offset );
			}
			return $out;
		}

		/**
		 * JavaScript GetSubstitution for a string pattern (no capture groups).
		 *
		 * @param string $replacement Replacement.
		 * @param string $subject     Subject.
		 * @param int    $pos         Match position.
		 * @param string $matched     Matched text.
		 * @return string
		 */
		private static function js_substitution( $replacement, $subject, $pos, $matched ) {
			if ( false === strpos( $replacement, '$' ) ) {
				return $replacement;
			}
			$out    = '';
			$length = strlen( $replacement );
			for ( $i = 0; $i < $length; $i++ ) {
				$char = $replacement[ $i ];
				$next = ( $i + 1 < $length ) ? $replacement[ $i + 1 ] : '';
				if ( '$' === $char && '$' === $next ) {
					$out .= '$';
					++$i;
				} elseif ( '$' === $char && '&' === $next ) {
					$out .= $matched;
					++$i;
				} elseif ( '$' === $char && '`' === $next ) {
					$out .= substr( $subject, 0, $pos );
					++$i;
				} elseif ( '$' === $char && "'" === $next ) {
					$out .= substr( $subject, $pos + strlen( $matched ) );
					++$i;
				} else {
					$out .= $char;
				}
			}
			return $out;
		}

		/**
		 * JavaScript String.prototype.search() with a string argument (treated as a RegExp).
		 *
		 * @param string $subject Subject.
		 * @param string $pattern Pattern source.
		 * @return int Byte offset or -1.
		 */
		private static function js_search( $subject, $pattern ) {
			$pattern = (string) $pattern;
			if ( ! preg_match( '/[\\\\^$.|?*+()\[\]{}]/', $pattern ) ) {
				$pos = strpos( (string) $subject, $pattern );
				return false === $pos ? -1 : $pos;
			}
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an invalid pattern falls back to a plain search.
			$found = @preg_match( '/' . str_replace( '/', '\/', $pattern ) . '/u', (string) $subject, $m, PREG_OFFSET_CAPTURE );
			if ( false === $found ) {
				$pos = strpos( (string) $subject, $pattern );
				return false === $pos ? -1 : $pos;
			}
			return $found ? $m[0][1] : -1;
		}

		/* ------------------------------------------------------------------
		 * Escaping for the generated PHP.
		 * ------------------------------------------------------------------ */

		/**
		 * Escape a value for a single quoted PHP string literal.
		 *
		 * A quote always gets a backslash; a backslash is doubled whenever PHP would otherwise read
		 * it as an escape (before a backslash, a quote or the closing quote). Other backslashes are
		 * left alone, so ordinary values come out exactly as before and never close the string.
		 *
		 * @param mixed $value Value.
		 * @return string
		 */
		private static function esc_sq( $value ) {
			$text = self::s( $value );
			if ( false === strpos( $text, '\\' ) ) {
				return str_replace( "'", "\\'", $text );
			}
			$out    = '';
			$length = strlen( $text );
			for ( $i = 0; $i < $length; $i++ ) {
				$char = $text[ $i ];
				if ( "'" === $char ) {
					$out .= "\\'";
				} elseif ( '\\' === $char ) {
					$next = ( $i + 1 < $length ) ? $text[ $i + 1 ] : '';
					$out .= ( '' === $next || '\\' === $next || "'" === $next ) ? '\\\\' : '\\';
				} else {
					$out .= $char;
				}
			}
			return $out;
		}

		/**
		 * Replaceinpvalue() inside a single quoted string: undefined/null become ''.
		 *
		 * @param mixed $value Value.
		 * @return string
		 */
		private static function q( $value ) {
			if ( self::UNDEF === $value || null === $value ) {
				return '';
			}
			return self::esc_sq( $value );
		}

		/**
		 * Replaceinpvalue() from component_custom.js used as a value.
		 *
		 * @param mixed $value Value.
		 * @return mixed
		 */
		private static function rv( $value ) {
			if ( self::UNDEF === $value || null === $value ) {
				return '';
			}
			if ( is_string( $value ) ) {
				return str_replace( "'", "\\'", $value );
			}
			return $value;
		}

		/**
		 * Escape a value for a double quoted PHP string literal.
		 *
		 * @param mixed $value Value.
		 * @return string
		 */
		private static function esc_dq( $value ) {
			return addcslashes( self::s( $value ), '\\"$' );
		}

		/**
		 * Restrict a value to a PHP identifier fragment.
		 *
		 * @param mixed $value Value.
		 * @return string
		 */
		private static function ident( $value ) {
			return (string) preg_replace( '/[^A-Za-z0-9_]/', '', self::s( $value ) );
		}

		/**
		 * Emit a value that the browser generator wrote as a bare PHP literal (true, 10, ...).
		 *
		 * Booleans, numbers, null and undefined keep their bare form; anything else becomes a quoted string.
		 *
		 * @param mixed $value Value.
		 * @return string
		 */
		private static function code( $value ) {
			if ( is_bool( $value ) || null === $value || self::UNDEF === $value || is_int( $value ) || is_float( $value ) ) {
				return self::s( $value );
			}
			$text = self::s( $value );
			if ( preg_match( '/^(?:true|false|null|undefined|-?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?)$/', $text ) ) {
				return $text;
			}
			return "'" . self::esc_sq( $text ) . "'";
		}

		/**
		 * Emit a list the browser generator joined into bare PHP code (media types, background types).
		 *
		 * Elements already written as a quoted word stay as they are; anything else is quoted.
		 *
		 * @param mixed $value Value.
		 * @return string
		 */
		private static function code_list( $value ) {
			if ( self::UNDEF === $value || null === $value ) {
				return self::s( $value );
			}
			$items = self::is_list( $value ) ? $value : array( $value );
			$out   = array();
			foreach ( $items as $item ) {
				$text = ( null === $item || self::UNDEF === $item ) ? '' : self::s( $item );
				if ( preg_match( '/^(?:"[A-Za-z0-9_\-\/.]*"|\'[A-Za-z0-9_\-\/.]*\')$/', $text ) ) {
					$out[] = $text;
				} else {
					$out[] = "'" . self::esc_sq( $text ) . "'";
				}
			}
			return implode( ',', $out );
		}

		/**
		 * Escape a value for a PHP block comment.
		 *
		 * @param mixed $value Value.
		 * @return string
		 */
		private static function esc_comment( $value ) {
			return str_replace( '*/', '* /', self::s( $value ) );
		}

		/**
		 * Random id like the browser keyUniqueID() / ThreeDigitUnique(): base36 chars + 2-digit year.
		 *
		 * @param int $length Number of random characters.
		 * @return string
		 */
		private function uid( $length ) {
			if ( is_callable( $this->args['uid'] ) ) {
				return (string) call_user_func( $this->args['uid'], $length );
			}
			$chars = '0123456789abcdefghijklmnopqrstuvwxyz';
			$out   = '';
			for ( $i = 0; $i < $length; $i++ ) {
				$out .= $chars[ wp_rand( 0, 35 ) ];
			}
			return $out . gmdate( 'y' );
		}

		/**
		 * Random number like the browser UniqueNumber().
		 *
		 * @return int
		 */
		private function unique_number() {
			if ( is_callable( $this->args['uid'] ) ) {
				return (string) call_user_func( $this->args['uid'], 0 );
			}
			return wp_rand( 0, 999999 );
		}

		/* ------------------------------------------------------------------
		 * HTML5 parsing and serialisation (what DOMParser + innerHTML did in the browser).
		 * ------------------------------------------------------------------ */

		/**
		 * Parser state.
		 *
		 * @var array
		 */
		private $h = array();

		/**
		 * Element sets used by the tree builder.
		 *
		 * @var array
		 */
		private static $hs = array(
			'void'        => array( 'area', 'base', 'basefont', 'bgsound', 'br', 'col', 'embed', 'frame', 'hr', 'img', 'input', 'keygen', 'link', 'meta', 'param', 'source', 'track', 'wbr' ),
			'raw'         => array( 'style', 'script', 'xmp', 'iframe', 'noembed', 'noframes', 'plaintext' ),
			'special'     => array( 'address', 'applet', 'area', 'article', 'aside', 'base', 'basefont', 'bgsound', 'blockquote', 'body', 'br', 'button', 'caption', 'center', 'col', 'colgroup', 'dd', 'details', 'dir', 'div', 'dl', 'dt', 'embed', 'fieldset', 'figcaption', 'figure', 'footer', 'form', 'frame', 'frameset', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'head', 'header', 'hgroup', 'hr', 'html', 'iframe', 'img', 'input', 'keygen', 'li', 'link', 'listing', 'main', 'marquee', 'menu', 'meta', 'nav', 'noembed', 'noframes', 'noscript', 'object', 'ol', 'p', 'param', 'plaintext', 'pre', 'script', 'search', 'section', 'select', 'source', 'style', 'summary', 'table', 'tbody', 'td', 'template', 'textarea', 'tfoot', 'th', 'thead', 'title', 'tr', 'track', 'ul', 'wbr', 'xmp' ),
			'formatting'  => array( 'a', 'b', 'big', 'code', 'em', 'font', 'i', 'nobr', 's', 'small', 'strike', 'strong', 'tt', 'u' ),
			'implied'     => array( 'dd', 'dt', 'li', 'optgroup', 'option', 'p', 'rb', 'rp', 'rt', 'rtc' ),
			'implied_all' => array( 'caption', 'colgroup', 'dd', 'dt', 'li', 'optgroup', 'option', 'p', 'rb', 'rp', 'rt', 'rtc', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr' ),
			'scope'       => array( 'applet', 'caption', 'html', 'table', 'td', 'th', 'marquee', 'object', 'template' ),
			'closes_p'    => array( 'address', 'article', 'aside', 'blockquote', 'center', 'details', 'dialog', 'dir', 'div', 'dl', 'fieldset', 'figcaption', 'figure', 'footer', 'header', 'hgroup', 'main', 'menu', 'nav', 'ol', 'p', 'search', 'section', 'summary', 'ul' ),
			'block_end'   => array( 'address', 'article', 'aside', 'blockquote', 'button', 'center', 'details', 'dialog', 'dir', 'div', 'dl', 'fieldset', 'figcaption', 'figure', 'footer', 'header', 'hgroup', 'listing', 'main', 'menu', 'nav', 'ol', 'pre', 'search', 'section', 'summary', 'ul' ),
			'headings'    => array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ),
			'head_tags'   => array( 'base', 'basefont', 'bgsound', 'link', 'meta', 'noframes', 'script', 'style', 'template', 'title' ),
			'breakout'    => array( 'b', 'big', 'blockquote', 'body', 'br', 'center', 'code', 'dd', 'div', 'dl', 'dt', 'em', 'embed', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'head', 'hr', 'i', 'img', 'li', 'listing', 'menu', 'meta', 'nobr', 'ol', 'p', 'pre', 'ruby', 's', 'small', 'span', 'strong', 'strike', 'sub', 'sup', 'table', 'tt', 'u', 'ul', 'var' ),
			'table_ish'   => array( 'table', 'tbody', 'tfoot', 'thead', 'tr' ),
		);

		/**
		 * SVG tag names that keep their camel case.
		 *
		 * @var array
		 */
		private static $svg_tags = array( 'altglyph' => 'altGlyph', 'altglyphdef' => 'altGlyphDef', 'altglyphitem' => 'altGlyphItem', 'animatecolor' => 'animateColor', 'animatemotion' => 'animateMotion', 'animatetransform' => 'animateTransform', 'clippath' => 'clipPath', 'feblend' => 'feBlend', 'fecolormatrix' => 'feColorMatrix', 'fecomponenttransfer' => 'feComponentTransfer', 'fecomposite' => 'feComposite', 'feconvolvematrix' => 'feConvolveMatrix', 'fediffuselighting' => 'feDiffuseLighting', 'fedisplacementmap' => 'feDisplacementMap', 'fedistantlight' => 'feDistantLight', 'fedropshadow' => 'feDropShadow', 'feflood' => 'feFlood', 'fefunca' => 'feFuncA', 'fefuncb' => 'feFuncB', 'fefuncg' => 'feFuncG', 'fefuncr' => 'feFuncR', 'fegaussianblur' => 'feGaussianBlur', 'feimage' => 'feImage', 'femerge' => 'feMerge', 'femergenode' => 'feMergeNode', 'femorphology' => 'feMorphology', 'feoffset' => 'feOffset', 'fepointlight' => 'fePointLight', 'fespecularlighting' => 'feSpecularLighting', 'fespotlight' => 'feSpotLight', 'fetile' => 'feTile', 'feturbulence' => 'feTurbulence', 'foreignobject' => 'foreignObject', 'glyphref' => 'glyphRef', 'lineargradient' => 'linearGradient', 'radialgradient' => 'radialGradient', 'textpath' => 'textPath' );

		/**
		 * SVG attribute names that keep their camel case.
		 *
		 * @var array
		 */
		private static $svg_attrs = array( 'attributename' => 'attributeName', 'attributetype' => 'attributeType', 'basefrequency' => 'baseFrequency', 'baseprofile' => 'baseProfile', 'calcmode' => 'calcMode', 'clippathunits' => 'clipPathUnits', 'diffuseconstant' => 'diffuseConstant', 'edgemode' => 'edgeMode', 'filterunits' => 'filterUnits', 'glyphref' => 'glyphRef', 'gradienttransform' => 'gradientTransform', 'gradientunits' => 'gradientUnits', 'kernelmatrix' => 'kernelMatrix', 'kernelunitlength' => 'kernelUnitLength', 'keypoints' => 'keyPoints', 'keysplines' => 'keySplines', 'keytimes' => 'keyTimes', 'lengthadjust' => 'lengthAdjust', 'limitingconeangle' => 'limitingConeAngle', 'markerheight' => 'markerHeight', 'markerunits' => 'markerUnits', 'markerwidth' => 'markerWidth', 'maskcontentunits' => 'maskContentUnits', 'maskunits' => 'maskUnits', 'numoctaves' => 'numOctaves', 'pathlength' => 'pathLength', 'patterncontentunits' => 'patternContentUnits', 'patterntransform' => 'patternTransform', 'patternunits' => 'patternUnits', 'pointsatx' => 'pointsAtX', 'pointsaty' => 'pointsAtY', 'pointsatz' => 'pointsAtZ', 'preservealpha' => 'preserveAlpha', 'preserveaspectratio' => 'preserveAspectRatio', 'primitiveunits' => 'primitiveUnits', 'refx' => 'refX', 'refy' => 'refY', 'repeatcount' => 'repeatCount', 'repeatdur' => 'repeatDur', 'requiredextensions' => 'requiredExtensions', 'requiredfeatures' => 'requiredFeatures', 'specularconstant' => 'specularConstant', 'specularexponent' => 'specularExponent', 'spreadmethod' => 'spreadMethod', 'startoffset' => 'startOffset', 'stddeviation' => 'stdDeviation', 'stitchtiles' => 'stitchTiles', 'surfacescale' => 'surfaceScale', 'systemlanguage' => 'systemLanguage', 'tablevalues' => 'tableValues', 'targetx' => 'targetX', 'targety' => 'targetY', 'textlength' => 'textLength', 'viewbox' => 'viewBox', 'viewtarget' => 'viewTarget', 'xchannelselector' => 'xChannelSelector', 'ychannelselector' => 'yChannelSelector', 'zoomandpan' => 'zoomAndPan' );

		/**
		 * Parse an HTML string as a full document (DOMParser 'text/html').
		 *
		 * @param string $html HTML.
		 * @return object Document node.
		 */
		private function html_parse( $html ) {
			$html = str_replace( array( "\r\n", "\r" ), "\n", (string) $html );
			$doc  = $this->html_node( 'document' );

			$this->h = array(
				'src'          => $html,
				'pos'          => 0,
				'len'          => strlen( $html ),
				'tstate'       => 'data',
				'last_start'   => '',
				'doc'          => $doc,
				'stack'        => array(),
				'afe'          => array(),
				'mode'         => 'initial',
				'orig_mode'    => '',
				'tmpl_modes'   => array(),
				'head'         => null,
				'form'         => null,
				'frameset_ok'  => true,
				'quirks'       => true,
				'foster'       => false,
				'skip_lf'      => false,
				'table_text'   => array(),
			);

			while ( true ) {
				$token = $this->html_next_token();
				$this->html_dispatch( $token );
				if ( 'eof' === $token['type'] ) {
					break;
				}
			}

			return $doc;
		}

		/**
		 * Create a node.
		 *
		 * @param string $type  document|element|text|comment|fragment.
		 * @param string $name  Tag name.
		 * @param string $ns    html|svg|math.
		 * @param array  $attrs List of array( name, value ).
		 * @return object
		 */
		private function html_node( $type, $name = '', $ns = 'html', $attrs = array() ) {
			$node           = new stdClass();
			$node->type     = $type;
			$node->name     = $name;
			$node->ns       = $ns;
			$node->attrs    = $attrs;
			$node->children = array();
			$node->parent   = null;
			$node->data     = '';
			$node->content  = null;
			if ( 'element' === $type && 'template' === $name && 'html' === $ns ) {
				$node->content = $this->html_node( 'fragment' );
			}
			return $node;
		}

		/* ---------------- Tokenizer ---------------- */

		/**
		 * Decode character references.
		 *
		 * @param string $text      Raw text.
		 * @param bool   $attribute Attribute value context.
		 * @return string
		 */
		private static function html_decode( $text, $attribute = false ) {
			if ( false === strpos( $text, '&' ) ) {
				return $text;
			}
			if ( class_exists( 'WP_HTML_Decoder' ) ) {
				return $attribute ? WP_HTML_Decoder::decode_attribute( $text ) : WP_HTML_Decoder::decode_text_node( $text );
			}
			return html_entity_decode( $text, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8' );
		}

		/**
		 * Read the next token.
		 *
		 * @return array
		 */
		private function html_next_token() {
			$h = &$this->h;
			if ( $h['pos'] >= $h['len'] ) {
				return array( 'type' => 'eof' );
			}
			$src = $h['src'];

			if ( 'plaintext' === $h['tstate'] ) {
				$text     = substr( $src, $h['pos'] );
				$h['pos'] = $h['len'];
				return array( 'type' => 'char', 'data' => $text );
			}

			if ( in_array( $h['tstate'], array( 'rcdata', 'rawtext', 'script' ), true ) ) {
				$name   = $h['last_start'];
				$offset = $h['pos'];
				while ( true ) {
					$lt = stripos( $src, '</' . $name, $offset );
					if ( false === $lt ) {
						$end = $h['len'];
						break;
					}
					$after = substr( $src, $lt + 2 + strlen( $name ), 1 );
					if ( '' === $after || false !== strpos( "\t\n\f />", $after ) ) {
						$end = $lt;
						break;
					}
					$offset = $lt + 2;
				}
				if ( $end > $h['pos'] ) {
					$text     = substr( $src, $h['pos'], $end - $h['pos'] );
					$h['pos'] = $end;
					if ( 'rcdata' === $h['tstate'] ) {
						$text = self::html_decode( $text );
					}
					return array( 'type' => 'char', 'data' => $text );
				}
				$h['tstate'] = 'data';
				if ( $end >= $h['len'] ) {
					return array( 'type' => 'eof' );
				}
			}

			$c = $src[ $h['pos'] ];
			if ( '<' !== $c ) {
				$lt       = strpos( $src, '<', $h['pos'] );
				$end      = false === $lt ? $h['len'] : $lt;
				$text     = substr( $src, $h['pos'], $end - $h['pos'] );
				$h['pos'] = $end;
				return array( 'type' => 'char', 'data' => self::html_decode( $text ) );
			}

			$next = substr( $src, $h['pos'] + 1, 1 );
			if ( preg_match( '/[A-Za-z]/', $next ) ) {
				return $this->html_read_tag( $h['pos'] + 1, false );
			}
			if ( '/' === $next ) {
				$n2 = substr( $src, $h['pos'] + 2, 1 );
				if ( preg_match( '/[A-Za-z]/', $n2 ) ) {
					return $this->html_read_tag( $h['pos'] + 2, true );
				}
				if ( '>' === $n2 ) {
					$h['pos'] += 3;
					return $this->html_next_token();
				}
				if ( '' === $n2 ) {
					$h['pos'] = $h['len'];
					return array( 'type' => 'char', 'data' => '</' );
				}
				return $this->html_bogus_comment( $h['pos'] + 2 );
			}
			if ( '!' === $next ) {
				if ( '--' === substr( $src, $h['pos'] + 2, 2 ) ) {
					return $this->html_read_comment( $h['pos'] + 4 );
				}
				if ( 0 === strcasecmp( substr( $src, $h['pos'] + 2, 7 ), 'doctype' ) ) {
					$gt       = strpos( $src, '>', $h['pos'] );
					$end      = false === $gt ? $h['len'] : $gt + 1;
					$raw      = substr( $src, $h['pos'] + 9, ( false === $gt ? $h['len'] : $gt ) - $h['pos'] - 9 );
					$h['pos'] = $end;
					return array( 'type' => 'doctype', 'data' => strtolower( trim( $raw ) ) );
				}
				if ( '[CDATA[' === substr( $src, $h['pos'] + 2, 7 ) ) {
					$current = $this->html_adjusted_current();
					if ( $current && 'html' !== $current->ns ) {
						$close    = strpos( $src, ']]>', $h['pos'] + 9 );
						$end      = false === $close ? $h['len'] : $close;
						$text     = substr( $src, $h['pos'] + 9, $end - $h['pos'] - 9 );
						$h['pos'] = false === $close ? $h['len'] : $close + 3;
						return array( 'type' => 'char', 'data' => $text );
					}
				}
				return $this->html_bogus_comment( $h['pos'] + 2 );
			}
			if ( '?' === $next ) {
				return $this->html_bogus_comment( $h['pos'] + 1 );
			}
			// A lone "<" is text.
			$lt       = strpos( $src, '<', $h['pos'] + 1 );
			$end      = false === $lt ? $h['len'] : $lt;
			$text     = substr( $src, $h['pos'], $end - $h['pos'] );
			$h['pos'] = $end;
			return array( 'type' => 'char', 'data' => self::html_decode( $text ) );
		}

		/**
		 * Read a bogus comment starting at $start (up to the next ">").
		 *
		 * @param int $start Offset.
		 * @return array
		 */
		private function html_bogus_comment( $start ) {
			$h        = &$this->h;
			$gt       = strpos( $h['src'], '>', $start );
			$end      = false === $gt ? $h['len'] : $gt;
			$data     = substr( $h['src'], $start, $end - $start );
			$h['pos'] = false === $gt ? $h['len'] : $gt + 1;
			return array( 'type' => 'comment', 'data' => str_replace( "\0", "\xEF\xBF\xBD", $data ) );
		}

		/**
		 * Read a comment whose content starts at $start (after "<!--").
		 *
		 * @param int $start Offset.
		 * @return array
		 */
		private function html_read_comment( $start ) {
			$h   = &$this->h;
			$src = $h['src'];
			if ( '>' === substr( $src, $start, 1 ) ) {
				$h['pos'] = $start + 1;
				return array( 'type' => 'comment', 'data' => '' );
			}
			if ( '->' === substr( $src, $start, 2 ) ) {
				$h['pos'] = $start + 2;
				return array( 'type' => 'comment', 'data' => '' );
			}
			$end1 = strpos( $src, '-->', $start );
			$end2 = strpos( $src, '--!>', $start );
			if ( false === $end1 && false === $end2 ) {
				$data     = substr( $src, $start );
				$h['pos'] = $h['len'];
				if ( '--' === substr( $data, -2 ) ) {
					$data = substr( $data, 0, -2 );
				} elseif ( '-' === substr( $data, -1 ) ) {
					$data = substr( $data, 0, -1 );
				}
				return array( 'type' => 'comment', 'data' => $data );
			}
			if ( false !== $end2 && ( false === $end1 || $end2 < $end1 ) ) {
				$h['pos'] = $end2 + 4;
				return array( 'type' => 'comment', 'data' => substr( $src, $start, $end2 - $start ) );
			}
			$h['pos'] = $end1 + 3;
			return array( 'type' => 'comment', 'data' => substr( $src, $start, $end1 - $start ) );
		}

		/**
		 * Read a start or end tag whose name starts at $start.
		 *
		 * @param int  $start Offset of the tag name.
		 * @param bool $end   End tag.
		 * @return array
		 */
		private function html_read_tag( $start, $end ) {
			$h   = &$this->h;
			$src = $h['src'];
			$len = $h['len'];
			$ws  = "\t\n\f ";
			$i   = $start;

			$name_len = strcspn( $src, $ws . '/>', $i );
			$name     = strtolower( str_replace( "\0", "\xEF\xBF\xBD", substr( $src, $i, $name_len ) ) );
			$i       += $name_len;

			$attrs        = array();
			$seen         = array();
			$self_closing = false;

			while ( true ) {
				$i += strspn( $src, $ws, $i );
				if ( $i >= $len ) {
					$h['pos'] = $len;
					return array( 'type' => 'eof' );
				}
				$c = $src[ $i ];
				if ( '>' === $c ) {
					++$i;
					break;
				}
				if ( '/' === $c ) {
					if ( '>' === substr( $src, $i + 1, 1 ) ) {
						$self_closing = true;
						$i           += 2;
						break;
					}
					++$i;
					continue;
				}
				// Attribute name (a leading "=" belongs to the name).
				$name_start = $i;
				++$i;
				$i        += strcspn( $src, $ws . '/>=', $i );
				$attr_name = strtolower( str_replace( "\0", "\xEF\xBF\xBD", substr( $src, $name_start, $i - $name_start ) ) );
				$value     = '';
				$j         = $i + strspn( $src, $ws, $i );
				if ( $j < $len && '=' === $src[ $j ] ) {
					$j += 1;
					$j += strspn( $src, $ws, $j );
					if ( $j >= $len ) {
						$h['pos'] = $len;
						return array( 'type' => 'eof' );
					}
					$q = $src[ $j ];
					if ( '"' === $q || "'" === $q ) {
						$close = strpos( $src, $q, $j + 1 );
						if ( false === $close ) {
							$h['pos'] = $len;
							return array( 'type' => 'eof' );
						}
						$value = substr( $src, $j + 1, $close - $j - 1 );
						$i     = $close + 1;
					} elseif ( '>' === $q ) {
						$i = $j;
					} else {
						$value_len = strcspn( $src, $ws . '>', $j );
						$value     = substr( $src, $j, $value_len );
						$i         = $j + $value_len;
					}
					$value = str_replace( "\0", "\xEF\xBF\xBD", self::html_decode( $value, true ) );
				} else {
					$i = $j;
				}
				if ( ! isset( $seen[ $attr_name ] ) ) {
					$seen[ $attr_name ] = true;
					$attrs[]            = array( $attr_name, $value );
				}
			}

			$h['pos'] = $i;
			if ( $end ) {
				return array( 'type' => 'end', 'name' => $name );
			}
			return array( 'type' => 'start', 'name' => $name, 'attrs' => $attrs, 'self_closing' => $self_closing );
		}

		/* ---------------- Tree construction helpers ---------------- */

		/**
		 * Current node.
		 *
		 * @return object|null
		 */
		private function html_current() {
			$count = count( $this->h['stack'] );
			return $count ? $this->h['stack'][ $count - 1 ] : null;
		}

		/**
		 * Adjusted current node (no fragment parsing here, so the current node).
		 *
		 * @return object|null
		 */
		private function html_adjusted_current() {
			return isset( $this->h['stack'] ) ? $this->html_current() : null;
		}

		/**
		 * Whether a node is an HTML element with one of the names.
		 *
		 * @param object|null  $node  Node.
		 * @param string|array $names Names.
		 * @return bool
		 */
		private static function html_is( $node, $names ) {
			return $node && 'element' === $node->type && 'html' === $node->ns && in_array( $node->name, (array) $names, true );
		}

		/**
		 * Whether a node is in the "special" category.
		 *
		 * @param object $node Node.
		 * @return bool
		 */
		private static function html_is_special( $node ) {
			if ( 'html' === $node->ns ) {
				return in_array( $node->name, self::$hs['special'], true );
			}
			if ( 'math' === $node->ns ) {
				return in_array( $node->name, array( 'mi', 'mo', 'mn', 'ms', 'mtext', 'annotation-xml' ), true );
			}
			return in_array( $node->name, array( 'foreignObject', 'desc', 'title' ), true );
		}

		/**
		 * Whether a node is an HTML integration point.
		 *
		 * @param object $node Node.
		 * @return bool
		 */
		private static function html_is_integration_point( $node ) {
			if ( 'svg' === $node->ns ) {
				return in_array( $node->name, array( 'foreignObject', 'desc', 'title' ), true );
			}
			if ( 'math' === $node->ns && 'annotation-xml' === $node->name ) {
				foreach ( $node->attrs as $attr ) {
					if ( 'encoding' === $attr[0] && in_array( strtolower( $attr[1] ), array( 'text/html', 'application/xhtml+xml' ), true ) ) {
						return true;
					}
				}
			}
			return false;
		}

		/**
		 * Whether a node is a MathML text integration point.
		 *
		 * @param object $node Node.
		 * @return bool
		 */
		private static function html_is_mathml_text_point( $node ) {
			return 'math' === $node->ns && in_array( $node->name, array( 'mi', 'mo', 'mn', 'ms', 'mtext' ), true );
		}

		/**
		 * "Has an element in scope" checks.
		 *
		 * @param string|array $names Target names.
		 * @param string       $type  default|list|button|table|select.
		 * @return bool
		 */
		private function html_in_scope( $names, $type = 'default' ) {
			$names = (array) $names;
			for ( $i = count( $this->h['stack'] ) - 1; $i >= 0; $i-- ) {
				$node = $this->h['stack'][ $i ];
				if ( 'html' === $node->ns && in_array( $node->name, $names, true ) ) {
					return true;
				}
				if ( 'select' === $type ) {
					if ( ! self::html_is( $node, array( 'optgroup', 'option' ) ) ) {
						return false;
					}
					continue;
				}
				if ( 'table' === $type ) {
					if ( self::html_is( $node, array( 'html', 'table', 'template' ) ) ) {
						return false;
					}
					continue;
				}
				if ( self::html_is( $node, self::$hs['scope'] ) ) {
					return false;
				}
				if ( 'math' === $node->ns && in_array( $node->name, array( 'mi', 'mo', 'mn', 'ms', 'mtext', 'annotation-xml' ), true ) ) {
					return false;
				}
				if ( 'svg' === $node->ns && in_array( $node->name, array( 'foreignObject', 'desc', 'title' ), true ) ) {
					return false;
				}
				if ( 'list' === $type && self::html_is( $node, array( 'ol', 'ul' ) ) ) {
					return false;
				}
				if ( 'button' === $type && self::html_is( $node, 'button' ) ) {
					return false;
				}
			}
			return false;
		}

		/**
		 * Whether a node is on the stack of open elements.
		 *
		 * @param object $node Node.
		 * @return int|false Index.
		 */
		private function html_stack_index( $node ) {
			foreach ( $this->h['stack'] as $i => $item ) {
				if ( $item === $node ) {
					return $i;
				}
			}
			return false;
		}

		/**
		 * Pop the current node.
		 *
		 * @return object|null
		 */
		private function html_pop() {
			return array_pop( $this->h['stack'] );
		}

		/**
		 * Pop until an HTML element with one of the names has been popped.
		 *
		 * @param string|array $names Names.
		 */
		private function html_pop_until( $names ) {
			while ( $this->h['stack'] ) {
				$node = $this->html_pop();
				if ( self::html_is( $node, $names ) ) {
					return;
				}
			}
		}

		/**
		 * Generate implied end tags.
		 *
		 * @param string $except     Name to leave open.
		 * @param bool   $thoroughly Thorough variant.
		 */
		private function html_implied_end( $except = '', $thoroughly = false ) {
			$set = $thoroughly ? self::$hs['implied_all'] : self::$hs['implied'];
			while ( true ) {
				$node = $this->html_current();
				if ( ! $node || ! self::html_is( $node, $set ) || ( '' !== $except && $node->name === $except ) ) {
					return;
				}
				$this->html_pop();
			}
		}

		/**
		 * Close a p element.
		 */
		private function html_close_p() {
			$this->html_implied_end( 'p' );
			$this->html_pop_until( 'p' );
		}

		/**
		 * Close a p element when one is in button scope.
		 */
		private function html_maybe_close_p() {
			if ( $this->html_in_scope( 'p', 'button' ) ) {
				$this->html_close_p();
			}
		}

		/**
		 * Append a child node (removing it from its old parent).
		 *
		 * @param object      $parent Parent.
		 * @param object      $child  Child.
		 * @param object|null $before Insert before this child.
		 */
		private static function html_append( $parent, $child, $before = null ) {
			if ( $child->parent ) {
				self::html_detach( $child );
			}
			if ( 'element' === $parent->type && $parent->content ) {
				$parent = $parent->content;
			}
			$child->parent = $parent;
			if ( null === $before ) {
				$parent->children[] = $child;
				return;
			}
			$index = array_search( $before, $parent->children, true );
			array_splice( $parent->children, false === $index ? count( $parent->children ) : $index, 0, array( $child ) );
		}

		/**
		 * Remove a node from its parent.
		 *
		 * @param object $node Node.
		 */
		private static function html_detach( $node ) {
			if ( ! $node->parent ) {
				return;
			}
			$index = array_search( $node, $node->parent->children, true );
			if ( false !== $index ) {
				array_splice( $node->parent->children, $index, 1 );
			}
			$node->parent = null;
		}

		/**
		 * Appropriate place for inserting a node.
		 *
		 * @param object|null $override Override target.
		 * @return array array( parent, before|null ).
		 */
		private function html_insert_place( $override = null ) {
			$target = $override ? $override : $this->html_current();
			if ( $this->h['foster'] && self::html_is( $target, self::$hs['table_ish'] ) ) {
				$last_template = false;
				$last_table    = false;
				for ( $i = count( $this->h['stack'] ) - 1; $i >= 0; $i-- ) {
					$node = $this->h['stack'][ $i ];
					if ( false === $last_template && self::html_is( $node, 'template' ) ) {
						$last_template = $i;
					}
					if ( false === $last_table && self::html_is( $node, 'table' ) ) {
						$last_table = $i;
					}
				}
				if ( false !== $last_template && ( false === $last_table || $last_template > $last_table ) ) {
					return array( $this->h['stack'][ $last_template ]->content, null );
				}
				if ( false === $last_table ) {
					return array( $this->h['stack'][0], null );
				}
				$table = $this->h['stack'][ $last_table ];
				if ( $table->parent ) {
					return array( $table->parent, $table );
				}
				return array( $this->h['stack'][ $last_table - 1 ], null );
			}
			if ( self::html_is( $target, 'template' ) ) {
				return array( $target->content, null );
			}
			return array( $target, null );
		}

		/**
		 * Insert characters.
		 *
		 * @param string $text Text.
		 */
		private function html_insert_text( $text ) {
			if ( '' === $text ) {
				return;
			}
			list( $parent, $before ) = $this->html_insert_place();
			if ( 'element' === $parent->type && $parent->content ) {
				$parent = $parent->content;
			}
			if ( 'document' === $parent->type ) {
				return;
			}
			if ( null === $before ) {
				$count = count( $parent->children );
				$prev  = $count ? $parent->children[ $count - 1 ] : null;
			} else {
				$index = array_search( $before, $parent->children, true );
				$prev  = ( false !== $index && $index > 0 ) ? $parent->children[ $index - 1 ] : null;
			}
			if ( $prev && 'text' === $prev->type ) {
				$prev->data .= $text;
				return;
			}
			$node       = $this->html_node( 'text' );
			$node->data = $text;
			self::html_append( $parent, $node, $before );
		}

		/**
		 * Insert a comment.
		 *
		 * @param string      $data   Comment text.
		 * @param object|null $parent Explicit parent.
		 */
		private function html_insert_comment( $data, $parent = null ) {
			$node       = $this->html_node( 'comment' );
			$node->data = $data;
			if ( $parent ) {
				self::html_append( $parent, $node );
				return;
			}
			list( $place, $before ) = $this->html_insert_place();
			self::html_append( $place, $node, $before );
		}

		/**
		 * Insert an element for a token and push it.
		 *
		 * @param array  $token Start tag token (or array( 'name' => ..., 'attrs' => ... )).
		 * @param string $ns    Namespace.
		 * @return object
		 */
		private function html_insert_element( $token, $ns = 'html' ) {
			$attrs = isset( $token['attrs'] ) ? $token['attrs'] : array();
			$node  = $this->html_node( 'element', $token['name'], $ns, $attrs );
			list( $parent, $before ) = $this->html_insert_place();
			self::html_append( $parent, $node, $before );
			$this->h['stack'][] = $node;
			return $node;
		}

		/**
		 * Insert a foreign element (svg / math) for a token.
		 *
		 * @param array  $token Start tag token.
		 * @param string $ns    svg|math.
		 */
		private function html_insert_foreign( $token, $ns ) {
			$attrs = array();
			foreach ( $token['attrs'] as $attr ) {
				if ( 'svg' === $ns && isset( self::$svg_attrs[ $attr[0] ] ) ) {
					$attr[0] = self::$svg_attrs[ $attr[0] ];
				} elseif ( 'math' === $ns && 'definitionurl' === $attr[0] ) {
					$attr[0] = 'definitionURL';
				}
				$attrs[] = $attr;
			}
			$name = $token['name'];
			if ( 'svg' === $ns && isset( self::$svg_tags[ $name ] ) ) {
				$name = self::$svg_tags[ $name ];
			}
			$this->html_insert_element(
				array(
					'name'  => $name,
					'attrs' => $attrs,
				),
				$ns
			);
			if ( ! empty( $token['self_closing'] ) ) {
				$this->html_pop();
			}
		}

		/**
		 * Push onto the list of active formatting elements (with the Noah's Ark clause).
		 *
		 * @param object $node Element.
		 */
		private function html_afe_push( $node ) {
			$same = array();
			for ( $i = count( $this->h['afe'] ) - 1; $i >= 0; $i-- ) {
				$entry = $this->h['afe'][ $i ];
				if ( 'marker' === $entry ) {
					break;
				}
				if ( $entry->name === $node->name && $entry->ns === $node->ns && self::html_same_attrs( $entry->attrs, $node->attrs ) ) {
					$same[] = $i;
				}
			}
			if ( count( $same ) >= 3 ) {
				array_splice( $this->h['afe'], end( $same ), 1 );
			}
			$this->h['afe'][] = $node;
		}

		/**
		 * Compare attribute lists ignoring order.
		 *
		 * @param array $a Attributes.
		 * @param array $b Attributes.
		 * @return bool
		 */
		private static function html_same_attrs( $a, $b ) {
			if ( count( $a ) !== count( $b ) ) {
				return false;
			}
			$map = array();
			foreach ( $a as $attr ) {
				$map[ $attr[0] ] = $attr[1];
			}
			foreach ( $b as $attr ) {
				if ( ! array_key_exists( $attr[0], $map ) || $map[ $attr[0] ] !== $attr[1] ) {
					return false;
				}
			}
			return true;
		}

		/**
		 * Index of a node in the list of active formatting elements.
		 *
		 * @param object $node Node.
		 * @return int|false
		 */
		private function html_afe_index( $node ) {
			foreach ( $this->h['afe'] as $i => $entry ) {
				if ( $entry === $node ) {
					return $i;
				}
			}
			return false;
		}

		/**
		 * Reconstruct the active formatting elements.
		 */
		private function html_reconstruct_afe() {
			$afe   = &$this->h['afe'];
			$count = count( $afe );
			if ( ! $count ) {
				return;
			}
			$last = $afe[ $count - 1 ];
			if ( 'marker' === $last || false !== $this->html_stack_index( $last ) ) {
				return;
			}
			$i = $count - 1;
			while ( $i > 0 ) {
				$prev = $afe[ $i - 1 ];
				if ( 'marker' === $prev || false !== $this->html_stack_index( $prev ) ) {
					break;
				}
				--$i;
			}
			for ( ; $i < $count; $i++ ) {
				$entry   = $afe[ $i ];
				$new     = $this->html_insert_element(
					array(
						'name'  => $entry->name,
						'attrs' => $entry->attrs,
					),
					$entry->ns
				);
				$afe[ $i ] = $new;
			}
		}

		/**
		 * Clear the list of active formatting elements up to the last marker.
		 */
		private function html_clear_afe_to_marker() {
			while ( $this->h['afe'] ) {
				$entry = array_pop( $this->h['afe'] );
				if ( 'marker' === $entry ) {
					return;
				}
			}
		}

		/**
		 * Adoption agency algorithm.
		 *
		 * @param string $subject Tag name.
		 * @return bool False when the "any other end tag" steps must run instead.
		 */
		private function html_adoption_agency( $subject ) {
			$current = $this->html_current();
			if ( self::html_is( $current, $subject ) && false === $this->html_afe_index( $current ) ) {
				$this->html_pop();
				return true;
			}
			for ( $outer = 0; $outer < 8; $outer++ ) {
				$fe       = null;
				$fe_index = false;
				for ( $i = count( $this->h['afe'] ) - 1; $i >= 0; $i-- ) {
					$entry = $this->h['afe'][ $i ];
					if ( 'marker' === $entry ) {
						break;
					}
					if ( self::html_is( $entry, $subject ) ) {
						$fe       = $entry;
						$fe_index = $i;
						break;
					}
				}
				if ( ! $fe ) {
					return false;
				}
				$fe_stack = $this->html_stack_index( $fe );
				if ( false === $fe_stack ) {
					array_splice( $this->h['afe'], $fe_index, 1 );
					return true;
				}
				if ( ! $this->html_in_scope_node( $fe ) ) {
					return true;
				}
				$furthest       = null;
				$furthest_index = false;
				$count          = count( $this->h['stack'] );
				for ( $i = $fe_stack + 1; $i < $count; $i++ ) {
					if ( self::html_is_special( $this->h['stack'][ $i ] ) ) {
						$furthest       = $this->h['stack'][ $i ];
						$furthest_index = $i;
						break;
					}
				}
				if ( ! $furthest ) {
					while ( $this->h['stack'] ) {
						if ( $this->html_pop() === $fe ) {
							break;
						}
					}
					array_splice( $this->h['afe'], $fe_index, 1 );
					return true;
				}
				$common   = $this->h['stack'][ $fe_stack - 1 ];
				$bookmark = $fe_index;
				$node     = $furthest;
				$last     = $furthest;
				$index    = $furthest_index;
				$inner    = 0;
				while ( true ) {
					++$inner;
					--$index;
					$node = $this->h['stack'][ $index ];
					if ( $node === $fe ) {
						break;
					}
					$afe_index = $this->html_afe_index( $node );
					if ( $inner > 3 && false !== $afe_index ) {
						array_splice( $this->h['afe'], $afe_index, 1 );
						if ( $afe_index < $bookmark ) {
							--$bookmark;
						}
						$afe_index = false;
					}
					if ( false === $afe_index ) {
						array_splice( $this->h['stack'], $index, 1 );
						continue;
					}
					$new                           = $this->html_node( 'element', $node->name, $node->ns, $node->attrs );
					$this->h['afe'][ $afe_index ]  = $new;
					$this->h['stack'][ $index ]    = $new;
					$node                          = $new;
					if ( $last === $furthest ) {
						$bookmark = $afe_index + 1;
					}
					self::html_append( $node, $last );
					$last = $node;
				}
				list( $parent, $before ) = $this->html_insert_place( $common );
				self::html_append( $parent, $last, $before );

				$new      = $this->html_node( 'element', $fe->name, $fe->ns, $fe->attrs );
				$children = $furthest->children;
				foreach ( $children as $child ) {
					self::html_append( $new, $child );
				}
				self::html_append( $furthest, $new );

				$fe_index = $this->html_afe_index( $fe );
				array_splice( $this->h['afe'], $fe_index, 1 );
				if ( $fe_index < $bookmark ) {
					--$bookmark;
				}
				array_splice( $this->h['afe'], $bookmark, 0, array( $new ) );

				array_splice( $this->h['stack'], $this->html_stack_index( $fe ), 1 );
				array_splice( $this->h['stack'], $this->html_stack_index( $furthest ) + 1, 0, array( $new ) );
			}
			return true;
		}

		/**
		 * Whether a specific element is in (default) scope.
		 *
		 * @param object $target Element.
		 * @return bool
		 */
		private function html_in_scope_node( $target ) {
			for ( $i = count( $this->h['stack'] ) - 1; $i >= 0; $i-- ) {
				$node = $this->h['stack'][ $i ];
				if ( $node === $target ) {
					return true;
				}
				if ( self::html_is( $node, self::$hs['scope'] ) ) {
					return false;
				}
				if ( 'html' !== $node->ns && self::html_is_special( $node ) ) {
					return false;
				}
			}
			return false;
		}

		/**
		 * Reset the insertion mode appropriately.
		 */
		private function html_reset_mode() {
			for ( $i = count( $this->h['stack'] ) - 1; $i >= 0; $i-- ) {
				$node = $this->h['stack'][ $i ];
				$last = ( 0 === $i );
				if ( 'html' !== $node->ns ) {
					if ( $last ) {
						$this->h['mode'] = 'in_body';
						return;
					}
					continue;
				}
				switch ( $node->name ) {
					case 'select':
						for ( $j = $i - 1; $j > 0; $j-- ) {
							if ( self::html_is( $this->h['stack'][ $j ], 'template' ) ) {
								break;
							}
							if ( self::html_is( $this->h['stack'][ $j ], 'table' ) ) {
								$this->h['mode'] = 'in_select_in_table';
								return;
							}
						}
						$this->h['mode'] = 'in_select';
						return;
					case 'td':
					case 'th':
						if ( ! $last ) {
							$this->h['mode'] = 'in_cell';
							return;
						}
						break;
					case 'tr':
						$this->h['mode'] = 'in_row';
						return;
					case 'tbody':
					case 'thead':
					case 'tfoot':
						$this->h['mode'] = 'in_table_body';
						return;
					case 'caption':
						$this->h['mode'] = 'in_caption';
						return;
					case 'colgroup':
						$this->h['mode'] = 'in_column_group';
						return;
					case 'table':
						$this->h['mode'] = 'in_table';
						return;
					case 'template':
						$this->h['mode'] = end( $this->h['tmpl_modes'] );
						return;
					case 'head':
						if ( ! $last ) {
							$this->h['mode'] = 'in_head';
							return;
						}
						break;
					case 'body':
						$this->h['mode'] = 'in_body';
						return;
					case 'html':
						$this->h['mode'] = $this->h['head'] ? 'after_head' : 'before_head';
						return;
				}
				if ( $last ) {
					$this->h['mode'] = 'in_body';
					return;
				}
			}
			$this->h['mode'] = 'in_body';
		}

		/**
		 * Split leading whitespace off a character token.
		 *
		 * @param string $text Text.
		 * @return array array( whitespace, rest ).
		 */
		private static function html_split_ws( $text ) {
			$n = strspn( $text, "\t\n\f\r " );
			return array( substr( $text, 0, $n ), substr( $text, $n ) );
		}

		/* ---------------- Tree construction dispatcher ---------------- */

		/**
		 * Dispatch a token to the right rules.
		 *
		 * @param array $token Token.
		 */
		private function html_dispatch( $token ) {
			if ( 'char' === $token['type'] && $this->h['skip_lf'] ) {
				$this->h['skip_lf'] = false;
				if ( "\n" === substr( $token['data'], 0, 1 ) ) {
					$token['data'] = substr( $token['data'], 1 );
					if ( '' === $token['data'] ) {
						return;
					}
				}
			} elseif ( 'eof' !== $token['type'] ) {
				$this->h['skip_lf'] = false;
			}

			$current = $this->html_adjusted_current();
			if ( ! $current || 'html' === $current->ns || 'eof' === $token['type'] ) {
				$this->html_process( $token, $this->h['mode'] );
				return;
			}
			$is_start = ( 'start' === $token['type'] );
			if ( self::html_is_mathml_text_point( $current ) && ( ( $is_start && ! in_array( $token['name'], array( 'mglyph', 'malignmark' ), true ) ) || 'char' === $token['type'] ) ) {
				$this->html_process( $token, $this->h['mode'] );
				return;
			}
			if ( 'math' === $current->ns && 'annotation-xml' === $current->name && $is_start && 'svg' === $token['name'] ) {
				$this->html_process( $token, $this->h['mode'] );
				return;
			}
			if ( self::html_is_integration_point( $current ) && ( $is_start || 'char' === $token['type'] ) ) {
				$this->html_process( $token, $this->h['mode'] );
				return;
			}
			$this->html_foreign( $token );
		}

		/**
		 * Rules for parsing tokens in foreign content.
		 *
		 * @param array $token Token.
		 */
		private function html_foreign( $token ) {
			switch ( $token['type'] ) {
				case 'char':
					$text = str_replace( "\0", "\xEF\xBF\xBD", $token['data'] );
					if ( '' !== trim( $text, "\t\n\f\r " ) ) {
						$this->h['frameset_ok'] = false;
					}
					$this->html_insert_text( $text );
					return;
				case 'comment':
					$this->html_insert_comment( $token['data'] );
					return;
				case 'doctype':
					return;
			}
			$breakout = false;
			if ( 'start' === $token['type'] ) {
				if ( in_array( $token['name'], self::$hs['breakout'], true ) ) {
					$breakout = true;
				} elseif ( 'font' === $token['name'] ) {
					foreach ( $token['attrs'] as $attr ) {
						if ( in_array( $attr[0], array( 'color', 'face', 'size' ), true ) ) {
							$breakout = true;
						}
					}
				}
			} elseif ( 'end' === $token['type'] && in_array( $token['name'], array( 'br', 'p' ), true ) ) {
				$breakout = true;
			}
			if ( $breakout ) {
				while ( true ) {
					$node = $this->html_current();
					if ( ! $node || 'html' === $node->ns || self::html_is_mathml_text_point( $node ) || self::html_is_integration_point( $node ) ) {
						break;
					}
					$this->html_pop();
				}
				$this->html_process( $token, $this->h['mode'] );
				return;
			}
			if ( 'start' === $token['type'] ) {
				$this->html_insert_foreign( $token, $this->html_adjusted_current()->ns );
				return;
			}
			// Any other end tag.
			$i = count( $this->h['stack'] ) - 1;
			while ( $i > 0 ) {
				$node = $this->h['stack'][ $i ];
				if ( strtolower( $node->name ) === $token['name'] ) {
					while ( $this->h['stack'] ) {
						if ( $this->html_pop() === $node ) {
							break;
						}
					}
					return;
				}
				--$i;
				if ( 'html' === $this->h['stack'][ $i ]->ns ) {
					$this->html_process( $token, $this->h['mode'] );
					return;
				}
			}
		}

		/**
		 * Process a token with the rules of an insertion mode.
		 *
		 * @param array  $token Token.
		 * @param string $mode  Insertion mode.
		 */
		private function html_process( $token, $mode ) {
			$type = $token['type'];
			$name = isset( $token['name'] ) ? $token['name'] : '';

			switch ( $mode ) {
				case 'initial':
					if ( 'char' === $type ) {
						list( , $rest ) = self::html_split_ws( $token['data'] );
						if ( '' === $rest ) {
							return;
						}
						$token['data'] = $rest;
					} elseif ( 'comment' === $type ) {
						$this->html_insert_comment( $token['data'], $this->h['doc'] );
						return;
					} elseif ( 'doctype' === $type ) {
						$this->h['quirks'] = ( 0 !== strpos( $token['data'], 'html' ) || ( 'html' !== $token['data'] && false !== strpos( $token['data'], 'public' ) && false === strpos( $token['data'], 'xhtml' ) ) );
						$this->h['mode']   = 'before_html';
						return;
					}
					$this->h['mode'] = 'before_html';
					$this->html_process( $token, 'before_html' );
					return;

				case 'before_html':
					if ( 'doctype' === $type ) {
						return;
					}
					if ( 'comment' === $type ) {
						$this->html_insert_comment( $token['data'], $this->h['doc'] );
						return;
					}
					if ( 'char' === $type ) {
						list( , $rest ) = self::html_split_ws( $token['data'] );
						if ( '' === $rest ) {
							return;
						}
						$token['data'] = $rest;
					}
					if ( 'end' === $type && ! in_array( $name, array( 'head', 'body', 'html', 'br' ), true ) ) {
						return;
					}
					$html         = $this->html_node( 'element', 'html', 'html', ( 'start' === $type && 'html' === $name ) ? $token['attrs'] : array() );
					self::html_append( $this->h['doc'], $html );
					$this->h['stack'][] = $html;
					$this->h['mode']    = 'before_head';
					if ( 'start' === $type && 'html' === $name ) {
						return;
					}
					$this->html_process( $token, 'before_head' );
					return;

				case 'before_head':
					if ( 'char' === $type ) {
						list( , $rest ) = self::html_split_ws( $token['data'] );
						if ( '' === $rest ) {
							return;
						}
						$token['data'] = $rest;
					} elseif ( 'comment' === $type ) {
						$this->html_insert_comment( $token['data'] );
						return;
					} elseif ( 'doctype' === $type ) {
						return;
					} elseif ( 'start' === $type && 'html' === $name ) {
						$this->html_process( $token, 'in_body' );
						return;
					} elseif ( 'start' === $type && 'head' === $name ) {
						$this->h['head'] = $this->html_insert_element( $token );
						$this->h['mode'] = 'in_head';
						return;
					} elseif ( 'end' === $type && ! in_array( $name, array( 'head', 'body', 'html', 'br' ), true ) ) {
						return;
					}
					$this->h['head'] = $this->html_insert_element( array( 'name' => 'head' ) );
					$this->h['mode'] = 'in_head';
					$this->html_process( $token, 'in_head' );
					return;

				case 'in_head':
					$this->html_in_head( $token );
					return;

				case 'in_head_noscript':
					if ( 'end' === $type && 'noscript' === $name ) {
						$this->html_pop();
						$this->h['mode'] = 'in_head';
						return;
					}
					if ( 'doctype' === $type ) {
						return;
					}
					if ( 'start' === $type && 'html' === $name ) {
						$this->html_process( $token, 'in_body' );
						return;
					}
					if ( 'comment' === $type || ( 'start' === $type && in_array( $name, array( 'basefont', 'bgsound', 'link', 'meta', 'noframes', 'style' ), true ) ) ) {
						$this->html_in_head( $token );
						return;
					}
					if ( 'char' === $type ) {
						list( $ws, $rest ) = self::html_split_ws( $token['data'] );
						if ( '' !== $ws ) {
							$this->html_insert_text( $ws );
						}
						if ( '' === $rest ) {
							return;
						}
						$token['data'] = $rest;
					}
					if ( ( 'start' === $type && in_array( $name, array( 'head', 'noscript' ), true ) ) || ( 'end' === $type && 'br' !== $name ) ) {
						return;
					}
					$this->html_pop();
					$this->h['mode'] = 'in_head';
					$this->html_process( $token, 'in_head' );
					return;

				case 'after_head':
					if ( 'char' === $type ) {
						list( $ws, $rest ) = self::html_split_ws( $token['data'] );
						if ( '' !== $ws ) {
							$this->html_insert_text( $ws );
						}
						if ( '' === $rest ) {
							return;
						}
						$token['data'] = $rest;
					} elseif ( 'comment' === $type ) {
						$this->html_insert_comment( $token['data'] );
						return;
					} elseif ( 'doctype' === $type ) {
						return;
					} elseif ( 'start' === $type && 'html' === $name ) {
						$this->html_process( $token, 'in_body' );
						return;
					} elseif ( 'start' === $type && 'body' === $name ) {
						$this->html_insert_element( $token );
						$this->h['frameset_ok'] = false;
						$this->h['mode']        = 'in_body';
						return;
					} elseif ( 'start' === $type && in_array( $name, self::$hs['head_tags'], true ) ) {
						$this->h['stack'][] = $this->h['head'];
						$this->html_in_head( $token );
						$index = $this->html_stack_index( $this->h['head'] );
						if ( false !== $index ) {
							array_splice( $this->h['stack'], $index, 1 );
						}
						return;
					} elseif ( 'end' === $type && 'template' === $name ) {
						$this->html_in_head( $token );
						return;
					} elseif ( ( 'start' === $type && 'head' === $name ) || ( 'end' === $type && ! in_array( $name, array( 'body', 'html', 'br' ), true ) ) ) {
						return;
					}
					$this->html_insert_element( array( 'name' => 'body' ) );
					$this->h['mode'] = 'in_body';
					$this->html_process( $token, 'in_body' );
					return;

				case 'in_body':
					$this->html_in_body( $token );
					return;

				case 'text':
					if ( 'char' === $type ) {
						$this->html_insert_text( $token['data'] );
						return;
					}
					$this->html_pop();
					$this->h['mode'] = $this->h['orig_mode'];
					if ( 'eof' === $type ) {
						$this->html_process( $token, $this->h['mode'] );
					}
					return;

				case 'in_table':
					$this->html_in_table( $token );
					return;

				case 'in_table_text':
					if ( 'char' === $type ) {
						$this->h['table_text'][] = str_replace( "\0", '', $token['data'] );
						return;
					}
					$text            = implode( '', $this->h['table_text'] );
					$this->h['table_text'] = array();
					if ( '' !== trim( $text, "\t\n\f\r " ) ) {
						$this->h['foster'] = true;
						$this->html_in_body(
							array(
								'type' => 'char',
								'data' => $text,
							)
						);
						$this->h['foster'] = false;
					} else {
						$this->html_insert_text( $text );
					}
					$this->h['mode'] = $this->h['orig_mode'];
					$this->html_process( $token, $this->h['mode'] );
					return;

				case 'in_caption':
					if ( ( 'end' === $type && 'caption' === $name ) || ( 'start' === $type && in_array( $name, array( 'caption', 'col', 'colgroup', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr' ), true ) ) || ( 'end' === $type && 'table' === $name ) ) {
						if ( ! $this->html_in_scope( 'caption', 'table' ) ) {
							return;
						}
						$this->html_implied_end();
						$this->html_pop_until( 'caption' );
						$this->html_clear_afe_to_marker();
						$this->h['mode'] = 'in_table';
						if ( ! ( 'end' === $type && 'caption' === $name ) ) {
							$this->html_process( $token, 'in_table' );
						}
						return;
					}
					if ( 'end' === $type && in_array( $name, array( 'body', 'col', 'colgroup', 'html', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr' ), true ) ) {
						return;
					}
					$this->html_in_body( $token );
					return;

				case 'in_column_group':
					if ( 'char' === $type ) {
						list( $ws, $rest ) = self::html_split_ws( $token['data'] );
						if ( '' !== $ws ) {
							$this->html_insert_text( $ws );
						}
						if ( '' === $rest ) {
							return;
						}
						$token['data'] = $rest;
					} elseif ( 'comment' === $type ) {
						$this->html_insert_comment( $token['data'] );
						return;
					} elseif ( 'doctype' === $type ) {
						return;
					} elseif ( 'start' === $type && 'html' === $name ) {
						$this->html_in_body( $token );
						return;
					} elseif ( 'start' === $type && 'col' === $name ) {
						$this->html_insert_element( $token );
						$this->html_pop();
						return;
					} elseif ( 'end' === $type && 'colgroup' === $name ) {
						if ( self::html_is( $this->html_current(), 'colgroup' ) ) {
							$this->html_pop();
							$this->h['mode'] = 'in_table';
						}
						return;
					} elseif ( 'end' === $type && 'col' === $name ) {
						return;
					} elseif ( 'template' === $name && ( 'start' === $type || 'end' === $type ) ) {
						$this->html_in_head( $token );
						return;
					} elseif ( 'eof' === $type ) {
						$this->html_in_body( $token );
						return;
					}
					if ( ! self::html_is( $this->html_current(), 'colgroup' ) ) {
						return;
					}
					$this->html_pop();
					$this->h['mode'] = 'in_table';
					$this->html_process( $token, 'in_table' );
					return;

				case 'in_table_body':
					if ( 'start' === $type && 'tr' === $name ) {
						$this->html_clear_back_to( array( 'tbody', 'tfoot', 'thead', 'template', 'html' ) );
						$this->html_insert_element( $token );
						$this->h['mode'] = 'in_row';
						return;
					}
					if ( 'start' === $type && in_array( $name, array( 'th', 'td' ), true ) ) {
						$this->html_clear_back_to( array( 'tbody', 'tfoot', 'thead', 'template', 'html' ) );
						$this->html_insert_element( array( 'name' => 'tr' ) );
						$this->h['mode'] = 'in_row';
						$this->html_process( $token, 'in_row' );
						return;
					}
					if ( 'end' === $type && in_array( $name, array( 'tbody', 'tfoot', 'thead' ), true ) ) {
						if ( ! $this->html_in_scope( $name, 'table' ) ) {
							return;
						}
						$this->html_clear_back_to( array( 'tbody', 'tfoot', 'thead', 'template', 'html' ) );
						$this->html_pop();
						$this->h['mode'] = 'in_table';
						return;
					}
					if ( ( 'start' === $type && in_array( $name, array( 'caption', 'col', 'colgroup', 'tbody', 'tfoot', 'thead' ), true ) ) || ( 'end' === $type && 'table' === $name ) ) {
						if ( ! $this->html_in_scope( array( 'tbody', 'thead', 'tfoot' ), 'table' ) ) {
							return;
						}
						$this->html_clear_back_to( array( 'tbody', 'tfoot', 'thead', 'template', 'html' ) );
						$this->html_pop();
						$this->h['mode'] = 'in_table';
						$this->html_process( $token, 'in_table' );
						return;
					}
					if ( 'end' === $type && in_array( $name, array( 'body', 'caption', 'col', 'colgroup', 'html', 'td', 'th', 'tr' ), true ) ) {
						return;
					}
					$this->html_in_table( $token );
					return;

				case 'in_row':
					if ( 'start' === $type && in_array( $name, array( 'th', 'td' ), true ) ) {
						$this->html_clear_back_to( array( 'tr', 'template', 'html' ) );
						$this->html_insert_element( $token );
						$this->h['mode']  = 'in_cell';
						$this->h['afe'][] = 'marker';
						return;
					}
					if ( 'end' === $type && 'tr' === $name ) {
						if ( ! $this->html_in_scope( 'tr', 'table' ) ) {
							return;
						}
						$this->html_clear_back_to( array( 'tr', 'template', 'html' ) );
						$this->html_pop();
						$this->h['mode'] = 'in_table_body';
						return;
					}
					if ( ( 'start' === $type && in_array( $name, array( 'caption', 'col', 'colgroup', 'tbody', 'tfoot', 'thead', 'tr' ), true ) ) || ( 'end' === $type && 'table' === $name ) ) {
						if ( ! $this->html_in_scope( 'tr', 'table' ) ) {
							return;
						}
						$this->html_clear_back_to( array( 'tr', 'template', 'html' ) );
						$this->html_pop();
						$this->h['mode'] = 'in_table_body';
						$this->html_process( $token, 'in_table_body' );
						return;
					}
					if ( 'end' === $type && in_array( $name, array( 'tbody', 'tfoot', 'thead' ), true ) ) {
						if ( ! $this->html_in_scope( $name, 'table' ) || ! $this->html_in_scope( 'tr', 'table' ) ) {
							return;
						}
						$this->html_clear_back_to( array( 'tr', 'template', 'html' ) );
						$this->html_pop();
						$this->h['mode'] = 'in_table_body';
						$this->html_process( $token, 'in_table_body' );
						return;
					}
					if ( 'end' === $type && in_array( $name, array( 'body', 'caption', 'col', 'colgroup', 'html', 'td', 'th' ), true ) ) {
						return;
					}
					$this->html_in_table( $token );
					return;

				case 'in_cell':
					if ( 'end' === $type && in_array( $name, array( 'td', 'th' ), true ) ) {
						if ( ! $this->html_in_scope( $name, 'table' ) ) {
							return;
						}
						$this->html_implied_end();
						$this->html_pop_until( $name );
						$this->html_clear_afe_to_marker();
						$this->h['mode'] = 'in_row';
						return;
					}
					if ( 'start' === $type && in_array( $name, array( 'caption', 'col', 'colgroup', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr' ), true ) ) {
						if ( ! $this->html_in_scope( array( 'td', 'th' ), 'table' ) ) {
							return;
						}
						$this->html_close_cell();
						$this->html_process( $token, $this->h['mode'] );
						return;
					}
					if ( 'end' === $type && in_array( $name, array( 'body', 'caption', 'col', 'colgroup', 'html' ), true ) ) {
						return;
					}
					if ( 'end' === $type && in_array( $name, array( 'table', 'tbody', 'tfoot', 'thead', 'tr' ), true ) ) {
						if ( ! $this->html_in_scope( $name, 'table' ) ) {
							return;
						}
						$this->html_close_cell();
						$this->html_process( $token, $this->h['mode'] );
						return;
					}
					$this->html_in_body( $token );
					return;

				case 'in_select_in_table':
					$cells = array( 'caption', 'table', 'tbody', 'tfoot', 'thead', 'tr', 'td', 'th' );
					if ( 'start' === $type && in_array( $name, $cells, true ) ) {
						$this->html_pop_until( 'select' );
						$this->html_reset_mode();
						$this->html_process( $token, $this->h['mode'] );
						return;
					}
					if ( 'end' === $type && in_array( $name, $cells, true ) ) {
						if ( ! $this->html_in_scope( $name, 'table' ) ) {
							return;
						}
						$this->html_pop_until( 'select' );
						$this->html_reset_mode();
						$this->html_process( $token, $this->h['mode'] );
						return;
					}
					$this->html_in_select( $token );
					return;

				case 'in_select':
					$this->html_in_select( $token );
					return;

				case 'in_template':
					if ( in_array( $type, array( 'char', 'comment', 'doctype' ), true ) ) {
						$this->html_in_body( $token );
						return;
					}
					if ( ( 'start' === $type && in_array( $name, self::$hs['head_tags'], true ) ) || ( 'end' === $type && 'template' === $name ) ) {
						$this->html_in_head( $token );
						return;
					}
					if ( 'start' === $type ) {
						$map = array(
							'caption'  => 'in_table',
							'colgroup' => 'in_table',
							'tbody'    => 'in_table',
							'tfoot'    => 'in_table',
							'thead'    => 'in_table',
							'col'      => 'in_column_group',
							'tr'       => 'in_table_body',
							'td'       => 'in_row',
							'th'       => 'in_row',
						);
						$new = isset( $map[ $name ] ) ? $map[ $name ] : 'in_body';
						array_pop( $this->h['tmpl_modes'] );
						$this->h['tmpl_modes'][] = $new;
						$this->h['mode']         = $new;
						$this->html_process( $token, $new );
						return;
					}
					if ( 'end' === $type ) {
						return;
					}
					if ( 'eof' === $type ) {
						if ( ! $this->html_stack_has( 'template' ) ) {
							return;
						}
						$this->html_pop_until( 'template' );
						$this->html_clear_afe_to_marker();
						array_pop( $this->h['tmpl_modes'] );
						$this->html_reset_mode();
						$this->html_process( $token, $this->h['mode'] );
					}
					return;

				case 'after_body':
					if ( 'char' === $type ) {
						list( $ws, $rest ) = self::html_split_ws( $token['data'] );
						if ( '' !== $ws ) {
							$this->html_in_body(
								array(
									'type' => 'char',
									'data' => $ws,
								)
							);
						}
						if ( '' === $rest ) {
							return;
						}
						$token['data'] = $rest;
					} elseif ( 'comment' === $type ) {
						$this->html_insert_comment( $token['data'], $this->h['stack'][0] );
						return;
					} elseif ( 'doctype' === $type ) {
						return;
					} elseif ( 'start' === $type && 'html' === $name ) {
						$this->html_in_body( $token );
						return;
					} elseif ( 'end' === $type && 'html' === $name ) {
						$this->h['mode'] = 'after_after_body';
						return;
					} elseif ( 'eof' === $type ) {
						return;
					}
					$this->h['mode'] = 'in_body';
					$this->html_process( $token, 'in_body' );
					return;

				case 'after_after_body':
					if ( 'comment' === $type ) {
						$this->html_insert_comment( $token['data'], $this->h['doc'] );
						return;
					}
					if ( 'char' === $type ) {
						list( $ws, $rest ) = self::html_split_ws( $token['data'] );
						if ( '' !== $ws ) {
							$this->html_in_body(
								array(
									'type' => 'char',
									'data' => $ws,
								)
							);
						}
						if ( '' === $rest ) {
							return;
						}
						$token['data'] = $rest;
					} elseif ( 'doctype' === $type || ( 'start' === $type && 'html' === $name ) ) {
						$this->html_in_body( $token );
						return;
					} elseif ( 'eof' === $type ) {
						return;
					}
					$this->h['mode'] = 'in_body';
					$this->html_process( $token, 'in_body' );
					return;
			}
		}

		/**
		 * Whether an HTML element with the name is on the stack.
		 *
		 * @param string $name Name.
		 * @return bool
		 */
		private function html_stack_has( $name ) {
			foreach ( $this->h['stack'] as $node ) {
				if ( self::html_is( $node, $name ) ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Clear the stack back to a table / table body / row context.
		 *
		 * @param array $names Context element names.
		 */
		private function html_clear_back_to( $names ) {
			while ( $this->h['stack'] && ! self::html_is( $this->html_current(), $names ) ) {
				$this->html_pop();
			}
		}

		/**
		 * Close the current table cell.
		 */
		private function html_close_cell() {
			$this->html_implied_end();
			$this->html_pop_until( array( 'td', 'th' ) );
			$this->html_clear_afe_to_marker();
			$this->h['mode'] = 'in_row';
		}

		/**
		 * Generic raw text / RCDATA element.
		 *
		 * @param array  $token Token.
		 * @param string $state Tokenizer state.
		 */
		private function html_generic_text( $token, $state ) {
			$this->html_insert_element( $token );
			$this->h['tstate']     = $state;
			$this->h['last_start'] = $token['name'];
			$this->h['orig_mode']  = $this->h['mode'];
			$this->h['mode']       = 'text';
		}

		/**
		 * The "in head" insertion mode.
		 *
		 * @param array $token Token.
		 */
		private function html_in_head( $token ) {
			$type = $token['type'];
			$name = isset( $token['name'] ) ? $token['name'] : '';

			if ( 'char' === $type ) {
				list( $ws, $rest ) = self::html_split_ws( $token['data'] );
				if ( '' !== $ws ) {
					$this->html_insert_text( $ws );
				}
				if ( '' === $rest ) {
					return;
				}
				$token['data'] = $rest;
			} elseif ( 'comment' === $type ) {
				$this->html_insert_comment( $token['data'] );
				return;
			} elseif ( 'doctype' === $type ) {
				return;
			} elseif ( 'start' === $type ) {
				if ( 'html' === $name ) {
					$this->html_in_body( $token );
					return;
				}
				if ( in_array( $name, array( 'base', 'basefont', 'bgsound', 'link', 'meta' ), true ) ) {
					$this->html_insert_element( $token );
					$this->html_pop();
					return;
				}
				if ( 'title' === $name ) {
					$this->html_generic_text( $token, 'rcdata' );
					return;
				}
				if ( in_array( $name, array( 'noframes', 'style' ), true ) ) {
					$this->html_generic_text( $token, 'rawtext' );
					return;
				}
				if ( 'noscript' === $name ) {
					$this->html_insert_element( $token );
					$this->h['mode'] = 'in_head_noscript';
					return;
				}
				if ( 'script' === $name ) {
					$this->html_generic_text( $token, 'script' );
					return;
				}
				if ( 'template' === $name ) {
					$this->html_insert_element( $token );
					$this->h['afe'][]        = 'marker';
					$this->h['frameset_ok']  = false;
					$this->h['mode']         = 'in_template';
					$this->h['tmpl_modes'][] = 'in_template';
					return;
				}
				if ( 'head' === $name ) {
					return;
				}
			} elseif ( 'end' === $type ) {
				if ( 'head' === $name ) {
					$this->html_pop();
					$this->h['mode'] = 'after_head';
					return;
				}
				if ( 'template' === $name ) {
					if ( ! $this->html_stack_has( 'template' ) ) {
						return;
					}
					$this->html_implied_end( '', true );
					$this->html_pop_until( 'template' );
					$this->html_clear_afe_to_marker();
					array_pop( $this->h['tmpl_modes'] );
					$this->html_reset_mode();
					return;
				}
				if ( ! in_array( $name, array( 'body', 'html', 'br' ), true ) ) {
					return;
				}
			}
			$this->html_pop();
			$this->h['mode'] = 'after_head';
			$this->html_process( $token, 'after_head' );
		}

		/**
		 * The "in table" insertion mode.
		 *
		 * @param array $token Token.
		 */
		private function html_in_table( $token ) {
			$type = $token['type'];
			$name = isset( $token['name'] ) ? $token['name'] : '';

			if ( 'char' === $type && self::html_is( $this->html_current(), array( 'table', 'tbody', 'template', 'tfoot', 'thead', 'tr' ) ) ) {
				$this->h['table_text'] = array();
				$this->h['orig_mode']  = $this->h['mode'];
				$this->h['mode']       = 'in_table_text';
				$this->html_process( $token, 'in_table_text' );
				return;
			}
			if ( 'comment' === $type ) {
				$this->html_insert_comment( $token['data'] );
				return;
			}
			if ( 'doctype' === $type ) {
				return;
			}
			$context = array( 'table', 'template', 'html' );
			if ( 'start' === $type ) {
				switch ( $name ) {
					case 'caption':
						$this->html_clear_back_to( $context );
						$this->h['afe'][] = 'marker';
						$this->html_insert_element( $token );
						$this->h['mode'] = 'in_caption';
						return;
					case 'colgroup':
						$this->html_clear_back_to( $context );
						$this->html_insert_element( $token );
						$this->h['mode'] = 'in_column_group';
						return;
					case 'col':
						$this->html_clear_back_to( $context );
						$this->html_insert_element( array( 'name' => 'colgroup' ) );
						$this->h['mode'] = 'in_column_group';
						$this->html_process( $token, 'in_column_group' );
						return;
					case 'tbody':
					case 'tfoot':
					case 'thead':
						$this->html_clear_back_to( $context );
						$this->html_insert_element( $token );
						$this->h['mode'] = 'in_table_body';
						return;
					case 'td':
					case 'th':
					case 'tr':
						$this->html_clear_back_to( $context );
						$this->html_insert_element( array( 'name' => 'tbody' ) );
						$this->h['mode'] = 'in_table_body';
						$this->html_process( $token, 'in_table_body' );
						return;
					case 'table':
						if ( ! $this->html_in_scope( 'table', 'table' ) ) {
							return;
						}
						$this->html_pop_until( 'table' );
						$this->html_reset_mode();
						$this->html_process( $token, $this->h['mode'] );
						return;
					case 'style':
					case 'script':
					case 'template':
						$this->html_in_head( $token );
						return;
					case 'input':
						$hidden = false;
						foreach ( $token['attrs'] as $attr ) {
							if ( 'type' === $attr[0] && 'hidden' === strtolower( $attr[1] ) ) {
								$hidden = true;
							}
						}
						if ( $hidden ) {
							$this->html_insert_element( $token );
							$this->html_pop();
							return;
						}
						break;
					case 'form':
						if ( $this->html_stack_has( 'template' ) || $this->h['form'] ) {
							return;
						}
						$this->h['form'] = $this->html_insert_element( $token );
						$this->html_pop();
						return;
				}
			} elseif ( 'end' === $type ) {
				if ( 'table' === $name ) {
					if ( ! $this->html_in_scope( 'table', 'table' ) ) {
						return;
					}
					$this->html_pop_until( 'table' );
					$this->html_reset_mode();
					return;
				}
				if ( in_array( $name, array( 'body', 'caption', 'col', 'colgroup', 'html', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr' ), true ) ) {
					return;
				}
				if ( 'template' === $name ) {
					$this->html_in_head( $token );
					return;
				}
			} elseif ( 'eof' === $type ) {
				$this->html_in_body( $token );
				return;
			}
			$this->h['foster'] = true;
			$this->html_in_body( $token );
			$this->h['foster'] = false;
		}

		/**
		 * The "in select" insertion mode.
		 *
		 * @param array $token Token.
		 */
		private function html_in_select( $token ) {
			$type = $token['type'];
			$name = isset( $token['name'] ) ? $token['name'] : '';

			if ( 'char' === $type ) {
				$this->html_insert_text( str_replace( "\0", '', $token['data'] ) );
				return;
			}
			if ( 'comment' === $type ) {
				$this->html_insert_comment( $token['data'] );
				return;
			}
			if ( 'doctype' === $type ) {
				return;
			}
			if ( 'eof' === $type ) {
				$this->html_in_body( $token );
				return;
			}
			if ( 'start' === $type ) {
				switch ( $name ) {
					case 'html':
						$this->html_in_body( $token );
						return;
					case 'option':
						if ( self::html_is( $this->html_current(), 'option' ) ) {
							$this->html_pop();
						}
						$this->html_insert_element( $token );
						return;
					case 'optgroup':
						if ( self::html_is( $this->html_current(), 'option' ) ) {
							$this->html_pop();
						}
						if ( self::html_is( $this->html_current(), 'optgroup' ) ) {
							$this->html_pop();
						}
						$this->html_insert_element( $token );
						return;
					case 'hr':
						if ( self::html_is( $this->html_current(), 'option' ) ) {
							$this->html_pop();
						}
						if ( self::html_is( $this->html_current(), 'optgroup' ) ) {
							$this->html_pop();
						}
						$this->html_insert_element( $token );
						$this->html_pop();
						return;
					case 'select':
						if ( $this->html_in_scope( 'select', 'select' ) ) {
							$this->html_pop_until( 'select' );
							$this->html_reset_mode();
						}
						return;
					case 'input':
					case 'keygen':
					case 'textarea':
						if ( ! $this->html_in_scope( 'select', 'select' ) ) {
							return;
						}
						$this->html_pop_until( 'select' );
						$this->html_reset_mode();
						$this->html_process( $token, $this->h['mode'] );
						return;
					case 'script':
					case 'template':
						$this->html_in_head( $token );
						return;
				}
				return;
			}
			if ( 'end' === $type ) {
				switch ( $name ) {
					case 'optgroup':
						$count = count( $this->h['stack'] );
						if ( self::html_is( $this->html_current(), 'option' ) && $count > 1 && self::html_is( $this->h['stack'][ $count - 2 ], 'optgroup' ) ) {
							$this->html_pop();
						}
						if ( self::html_is( $this->html_current(), 'optgroup' ) ) {
							$this->html_pop();
						}
						return;
					case 'option':
						if ( self::html_is( $this->html_current(), 'option' ) ) {
							$this->html_pop();
						}
						return;
					case 'select':
						if ( ! $this->html_in_scope( 'select', 'select' ) ) {
							return;
						}
						$this->html_pop_until( 'select' );
						$this->html_reset_mode();
						return;
					case 'template':
						$this->html_in_head( $token );
						return;
				}
			}
		}

		/**
		 * The "in body" insertion mode.
		 *
		 * @param array $token Token.
		 */
		private function html_in_body( $token ) {
			$type = $token['type'];
			$name = isset( $token['name'] ) ? $token['name'] : '';

			if ( 'char' === $type ) {
				$text = str_replace( "\0", '', $token['data'] );
				if ( '' === $text ) {
					return;
				}
				$this->html_reconstruct_afe();
				$this->html_insert_text( $text );
				if ( '' !== trim( $text, "\t\n\f\r " ) ) {
					$this->h['frameset_ok'] = false;
				}
				return;
			}
			if ( 'comment' === $type ) {
				$this->html_insert_comment( $token['data'] );
				return;
			}
			if ( 'doctype' === $type ) {
				return;
			}
			if ( 'eof' === $type ) {
				if ( $this->h['tmpl_modes'] ) {
					$this->html_process( $token, 'in_template' );
				}
				return;
			}

			if ( 'start' === $type ) {
				$this->html_in_body_start( $token, $name );
				return;
			}

			// End tags.
			if ( 'template' === $name ) {
				$this->html_in_head( $token );
				return;
			}
			if ( 'body' === $name || 'html' === $name ) {
				if ( ! $this->html_in_scope( 'body' ) ) {
					return;
				}
				$this->h['mode'] = 'after_body';
				if ( 'html' === $name ) {
					$this->html_process( $token, 'after_body' );
				}
				return;
			}
			if ( in_array( $name, self::$hs['block_end'], true ) ) {
				if ( ! $this->html_in_scope( $name ) ) {
					return;
				}
				$this->html_implied_end();
				$this->html_pop_until( $name );
				return;
			}
			if ( 'form' === $name ) {
				if ( $this->html_stack_has( 'template' ) ) {
					if ( ! $this->html_in_scope( 'form' ) ) {
						return;
					}
					$this->html_implied_end();
					$this->html_pop_until( 'form' );
					return;
				}
				$node            = $this->h['form'];
				$this->h['form'] = null;
				if ( ! $node || ! $this->html_in_scope_node( $node ) ) {
					return;
				}
				$this->html_implied_end();
				$index = $this->html_stack_index( $node );
				if ( false !== $index ) {
					array_splice( $this->h['stack'], $index, 1 );
				}
				return;
			}
			if ( 'p' === $name ) {
				if ( ! $this->html_in_scope( 'p', 'button' ) ) {
					$this->html_insert_element( array( 'name' => 'p' ) );
				}
				$this->html_close_p();
				return;
			}
			if ( 'li' === $name ) {
				if ( ! $this->html_in_scope( 'li', 'list' ) ) {
					return;
				}
				$this->html_implied_end( 'li' );
				$this->html_pop_until( 'li' );
				return;
			}
			if ( 'dd' === $name || 'dt' === $name ) {
				if ( ! $this->html_in_scope( $name ) ) {
					return;
				}
				$this->html_implied_end( $name );
				$this->html_pop_until( $name );
				return;
			}
			if ( in_array( $name, self::$hs['headings'], true ) ) {
				if ( ! $this->html_in_scope( self::$hs['headings'] ) ) {
					return;
				}
				$this->html_implied_end();
				$this->html_pop_until( self::$hs['headings'] );
				return;
			}
			if ( in_array( $name, self::$hs['formatting'], true ) ) {
				if ( $this->html_adoption_agency( $name ) ) {
					return;
				}
			} elseif ( in_array( $name, array( 'applet', 'marquee', 'object' ), true ) ) {
				if ( ! $this->html_in_scope( $name ) ) {
					return;
				}
				$this->html_implied_end();
				$this->html_pop_until( $name );
				$this->html_clear_afe_to_marker();
				return;
			} elseif ( 'br' === $name ) {
				$this->html_in_body_start(
					array(
						'type'         => 'start',
						'name'         => 'br',
						'attrs'        => array(),
						'self_closing' => false,
					),
					'br'
				);
				return;
			}

			// Any other end tag.
			for ( $i = count( $this->h['stack'] ) - 1; $i >= 0; $i-- ) {
				$node = $this->h['stack'][ $i ];
				if ( self::html_is( $node, $name ) ) {
					$this->html_implied_end( $name );
					while ( $this->h['stack'] ) {
						if ( $this->html_pop() === $node ) {
							break;
						}
					}
					return;
				}
				if ( self::html_is_special( $node ) ) {
					return;
				}
			}
		}

		/**
		 * Start tags in the "in body" insertion mode.
		 *
		 * @param array  $token Token.
		 * @param string $name  Tag name.
		 */
		private function html_in_body_start( $token, $name ) {
			if ( 'html' === $name ) {
				if ( $this->html_stack_has( 'template' ) ) {
					return;
				}
				self::html_merge_attrs( $this->h['stack'][0], $token['attrs'] );
				return;
			}
			if ( in_array( $name, self::$hs['head_tags'], true ) ) {
				$this->html_in_head( $token );
				return;
			}
			if ( 'body' === $name ) {
				if ( count( $this->h['stack'] ) < 2 || ! self::html_is( $this->h['stack'][1], 'body' ) || $this->html_stack_has( 'template' ) ) {
					return;
				}
				$this->h['frameset_ok'] = false;
				self::html_merge_attrs( $this->h['stack'][1], $token['attrs'] );
				return;
			}
			if ( 'frameset' === $name ) {
				return;
			}
			if ( in_array( $name, self::$hs['closes_p'], true ) ) {
				$this->html_maybe_close_p();
				$this->html_insert_element( $token );
				return;
			}
			if ( in_array( $name, self::$hs['headings'], true ) ) {
				$this->html_maybe_close_p();
				if ( self::html_is( $this->html_current(), self::$hs['headings'] ) ) {
					$this->html_pop();
				}
				$this->html_insert_element( $token );
				return;
			}
			if ( 'pre' === $name || 'listing' === $name ) {
				$this->html_maybe_close_p();
				$this->html_insert_element( $token );
				$this->h['skip_lf']     = true;
				$this->h['frameset_ok'] = false;
				return;
			}
			if ( 'form' === $name ) {
				$has_template = $this->html_stack_has( 'template' );
				if ( $this->h['form'] && ! $has_template ) {
					return;
				}
				$this->html_maybe_close_p();
				$node = $this->html_insert_element( $token );
				if ( ! $has_template ) {
					$this->h['form'] = $node;
				}
				return;
			}
			if ( 'li' === $name || 'dd' === $name || 'dt' === $name ) {
				$this->h['frameset_ok'] = false;
				$targets                = ( 'li' === $name ) ? array( 'li' ) : array( 'dd', 'dt' );
				for ( $i = count( $this->h['stack'] ) - 1; $i >= 0; $i-- ) {
					$node = $this->h['stack'][ $i ];
					if ( self::html_is( $node, $targets ) ) {
						$this->html_implied_end( $node->name );
						$this->html_pop_until( $node->name );
						break;
					}
					if ( self::html_is_special( $node ) && ! self::html_is( $node, array( 'address', 'div', 'p' ) ) ) {
						break;
					}
				}
				$this->html_maybe_close_p();
				$this->html_insert_element( $token );
				return;
			}
			if ( 'plaintext' === $name ) {
				$this->html_maybe_close_p();
				$this->html_insert_element( $token );
				$this->h['tstate'] = 'plaintext';
				return;
			}
			if ( 'button' === $name ) {
				if ( $this->html_in_scope( 'button' ) ) {
					$this->html_implied_end();
					$this->html_pop_until( 'button' );
				}
				$this->html_reconstruct_afe();
				$this->html_insert_element( $token );
				$this->h['frameset_ok'] = false;
				return;
			}
			if ( 'a' === $name ) {
				for ( $i = count( $this->h['afe'] ) - 1; $i >= 0; $i-- ) {
					$entry = $this->h['afe'][ $i ];
					if ( 'marker' === $entry ) {
						break;
					}
					if ( self::html_is( $entry, 'a' ) ) {
						$this->html_adoption_agency( 'a' );
						$index = $this->html_afe_index( $entry );
						if ( false !== $index ) {
							array_splice( $this->h['afe'], $index, 1 );
						}
						$index = $this->html_stack_index( $entry );
						if ( false !== $index ) {
							array_splice( $this->h['stack'], $index, 1 );
						}
						break;
					}
				}
				$this->html_reconstruct_afe();
				$this->html_afe_push( $this->html_insert_element( $token ) );
				return;
			}
			if ( 'nobr' === $name ) {
				$this->html_reconstruct_afe();
				if ( $this->html_in_scope( 'nobr' ) ) {
					$this->html_adoption_agency( 'nobr' );
					$this->html_reconstruct_afe();
				}
				$this->html_afe_push( $this->html_insert_element( $token ) );
				return;
			}
			if ( in_array( $name, self::$hs['formatting'], true ) ) {
				$this->html_reconstruct_afe();
				$this->html_afe_push( $this->html_insert_element( $token ) );
				return;
			}
			if ( in_array( $name, array( 'applet', 'marquee', 'object' ), true ) ) {
				$this->html_reconstruct_afe();
				$this->html_insert_element( $token );
				$this->h['afe'][]       = 'marker';
				$this->h['frameset_ok'] = false;
				return;
			}
			if ( 'table' === $name ) {
				if ( ! $this->h['quirks'] ) {
					$this->html_maybe_close_p();
				}
				$this->html_insert_element( $token );
				$this->h['frameset_ok'] = false;
				$this->h['mode']        = 'in_table';
				return;
			}
			if ( in_array( $name, array( 'area', 'br', 'embed', 'img', 'keygen', 'wbr', 'input' ), true ) ) {
				$this->html_reconstruct_afe();
				$this->html_insert_element( $token );
				$this->html_pop();
				$hidden = false;
				if ( 'input' === $name ) {
					foreach ( $token['attrs'] as $attr ) {
						if ( 'type' === $attr[0] && 'hidden' === strtolower( $attr[1] ) ) {
							$hidden = true;
						}
					}
				}
				if ( ! $hidden ) {
					$this->h['frameset_ok'] = false;
				}
				return;
			}
			if ( in_array( $name, array( 'param', 'source', 'track' ), true ) ) {
				$this->html_insert_element( $token );
				$this->html_pop();
				return;
			}
			if ( 'hr' === $name ) {
				$this->html_maybe_close_p();
				$this->html_insert_element( $token );
				$this->html_pop();
				$this->h['frameset_ok'] = false;
				return;
			}
			if ( 'image' === $name ) {
				$token['name'] = 'img';
				$this->html_in_body_start( $token, 'img' );
				return;
			}
			if ( 'textarea' === $name ) {
				$this->html_generic_text( $token, 'rcdata' );
				$this->h['skip_lf']     = true;
				$this->h['frameset_ok'] = false;
				return;
			}
			if ( 'xmp' === $name ) {
				$this->html_maybe_close_p();
				$this->html_reconstruct_afe();
				$this->h['frameset_ok'] = false;
				$this->html_generic_text( $token, 'rawtext' );
				return;
			}
			if ( 'iframe' === $name ) {
				$this->h['frameset_ok'] = false;
				$this->html_generic_text( $token, 'rawtext' );
				return;
			}
			if ( 'noembed' === $name ) {
				$this->html_generic_text( $token, 'rawtext' );
				return;
			}
			if ( 'select' === $name ) {
				$this->html_reconstruct_afe();
				$this->html_insert_element( $token );
				$this->h['frameset_ok'] = false;
				$this->h['mode']        = in_array( $this->h['mode'], array( 'in_table', 'in_caption', 'in_table_body', 'in_row', 'in_cell' ), true ) ? 'in_select_in_table' : 'in_select';
				return;
			}
			if ( 'optgroup' === $name || 'option' === $name ) {
				if ( self::html_is( $this->html_current(), 'option' ) ) {
					$this->html_pop();
				}
				$this->html_reconstruct_afe();
				$this->html_insert_element( $token );
				return;
			}
			if ( 'rb' === $name || 'rtc' === $name ) {
				if ( $this->html_in_scope( 'ruby' ) ) {
					$this->html_implied_end();
				}
				$this->html_insert_element( $token );
				return;
			}
			if ( 'rp' === $name || 'rt' === $name ) {
				if ( $this->html_in_scope( 'ruby' ) ) {
					$this->html_implied_end( 'rtc' );
				}
				$this->html_insert_element( $token );
				return;
			}
			if ( 'math' === $name || 'svg' === $name ) {
				$this->html_reconstruct_afe();
				$this->html_insert_foreign( $token, $name );
				return;
			}
			if ( in_array( $name, array( 'caption', 'col', 'colgroup', 'frame', 'head', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr' ), true ) ) {
				return;
			}
			$this->html_reconstruct_afe();
			$this->html_insert_element( $token );
		}

		/**
		 * Add attributes that an element does not have yet.
		 *
		 * @param object $node  Element.
		 * @param array  $attrs Attributes.
		 */
		private static function html_merge_attrs( $node, $attrs ) {
			$have = array();
			foreach ( $node->attrs as $attr ) {
				$have[ $attr[0] ] = true;
			}
			foreach ( $attrs as $attr ) {
				if ( ! isset( $have[ $attr[0] ] ) ) {
					$node->attrs[] = $attr;
				}
			}
		}

		/* ---------------- Serialisation and queries ---------------- */

		/**
		 * innerHTML of a node.
		 *
		 * @param object $node Node.
		 * @return string
		 */
		private static function html_inner( $node ) {
			$parent = ( 'element' === $node->type && $node->content ) ? $node->content : $node;
			$out    = '';
			foreach ( $parent->children as $child ) {
				$out .= self::html_outer( $child, $node );
			}
			return $out;
		}

		/**
		 * outerHTML of a node.
		 *
		 * @param object      $node   Node.
		 * @param object|null $parent Parent element used for the raw text check.
		 * @return string
		 */
		private static function html_outer( $node, $parent = null ) {
			if ( 'text' === $node->type ) {
				$parent = $parent ? $parent : $node->parent;
				if ( $parent && self::html_is( $parent, self::$hs['raw'] ) ) {
					return $node->data;
				}
				return str_replace( array( '&', "\xC2\xA0", '<', '>' ), array( '&amp;', '&nbsp;', '&lt;', '&gt;' ), $node->data );
			}
			if ( 'comment' === $node->type ) {
				return '<!--' . $node->data . '-->';
			}
			if ( 'element' !== $node->type ) {
				return '';
			}
			$out = '<' . $node->name;
			foreach ( $node->attrs as $attr ) {
				$out .= ' ' . $attr[0] . '="' . str_replace( array( '&', "\xC2\xA0", '"', '<', '>' ), array( '&amp;', '&nbsp;', '&quot;', '&lt;', '&gt;' ), $attr[1] ) . '"';
			}
			$out .= '>';
			if ( 'html' === $node->ns && in_array( $node->name, self::$hs['void'], true ) ) {
				return $out;
			}
			return $out . self::html_inner( $node ) . '</' . $node->name . '>';
		}

		/**
		 * head.innerHTML + body.innerHTML of a parsed document.
		 *
		 * @param object $doc Document.
		 * @return string
		 */
		private static function html_doc_string( $doc ) {
			$out = '';
			foreach ( $doc->children as $html ) {
				if ( ! self::html_is( $html, 'html' ) ) {
					continue;
				}
				$head = null;
				$body = null;
				foreach ( $html->children as $child ) {
					if ( ! $head && self::html_is( $child, 'head' ) ) {
						$head = $child;
					}
					if ( ! $body && self::html_is( $child, array( 'body', 'frameset' ) ) ) {
						$body = $child;
					}
				}
				$out .= ( $head ? self::html_inner( $head ) : '' ) . ( $body ? self::html_inner( $body ) : '' );
				break;
			}
			return $out;
		}

		/**
		 * querySelectorAll( '[attr]' ) in document order.
		 *
		 * @param object $root Root node.
		 * @param string $attr Attribute name.
		 * @return array Elements.
		 */
		private static function html_query_attr( $root, $attr ) {
			$attr  = strtolower( $attr );
			$found = array();
			$walk  = function ( $node ) use ( &$walk, &$found, $attr ) {
				foreach ( $node->children as $child ) {
					if ( 'element' !== $child->type ) {
						continue;
					}
					foreach ( $child->attrs as $item ) {
						if ( strtolower( $item[0] ) === $attr ) {
							$found[] = $child;
							break;
						}
					}
					$walk( $child );
				}
			};
			$walk( $root );
			return $found;
		}

		/**
		 * The body element of a parsed document.
		 *
		 * @param object $doc Document.
		 * @return object|null
		 */
		private static function html_body( $doc ) {
			foreach ( $doc->children as $html ) {
				if ( self::html_is( $html, 'html' ) ) {
					foreach ( $html->children as $child ) {
						if ( self::html_is( $child, 'body' ) ) {
							return $child;
						}
					}
				}
			}
			return null;
		}

/**
 * Control conditions (Condition_function inside Elementer_data). $cd is shared by every call made
 * for the same control, exactly like the closure variable in the browser code.
 *
 * @param array  $data Control.
 * @param string $cd   Accumulated terms.
 * @return string
 */
private function condition_function( $data, &$cd ) {
        $condition = '';
        if ( self::loose_eq( self::g( $data, 'conditions' ), true ) ) {
            foreach ( self::as_list( self::g( $data, 'condition_value', 'values' ) ) as $cd_data ) {
                if ( ! ( self::loose_eq( self::g( $cd_data, 'name' ), '' ) || self::loose_eq( self::g( $cd_data, 'operator' ), '' ) ) ) {
                    $cd .= "array('name' => '" . self::q( self::g( $cd_data, 'name' ) ) . "', 'operator' => '" . self::esc_sq( self::g( $cd_data, 'operator' ) ) . "', 'value' => '" . self::q( self::g( $cd_data, 'value' ) ) . "'),
";
                }
            }
            if ( '' !== $cd ) {
                $condition .= "'conditions' => array(
                    'relation' => '" . self::esc_sq( self::g( $data, 'condition_value', 'relation' ) ) . "',
                    'terms' => [" . $cd . '],
                ),';
            }
        }
        return $condition;
}

/**
 * Wrap a control array in its add_control() call (the common tail of Elementer_data).
 *
 * @param array  $item         Control.
 * @param mixed  $repeater     Repeater variable name, '' inside a new-style repeater, or undefined.
 * @param string $layout_array Control arguments.
 * @param bool   $narrow       Narrower indentation (alert / notice controls).
 * @return string
 */
private function wrap_control( $item, $repeater, $layout_array, $narrow = false ) {
        if ( '' === $repeater ) {
            return $layout_array;
        }
        $method = self::loose_eq( self::g( $item, 'responsive' ), true ) ? 'add_responsive_control' : 'add_control';
        $target = self::truthy( $repeater ) ? '$' . self::ident( $repeater ) : '$this';
        $inner  = $narrow ? "\n            " : "\n                ";
        $outer  = $narrow ? "\n        " : "\n            ";
        return $target . '->' . $method . "('" . self::esc_sq( self::g( $item, 'name' ) ) . "'," . $inner . $layout_array . $outer . ");\n";
}

/**
 * Elementor control code for one control (port of Elementer_data in component_custom.js).
 *
 * @param array  $item       Control.
 * @param mixed  $repeater   Repeater variable name, '' inside a new-style repeater, or undefined.
 * @param mixed  $select_opt Options expression for the select controls of dynamic listings.
 * @return string
 */
private function elementer_data( $item, $repeater = self::UNDEF, $select_opt = self::UNDEF ) {
    $layout          = '';
    $cd              = '';
    $group_controles = array( 'typography', 'textshadow', 'boxshadow', 'textstrocke', 'border', 'background', 'imagesize', 'cssfilter' );
    $type            = self::g( $item, 'type' );

    if ( 'text' === $type ) {
        $name = '';

        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }

        $layout_array = 'array(
            ' . $name . '
            ' . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . "
            'type' => Controls_Manager::TEXT,
            " . ( ! self::loose_eq( self::g( $item, 'ai_support' ), true ) ? "'ai'   => [ 'active' => false ]," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'defaultValue' ) ) ? "'default' => esc_html__( '" . self::q( self::g( $item, 'defaultValue' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'placeHolder' ) ) ? "'placeholder' => esc_html__( '" . self::q( self::g( $item, 'placeHolder' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'description' ) ) ? "'description' => esc_html__( '" . self::q( self::g( $item, 'description' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . ( self::strict_eq( self::g( $item, 'showLable' ), true ) ? '' : "'show_label' => " . self::code( self::g( $item, 'showLable' ) ) . ',' ) . '
            ' . ( self::strict_eq( self::g( $item, 'lableBlock' ), false ) ? '' : "'label_block' => " . self::code( self::g( $item, 'lableBlock' ) ) . ',' ) . '
            ' . ( self::truthy( self::g( $item, 'input_type' ) ) ? "'input_type' => '" . self::esc_sq( self::g( $item, 'input_type' ) ) . "'," : '' ) . ' 
            ' . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
            ' . ( self::strict_eq( self::g( $item, 'dynamic' ), true ) ? "'dynamic' => array(
                'active' => " . self::code( self::g( $item, 'dynamic' ) ) . ',
            ),' : '' ) . '
            ' . $this->condition_function( $item, $cd ) . '
        )';

        $layout .= $this->wrap_control( $item, $repeater, $layout_array );

    } elseif ( 'preview' === $type ) {
        $name = '';

        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }

        $layout_array = '
               array(
                    \'label\' => \'<div class="elementor-update-preview" style="margin: 0;">
                                        <div class="elementor-update-preview-title">Update changes to page</div>
                                            <div class="elementor-update-preview-button-wrapper">
                                                <button class="elementor-update-preview-button elementor-button"">
                                                    Apply
                                                </button>
                                            </div>
                                        </div>\',
                    \'type\'  => Controls_Manager::RAW_HTML,
                )';

        $layout .= $this->wrap_control( $item, $repeater, $layout_array );

    } elseif ( 'number' === $type ) {
        $name       = '';
        $min_count  = self::g( $item, 'number_setting', 'min' );
        $max_count  = self::g( $item, 'number_setting', 'max' );
        $step_count = self::g( $item, 'number_setting', 'step' );
        // NUMBER control must have a numeric default so Elementor merges it into $settings (empty string can prevent key from appearing)
        $default_num = ( ! self::loose_eq( self::g( $item, 'defaultValue' ), self::UNDEF ) && ! self::strict_eq( self::g( $item, 'defaultValue' ), '' ) ) ? self::to_number( self::g( $item, 'defaultValue' ) ) : 0;
        if ( is_float( $default_num ) && is_nan( $default_num ) ) {
            $default_num = 0;
        }

        $selector_data = '';

        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }

        if ( ! self::loose_eq( self::g( $item, 'selectors' ), '' ) ) {
            $selector_data .= "'selectors' => array(";
            $selector_data .= "'{{WRAPPER}} " . self::esc_sq( self::g( $item, 'selectors' ) ) . "' => '" . self::esc_sq( self::g( $item, 'selector_value' ) ) . ": {{VALUE}}',";
            $selector_data .= '),';
        }

        $layout_array = 'array(
            ' . $name . '
            ' . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . "
            'type' => Controls_Manager::NUMBER,
            'min' => " . ( ( ! self::loose_eq( $min_count, self::UNDEF ) && ! self::loose_eq( $min_count, '' ) ) ? self::code( $min_count ) : '""' ) . ",
            'max' => " . ( ( ! self::loose_eq( $max_count, self::UNDEF ) && ! self::loose_eq( $max_count, '' ) ) ? self::code( $max_count ) : '""' ) . ",
            'step' => " . ( ( ! self::loose_eq( $step_count, self::UNDEF ) && ! self::loose_eq( $step_count, '' ) ) ? self::code( $step_count ) : '""' ) . ",
            'default' => " . self::code( $default_num ) . ',
            ' . ( self::truthy( self::g( $item, 'placeHolder' ) ) ? "'placeholder' => esc_html__( '" . self::q( self::g( $item, 'placeHolder' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'description' ) ) ? "'description' => esc_html__( '" . self::q( self::g( $item, 'description' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . ( self::strict_eq( self::g( $item, 'showLable' ), true ) ? '' : "'show_label' => " . self::code( self::g( $item, 'showLable' ) ) . ',' ) . '
            ' . ( self::strict_eq( self::g( $item, 'lableBlock' ), false ) ? '' : "'label_block' => " . self::code( self::g( $item, 'lableBlock' ) ) . ',' ) . '
            ' . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
            ' . ( self::strict_eq( self::g( $item, 'dynamic' ), true ) ? "'dynamic' => array(
                'active' => " . self::code( self::g( $item, 'dynamic' ) ) . ',
            ),' : '' ) . '
            ' . $this->condition_function( $item, $cd ) . '
            ' . $selector_data . '
        )';

        $layout .= $this->wrap_control( $item, $repeater, $layout_array );
    } elseif ( 'repeater' === $type ) {
        $fields = '';
        $name = '';
        $repeater_name = '';
        $repeater_fields = '';
        $repeater_default_value = '';

        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }

        if ( self::loose_eq( self::g( $item, 'repeater_type' ), 'Old' ) ) {
            $repeater_name .= 'repeater_' . $this->uid( 6 );
        } elseif ( self::loose_eq( self::g( $item, 'repeater_type' ), 'New' ) ) {
            $repeater_name = "";
        }

        if ( self::truthy( self::g( $item, 'fields' ) ) ) {
            $repeater_default_value .= 'array(';
            $default_count = self::to_number( self::g( $item, 'defaultCount' ) );
            $default_count = is_nan( (float) $default_count ) ? 0 : min( (float) $default_count, 500 );
            for ( $i = 0; $i < $default_count; $i++ ) {
                if ( count( self::as_list( self::g( $item, 'fields' ) ) ) > 0 ) {
                    $repeater_default_value .= 'array(';
                    $repeater_default_value .= "'_id'=>uniqid('Wkit-" . self::esc_sq( $this->uid( 6 ) ) . "'),
";
                    foreach ( self::as_list( self::g( $item, 'fields' ) ) as $controller ) {
                        $repeater_default_value .= $this->repeater_default( $controller );
                    }
                    $repeater_default_value .= '),
';
                }
            }
            $repeater_default_value .= ')';
        }

        if ( count( self::as_list( self::g( $item, 'fields' ) ) ) > 0 ) {
            if ( self::loose_eq( self::g( $item, 'repeater_type' ), 'Old' ) ) {
                $fields .= '$' . $repeater_name . '->get_controls(),';
            } elseif ( self::loose_eq( self::g( $item, 'repeater_type' ), 'New' ) ) {
                $fields .= 'array(';
                foreach ( self::as_list( self::g( $item, 'fields' ) ) as $data ) {
                    if ( ! in_array( self::g( $data, 'type' ), $group_controles, true ) ) {
                        $fields .= $this->elementer_data( $data, '' ) . ',';
                    }
                }
                $fields .= '),';
            }
        }

        $layout_array = 'array(
                ' . $name . "
				'type' => Controls_Manager::REPEATER,
				" . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . '
                ' . ( self::truthy( self::g( $item, 'description' ) ) ? "'description' => esc_html__( '" . self::q( self::g( $item, 'description' ) ) . "', 'wdesignkit' )," : '' ) . '
                ' . ( self::strict_eq( self::g( $item, 'showLable' ), true ) ? '' : "'show_label' => " . self::code( self::g( $item, 'showLable' ) ) . ',' ) . '
                ' . ( self::strict_eq( self::g( $item, 'lableBlock' ), false ) ? '' : "'label_block' => " . self::code( self::g( $item, 'lableBlock' ) ) . ',' ) . '
                ' . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . '
                ' . ( self::truthy( self::g( $item, 'title_field' ) ) ? "'title_field' => '" . self::q( self::g( $item, 'title_field' ) ) . "'," : '' ) . "
				'fields' => " . ( self::truthy( $fields ) ? $fields : 'array(),' ) . '
                ' . ( self::truthy( $repeater_default_value ) ? "'default' => " . $repeater_default_value . ',' : '' ) . '
                ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
                ' . ( self::strict_eq( self::g( $item, 'prevent_empty' ), true ) ? '' : "'prevent_empty' => " . self::code( self::g( $item, 'prevent_empty' ) ) . ',' ) . '     
                ' . $this->condition_function( $item, $cd ) . '
        )';

        if ( '' === $repeater ) {
            $layout .= $layout_array;
        } elseif ( self::truthy( $repeater ) ) {
            $layout .= '$' . self::ident( $repeater ) . '->' . ( self::loose_eq( self::g( $item, 'responsive' ), true ) ? 'add_responsive_control' : 'add_control' ) . "('" . self::esc_sq( self::g( $item, 'name' ) ) . "',
                " . $layout_array . '
            );
';
        } else {
            if ( self::loose_eq( self::g( $item, 'repeater_type' ), 'Old' ) ) {
                foreach ( self::as_list( self::g( $item, 'fields' ) ) as $data ) {
                    $repeater_fields .= $this->elementer_data( $data, $repeater_name );
                }
                $layout .= '$' . $repeater_name . ' = new \\Elementor\\Repeater();

                ' . $repeater_fields . '
                
                $this->' . ( self::loose_eq( self::g( $item, 'responsive' ), true ) ? 'add_responsive_control' : 'add_control' ) . "('" . self::esc_sq( self::g( $item, 'name' ) ) . "',
                    " . $layout_array . '
                );
';
            } else {
                $layout .= '$this->' . ( self::loose_eq( self::g( $item, 'responsive' ), true ) ? 'add_responsive_control' : 'add_control' ) . "('" . self::esc_sq( self::g( $item, 'name' ) ) . "',
                    " . $layout_array . '
                );
';
            }
        }
    } elseif ( 'popover' === $type ) {
        $name = '';
        $controllers = '';

        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }

        if ( self::truthy( self::g( $item, 'fields' ) ) ) {
            if ( self::truthy( $repeater ) ) {
                $controllers .= '$' . self::ident( $repeater ) . '->start_popover();
';
                foreach ( self::as_list( self::g( $item, 'fields' ) ) as $controller ) {
                    $controllers .= $this->elementer_data( $controller, $repeater );
                }
                $controllers .= '$' . self::ident( $repeater ) . '->end_popover();
';
            } else {
                $controllers .= '$this->start_popover();
';
                foreach ( self::as_list( self::g( $item, 'fields' ) ) as $controller ) {
                    $controllers .= $this->elementer_data( $controller );
                }
                $controllers .= '$this->end_popover();
';
            }
        }

        $layout_array = 'array(
            ' . $name . '
            ' . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . "
            'type' => Controls_Manager::POPOVER_TOGGLE,
            " . ( self::truthy( self::g( $item, 'return_value' ) ) ? "'return_value' => '" . self::q( self::g( $item, 'return_value' ) ) . "'," : '' ) . "
            'default' => 'yes',
            " . ( self::truthy( self::g( $item, 'description' ) ) ? "'description' => esc_html__( '" . self::q( self::g( $item, 'description' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . ( self::strict_eq( self::g( $item, 'showLable' ), true ) ? '' : "'show_label' => " . self::code( self::g( $item, 'showLable' ) ) . ',' ) . "
            'label_block' => false,
            " . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
            ' . ( self::strict_eq( self::g( $item, 'dynamic' ), true ) ? "'dynamic' => array(
                'active' => " . self::code( self::g( $item, 'dynamic' ) ) . ',
            ),' : '' ) . '
            ' . $this->condition_function( $item, $cd ) . '
        )';

        if ( '' === $repeater ) {
            $layout .= $layout_array;
        } elseif ( self::truthy( $repeater ) ) {
            $layout .= '$' . self::ident( $repeater ) . '->' . ( self::loose_eq( self::g( $item, 'responsive' ), true ) ? 'add_responsive_control' : 'add_control' ) . "('" . self::esc_sq( self::g( $item, 'name' ) ) . "',
                " . $layout_array . '
            );
            ' . $controllers . '
';
        } else {
            $layout .= '$this->' . ( self::loose_eq( self::g( $item, 'responsive' ), true ) ? 'add_responsive_control' : 'add_control' ) . "('" . self::esc_sq( self::g( $item, 'name' ) ) . "',
                " . $layout_array . '
            );
            ' . $controllers . '
';
        }
    } elseif ( 'normalhover' === $type ) {
        $name = '';
        $controllers = '';

        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }

        if ( self::truthy( self::g( $item, 'fields' ) ) ) {
            if ( self::truthy( $repeater ) ) {
                foreach ( self::as_list( self::g( $item, 'nha_array' ) ) as $index => $type ) {
                    if ( ! self::loose_eq( $type, null ) ) {
                        if ( self::truthy( self::g( $item, 'nha_array_lable', $index ) ) ) {
                            $type_label = self::upper_first( self::g( $item, 'nha_array_lable', $index ) );
                        } else {
                            if ( self::loose_eq( $index, 0 ) ) {
                                $type_label = 'Normal';
                            } elseif ( self::loose_eq( $index, 1 ) ) {
                                $type_label = 'Hover';
                            } elseif ( self::loose_eq( $index, 2 ) ) {
                                $type_label = 'Active';
                            } else {
                                $type_label = 'Tab-' . $index;
                            }
                        }
                        $controllers .= '$' . self::ident( $repeater ) . "->start_controls_tab(

                        '" . self::esc_sq( self::g( $item, 'name' ) ) . '_' . self::esc_sq( $type ) . "_tab',
                            array(
                                'label' => esc_html__( '" . self::esc_sq( $type_label ) . "', 'wdesignkit' ),
                            )
                        );
";
                        foreach ( self::as_list( self::g( $item, 'fields' ) ) as $controller ) {
                            if ( self::loose_eq( self::g( $controller, 'key' ), $type ) ) {
                                $controllers .= $this->elementer_data( $controller, $repeater );
                            }
                        }
                        $controllers .= '$' . self::ident( $repeater ) . '->end_controls_tab();
';
                    }
                }
            } else {
                foreach ( self::as_list( self::g( $item, 'nha_array' ) ) as $index => $type ) {
                    if ( ! self::loose_eq( self::g( $item, 'nha_array', $index ), null ) ) {
                        if ( self::truthy( self::g( $item, 'nha_array_lable', $index ) ) ) {
                            $type_label = self::upper_first( self::g( $item, 'nha_array_lable', $index ) );
                        } else {
                            if ( self::loose_eq( $index, 0 ) ) {
                                $type_label = 'Normal';
                            } elseif ( self::loose_eq( $index, 1 ) ) {
                                $type_label = 'Hover';
                            } elseif ( self::loose_eq( $index, 2 ) ) {
                                $type_label = 'Active';
                            } else {
                                $type_label = 'Tab-' . $index;
                            }
                        }
                        $controllers .= '$this->start_controls_tab(

                        \'' . self::esc_sq( self::g( $item, 'name' ) ) . '_' . self::esc_sq( $type ) . "_tab',
                            array(
                                'label' => esc_html__( '" . self::esc_sq( $type_label ) . "', 'wdesignkit' ),
                            )
                        );
";
                        foreach ( self::as_list( self::g( $item, 'fields' ) ) as $controller ) {
                            if ( self::loose_eq( self::g( $controller, 'key' ), $type ) ) {
                                $controllers .= $this->elementer_data( $controller );
                            }
                        }
                        $controllers .= '$this->end_controls_tab();
';
                    }
                }
            }
        }

        $layout_array = 'array(
            ' . $name . '
            ' . $this->condition_function( $item, $cd ) . '
        )';

        if ( '' === $repeater ) {
            $layout .= $layout_array;
        } elseif ( self::truthy( $repeater ) ) {
            $layout .= '$' . self::ident( $repeater ) . "->start_controls_tabs('" . self::esc_sq( self::g( $item, 'name' ) ) . "',
                " . $layout_array . '
            );
            ' . $controllers . '

            $this->end_controls_tabs();';
        } else {
            $layout .= '$this->start_controls_tabs(\'' . self::esc_sq( self::g( $item, 'name' ) ) . "',
                " . $layout_array . '
            );
            ' . $controllers . '

            $this->end_controls_tabs();';
        }
    } elseif ( 'wysiwyg' === $type ) {
        $name = '';
        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }

        $layout_array = 'array(
                ' . $name . '
                ' . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . "
				'type' => Controls_Manager::WYSIWYG,
                " . ( ! self::loose_eq( self::g( $item, 'ai_support' ), true ) ? "'ai'   => [ 'active' => false ]," : '' ) . '
                ' . ( self::truthy( self::g( $item, 'defaultValue' ) ) ? "'default' => esc_html__( '" . self::q( self::g( $item, 'defaultValue' ) ) . "', 'wdesignkit' )," : '' ) . '
                ' . ( self::truthy( self::g( $item, 'placeHolder' ) ) ? "'placeholder' => esc_html__( '" . self::q( self::g( $item, 'placeHolder' ) ) . "', 'wdesignkit' )," : '' ) . '
                ' . ( self::truthy( self::g( $item, 'description' ) ) ? "'description' => esc_html__( '" . self::q( self::g( $item, 'description' ) ) . "', 'wdesignkit' )," : '' ) . '
                ' . ( self::strict_eq( self::g( $item, 'showLable' ), true ) ? '' : "'show_label' => " . self::code( self::g( $item, 'showLable' ) ) . ',' ) . '
                ' . ( self::strict_eq( self::g( $item, 'lableBlock' ), false ) ? '' : "'label_block' => " . self::code( self::g( $item, 'lableBlock' ) ) . ',' ) . '
                ' . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . '
                ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
                ' . ( self::strict_eq( self::g( $item, 'dynamic' ), true ) ? "'dynamic' => array(
                    'active' => " . self::code( self::g( $item, 'dynamic' ) ) . ',
                ),' : '' ) . '
                ' . $this->condition_function( $item, $cd ) . '
        )';

        $layout .= $this->wrap_control( $item, $repeater, $layout_array );
    } elseif ( 'code' === $type ) {
        $name = '';
        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }

        $layout_array = 'array(
            ' . $name . "
            'type' => Controls_Manager::CODE,
            " . ( ! self::loose_eq( self::g( $item, 'ai_support' ), true ) ? "'ai'   => [ 'active' => false ]," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'description' ) ) ? "'description' => esc_html__( '" . self::q( self::g( $item, 'description' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . ( self::strict_eq( self::g( $item, 'showLable' ), true ) ? '' : "'show_label' => " . self::code( self::g( $item, 'showLable' ) ) . ',' ) . '
            ' . ( self::strict_eq( self::g( $item, 'lableBlock' ), false ) ? '' : "'label_block' => " . self::code( self::g( $item, 'lableBlock' ) ) . ',' ) . '
            ' . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . "
            'language' => '" . self::esc_sq( self::g( $item, 'language' ) ) . "',
            'rows'=> '" . self::esc_sq( self::g( $item, 'rows' ) ) . "' ,
            " . ( self::truthy( self::g( $item, 'defaultValue' ) ) ? "'default' => '" . self::q( self::g( $item, 'defaultValue' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
            ' . ( self::strict_eq( self::g( $item, 'dynamic' ), true ) ? "'dynamic' => array(
                'active' => " . self::code( self::g( $item, 'dynamic' ) ) . ',
            ),' : '' ) . '
            ' . $this->condition_function( $item, $cd ) . '
        )';

        $layout .= $this->wrap_control( $item, $repeater, $layout_array );
    } elseif ( 'choose' === $type ) {
        $name = '';
        $gg = '';
        $selector_data = '';


        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }

        if ( ! self::loose_eq( self::g( $item, 'selectors' ), '' ) ) {
            $selector_data .= "'selectors' => array(";
            $selector_data .= "'{{WRAPPER}} " . self::esc_sq( self::g( $item, 'selectors' ) ) . "' => '" . self::esc_sq( self::g( $item, 'selector_value' ) ) . ": {{VALUE}}',";
            $selector_data .= '),';
        }

        $align_option = 'undefined';
        if ( self::truthy( self::g( $item, 'align_option' ) ) ) {
            $align_option = '';
            $align_option .= "'options' => array(";
            foreach ( self::as_list( self::g( $item, 'align_option' ) ) as $align ) {
                $align_option .= "
                    '" . self::esc_sq( self::g( $align, 'align_value' ) ) . "' => array(
                        'title' => esc_html__( '" . self::q( self::g( $align, 'align_lable' ) ) . "', 'wdesignkit' ),
                        'icon' => '" . self::q( self::g( $align, 'align_icon' ) ) . "',
                    ),
                ";
            }
            $align_option .= '),';
        }

        $layout_array = 'array(
            ' . $name . '
            ' . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'description' ) ) ? "'description' => esc_html__( '" . self::q( self::g( $item, 'description' ) ) . "', 'wdesignkit' )," : '' ) . "
            'type' => Controls_Manager::CHOOSE,
            " . $align_option . '
            ' . ( self::truthy( self::g( $item, 'align_defaultValue' ) ) ? "'default' => '" . self::q( self::g( $item, 'align_defaultValue' ) ) . "'," : '' ) . "
            'toggle' => true,
            " . ( self::strict_eq( self::g( $item, 'showLable' ), true ) ? '' : "'show_label' => " . self::code( self::g( $item, 'showLable' ) ) . ',' ) . '
            ' . ( self::strict_eq( self::g( $item, 'lableBlock' ), false ) ? '' : "'label_block' => " . self::code( self::g( $item, 'lableBlock' ) ) . ',' ) . '
            ' . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
            ' . $this->condition_function( $item, $cd ) . '
            ' . $selector_data . '
        )';

        $layout .= $this->wrap_control( $item, $repeater, $layout_array );
    } elseif ( 'datetime' === $type ) {
        $name = '';
        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }

        $layout_array = 'array(
            ' . $name . '
            ' . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . "
            'type' => Controls_Manager::DATE_TIME,
            " . ( self::truthy( self::g( $item, 'defaultValue' ) ) ? "'default' => esc_html__( '" . self::q( self::g( $item, 'defaultValue' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'description' ) ) ? "'description' => esc_html__( '" . self::q( self::g( $item, 'description' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . ( self::strict_eq( self::g( $item, 'showLable' ), true ) ? '' : "'show_label' => " . self::code( self::g( $item, 'showLable' ) ) . ',' ) . '
            ' . ( self::strict_eq( self::g( $item, 'lableBlock' ), false ) ? '' : "'label_block' => " . self::code( self::g( $item, 'lableBlock' ) ) . ',' ) . '
            ' . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
            ' . $this->condition_function( $item, $cd ) . '
        )';

        $layout .= $this->wrap_control( $item, $repeater, $layout_array );
    } elseif ( 'gallery' === $type ) {
        $name = '';
        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }
        $layout_array = 'array(
            ' . $name . "
            'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' ),
            'type' => Controls_Manager::GALLERY,
            " . ( self::truthy( self::g( $item, 'defaultValue' ) ) ? "
                'default' => array(
                [
                'id'    => '',
                'url' => '" . self::q( self::g( $item, 'defaultValue' ) ) . "'
                ]
                ),
                " : '' ) . '
            ' . ( self::truthy( self::g( $item, 'description' ) ) ? "'description' => esc_html__( '" . self::q( self::g( $item, 'description' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . ( self::strict_eq( self::g( $item, 'showLable' ), true ) ? '' : "'show_label' => " . self::code( self::g( $item, 'showLable' ) ) . ',' ) . '
            ' . ( self::strict_eq( self::g( $item, 'lableBlock' ), false ) ? '' : "'label_block' => " . self::code( self::g( $item, 'lableBlock' ) ) . ',' ) . '
            ' . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
            ' . $this->condition_function( $item, $cd ) . '
        )';

        $layout .= $this->wrap_control( $item, $repeater, $layout_array );

    } elseif ( 'background' === $type ) {
        $selector_data = '';

        if ( ! self::loose_eq( self::g( $item, 'selector' ), '' ) ) {
            $selector_data .= "'selector' => '{{WRAPPER}} " . self::esc_sq( self::g( $item, 'selector' ) ) . "',";
        }

        $layout_array = "
        Group_Control_Background::get_type(),
        array(
            'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',
            " . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . "
            'types' => [" . self::code_list( self::g( $item, 'types' ) ) . '],
            ' . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
            ' . $this->condition_function( $item, $cd ) . '
            ' . $selector_data . '
        )';

        if ( self::truthy( $repeater ) ) {
            $layout .= '$' . self::ident( $repeater ) . '->' . ( self::loose_eq( self::g( $item, 'responsive' ), true ) ? 'add_responsive_control' : 'add_group_control' ) . '(
                ' . $layout_array . '
            );
';
        } else {
            $layout .= '$this->' . ( self::loose_eq( self::g( $item, 'responsive' ), true ) ? 'add_responsive_control' : 'add_group_control' ) . '(
                ' . $layout_array . '
            );
';
        }
    } elseif ( 'border' === $type ) {
        $selector_data = '';
        if ( ! self::loose_eq( self::g( $item, 'selector' ), '' ) ) {
            $selector_data .= "'selector' => '{{WRAPPER}} " . self::esc_sq( self::g( $item, 'selector' ) ) . "',";
        }
        $layout_array = "
        Group_Control_Border::get_type(),
        array(
            'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',
            " . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
            ' . $this->condition_function( $item, $cd ) . '
            ' . $selector_data . '
        )';
        if ( self::truthy( $repeater ) ) {
            $layout .= '$' . self::ident( $repeater ) . '->add_group_control(
                ' . $layout_array . '
            );
';
        } else {
            $layout .= '$this->add_group_control(
                ' . $layout_array . '
            );
';
        }
    } elseif ( 'dimension' === $type ) {
        $selector_data = '';
        $name = '';
        $size_units = '';
        $default_val = '';

        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }

        if ( ! self::loose_eq( self::g( $item, 'selectors' ), '' ) ) {
            $selector_data .= "'selectors' => array(";
            $selector_data .= "'{{WRAPPER}} " . self::esc_sq( self::g( $item, 'selectors' ) ) . "' => '" . self::esc_sq( self::g( $item, 'selector_value' ) ) . ": {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}',";
            $selector_data .= '),';
        }

        if ( self::truthy( self::g( $item, 'dimension_units' ) ) ) {
            foreach ( self::as_list( self::g( $item, 'dimension_units' ) ) as $unit ) {
                $size_units .= "'" . self::esc_sq( $unit ) . "',";
            }
        }

        if ( self::truthy( self::g( $item, 'dimension_defaultValue' ) ) ) {
            if ( self::loose_eq( self::g( $item, 'dimension_defaultValue', 'isLinked' ), true ) ) {
                $default_val = "array(
                    'top' => '" . self::esc_sq( self::g( $item, 'dimension_defaultValue', 'top' ) ) . "',
                    'right' => '" . self::esc_sq( self::g( $item, 'dimension_defaultValue', 'top' ) ) . "',
                    'bottom' => '" . self::esc_sq( self::g( $item, 'dimension_defaultValue', 'top' ) ) . "',
                    'left' => '" . self::esc_sq( self::g( $item, 'dimension_defaultValue', 'top' ) ) . "',
                    'unit' => '" . self::esc_sq( self::g( $item, 'dimension_defaultValue', 'unit' ) ) . "',
                    'isLinked' => '" . self::esc_sq( self::g( $item, 'dimension_defaultValue', 'isLinked' ) ) . "',
                )";
            } elseif ( self::loose_eq( self::g( $item, 'dimension_defaultValue', 'isLinked' ), false ) ) {
                $default_val = "array(
                    'top' => '" . self::esc_sq( self::g( $item, 'dimension_defaultValue', 'top' ) ) . "',
                    'right' => '" . self::esc_sq( self::g( $item, 'dimension_defaultValue', 'right' ) ) . "',
                    'bottom' => '" . self::esc_sq( self::g( $item, 'dimension_defaultValue', 'bottom' ) ) . "',
                    'left' => '" . self::esc_sq( self::g( $item, 'dimension_defaultValue', 'left' ) ) . "',
                    'unit' => '" . self::esc_sq( self::g( $item, 'dimension_defaultValue', 'unit' ) ) . "',
                    'isLinked' => '" . self::esc_sq( self::g( $item, 'dimension_defaultValue', 'isLinked' ) ) . "',
                )";
            }
        }

        $layout_array = 'array(
            ' . $name . '
            ' . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . "
            'type' => Controls_Manager::DIMENSIONS,
            " . ( self::truthy( self::g( $item, 'description' ) ) ? "'description' => esc_html__( '" . self::q( self::g( $item, 'description' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . ( self::strict_eq( self::g( $item, 'showLable' ), true ) ? '' : "'show_label' => " . self::code( self::g( $item, 'showLable' ) ) . ',' ) . '
            ' . ( self::strict_eq( self::g( $item, 'lableBlock' ), false ) ? '' : "'label_block' => " . self::code( self::g( $item, 'lableBlock' ) ) . ',' ) . "
            'size_units' => array(" . $size_units . '),
            ' . ( self::truthy( $default_val ) ? "'default' => " . $default_val . ',' : '' ) . '
            ' . ( self::loose_eq( self::g( $item, 'responsive' ), true ) ? "'tablet_default' => " . $default_val . ",
                'mobile_default' => " . $default_val . ",
                'widescreen_default' => " . $default_val . ',' : '' ) . '
            ' . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
            ' . $this->condition_function( $item, $cd ) . '
            ' . $selector_data . '
        )';

        $layout .= $this->wrap_control( $item, $repeater, $layout_array );
    } elseif ( 'boxshadow' === $type ) {
        $selector_data = "";

        if ( ! self::loose_eq( self::g( $item, 'selector' ), '' ) ) {
            $selector_data .= "'selector' => '{{WRAPPER}} " . self::esc_sq( self::g( $item, 'selector' ) ) . "',";
        }

        $layout_array = "
        Group_Control_Box_Shadow::get_type(),
        array(
            'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',
            " . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
            ' . $this->condition_function( $item, $cd ) . '
            ' . $selector_data . ' 
        )';

        if ( self::truthy( $repeater ) ) {
            $layout .= '$' . self::ident( $repeater ) . '->' . ( self::loose_eq( self::g( $item, 'responsive' ), true ) ? 'add_responsive_control' : 'add_group_control' ) . '(
                ' . $layout_array . '
            );
';
        } else {
            $layout .= '$this->' . ( self::loose_eq( self::g( $item, 'responsive' ), true ) ? 'add_responsive_control' : 'add_group_control' ) . '(
                ' . $layout_array . '
            );
';
        }
    } elseif ( 'textshadow' === $type ) {
        $selector_data = "";
        if ( ! self::loose_eq( self::g( $item, 'selector' ), '' ) ) {
            $selector_data .= "'selector' => '{{WRAPPER}} " . self::esc_sq( self::g( $item, 'selector' ) ) . "',";
        }
        $layout_array = "
        Group_Control_Text_Shadow::get_type(),
            array(
				'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',
                " . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . '
                ' . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . '
                ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
                ' . $this->condition_function( $item, $cd ) . '
				' . $selector_data . '
			)';

        if ( self::truthy( $repeater ) ) {
            $layout .= '$' . self::ident( $repeater ) . '->' . ( self::loose_eq( self::g( $item, 'responsive' ), true ) ? 'add_responsive_control' : 'add_group_control' ) . '(
                    ' . $layout_array . '
                );
';
        } else {
            $layout .= '$this->' . ( self::loose_eq( self::g( $item, 'responsive' ), true ) ? 'add_responsive_control' : 'add_group_control' ) . '(
                    ' . $layout_array . '
                );
';
        }
    } elseif ( 'color' === $type ) {
        $selector_data = '';
        $name = '';
        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }

        if ( ! self::loose_eq( self::g( $item, 'selectors' ), '' ) ) {
            $selector_data .= "'selectors' => array(";
            $selector_data .= "'{{WRAPPER}} " . self::esc_sq( self::g( $item, 'selectors' ) ) . "' => '" . self::esc_sq( self::g( $item, 'selector_value' ) ) . ": {{VALUE}}',";
            $selector_data .= '),';
        }

        $layout_array = 'array(
            ' . $name . '
            ' . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . "
            'type' =>  Controls_Manager::COLOR,
            " . ( self::strict_eq( self::g( $item, 'showLable' ), true ) ? '' : "'show_label' => " . self::code( self::g( $item, 'showLable' ) ) . ',' ) . '
            ' . ( self::strict_eq( self::g( $item, 'lableBlock' ), false ) ? '' : "'label_block' => " . self::code( self::g( $item, 'lableBlock' ) ) . ',' ) . '                
            ' . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'defaultValue' ) ) ? "'default' => '" . self::q( self::g( $item, 'defaultValue' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'description' ) ) ? "'description' => esc_html__( '" . self::q( self::g( $item, 'description' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . "
            'alpha' => " . self::code( self::g( $item, 'alpha' ) ) . ',
            ' . ( self::strict_eq( self::g( $item, 'global' ), true ) ? "'global' => array(
                'active' => " . self::code( self::g( $item, 'global' ) ) . ',
            ),' : '' ) . '
            ' . $this->condition_function( $item, $cd ) . '
            ' . $selector_data . '
        )';

        $layout .= $this->wrap_control( $item, $repeater, $layout_array );
    } elseif ( 'cssfilter' === $type ) {
        $selector_data = '';

        if ( ! self::loose_eq( self::g( $item, 'selector' ), '' ) ) {
            $selector_data .= "'selector' => '{{WRAPPER}} " . self::esc_sq( self::g( $item, 'selector' ) ) . "',";
        }
        $layout_array = '
			\\Elementor\\Group_Control_Css_Filter::get_type(),
			array(
				\'name\' => \'' . self::esc_sq( self::g( $item, 'name' ) ) . "',
                " . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
                ' . $this->condition_function( $item, $cd ) . '
				' . $selector_data . '
			)';
        if ( self::truthy( $repeater ) ) {
            $layout .= '$' . self::ident( $repeater ) . '->' . ( self::loose_eq( self::g( $item, 'responsive' ), true ) ? 'add_responsive_control' : 'add_group_control' ) . '(
                ' . $layout_array . '
            );
';
        } else {
            $layout .= '$this->' . ( self::loose_eq( self::g( $item, 'responsive' ), true ) ? 'add_responsive_control' : 'add_group_control' ) . '(
                ' . $layout_array . '
            );
';
        }
    } elseif ( 'hidden' === $type ) {
        $name = '';
        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }

        $layout_array = 'array(
            ' . $name . '
            ' . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . "
            'type' => Controls_Manager::HIDDEN,
            " . ( self::truthy( self::g( $item, 'defaultValue' ) ) ? "'default' => '" . self::q( self::g( $item, 'defaultValue' ) ) . "'," : '' ) . '
        )';

        $layout .= $this->wrap_control( $item, $repeater, $layout_array );

    } elseif ( 'media' === $type ) {
        $name = '';
        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }

        $layout_array = 'array(
            ' . $name . '
            ' . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . "
            'type' => Controls_Manager::MEDIA,
            " . ( ! self::loose_eq( self::g( $item, 'ai_support' ), true ) ? "'ai'   => [ 'active' => false ]," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'description' ) ) ? "'description' => esc_html__( '" . self::q( self::g( $item, 'description' ) ) . "', 'wdesignkit' )," : '' ) . "
            'default' => array(
                'url' => " . ( self::truthy( self::g( $item, 'defaultValue' ) ) ? "'" . self::esc_sq( self::g( $item, 'defaultValue' ) ) . "'" : '\\Elementor\\Utils::get_placeholder_image_src()' ) . ',
            ),
            ' . ( self::strict_eq( self::g( $item, 'showLable' ), true ) ? '' : "'show_label' => " . self::code( self::g( $item, 'showLable' ) ) . ',' ) . '
            ' . ( self::strict_eq( self::g( $item, 'lableBlock' ), false ) ? '' : "'label_block' => " . self::code( self::g( $item, 'lableBlock' ) ) . ',' ) . '
            ' . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . "
            'media_types' => array(" . self::code_list( self::g( $item, 'media_types' ) ) . '),
           ' . ( self::strict_eq( self::g( $item, 'dynamic' ), true ) ? "'dynamic' => array(
                'active' => " . self::code( self::g( $item, 'dynamic' ) ) . ',
            ),' : '' ) . '
            ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
            ' . $this->condition_function( $item, $cd ) . '
        )';

        $layout .= $this->wrap_control( $item, $repeater, $layout_array );
    } elseif ( 'typography' === $type ) {
        $selector_data = '';

        if ( ! self::loose_eq( self::g( $item, 'selector' ), '' ) ) {
            $selector_data .= "'selector' => '{{WRAPPER}} " . self::esc_sq( self::g( $item, 'selector' ) ) . "',";
        }

        $layout_array = "
            Group_Control_Typography::get_type(),
			array(
				'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',
                " . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . '
                ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
                ' . $this->condition_function( $item, $cd ) . '
                ' . $selector_data . '
			)';

        if ( self::truthy( $repeater ) ) {
            $layout .= '$' . self::ident( $repeater ) . '->' . ( self::loose_eq( self::g( $item, 'responsive' ), true ) ? 'add_responsive_control' : 'add_group_control' ) . '(
                ' . $layout_array . '
            );
';
        } else {
            $layout .= '$this->' . ( self::loose_eq( self::g( $item, 'responsive' ), true ) ? 'add_responsive_control' : 'add_group_control' ) . '(
                ' . $layout_array . '
            );
';
        }
    } elseif ( 'heading' === $type ) {
        $name = '';
        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }

        $layout_array = 'array(
            ' . $name . '
            ' . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . "
            'type' => Controls_Manager::HEADING,
            " . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
            ' . $this->condition_function( $item, $cd ) . '
        )';

        $layout .= $this->wrap_control( $item, $repeater, $layout_array );
    } elseif ( 'divider' === $type ) {
        $name = '';
        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }

        $layout_array = 'array(
            ' . $name . "
            'type' => Controls_Manager::DIVIDER,
        )";

        $layout .= $this->wrap_control( $item, $repeater, $layout_array );
    } elseif ( 'rawhtml' === $type ) {
        $name = '';
        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }

        $layout_array = 'array(
            ' . $name . '
            ' . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . "
            'type' => Controls_Manager::RAW_HTML,
            " . ( self::truthy( self::g( $item, 'description' ) ) ? "'description' => esc_html__( '" . self::q( self::g( $item, 'description' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'defaultValue' ) ) ? "'raw' => wp_kses_post( '" . self::q( self::g( $item, 'defaultValue' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . ( self::strict_eq( self::g( $item, 'showLable' ), true ) ? '' : "'show_label' => " . self::code( self::g( $item, 'showLable' ) ) . ',' ) . '
            ' . ( self::strict_eq( self::g( $item, 'lableBlock' ), false ) ? '' : "'label_block' => " . self::code( self::g( $item, 'lableBlock' ) ) . ',' ) . '
            ' . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
            ' . $this->condition_function( $item, $cd ) . '
        )';

        $layout .= $this->wrap_control( $item, $repeater, $layout_array );
    } elseif ( 'iconscontrol' === $type ) {
        $name = '';
        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }

        $layout_array = 'array(
            ' . $name . '
            ' . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . "
            'type' => Controls_Manager::ICONS,
            'fa4compatibility' => 'icon',
            " . ( self::truthy( self::g( $item, 'description' ) ) ? "'description' => esc_html__( '" . self::q( self::g( $item, 'description' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . ( self::strict_eq( self::g( $item, 'showLable' ), true ) ? '' : "'show_label' => " . self::code( self::g( $item, 'showLable' ) ) . ',' ) . '
            ' . ( self::strict_eq( self::g( $item, 'lableBlock' ), false ) ? '' : "'label_block' => " . self::code( self::g( $item, 'lableBlock' ) ) . ',' ) . '
            ' . ( self::truthy( self::g( $item, 'skin' ) ) ? "'skin' => '" . self::esc_sq( self::g( $item, 'skin' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'exclude_inline_options' ) ) ? "'exclude_inline_options' => array('" . self::esc_sq( self::g( $item, 'exclude_inline_options' ) ) . "')," : '' ) . '
            ' . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'defaultValue' ) ) ? "'default' => array(
                'value' => '" . self::q( self::g( $item, 'defaultValue' ) ) . "',
                'library' => 'fa-solid',
            )," : '' ) . '
            ' . $this->condition_function( $item, $cd ) . '
        )';

        $layout .= $this->wrap_control( $item, $repeater, $layout_array );
    } elseif ( 'slider' === $type ) {
        $selector_data = '';
        $size_units = '';
        $range = '';
        $default_value = '';
        $name = '';
        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }
        if ( ( ! self::loose_eq( self::g( $item, 'size_units' ), '' ) && ! self::loose_eq( self::g( $item, 'size_units' ), self::UNDEF ) ) ) {
            foreach ( self::as_list( self::g( $item, 'size_units' ) ) as $unit ) {
                if ( self::loose_eq( self::g( $unit, 'checked' ), true ) ) {
                    $size_units .= '"' . self::esc_dq( self::g( $unit, 'type' ) ) . '",';
                    $range .= "'" . self::esc_sq( self::g( $unit, 'type' ) ) . "' => array(
						'min' => " . ( ( self::truthy( self::g( $unit, 'min' ) ) || self::strict_eq( self::g( $unit, 'min' ), 0 ) ) ? self::code( self::g( $unit, 'min' ) ) : '0' ) . ",
						'max' => " . ( ( self::truthy( self::g( $unit, 'max' ) ) || self::strict_eq( self::g( $unit, 'max' ), 0 ) ) ? self::code( self::g( $unit, 'max' ) ) : '1000' ) . ",
						'step' => " . ( ( self::truthy( self::g( $unit, 'step' ) ) || self::strict_eq( self::g( $unit, 'step' ), 0 ) ) ? self::code( self::g( $unit, 'step' ) ) : '1' ) . ',
					),';
                }
            }
            if ( ( self::truthy( $size_units ) && self::truthy( $range ) ) ) {
                $size_units = "'size_units' => array( " . $size_units . ' ),';
                $range = "'range' => array(" . $range . '),';
            } else {
                $size_units = '';
                $range = '';
            }

        }
        if ( ( ! self::loose_eq( self::g( $item, 'slider_defaultValue' ), '' ) && ! self::loose_eq( self::g( $item, 'slider_defaultValue' ), self::UNDEF ) ) ) {
            if ( self::truthy( $size_units ) ) {
                $default_value .= "array(
                                    'unit' => '" . self::esc_sq( self::g( $item, 'slider_defaultValue', 0 ) ) . "',
                                    'size' => " . ( self::truthy( self::g( $item, 'slider_defaultValue', 1 ) ) ? self::code( self::g( $item, 'slider_defaultValue', 1 ) ) : "''" ) . ',
                                )';
            } else {
                $default_value .= "array(
                                    'size' => " . ( self::truthy( self::g( $item, 'slider_defaultValue', 1 ) ) ? self::code( self::g( $item, 'slider_defaultValue', 1 ) ) : "''" ) . ',
                                )';

            }
        }
        if ( ! self::loose_eq( self::g( $item, 'selectors' ), '' ) ) {
            $selector_data .= "'selectors' => array(";
            if ( ( ( self::truthy( $item ) && self::loose_eq( self::g( $item, 'show_unit' ), true ) ) && self::truthy( $size_units ) ) ) {
                $selector_data .= "'{{WRAPPER}} " . self::esc_sq( self::g( $item, 'selectors' ) ) . "' => '" . self::esc_sq( self::g( $item, 'selector_value' ) ) . ": {{SIZE}}{{UNIT}};',)";
            } else {
                $selector_data .= "'{{WRAPPER}} " . self::esc_sq( self::g( $item, 'selectors' ) ) . "' => '" . self::esc_sq( self::g( $item, 'selector_value' ) ) . ": {{SIZE}};',)";
            }

        }

        $layout_array = 'array(
            ' . $name . '
            ' . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . "
            'type' => Controls_Manager::SLIDER,
            " . $size_units . '
            ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'description' ) ) ? "'description' => esc_html__( '" . self::q( self::g( $item, 'description' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . $range . '
            ' . ( self::truthy( $default_value ) ? "'default' => " . $default_value . ',' : '' ) . '
            ' . ( self::loose_eq( self::g( $item, 'responsive' ), true ) ? "'tablet_default' => " . $default_value . ",
                'mobile_default' => " . $default_value . ",
                'widescreen_default' => " . $default_value . ',' : '' ) . '
            ' . ( self::strict_eq( self::g( $item, 'showLable' ), true ) ? '' : "'show_label' => " . self::code( self::g( $item, 'showLable' ) ) . ',' ) . '
            ' . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . "
            'render_type' => 'ui',
           " . ( self::strict_eq( self::g( $item, 'dynamic' ), true ) ? "'dynamic' => array(
                'active' => " . self::code( self::g( $item, 'dynamic' ) ) . ',
            ),' : '' ) . '
            ' . $this->condition_function( $item, $cd ) . '
            ' . $selector_data . '
        )';

        $layout .= $this->wrap_control( $item, $repeater, $layout_array );

    } elseif ( 'select' === $type ) {
        $options = self::g( $item, 'options' );
        $opt     = '';
        $name = '';
        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }

        foreach ( self::as_list( $options ) as $data ) {
            $opt .= "'" . self::esc_sq( self::g( $data, 'value' ) ) . "'  => esc_html__( '" . self::esc_sq( self::g( $data, 'lable' ) ) . "', 'wdesignkit' ),";
        }

        $layout_array = 'array(
            ' . $name . '
            ' . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . "
            'type' => Controls_Manager::SELECT,
            " . ( self::strict_eq( self::g( $item, 'showLable' ), true ) ? '' : "'show_label' => " . self::code( self::g( $item, 'showLable' ) ) . ',' ) . '
            ' . ( self::strict_eq( self::g( $item, 'lableBlock' ), false ) ? '' : "'label_block' => " . self::code( self::g( $item, 'lableBlock' ) ) . ',' ) . '
            ' . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'description' ) ) ? "'description' => esc_html__( '" . self::q( self::g( $item, 'description' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'select_defaultValue', 0 ) ) ? "'default' => '" . self::q( self::g( $item, 'select_defaultValue', 0 ) ) . "'," : '' ) . '
            ' . $this->condition_function( $item, $cd ) . '
            ' . ( self::truthy( $select_opt ) ? "'options' => " . $select_opt . ',' : "'options' => array( " . $opt . ' ),' ) . '
        )';

        $layout .= $this->wrap_control( $item, $repeater, $layout_array );

    } elseif ( 'selecttemplate' === $type ) {
        $opt = '';
        $name = '';
        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }

        $layout_array = 'array(
            ' . $name . '
            ' . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . "
            'type' => Controls_Manager::SELECT,
            " . ( self::strict_eq( self::g( $item, 'showLable' ), true ) ? '' : "'show_label' => " . self::code( self::g( $item, 'showLable' ) ) . ',' ) . '
            ' . ( self::strict_eq( self::g( $item, 'lableBlock' ), false ) ? '' : "'label_block' => " . self::code( self::g( $item, 'lableBlock' ) ) . ',' ) . '
            ' . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'description' ) ) ? "'description' => esc_html__( '" . self::q( self::g( $item, 'description' ) ) . "', 'wdesignkit' )," : '' ) . "
            'default' => '0',
            " . $this->condition_function( $item, $cd ) . "
            'options' => Wdkit_Wb_Elementor_Controller::wdkit_get_templates(),
        )";

        $layout .= $this->wrap_control( $item, $repeater, $layout_array );

    } elseif ( 'select2' === $type ) {
        $options = self::g( $item, 'options' );
        $opt     = '';
        $name = '';
        $d_val = array();
        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }
        foreach ( self::as_list( $options ) as $data ) {
            $opt .= "'" . self::q( self::g( $data, 'value' ) ) . "'  => esc_html__( '" . self::q( self::g( $data, 'lable' ) ) . "', 'wdesignkit' ),";
        }

        if ( ( self::truthy( $item ) && self::truthy( self::g( $item, 'select2_defaultValue' ) ) ) ) {
            foreach ( self::as_list( self::g( $item, 'select2_defaultValue' ) ) as $data ) {
                $d_val[] = "'" . self::q( self::g( $data, 'value' ) ) . "'";
            }
        }

        $layout_array = 'array(
            ' . $name . '
            ' . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . "
            'type' => Controls_Manager::SELECT2,
            " . ( self::truthy( self::g( $item, 'description' ) ) ? "'description' => esc_html__( '" . self::q( self::g( $item, 'description' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . ( self::strict_eq( self::g( $item, 'showLable' ), true ) ? '' : "'show_label' => " . self::code( self::g( $item, 'showLable' ) ) . ',' ) . '
            ' . ( self::strict_eq( self::g( $item, 'lableBlock' ), false ) ? '' : "'label_block' => " . self::code( self::g( $item, 'lableBlock' ) ) . ',' ) . '
            ' . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . "
            'default' => array(" . implode( ',', $d_val ) . '),
            ' . ( self::strict_eq( self::g( $item, 'multiple' ), true ) ? "'multiple' => " . self::code( self::g( $item, 'multiple' ) ) . ',' : '' ) . '
            ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . "

            'options' => array( " . $opt . ' ),
            ' . $this->condition_function( $item, $cd ) . '
        )';


        $layout .= $this->wrap_control( $item, $repeater, $layout_array );
    } elseif ( 'textarea' === $type ) {
        $name = '';
        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }
        $layout_array = 'array(
            ' . $name . "
            'type' => Controls_Manager::TEXTAREA,
            " . ( ! self::loose_eq( self::g( $item, 'ai_support' ), true ) ? "'ai'   => [ 'active' => false ]," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'description' ) ) ? "'description' => esc_html__( '" . self::q( self::g( $item, 'description' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . ( self::strict_eq( self::g( $item, 'showLable' ), true ) ? '' : "'show_label' => " . self::code( self::g( $item, 'showLable' ) ) . ',' ) . '
            ' . ( self::strict_eq( self::g( $item, 'lableBlock' ), false ) ? '' : "'label_block' => " . self::code( self::g( $item, 'lableBlock' ) ) . ',' ) . '
            ' . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . "
            'rows' => '" . self::esc_sq( self::g( $item, 'rows' ) ) . "',
            " . ( self::truthy( self::g( $item, 'placeHolder' ) ) ? "'placeholder' => esc_html__( '" . self::q( self::g( $item, 'placeHolder' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'defaultValue' ) ) ? "'default' => esc_html__( '" . self::q( self::g( $item, 'defaultValue' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
            ' . ( self::strict_eq( self::g( $item, 'dynamic' ), true ) ? "'dynamic' => array(
                'active' => " . self::code( self::g( $item, 'dynamic' ) ) . ',
            ),' : '' ) . '
            ' . $this->condition_function( $item, $cd ) . '
        )';

        $layout .= $this->wrap_control( $item, $repeater, $layout_array );
    } elseif ( 'switcher' === $type ) {
        $name = '';
        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }
        $layout_array = 'array(
            ' . $name . '
            ' . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . "
            'type' => Controls_Manager::SWITCHER,
            'label_on' => esc_html__( '" . self::q( self::g( $item, 'label_on' ) ) . "', 'wdesignkit' ),
            'label_off' => esc_html__( '" . self::q( self::g( $item, 'label_off' ) ) . "', 'wdesignkit' ),
            " . ( self::truthy( self::g( $item, 'description' ) ) ? "'description' => esc_html__( '" . self::esc_sq( self::g( $item, 'description' ) ) . "', 'wdesignkit' )," : '' ) . "
            'return_value' => '" . self::q( self::g( $item, 'return_value' ) ) . "',
            'default' => '" . ( self::loose_eq( self::g( $item, 'defaultValue' ), true ) ? self::esc_sq( self::g( $item, 'return_value' ) ) : '' ) . "',
            " . ( self::strict_eq( self::g( $item, 'showLable' ), true ) ? '' : "'show_label' => " . self::code( self::g( $item, 'showLable' ) ) . ',' ) . "
            'label_block' => false,
            " . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
            ' . $this->condition_function( $item, $cd ) . '
        )';

        $layout .= $this->wrap_control( $item, $repeater, $layout_array );
    } elseif ( 'headingtags' === $type ) {
        $options = array();
        foreach ( array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ) as $tag ) {
            $options[] = array(
                'value' => $tag,
                'lable' => strtoupper( $tag ),
            );
        }
        $opt = '';
        $name = '';
        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }
        foreach ( self::as_list( $options ) as $data ) {
            $opt .= "'" . self::esc_sq( self::g( $data, 'value' ) ) . "'  => esc_html__( '" . self::esc_sq( self::g( $data, 'lable' ) ) . "', 'wdesignkit' ),";
        }
        $layout_array = 'array(
            ' . $name . '
            ' . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . "
            'type' => Controls_Manager::SELECT,
            " . ( self::strict_eq( self::g( $item, 'showLable' ), true ) ? '' : "'show_label' => " . self::code( self::g( $item, 'showLable' ) ) . ',' ) . '
            ' . ( self::strict_eq( self::g( $item, 'lableBlock' ), false ) ? '' : "'label_block' => " . self::code( self::g( $item, 'lableBlock' ) ) . ',' ) . '
            ' . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'description' ) ) ? "'description' => esc_html__( '" . self::q( self::g( $item, 'description' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'select_defaultValue', 0 ) ) ? "'default' => '" . self::q( self::g( $item, 'select_defaultValue', 0 ) ) . "'," : '' ) . '
            ' . $this->condition_function( $item, $cd ) . "
            'options' => array( " . $opt . ' ),
        )';
        $layout .= $this->wrap_control( $item, $repeater, $layout_array );
    } elseif ( 'url' === $type ) {
        $name = '';
        $options_array = '';
        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }

        if ( ( ( self::truthy( self::g( $item, 'url_options' ) ) && self::loose_eq( self::g( $item, 'url_options' ), true ) ) && self::truthy( self::g( $item, 'url_options_array' ) ) ) ) {
            $options_array .= 'array(';
            foreach ( self::as_list( self::g( $item, 'url_options_array' ) ) as $options ) {
                $options_array .= "'" . self::esc_sq( $options ) . "',";
            }
            $options_array .= ')';
        } else {
            $options_array = 'false';
        }
        $layout_array = 'array(
            ' . $name . '
            ' . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . "
            'type' => Controls_Manager::URL,
            " . ( self::truthy( self::g( $item, 'description' ) ) ? "'description' => esc_html__( '" . self::q( self::g( $item, 'description' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'placeHolder' ) ) ? "'placeholder' => esc_html__( '" . self::q( self::g( $item, 'placeHolder' ) ) . "', 'wdesignkit' )," : '' ) . "
            'options' => " . $options_array . ",
            'default' => array(
                'url' => '" . self::esc_sq( self::g( $item, 'defaultValue' ) ) . "',
                'is_external' => " . self::code( self::g( $item, 'is_external' ) ) . ",
                'nofollow' => " . self::code( self::g( $item, 'nofollow' ) ) . ",
                'custom_attributes' => '" . self::esc_sq( self::g( $item, 'custom_attributes' ) ) . "',
            ),
            " . ( self::strict_eq( self::g( $item, 'showLable' ), true ) ? '' : "'show_label' => " . self::code( self::g( $item, 'showLable' ) ) . ',' ) . '
            ' . ( self::strict_eq( self::g( $item, 'lableBlock' ), false ) ? '' : "'label_block' => " . self::code( self::g( $item, 'lableBlock' ) ) . ',' ) . '
            ' . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
            ' . ( self::strict_eq( self::g( $item, 'dynamic' ), true ) ? "'dynamic' => array(
                'active' => " . self::code( self::g( $item, 'dynamic' ) ) . ',
            ),' : '' ) . '
            ' . $this->condition_function( $item, $cd ) . '
        )';

        $layout .= $this->wrap_control( $item, $repeater, $layout_array );
    } elseif ( 'alert' === $type ) {

        $name = '';
        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }

        $layout_array = 'array(
            ' . $name . '
            ' . ( self::truthy( self::g( $item, 'lable' ) ) ? "'heading' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . "
            'type' => Controls_Manager::ALERT,
            " . ( self::truthy( self::g( $item, 'description' ) ) ? "'content' => esc_html__( '" . self::q( self::g( $item, 'description' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . "
            'alert_type' => '" . self::esc_sq( self::g( $item, 'alert_type' ) ) . "',
            " . $this->condition_function( $item, $cd ) . '
        )';

        $layout .= $this->wrap_control( $item, $repeater, $layout_array, true );
    } elseif ( 'notice' === $type ) {

        $name = '';
        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }

        $layout_array = 'array(
        ' . $name . '
        ' . ( self::truthy( self::g( $item, 'lable' ) ) ? "'heading' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . "
        'type' => Controls_Manager::NOTICE,
        " . ( self::truthy( self::g( $item, 'description' ) ) ? "'content' => esc_html__( '" . self::q( self::g( $item, 'description' ) ) . "', 'wdesignkit' )," : '' ) . "
        'notice_type' => '" . self::esc_sq( self::g( $item, 'notice_type' ) ) . "',
        'dismissible' => " . self::code( self::g( $item, 'dismissible' ) ) . ',  
        ' . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . '
        ' . $this->condition_function( $item, $cd ) . '
    )';

        $layout .= $this->wrap_control( $item, $repeater, $layout_array, true );
    } elseif ( 'deprecatednotice' === $type ) {

        $name = '';
        if ( '' === $repeater ) {
            $name = "'name' => '" . self::esc_sq( self::g( $item, 'name' ) ) . "',";
        }

        $layout_array = 'array(
        ' . $name . '
        ' . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . '
        ' . ( self::truthy( self::g( $item, 'description' ) ) ? "'content' => esc_html__( '" . self::q( self::g( $item, 'description' ) ) . '\', \'wdesignkit\' ).\' <a href="">\' . esc_html__( \'Learn more\', \'textdomain\' ) . \'</a>\',' : '' ) . "
        'type' => Controls_Manager::DEPRECATED_NOTICE,
        " . ( self::strict_eq( self::g( $item, 'showLable' ), true ) ? '' : "'show_label' => " . self::code( self::g( $item, 'showLable' ) ) . ',' ) . '
        ' . ( self::strict_eq( self::g( $item, 'lableBlock' ), false ) ? '' : "'label_block' => " . self::code( self::g( $item, 'lableBlock' ) ) . ',' ) . "
        'widget' => '" . self::q( self::g( $item, 'deprecatedValue', 0, 'Widget' ) ) . "',
        'since' => '" . self::q( self::g( $item, 'deprecatedValue', 1, 'Since' ) ) . "',
        'last' => '" . self::q( self::g( $item, 'deprecatedValue', 2, 'Last' ) ) . "',
        'plugin' => '" . self::q( self::g( $item, 'deprecatedValue', 3, 'Plugin' ) ) . "',
        'replacement' => '" . self::q( self::g( $item, 'deprecatedValue', 4, 'Replacement' ) ) . "',
        " . $this->condition_function( $item, $cd ) . '
    )';

        $layout .= $this->wrap_control( $item, $repeater, $layout_array, true );
    } elseif ( 'cpt' === $type ) {

        $feilds = '';

        if ( count( self::as_list( self::g( $item, 'fields' ) ) ) > 0 ) {
            foreach ( self::as_list( self::g( $item, 'fields' ) ) as $cpt_con ) {
                if ( ! self::loose_eq( self::g( $cpt_con, 'name' ), self::add( 'post_type_', self::g( $item, 'unique_id' ) ) ) ) {
                    if ( self::loose_eq( self::g( $cpt_con, 'name' ), self::add( 'order_by_', self::g( $item, 'unique_id' ) ) ) ) {
                        $feilds .= $this->elementer_data( $cpt_con, $repeater, '$this->set_options("order_by")' );
                    } else {
                        $feilds .= $this->elementer_data( $cpt_con );
                    }
                }
            }
        }

        $layout_array = 'array(
            ' . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . '
            \'type\' => Controls_Manager::SELECT,
            \'options\' => $this->set_options("post_list"),
            \'default\' => \'post\',
            ' . ( self::strict_eq( self::g( $item, 'showLable' ), true ) ? '' : "'show_label' => " . self::code( self::g( $item, 'showLable' ) ) . ',' ) . '
            ' . ( self::strict_eq( self::g( $item, 'lableBlock' ), false ) ? '' : "'label_block' => " . self::code( self::g( $item, 'lableBlock' ) ) . ',' ) . '
            ' . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
            ' . ( self::truthy( self::g( $item, 'description' ) ) ? "'description' => esc_html__( '" . self::q( self::g( $item, 'description' ) ) . "', 'wdesignkit' )," : '' ) . '
            ' . $this->condition_function( $item, $cd ) . '
        )';

        $layout .= '$this->' . ( self::loose_eq( self::g( $item, 'responsive' ), true ) ? 'add_responsive_control' : 'add_control' ) . "('post_type_" . self::esc_sq( self::g( $item, 'unique_id' ) ) . "',
            " . $layout_array . '
        );

        
        ' . $feilds;
    } elseif ( 'product_listing' === $type ) {

        $feilds = '';

        if ( count( self::as_list( self::g( $item, 'fields' ) ) ) > 0 ) {
            foreach ( self::as_list( self::g( $item, 'fields' ) ) as $cpt_con ) {
                if ( ! self::loose_eq( self::g( $cpt_con, 'name' ), self::add( 'post_type_', self::g( $item, 'unique_id' ) ) ) ) {
                    if ( self::loose_eq( self::g( $cpt_con, 'name' ), self::add( 'order_by_', self::g( $item, 'unique_id' ) ) ) ) {
                        $feilds .= $this->elementer_data( $cpt_con, $repeater, '$this->set_options("order_by")' );
                    } else {
                        $feilds .= $this->elementer_data( $cpt_con );
                    }
                }
            }
        }

        $layout .= $feilds;
    } elseif ( 'taxonomy' === $type ) {

        $feilds = '';

        if ( count( self::as_list( self::g( $item, 'fields' ) ) ) > 0 ) {
            foreach ( self::as_list( self::g( $item, 'fields' ) ) as $cpt_con ) {
                if ( self::loose_eq( self::g( $cpt_con, 'name' ), self::add( 'post_type_', self::g( $item, 'unique_id' ) ) ) ) {
                    $feilds .= $this->elementer_data( $cpt_con, $repeater, '$this->set_options("post_list")' );
                } else {
                    $feilds .= $this->elementer_data( $cpt_con );
                }
            }
        }

        $layout .= '
        $this->add_control(\'taxonomy_' . self::esc_sq( self::g( $item, 'unique_id' ) ) . "',
            array(
                " . ( self::truthy( self::g( $item, 'lable' ) ) ? "'label' => esc_html__( '" . self::q( self::g( $item, 'lable' ) ) . "', 'wdesignkit' )," : '' ) . "
                'type' => Controls_Manager::SELECT,
                'options' => get_taxonomies(),
                'default' => 'category',
                " . ( self::strict_eq( self::g( $item, 'showLable' ), true ) ? '' : "'show_label' => " . self::code( self::g( $item, 'showLable' ) ) . ',' ) . '
                ' . ( self::strict_eq( self::g( $item, 'lableBlock' ), false ) ? '' : "'label_block' => " . self::code( self::g( $item, 'lableBlock' ) ) . ',' ) . '
                ' . ( ! self::strict_eq( self::g( $item, 'separator' ), 'default' ) ? "'separator' => '" . self::esc_sq( self::g( $item, 'separator' ) ) . "'," : '' ) . '
                ' . ( self::truthy( self::g( $item, 'controlClass' ) ) ? "'classes' => '" . self::q( self::g( $item, 'controlClass' ) ) . "'," : '' ) . '
                ' . ( self::truthy( self::g( $item, 'description' ) ) ? "'description' => esc_html__( '" . self::q( self::g( $item, 'description' ) ) . "', 'wdesignkit' )," : '' ) . '
                ' . $this->condition_function( $item, $cd ) . '
            )
        );

        
        ' . $feilds;
    }

    return $layout;
}

		/* ------------------------------------------------------------------
		 * Small helpers used by the ported logic.
		 * ------------------------------------------------------------------ */

		/**
		 * A JavaScript array value as a PHP list ([] for anything else).
		 *
		 * @param mixed $value Value.
		 * @return array
		 */
		private static function as_list( $value ) {
			return self::is_list( $value ) ? $value : array();
		}

		/**
		 * JavaScript a + b.
		 *
		 * @param mixed $a Left.
		 * @param mixed $b Right.
		 * @return mixed
		 */
		private static function add( $a, $b ) {
			if ( is_string( $a ) || is_string( $b ) || is_array( $a ) || is_array( $b ) ) {
				return self::s( $a ) . self::s( $b );
			}
			$sum = self::to_number( $a ) + self::to_number( $b );
			return $sum;
		}

		/**
		 * label.charAt(0).toUpperCase() + label.slice(1).
		 *
		 * @param mixed $value Value.
		 * @return string
		 */
		private static function upper_first( $value ) {
			$chars = self::chars( self::s( $value ) );
			if ( ! $chars ) {
				return '';
			}
			$first = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $chars[0], 'UTF-8' ) : strtoupper( $chars[0] );
			return $first . implode( '', array_slice( $chars, 1 ) );
		}

		/**
		 * Default value of a field inside a repeater (RepeaterDefault( controller, 'elementor' )).
		 *
		 * @param array $controller Field.
		 * @return string
		 */
		private function repeater_default( $controller ) {
			$type = self::g( $controller, 'type' );
			$name = self::esc_sq( self::g( $controller, 'name' ) );
			$dv   = self::g( $controller, 'defaultValue' );

			switch ( $type ) {
				case 'select':
					return "'" . $name . "' => '" . self::q( self::g( $controller, 'select_defaultValue', 0 ) ) . "',\n";
				case 'choose':
					return "'" . $name . "' => '" . self::q( self::g( $controller, 'align_defaultValue' ) ) . "',\n";
				case 'select2':
					return '';
				case 'dimension':
				case 'slider':
					return "'" . $name . "' => '',\n";
				case 'selecttemplate':
					return "'" . $name . "' => '" . self::esc_sq( self::g( $controller, 's_template_defaultValue' ) ) . "',\n";
				case 'switcher':
					return "'" . $name . "' => " . ( self::truthy( self::rv( $dv ) ) ? self::code( $dv ) : 'false' ) . ",\n";
				case 'media':
					return "'" . $name . "' => '" . self::q( $dv ) . "', \n";
				case 'gallery':
					return "'" . $name . "' => array(\n                [\n                    'id'    => '',\n                    'url' => '" . self::q( $dv ) . "'\n                ]\n            ), \n";
				case 'headingtags':
					$d_val = self::truthy( self::rv( self::g( $controller, 'select_defaultValue', 0 ) ) ) ? self::q( self::g( $controller, 'select_defaultValue', 0 ) ) : '';
					return "'" . $name . "' => esc_html__('" . $d_val . "', '" . self::TEXTDOMAIN . "'), \n";
			}

			$d_val = self::truthy( self::rv( $dv ) ) ? self::q( $dv ) : '';
			if ( in_array( $type, array( 'text', 'textarea', 'number', 'headingtags', 'heading' ), true ) ) {
				return "'" . $name . "' => esc_html__('" . $d_val . "', '" . self::TEXTDOMAIN . "'), \n";
			}
			return "'" . $name . "' => '" . $d_val . "', \n";
		}

		/* ------------------------------------------------------------------
		 * Main build (port of Elementor_file_create in elementor_file.js).
		 * ------------------------------------------------------------------ */

		/**
		 * Build the files.
		 *
		 * @param array $widget Decoded json_file.
		 * @param array $args   Arguments.
		 * @return array|WP_Error
		 */
		private function build( array $widget, array $args ) {
			$this->widget = $widget;
			$this->args   = $args;
			$this->wd     = self::g( $widget, 'widget_data', 'widgetdata' );

			if ( ! is_array( $this->wd ) || ! is_string( self::g( $this->wd, 'name' ) ) ) {
				return new WP_Error( 'wdkit_invalid_widget', 'The widget definition has no widget data.' );
			}

			// Widgets written in the PHP editor need an add-on (WDesignKit Pro) to render them.
			$editor = self::g( $this->wd, 'editor' );
			if ( self::truthy( $editor ) && 'html' !== $editor ) {
				return new WP_Error( 'wdkit_php_widget', 'This widget uses the PHP Editor, which needs the WDesignKit Pro add-on.' );
			}
			$editor_data = self::g( $widget, 'Editor_data' );
			if ( is_array( $editor_data ) ) {
				foreach ( $editor_data as $key => $value ) {
					if ( ! in_array( $key, array( 'html', 'css', 'js' ), true ) && ( is_array( $value ) || '' !== trim( self::s( $value ) ) ) && null !== $value ) {
						return new WP_Error( 'wdkit_php_widget', 'This widget has editor content (' . sanitize_key( (string) $key ) . ') that only an add-on can render.' );
					}
				}
			}

			$card = self::g( $widget, 'section_data', 0 );
			if ( ! is_array( $card ) ) {
				return new WP_Error( 'wdkit_invalid_widget', 'The widget definition has no controls.' );
			}

			$this->data                    = $this->html_validation();
			$this->php_variable            = '';
			$this->repeater_variable       = array();
			$this->php_variable_validation = '';
			$this->loopvar                 = array();
			$this->controls_array          = array();
			$this->dynamic_controller      = array();
			$this->wdk_sanitizer           = false;

			$version   = self::s( $args['version'] );
			$script_id = $this->uid( 6 );
			$style_id  = $this->uid( 6 );

			$js_link  = array();
			$css_link = array();
			$links    = self::g( $widget, 'Editor_Link', 'links', 0 );
			if ( self::is_list( self::g( $links, 'js' ) ) && count( self::g( $links, 'js' ) ) > 0 ) {
				foreach ( self::g( $links, 'js' ) as $link ) {
					if ( self::truthy( $link ) ) {
						$js_link   = is_array( $js_link ) ? '' : $js_link;
						$js_link  .= "wp_enqueue_script( 'wdkit_ex_script_" . $this->uid( 6 ) . "', '" . self::esc_sq( $link ) . "', array(), '" . self::esc_sq( $version ) . '.' . $this->unique_number() . "', true );\n";
					}
				}
			}
			if ( self::is_list( self::g( $links, 'css' ) ) && count( self::g( $links, 'css' ) ) > 0 ) {
				foreach ( self::g( $links, 'css' ) as $link ) {
					if ( self::truthy( $link ) ) {
						$css_link  = is_array( $css_link ) ? '' : $css_link;
						$css_link .= "wp_enqueue_style( 'wd_css_ex_1_" . $this->uid( 6 ) . "', '" . self::esc_sq( $link ) . "', false, '" . self::esc_sq( $version ) . '.' . $this->unique_number() . "', 'all' );\n";
					}
				}
			}

			$layout_sections = self::as_list( self::g( $card, 'layout' ) );
			$style_sections  = self::as_list( self::g( $card, 'style' ) );

			foreach ( $layout_sections as $section ) {
				foreach ( self::as_list( self::g( $section, 'inner_sec' ) ) as $compo ) {
					$this->php_variable .= $this->controller_html_loop( $compo );
				}
			}

			foreach ( $this->loopvar as $loop ) {
				$this->check_loop( $loop['name'] );
			}

			$layout_data_elementor = '';
			foreach ( $layout_sections as $section ) {
				$layout_data_elementor .= "\$this->start_controls_section('" . self::esc_sq( self::g( $section, 'section' ) ) . "_tab_content',\n            [\n                'label' => esc_html__( '" . self::esc_sq( self::g( $section, 'section' ) ) . "', '" . self::TEXTDOMAIN . "' ),\n                'tab' => Controls_Manager::TAB_CONTENT,\n                " . $this->section_condition( $section ) . "\n            ]\n        );\n";
				foreach ( self::as_list( self::g( $section, 'inner_sec' ) ) as $compo ) {
					$this->note_dynamic( $compo );
					$layout_data_elementor .= $this->elementer_data( $compo );
				}
				$layout_data_elementor .= '$this->end_controls_section();';
			}

			$style_data_elementor = '';
			foreach ( $style_sections as $section ) {
				$style_data_elementor .= "\$this->start_controls_section(\n            '" . self::esc_sq( self::g( $section, 'section' ) ) . "_style_secdddtion',\n            [\n                'label' => esc_html__( '" . self::esc_sq( self::g( $section, 'section' ) ) . "', '" . self::TEXTDOMAIN . "' ),\n                'tab' => \\Elementor\\Controls_Manager::TAB_STYLE,\n                " . $this->section_condition( $section ) . "\n            ]\n        );\n";
				foreach ( self::as_list( self::g( $section, 'inner_sec' ) ) as $compo ) {
					$this->note_dynamic( $compo );
					$style_data_elementor .= $this->elementer_data( $compo );
				}
				$style_data_elementor .= '$this->end_controls_section();';
			}

			$this->php_variable_validation = str_replace( 'wdk_senitize_js', '$this->wdk_senitize_js', $this->php_variable_validation );
			$this->php_variable            = str_replace( 'wdk_senitize_js', '$this->wdk_senitize_js', $this->php_variable );

			$js            = self::g( $widget, 'Editor_data', 'js' );
			$js            = ( self::UNDEF === $js || null === $js ) ? '' : self::s( $js );
			$elementor_js  = '' !== $js ? "(function ($) {\n        \"use strict\";\n            var WidgetScrollSequenceHandler = function(\$scope, \$) { \n                let is_editable = elementorFrontend?.isEditMode();\n                " . $js . "  \n            };\t\n        \$(window).on('elementor/frontend/init', function () {\n          elementorFrontend.hooks.addAction('frontend/element_ready/wb-" . self::s( self::g( $this->wd, 'widget_id' ) ) . ".default', WidgetScrollSequenceHandler);\n        });\n    })(jQuery);" : '';
			$elementor_css = $this->css_validation();

			$php = $this->build_php(
				array(
					'version'               => $version,
					'plugin_url'            => self::s( $args['plugin_url'] ),
					'js_link'               => is_array( $js_link ) ? '' : $js_link,
					'has_js_link'           => ! is_array( $js_link ),
					'css_link'              => is_array( $css_link ) ? '' : $css_link,
					'has_css_link'          => ! is_array( $css_link ),
					'elementor_js'          => $elementor_js,
					'elementor_css'         => $elementor_css,
					'script_id'             => $script_id,
					'style_id'              => $style_id,
					'layout_data_elementor' => $layout_data_elementor,
					'style_data_elementor'  => $style_data_elementor,
				)
			);

			return array(
				'file_name'          => $this->name_validation( 'file' ),
				'folder_name'        => $this->name_validation( 'folder' ),
				'elementor_php_file' => $php,
				'elementor_js'       => $elementor_js,
				'elementor_css'      => $elementor_css,
			);
		}

		/**
		 * Remember dynamic listing controls (cpt, product_listing, taxonomy).
		 *
		 * @param array $compo Control.
		 */
		private function note_dynamic( $compo ) {
			$type = self::g( $compo, 'type' );
			if ( in_array( $type, array( 'cpt', 'product_listing', 'taxonomy' ), true ) && ! in_array( $type, $this->dynamic_controller, true ) ) {
				$this->dynamic_controller[] = $type;
			}
		}

		/**
		 * Section conditions (Condition_function in elementor_file.js).
		 *
		 * @param array $data Section.
		 * @return string
		 */
		private function section_condition( $data ) {
			$condition = '';
			$cd        = '';
			if ( self::loose_eq( self::g( $data, 'conditions' ), true ) ) {
				foreach ( self::as_list( self::g( $data, 'condition_value', 'values' ) ) as $cd_data ) {
					if ( ! self::loose_eq( self::g( $cd_data, 'name' ), '' ) && ! self::loose_eq( self::g( $cd_data, 'operator' ), '' ) ) {
						$cd .= "['name' => '" . self::esc_sq( self::g( $cd_data, 'name' ) ) . "', 'operator' => '" . self::esc_sq( self::g( $cd_data, 'operator' ) ) . "', 'value' => '" . self::esc_sq( self::g( $cd_data, 'value' ) ) . "'],\n";
					}
				}
				if ( '' !== $cd ) {
					$condition .= "'conditions' => array(\n                    'relation' => '" . self::esc_sq( self::g( $data, 'condition_value', 'relation' ) ) . "',\n                    'terms' => [" . $cd . "],\n                ),";
				}
			}
			return $condition;
		}

		/**
		 * Widget name, file name or folder name (Name_validation).
		 *
		 * @param string $type 'file', 'folder' or '' for the plain name.
		 * @return string
		 */
		private function name_validation( $type = '' ) {
			$name = self::js_trim( self::s( self::g( $this->wd, 'name' ) ) );
			$id   = self::s( self::g( $this->wd, 'widget_id' ) );
			if ( '' !== $type ) {
				// File and folder names become a path: no separators, traversal or control characters.
				$name = (string) preg_replace( '#[\\\\/:*?"<>|\x00-\x1F\x7F]|\.{2,}#', '', $name );
				$id   = (string) preg_replace( '/[^A-Za-z0-9_-]/', '', $id );
			}
			if ( 'file' === $type ) {
				return str_replace( ' ', '_', $name ) . '_' . $id;
			}
			if ( 'folder' === $type ) {
				return str_replace( ' ', '-', $name ) . '_' . $id;
			}
			return $name;
		}

		/**
		 * Parse the HTML template and prepare it for a single quoted PHP string (Html_validation).
		 *
		 * Backslashes are doubled as well as quotes, so nothing in the template can end the string.
		 *
		 * @return string
		 */
		private function html_validation() {
			$html = self::g( $this->widget, 'Editor_data', 'html' );
			$html = ( self::UNDEF === $html || null === $html ) ? '' : self::s( $html );
			$data = self::html_doc_string( $this->html_parse( $html ) );
			return str_replace( array( '\\', "'" ), array( '\\\\', "\\'" ), $data );
		}

		/**
		 * Outer HTML of every element carrying data-<name> (Get_loop_html). Re-serialises $this->data when found.
		 *
		 * @param mixed $name Loop control name.
		 * @return array|null
		 */
		private function get_loop_html( $name ) {
			$doc   = $this->html_parse( $this->data );
			$found = self::html_query_attr( $doc, 'data-' . self::s( $name ) );
			if ( ! $found ) {
				return null;
			}
			$this->data = self::html_doc_string( $doc );
			$html       = array();
			foreach ( $found as $node ) {
				$html[] = self::html_outer( $node );
			}
			return $html;
		}

		/**
		 * Scope the widget CSS (Css_validation).
		 *
		 * @return string
		 */
		private function css_validation() {
			$parent_class = self::s( self::g( $this->wd, 'widget_id' ) );
			$css          = self::g( $this->widget, 'Editor_data', 'css' );
			$css_data     = ( self::UNDEF === $css || null === $css ) ? '' : self::s( $css );
			$parent       = '.wkit-wb-Widget_' . $parent_class;

			$css_data = self::js_replace( $css_data, '{{parent-class}}', $parent, true );
			if ( true !== self::g( $this->wd, 'css_parent_node' ) && ! self::loose_eq( self::g( $this->wd, 'css_parent_node' ), true ) ) {
				return $css_data;
			}

			$final_css = '';
			foreach ( explode( '}', $css_data ) as $piece ) {
				$data = self::js_trim( $piece );
				if ( false !== strpos( $data, '{' ) ) {
					$first = (string) substr( $data, 0, 1 );
					if ( false !== strpos( $data, '@import' ) ) {
						$final_css .= $data . '}';
					} elseif ( '.' === $first ) {
						$data = self::js_replace( $data, '.', $parent . ' .' );
						if ( preg_match( '/,\s*\./u', $data ) && preg_match( '/,[^\n\r\x{2028}\x{2029}]*\{/u', $data ) ) {
							$data = (string) preg_replace_callback(
								'/,\s*\./u',
								function () use ( $parent ) {
									return ', ' . $parent . ' .';
								},
								$data
							);
						}
						$final_css .= $data . '}';
					} elseif ( preg_match( '/^[a-zA-Z]/', $data ) && 0 !== strpos( $data, 'body' ) ) {
						$data       = self::js_replace( $data, $first, $parent . ' ' . $first );
						$final_css .= $data . '}';
					} elseif ( '*' === $first ) {
						$data       = self::js_replace( $data, '*', $parent . ' ' );
						$final_css .= $data . '}';
					} elseif ( 0 === strpos( $data, 'body' ) ) {
						$data       = self::js_replace( $data, 'body', $parent . ' ' );
						$final_css .= $data . '}';
					} elseif ( false !== strpos( $data, '@media' ) ) {
						$media_brace  = strpos( $data, '{' );
						$media_inner  = self::js_trim( substr( $data, $media_brace + 1 ) );
						$media_scoped = 0 === strpos( $media_inner, $parent ) && ! preg_match( '/^[\w-]/', (string) substr( $media_inner, strlen( $parent ) ) );
						$media_joiner = preg_match( '/^[:[]/', $media_inner ) ? '' : ' ';
						$data         = substr( $data, 0, $media_brace ) . ' {  ' . ( $media_scoped ? $media_inner : $parent . $media_joiner . $media_inner );
						$final_css   .= $data . '}';
					} else {
						$final_css .= $data . '}';
					}
				} else {
					$final_css .= '}';
				}
			}
			return (string) substr( $final_css, 0, -1 );
		}

		/**
		 * Keywords list (Key_words).
		 *
		 * @return string
		 */
		private function key_words() {
			$words = self::g( $this->wd, 'key_words' );
			if ( ! self::truthy( $words ) ) {
				return "'WDesignKit'";
			}
			$out = array();
			foreach ( self::as_list( $words ) as $word ) {
				$out[] = "'" . self::esc_sq( $word ) . "'";
			}
			return implode( ',', $out );
		}

		/**
		 * PHP namespaces the used controls need (NameSpace).
		 *
		 * @return string
		 */
		private function name_space() {
			$out = '';
			foreach ( $this->controls_array as $type ) {
				if ( 'selecttemplate' === $type ) {
					$out .= 'use wdkit\wdkit_wbcontroller\Wdkit_Wb_Elementor_Controller;';
				}
			}
			return $out;
		}

		/**
		 * Wrap a render value in its sanitizer (handleSanitizeValue).
		 *
		 * Only known escaping / sanitizing functions are emitted; an unknown "custom" function name falls
		 * back to the built-in wdk_senitize_js() so the definition can never choose which function is called.
		 *
		 * @param array  $compo Control.
		 * @param string $data  PHP expression.
		 * @return string
		 */
		private function handle_sanitize_value( $compo, $data ) {
			$sanitize_value           = self::truthy( self::g( $compo, 'sanitizer_value' ) ) ? self::s( self::g( $compo, 'sanitizer_value' ) ) : '';
			$sanitizer_dropdown_value = self::truthy( self::g( $compo, 'sanitizer_dropdown_value' ) ) ? self::g( $compo, 'sanitizer_dropdown_value' ) : '';

			if ( ! self::truthy( $sanitizer_dropdown_value ) ) {
				$sanitize_value = 'wdk_senitize_js';
			}

			if ( 'none' === $sanitize_value || '' === $sanitize_value || '' === self::js_trim( $sanitize_value ) ) {
				return $data;
			}

			$allowed = array( 'wdk_senitize_js', 'esc_attr', 'esc_html', 'esc_url', 'esc_textarea', 'esc_js', 'esc_url_raw', 'wp_kses_post', 'sanitize_text_field', 'sanitize_textarea_field', 'sanitize_title', 'sanitize_key', 'sanitize_email', 'sanitize_hex_color', 'wp_strip_all_tags', 'absint', 'intval', 'floatval' );
			if ( ! in_array( $sanitize_value, $allowed, true ) ) {
				$sanitize_value = 'wdk_senitize_js';
			}

			if ( 'wdk_senitize_js' === $sanitize_value ) {
				$this->wdk_sanitizer = true;
				if ( in_array( self::g( $compo, 'type' ), array( 'media', 'gallery', 'url' ), true ) ) {
					return $sanitize_value . '(' . $data . ", 'url')";
				}
			}

			return $sanitize_value . '(' . $data . ')';
		}

		/**
		 * Read a repeater's item variables.
		 *
		 * @param mixed $repeater Repeater name.
		 * @return string
		 */
		private function rep_var( $repeater ) {
			$key = self::s( $repeater );
			return isset( $this->repeater_variable[ $key ] ) ? $this->repeater_variable[ $key ] : self::UNDEF;
		}

		/**
		 * Append code to a repeater's item variables.
		 *
		 * @param mixed  $repeater Repeater name.
		 * @param string $r_html   Code.
		 */
		private function rep_add( $repeater, $r_html ) {
			$current = $this->rep_var( $repeater );
			if ( self::truthy( $current ) ) {
				$r_html = $current . $r_html;
			}
			$this->repeater_variable[ self::s( $repeater ) ] = $r_html;
		}

		/**
		 * Replace every occurrence in the render HTML.
		 *
		 * The replacement is inserted literally with str_replace(). Field names and
		 * data reach $replacement as generated PHP fragments (for example
		 * "' . \$r_item['name'] . '"); a name containing a '$' sequence such as $'
		 * must never be reinterpreted as a String.replace() substitution, or the
		 * rest of the template would be emitted outside the quoted PHP string and
		 * run as code. For every legitimate (identifier) field name str_replace()
		 * produces the same output js_replace() did; it only neutralises the
		 * injection, so this is a drop-in, behaviour-preserving replacement.
		 *
		 * @param string $search      Search.
		 * @param string $replacement Replacement.
		 */
		private function data_replace_all( $search, $replacement ) {
			$this->data = str_replace( (string) $search, (string) $replacement, (string) $this->data );
		}

		/**
		 * PHP for a URL control's custom attributes (urlCustomAttributes).
		 *
		 * @param array  $compo Control.
		 * @param string $src   '$settings' or '$r_item'.
		 * @return string
		 */
		private function url_custom_attributes( $compo, $src ) {
			$v = self::ident( self::g( $compo, 'name' ) );
			$k = self::esc_sq( self::g( $compo, 'name' ) );
			return '$' . $v . '_custmAtr = !empty(' . $src . "['" . $k . "']) && !empty(" . $src . "['" . $k . "']['custom_attributes']) ? " . $src . "['" . $k . "']['custom_attributes'] : '';
                \$" . $v . "_atr = '';
        
                if( !empty( \$" . $v . '_custmAtr ) ){
                    $' . $v . '_custmAtr = trim( $' . $v . '_custmAtr, " " );
                    $' . $v . '_ct_list = explode( ",", $' . $v . "_custmAtr );

                    // Own loop variable names, so a repeater's outer loop key is not overwritten.
                    foreach ( \$" . $v . '_ct_list as $' . $v . '_ct_pair ) {
                        if( !empty( $' . $v . '_ct_pair ) ){
                            $ct_array = explode( "|", $' . $v . "_ct_pair, 2 );
                            \$ct_key   = preg_replace( '/[^a-zA-Z0-9_:.-]/', '', trim( \$ct_array[0] ) );

                            // Same rule as Elementor's own custom attributes: no event handlers, and no attribute that can carry a URL.
                            if ( '' !== \$ct_key && 0 !== strpos( strtoupper( \$ct_key ), 'ON' ) && ! in_array( strtoupper( \$ct_key ), array( 'HREF', 'SRC', 'SRCDOC', 'DATA', 'ACTION', 'FORMACTION', 'XLINK:HREF' ), true ) ) {
                                \$" . $v . "_atr .= ' ' . \$ct_key . '=\"' . esc_attr( isset( \$ct_array[1] ) ? trim( \$ct_array[1] ) : '' ) . '\"';
                            }
                        }
                    }
                }\n";
		}

		/**
		 * Render code for one control (Controller_html_loop).
		 *
		 * @param array $compo    Control.
		 * @param mixed $repeater Parent repeater name or undefined.
		 * @return string Always '' (kept for parity with the browser code).
		 */
		private function controller_html_loop( $compo, $repeater = self::UNDEF ) {
			$type = self::g( $compo, 'type' );
			$raw  = self::s( self::g( $compo, 'name' ) );
			$v    = self::ident( self::g( $compo, 'name' ) );
			$k    = self::esc_sq( self::g( $compo, 'name' ) );

			if ( ! in_array( $type, $this->controls_array, true ) ) {
				$this->controls_array[] = $type;
			}

			$settings = '';
			$nested   = ! self::is_undef( $repeater );

			if ( 'icon' === $type || 'iconscontrol' === $type ) {
				if ( self::js_search( $this->data, $raw ) >= 1 ) {
					$parent_class = self::g( $compo, 'parent_class' );
					$wrap         = ( self::truthy( $parent_class ) || self::is_undef( $parent_class ) || null === $parent_class ) ? "'<span class=\"tp-title-icon\">'.\$Icon.'</span>';" : '$Icon;';
					$src          = $nested ? '$r_item' : '$settings';
					$code         = '$' . $v . ' = "";
                        if(!empty(' . $src . "['" . $k . "']) && !empty(" . $src . "['" . $k . "']['value'])){
                            ob_start();
                                \\Elementor\\Icons_Manager::render_icon(" . $src . "['" . $k . "'],['aria-hidden'=>'true']);
                                \$Icon = ob_get_contents();
                            ob_end_clean();
                            \$" . $v . ' .= ' . $wrap . "\n                        };\n";
					if ( $nested ) {
						$this->rep_add( $repeater, $code );
					} else {
						$this->php_variable_validation .= $code;
					}
					$this->data_replace_all( '{{' . $raw . '}}', "'.$" . $v . ".'" );
				}
			} elseif ( in_array( $type, array( 'text', 'textarea', 'select', 'choose', 'wysiwyg', 'rawhtml' ), true ) ) {
				if ( $nested ) {
					$this->data_replace_all( '{{' . $raw . '}}', "' . " . $this->handle_sanitize_value( $compo, "\$r_item['" . $k . "']" ) . " . '" );
				} else {
					$this->php_variable_validation .= '$' . $v . " = !empty(\$settings['" . $k . "']) ? " . $this->handle_sanitize_value( $compo, "\$settings['" . $k . "']" ) . " : '';\n";
					$this->data_replace_all( '{{' . $raw . '}}', "'.$" . $v . ".'" );
				}
			} elseif ( 'media' === $type ) {
				if ( self::js_search( $this->data, $raw ) >= 1 ) {
					if ( $nested ) {
						$this->rep_add( $repeater, '$' . $v . " = !empty(\$r_item['" . $k . "']['url']) ? " . $this->handle_sanitize_value( $compo, "\$r_item['" . $k . "']['url']" ) . " : '';\n" );
					} else {
						$this->php_variable_validation .= '$' . $v . " = !empty(\$settings['" . $k . "']['url']) ? " . $this->handle_sanitize_value( $compo, "\$settings['" . $k . "']['url']" ) . " : '';\n";
					}
					$this->data_replace_all( '{{' . $raw . '}}', "'.$" . $v . ".'" );
				}
			} elseif ( 'repeater' === $type ) {
				$this->loopvar[] = array(
					'type'     => $type,
					'name'     => self::g( $compo, 'name' ),
					'repeater' => $repeater,
				);
				$html = $this->get_loop_html( self::g( $compo, 'name' ) );
				if ( null !== $html ) {
					foreach ( $html as $index => $html_data ) {
						$repeater_html = $html_data;

						$this->repeater_variable[ $raw ] = '';

						foreach ( self::as_list( self::g( $compo, 'fields' ) ) as $field ) {
							$settings .= $this->controller_html_loop( $field, self::g( $compo, 'name' ) );

							if ( self::truthy( $repeater_html ) ) {
								$f_raw = self::s( self::g( $field, 'name' ) );
								$f_v   = self::ident( self::g( $field, 'name' ) );
								$f_t   = self::g( $field, 'type' );
								if ( self::js_search( $html_data, 'data-' . $f_raw . '="{' . $f_raw . '}"' ) > -1 ) {
									$body  = self::html_body( $this->html_parse( $repeater_html ) );
									$found = $body ? self::html_query_attr( $body, 'data-' . $f_raw ) : array();
									if ( $found ) {
										$r_html = self::html_outer( $found[0] );
										if ( '' !== $r_html ) {
											$this->data_replace_all( $r_html, "'.$" . $f_v . $index . ".'" );
										}
									}
								} elseif ( 'media' === $f_t || 'iconscontrol' === $f_t ) {
									$this->data_replace_all( '{{' . $f_raw . '}}', "' . $" . $f_v . " . '" );
								} elseif ( 'url' === $f_t ) {
									$this->data_replace_all( '{{' . $f_raw . '-url}}', "' . $" . $f_v . "_url . '" );
									$this->data_replace_all( '{{' . $f_raw . '-is_external}}', "' . $" . $f_v . "_is_external . '" );
									$this->data_replace_all( '{{' . $f_raw . '-nofollow}}', "' . $" . $f_v . "_nofollow . '" );
								} else {
									$this->data_replace_all( '{{' . $f_raw . '}}', "' . \$r_item['" . self::esc_sq( $f_raw ) . "'] . '" );
								}
								$this->data_replace_all( '{loop-class-repeater}', "elementor-repeater-item-' .esc_attr(\$r_item['_id']) . '" );
								$this->data_replace_all( '{{' . $raw . '_index}}', "'.\$key.'" );
								$this->data_replace_all( '{{' . $raw . '_uid}}', "'.esc_attr(\$r_item['_id']).'" );
							}
						}
					}
				} else {
					foreach ( self::as_list( self::g( $compo, 'fields' ) ) as $field ) {
						$settings .= $this->controller_html_loop( $field, self::g( $compo, 'name' ) );
					}
				}
			} elseif ( 'gallery' === $type ) {
				$this->loopvar[] = array(
					'type'     => $type,
					'name'     => self::g( $compo, 'name' ),
					'repeater' => $repeater,
				);
				$html = $this->get_loop_html( self::g( $compo, 'name' ) );
				if ( null !== $html ) {
					foreach ( $html as $html_data ) {
						if ( self::truthy( $html_data ) ) {
							$this->data_replace_all( '{{' . $raw . '}}', "'." . $this->handle_sanitize_value( $compo, "\$image['url']" ) . ".'" );
						}
					}
				}
			} elseif ( 'select2' === $type ) {
				$this->loopvar[] = array(
					'type'     => $type,
					'name'     => self::g( $compo, 'name' ),
					'repeater' => $repeater,
					'multiple' => self::g( $compo, 'multiple' ),
				);
				$html = $this->get_loop_html( self::g( $compo, 'name' ) );
				if ( null !== $html ) {
					foreach ( $html as $html_data ) {
						if ( self::truthy( $html_data ) ) {
							if ( self::truthy( self::g( $compo, 'multiple' ) ) ) {
								$this->data_replace_all( '{{' . $raw . '}}', "' ." . $this->handle_sanitize_value( $compo, '$s_item' ) . " . '" );
							} else {
								$this->data_replace_all( '{{' . $raw . '}}', "' ." . $this->handle_sanitize_value( $compo, ( self::truthy( $repeater ) ? '$r_item' : '$settings' ) . "['" . $k . "']" ) . ". '" );
							}
						}
					}
				}
			} elseif ( 'url' === $type ) {
				if ( $nested ) {
					$r_html  = '$' . $v . "_is_external = !empty(\$r_item['" . $k . "']) && !empty(\$r_item['" . $k . "']['is_external']) ? '_blank' : '';\n";
					$r_html .= '$' . $v . "_url = !empty(\$r_item['" . $k . "']) && !empty(\$r_item['" . $k . "']['url'])? " . $this->handle_sanitize_value( $compo, "\$r_item['" . $k . "']['url']" ) . " : '';\n";
					$r_html .= '$' . $v . "_nofollow = !empty(\$r_item['" . $k . "']) && !empty(\$r_item['" . $k . "']['nofollow'])? 'nofollow' : '';\n";
					$r_html .= $this->url_custom_attributes( $compo, '$r_item' );
					$this->rep_add( $repeater, $r_html );
				} else {
					$this->php_variable_validation .= '$' . $v . "_url = !empty(\$settings['" . $k . "']) && !empty(\$settings['" . $k . "']['url']) ? " . $this->handle_sanitize_value( $compo, "\$settings['" . $k . "']['url']" ) . " : '';\n";
					$this->php_variable_validation .= '$' . $v . "_is_external = !empty(\$settings['" . $k . "']) && !empty(\$settings['" . $k . "']['is_external']) ? '_blank' : '';\n";
					$this->php_variable_validation .= '$' . $v . "_nofollow = !empty(\$settings['" . $k . "']) && !empty(\$settings['" . $k . "']['nofollow']) ? 'nofollow' : '';\n";
					$this->php_variable_validation .= $this->url_custom_attributes( $compo, '$settings' );
				}
				$this->data_replace_all( '{{' . $raw . '-is_external}}', "'.$" . $v . "_is_external.'" );
				$this->data_replace_all( '{{' . $raw . '-url}}', "'.$" . $v . "_url.'" );
				$this->data_replace_all( '{{' . $raw . '-nofollow}}', "'.$" . $v . "_nofollow.'" );
				$this->data_replace_all( '{{' . $raw . '-custom_atr}}=""', "'.$" . $v . "_atr.'" );
			} elseif ( 'selecttemplate' === $type ) {
				$src  = $nested ? '$r_item' : '$settings';
				$code = '$' . $v . ' = !empty(' . $src . "['" . $k . "']) ? Wdkit_Wb_Elementor_Controller::wdkit_elementor()->frontend->get_builder_content_for_display( " . $src . "['" . $k . "'] ) : '';\n";
				if ( $nested ) {
					$this->rep_add( $repeater, $code );
				} else {
					$this->php_variable_validation .= $code;
				}
				$this->data_replace_all( '{{' . $raw . '}}', "'.$" . $v . ".'" );
			} elseif ( 'popover' === $type || 'normalhover' === $type ) {
				if ( self::truthy( self::g( $compo, 'fields' ) ) ) {
					foreach ( self::as_list( self::g( $compo, 'fields' ) ) as $controller ) {
						$settings .= $this->controller_html_loop( $controller );
					}
				}
			} elseif ( 'number' === $type ) {
				$dv           = self::g( $compo, 'defaultValue' );
				$num_fallback = 0;
				if ( ! self::loose_eq( $dv, null ) && ! self::strict_eq( $dv, '' ) && ! is_nan( (float) self::to_number( $dv ) ) ) {
					$num_fallback = self::to_number( $dv );
				}
				$src  = $nested ? '$r_item' : '$settings';
				$code = '$' . $v . ' = isset(' . $src . "['" . $k . "']) ? " . $this->handle_sanitize_value( $compo, $src . "['" . $k . "']" ) . " : '" . self::esc_sq( $num_fallback ) . "';\n";
				if ( $nested ) {
					$this->rep_add( $repeater, $code );
				} else {
					$this->php_variable_validation .= $code;
				}
				$this->data_replace_all( '{{' . $raw . '}}', "'.$" . $v . ".'" );
			} elseif ( 'headingtags' === $type ) {
				$this->loopvar[] = array(
					'type'     => $type,
					'name'     => self::g( $compo, 'name' ),
					'repeater' => $repeater,
				);
			} elseif ( 'cpt' === $type || 'product_listing' === $type ) {
				$this->loopvar[] = array(
					'type'      => $type,
					'name'      => self::g( $compo, 'name' ),
					'repeater'  => $repeater,
					'unique_id' => self::g( $compo, 'unique_id' ),
				);
				$html = $this->get_loop_html( self::g( $compo, 'name' ) );
				if ( null !== $html ) {
					$map = array(
						'title_'        => "'.\$p_item['title'].'",
						'description_'  => "'.\$p_item['description'].'",
						'cat_name_'     => "'.\$cat['name'].'",
						'cat_url_'      => "'.\$cat['url'].'",
						'tag_name_'     => "'.\$tag['name'].'",
						'tag_url_'      => "'.\$tag['url'].'",
						'thumbnail_'    => "'.\$p_item['image'].'",
						'post_link_'    => "'.\$p_item['post_link'].'",
						'post_date_'    => "'.\$p_item['post_date'].'",
						'auth_name_'    => "'.\$p_item['author_name'].'",
						'auth_id_'      => "'.\$p_item['author_id'].'",
						'auth_email_'   => "'.\$p_item['author_email'].'",
						'auth_profile_' => "'.\$p_item['author_avatar'].'",
						'auth_url_'     => "'.\$p_item['author_url'].'",
					);
					foreach ( $html as $html_data ) {
						if ( self::truthy( $html_data ) ) {
							foreach ( $map as $prefix => $replacement ) {
								$this->data_replace_all( '{{' . $prefix . $raw . '}}', $replacement );
							}
						}
					}
				}
			} elseif ( 'taxonomy' === $type ) {
				$this->loopvar[] = array(
					'type'      => $type,
					'name'      => self::g( $compo, 'name' ),
					'repeater'  => $repeater,
					'unique_id' => self::g( $compo, 'unique_id' ),
				);
				$html = $this->get_loop_html( self::g( $compo, 'name' ) );
				if ( null !== $html ) {
					$map = array(
						'title_'      => "'.\$t_item['name'].'",
						'description_' => "'.\$t_item['description'].'",
						'taxo_image_' => "'.\$t_item['thumbnail'].'",
						'taxo_link_'  => "'.\$t_item['front_link'].'",
						'taxo_slug_'  => "'.\$t_item['slug'].'",
					);
					foreach ( $html as $html_data ) {
						if ( self::truthy( $html_data ) ) {
							foreach ( $map as $prefix => $replacement ) {
								$this->data_replace_all( '{{' . $prefix . $raw . '}}', $replacement );
							}
						}
					}
				}
			} else {
				if ( $nested ) {
					$this->data_replace_all( '{{' . $raw . '}}', "' . " . $this->handle_sanitize_value( $compo, "\$r_item['" . $k . "']" ) . " . '" );
				} else {
					$this->php_variable_validation .= '$' . $v . " = !empty(\$settings['" . $k . "']) ? " . $this->handle_sanitize_value( $compo, "\$settings['" . $k . "']" ) . " : '';\n";
					$this->data_replace_all( '{{' . $raw . '}}', "'.$" . $v . ".'" );
				}
			}

			return $settings;
		}

		/**
		 * Move loop markup into its PHP loop (CheckLoop). A JavaScript TypeError in the browser only
		 * ended that (unawaited) call, so the same failure here only ends this call.
		 *
		 * @param mixed $loop_name Loop control name.
		 */
		private function check_loop( $loop_name ) {
			try {
				$this->check_loop_body( $loop_name );
			} catch ( UnexpectedValueException $e ) {
				return;
			}
		}

		/**
		 * Body of check_loop().
		 *
		 * @param mixed $loop_name Loop control name.
		 * @throws UnexpectedValueException Where the browser code threw a TypeError.
		 */
		private function check_loop_body( $loop_name ) {
			if ( ! self::truthy( $loop_name ) ) {
				return;
			}
			$loop_html = $this->get_loop_html( $loop_name );
			if ( null === $loop_html ) {
				return;
			}
			foreach ( $loop_html as $index => $sl_html ) {
				if ( ! self::truthy( $sl_html ) ) {
					continue;
				}
				$html = $this->html_parse( $sl_html );
				foreach ( $this->loopvar as $loop ) {
					if ( ! self::loose_eq( $loop['name'], $loop_name ) ) {
						if ( count( self::html_query_attr( $html, 'data-' . self::s( $loop['name'] ) ) ) > 0 ) {
							$this->check_loop( $loop['name'] );
						}
					}
				}

				$new_html = $this->get_loop_html( $loop_name );
				if ( null === $new_html ) {
					throw new UnexpectedValueException( 'new_html is undefined' );
				}

				$loop_data = null;
				foreach ( $this->loopvar as $loop ) {
					if ( self::loose_eq( $loop['name'], $loop_name ) ) {
						$loop_data = $loop;
						break;
					}
				}
				$this->check_loop_item( $loop_data, $new_html, $index );
			}
		}

		/**
		 * One loop element of check_loop().
		 *
		 * @param array $loop_data Loop entry.
		 * @param array $new_html  Current outer HTML of the loop elements.
		 * @param int   $index     Index of the element being handled.
		 */
		private function check_loop_item( $loop_data, $new_html, $index ) {
			$type      = $loop_data['type'];
			$name      = $loop_data['name'];
			$k         = self::esc_sq( $name );
			$repeater  = $loop_data['repeater'];
			$unique_id = isset( $loop_data['unique_id'] ) ? self::esc_sq( $loop_data['unique_id'] ) : 'undefined';
			$first     = $new_html[0];

			if ( 'repeater' === $type ) {
				$var       = self::ident( self::add( self::add( $name, '_' ), $this->uid( 2 ) ) );
				$fields    = '$' . $var . " .= '" . $first . "';";
				$item_vars = $this->rep_var( $name );
				$this->php_variable .= '$' . $var . " = '';
                            if ( \$settings['" . $k . "'] ) {
                                foreach ( \$settings['" . $k . "'] as \$key => \$r_item ) {
                                    " . ( self::truthy( $item_vars ) ? $item_vars : '' ) . '
                                    ' . $fields . '
                                }
                            }';
				$this->data = self::js_replace( $this->data, $first, "'.$" . $var . ".'" );
			} elseif ( 'gallery' === $type ) {
				$var = self::ident( self::add( self::add( $name, '_' ), $this->uid( 2 ) ) );
				$src = self::truthy( $repeater ) ? '$r_item' : '$settings';
				if ( ! self::is_undef( $repeater ) && null !== $repeater ) {
					$item_html = isset( $new_html[ $index ] ) ? $new_html[ $index ] : 'undefined';
					$this->rep_add(
						$repeater,
						'$' . $var . " = '';
                                if(\$r_item['" . $k . "']){
                                    foreach ( " . $src . "['" . $k . "'] as \$image ) {
                                        \$" . $var . " .= '" . $item_html . "';
                                    }
                                }"
					);
				} else {
					$this->php_variable_validation .= '$' . $var . " = '';
                                if(\$settings['" . $k . "']){
                                    foreach ( " . $src . "['" . $k . "'] as \$image ) {
                                        \$" . $var . " .= '" . $first . "';
                                    }
                                }";
				}
				$this->data = self::js_replace( $this->data, $first, "'.$" . $var . ".'" );
			} elseif ( 'cpt' === $type || 'product_listing' === $type ) {
				$var      = self::ident( self::add( self::add( $name, '_' ), $this->uid( 2 ) ) );
				$cpt_html = $first;
				$parent   = $this->html_parse( $cpt_html );
				$cat_html = array();
				$tag_html = array();
				foreach ( self::html_query_attr( $parent, 'data-' . self::s( $name ) . '_cat' ) as $node ) {
					$cat_html[] = self::html_outer( $node );
				}
				foreach ( self::html_query_attr( $parent, 'data-' . self::s( $name ) . '_tag' ) as $node ) {
					$tag_html[] = self::html_outer( $node );
				}

				$cat_loop = '';
				if ( $cat_html ) {
					$inside_html = '';
					$inside_var  = '';
					foreach ( $cat_html as $c_html ) {
						$list         = 'catList_' . $this->uid( 2 );
						$inside_var  .= '$' . $list . " = '';\n";
						$cpt_html     = self::js_replace( $cpt_html, $c_html, "'.$" . $list . ".'" );
						$inside_html .= '$' . $list . " .= '" . $c_html . "';\n";
					}
					$cat_loop .= '
                                    ' . $inside_var . "
                                    if( !empty (\$p_item['categories']) ){
                                        foreach( \$p_item['categories'] as \$cat){
                                            " . $inside_html . '
                                        }
                                    }';
				}

				$tag_loop = '';
				if ( $tag_html ) {
					$inside_html = '';
					$inside_var  = '';
					foreach ( $tag_html as $t_html ) {
						$list         = 'tagList_' . $this->uid( 2 );
						$inside_var  .= '$' . $list . " = '';\n";
						$cpt_html     = self::js_replace( $cpt_html, $t_html, "'.$" . $list . ".'" );
						$inside_html .= '$' . $list . " .= '" . $t_html . "';\n";
					}
					$tag_loop .= '
                                    ' . $inside_var . "
                                    if( !empty (\$p_item['tags']) ){
                                        foreach( \$p_item['tags'] as \$tag){
                                            " . $inside_html . '
                                        }
                                    }';
				}

				$query = "\$per_page = isset(\$settings['max_post_" . $unique_id . "']) ? \$settings['max_post_" . $unique_id . "'] : '10';
                                \$order = !empty(\$settings['order_" . $unique_id . "']) ? \$settings['order_" . $unique_id . "'] : 'DESC'; 
                                \$order_by = !empty(\$settings['order_by_" . $unique_id . "']) ? \$settings['order_by_" . $unique_id . "'] : 'date'; 
                                \$include = !empty( \$settings['include_" . $unique_id . "'] ) ? explode( ',', \$settings['include_" . $unique_id . "'] ) : array();
                                \$exclude = !empty( \$settings['exclude_" . $unique_id . "'] ) ? explode( ',', \$settings['exclude_" . $unique_id . "'] ) : array();
                                \$cat_count = isset( \$settings['max_cat_" . $unique_id . "'] ) ? \$settings['max_cat_" . $unique_id . "'] : 3;
                                \$tag_count = isset( \$settings['max_tag_" . $unique_id . "'] ) ? \$settings['max_tag_" . $unique_id . "'] : 3;";

				if ( 'cpt' === $type ) {
					$this->php_variable_validation .= '$' . $var . " = '';
                                if(!empty(\$settings['post_type_" . $unique_id . "'])){

                                \$type = \$settings['post_type_" . $unique_id . "'];
                                " . $query . '

                                    $' . $var . '_array = !empty($this->get_post_query($type, $per_page, $order, $order_by, $include, $exclude, $cat_count, $tag_count)) ? $this->get_post_query($type, $per_page, $order, $order_by, $include, $exclude, $cat_count, $tag_count) : [];
                                    foreach ( $' . $var . '_array as $p_item ) {
                                        ' . $cat_loop . '
                                        ' . $tag_loop . '
                                        $' . $var . " .= '" . $cpt_html . "';
                                    }
                                }";
				} else {
					$this->php_variable_validation .= '$' . $var . " = '';

                                " . $query . "


                                    \$" . $var . "_array = !empty(\$this->get_post_query('product', \$per_page, \$order, \$order_by, \$include, \$exclude, \$cat_count, \$tag_count)) ? \$this->get_post_query('product', \$per_page, \$order, \$order_by, \$include, \$exclude, \$cat_count, \$tag_count) : [];
                                    foreach ( \$" . $var . '_array as $p_item ) {
                                        ' . $cat_loop . '
                                        ' . $tag_loop . '
                                        $' . $var . " .= '" . $cpt_html . "';
                                    }";
				}
				$this->data = self::js_replace( $this->data, $first, "'.$" . $var . ".'" );
			} elseif ( 'taxonomy' === $type ) {
				$var = self::ident( self::add( self::add( $name, '_' ), $this->uid( 2 ) ) );
				$this->php_variable_validation .= '$' . $var . " = '';
                                if(!empty(\$settings['taxonomy_" . $unique_id . "'])){

                                    \$taxo_type = \$settings['taxonomy_" . $unique_id . "'];
                                    \$post_type = !empty(\$settings['post_type_" . $unique_id . "']) ? \$settings['post_type_" . $unique_id . "'] : 'post';
                                    \$per_page = !empty(\$settings['max_post_" . $unique_id . "']) ? \$settings['max_post_" . $unique_id . "'] : '10';
                                    \$" . $var . '_array = !empty($this->get_taxonomy_list($taxo_type, $post_type, $per_page)) ? $this->get_taxonomy_list($taxo_type, $post_type, $per_page) : [];

                                    if ( !empty($' . $var . '_array) ) {
                                        foreach ( $' . $var . '_array as $t_item ) {
                                            $' . $var . " .= '" . $first . "';
                                        }
                                    } else {
                                        \$" . $var . " .= '<h6 style=\"color: red;text-align: center;display: block;\">No Result Found</h6>';
                                    }
                                }";
				$this->data = self::js_replace( $this->data, $first, "'.$" . $var . ".'" );
			} elseif ( 'select2' === $type ) {
				$var = self::ident( self::add( self::add( $name, '_' ), $this->uid( 2 ) ) );
				if ( self::truthy( $repeater ) ) {
					if ( self::truthy( $loop_data['multiple'] ) ) {
						$r_html = '$' . $var . " = '';
                                    if ( \$r_item['" . $k . "'] && \$r_item['" . $k . "'] != \"undefined\" ) {
                                        foreach ( \$r_item['" . $k . "'] as \$s_item  ) {
                                            \$" . $var . " .= '" . $first . "';
                                        }
                                    }";
					} else {
						$r_html = '$' . $var . " = '';
                                    if ( \$r_item['" . $k . "'] && \$r_item['" . $k . "'] != \"undefined\" ) {
                                            \$" . $var . " .= '" . $first . "';
                                    }";
					}
					$this->rep_add( $repeater, $r_html );
				} else {
					if ( self::truthy( $loop_data['multiple'] ) ) {
						$this->php_variable_validation .= '$' . $var . " = '';
                                    if ( \$settings['" . $k . "'] && \$settings['" . $k . "'] != \"undefined\" ) {
                                        foreach ( \$settings['" . $k . "'] as \$s_item  ) {
                                            \$" . $var . " .= '" . $first . "';
                                        }
                                    }";
					} else {
						$this->php_variable_validation .= '$' . $var . " = '';
                                    if ( \$settings['" . $k . "'] && \$settings['" . $k . "'] != \"undefined\" ) {
                                            \$" . $var . " .= '" . $first . "';
                                    }";
					}
				}
				$this->data = self::js_replace( $this->data, $first, "'.$" . $var . ".'" );
			} elseif ( 'headingtags' === $type ) {
				$var    = self::ident( self::add( self::add( $name, '_' ), $this->uid( 2 ) ) );
				$marker = $this->uid( 6 );
				$h_tag  = self::js_replace( $first, 'data-' . self::s( $name ), $marker, true );
				$src    = ( ! self::is_undef( $repeater ) && null !== $repeater ) ? '$r_item' : '$settings';
				$h_tag  = self::js_replace( $h_tag, self::s( $name ), "'." . $src . '["' . self::ident( $name ) . "\"].'", true );
				// Restore the data-<name> attribute with a literal replace and single-quote-escaped
				// name: $h_tag is embedded into a PHP single-quoted string below, so a name containing
				// a quote would break out, and js_replace() would expand a $'/$& sequence in the name.
				// esc_sq() + str_replace() are both no-ops for the identifier-only legitimate names.
				$h_tag  = str_replace( $marker, 'data-' . self::esc_sq( $name ), $h_tag );
				$code   = '$' . $var . " = '';
                                if(" . $src . "['" . $k . "']){
                                    \$" . $var . " = '" . $h_tag . "';
                                }";
				if ( '$r_item' === $src ) {
					$this->rep_add( $repeater, $code );
				} else {
					$this->php_variable_validation .= $code;
				}
				$this->data = self::js_replace( $this->data, $first, "'.$" . $var . ".'" );
			}
		}

		/**
		 * The widget PHP file ($elementer_php in elementor_file.js).
		 *
		 * @param array $v Values computed by build().
		 * @return string
		 */
		private function build_php( array $v ) {
			$help_link = self::g( $this->wd, 'helper_link' );
			$help_link = ( self::UNDEF === $help_link || null === $help_link ) ? '' : self::js_trim( self::s( $help_link ) );

			return '<?php
/*
 * Widget Name: ' . self::esc_comment( $this->name_validation() ) . '
 * Author: POSIMYTH
 * Author URI: https://posimyth.com
 * 
 * @package wdesignkit
 */

' . $this->name_space() . '
use Elementor\\Widget_Base;
use Elementor\\Controls_Manager;
use Elementor\\Utils;
use Elementor\\Group_Control_Typography;
use Elementor\\Group_Control_Border;
use Elementor\\Group_Control_Background;
use Elementor\\Group_Control_Box_Shadow;
use Elementor\\Group_Control_Text_Shadow;
use Elementor\\Group_Control_Image_Size;

if ( ! defined( \'ABSPATH\' ) ) {
    exit; // Exit if accessed directly.
}

/**
 * Class ' . 'Wdkit_' . self::esc_comment( str_replace( '-', '_', $this->name_validation( 'file' ) ) ) . '
 */
class ' . 'Wdkit_' . self::ident( str_replace( '-', '_', $this->name_validation( 'file' ) ) ) . ' extends Widget_Base {

    /**
     * Get Widget Name.
     *
     * @since ' . self::esc_comment( $v['version'] ) . "
     */
    public function get_name() {
        return '" . 'wb-' . self::esc_sq( self::g( $this->wd, 'widget_id' ) ) . "';
    }

    /**
     * Get Widget Title.
     *
     * @since " . self::esc_comment( $v['version'] ) . "
     */
    public function get_title() {
        return esc_html__('" . self::esc_sq( $this->name_validation() ) . "', 'wdesignkit');
    }

    " . ( self::truthy( self::g( $this->wd, 'w_icon' ) ) ? '
    /**
     * Get Widget Icon.
     *
     * @since ' . self::esc_comment( $v['version'] ) . "
     */
    public function get_icon() {
        return '" . self::esc_sq( self::g( $this->wd, 'w_icon' ) ) . " tpae-wdkit-logo';
    }" : '' ) . '

    /**
     * Get Widget categories.
     *
     * @since ' . self::esc_comment( $v['version'] ) . '
     */
    public function get_categories() {
        $GG_Databash = get_option( "wkit_builder" );
        if ( (empty($GG_Databash) || $GG_Databash == false) ) {
            return array(\'WDesignKit\');
        }else{
            if( in_array( \'' . self::esc_sq( self::g( $this->wd, 'category' ) ) . '\', $GG_Databash ) ){

                return array(\'' . self::esc_sq( self::g( $this->wd, 'category' ) ) . "');
            }else{
                return array('WDesignKit');
            }
        }
    }

    /**
     * Get Widget keywords.
     *
     * @since " . self::esc_comment( $v['version'] ) . '
     */
    public function get_keywords() {
        return array(' . $this->key_words() . ');
    }

    ' . ( ( count( $this->dynamic_controller ) > 0 ) ? '
        /**
        * Get dynamic listing data as per query.
        *
        * @since 1.0.38
        */
        private function set_options($type){
            $ctp = [];

            if(class_exists(\'Wdkit_Dynamic_Listing_Files\')){
                $wdkit_widget = new Wdkit_Dynamic_Listing_Files();
                
                if(\'post_list\' == $type){
                    if ( method_exists($wdkit_widget, \'Get_post_list\')) {
                        $ctp = $wdkit_widget->Get_post_list();
                    }
                } else if (\'order_by\' == $type){    
                    if (method_exists($wdkit_widget, \'Get_orderBy_List\')) {
                        $ctp = $wdkit_widget->Get_orderBy_List();
                    }
                }
            }

            $cpt_array = array();

            foreach ($ctp as $key => $value) {
                $cpt_array[$value[\'name\']] = $value[\'label\'];
            }

            return $cpt_array;
        }
    ' : '' ) . '

    ' . ( $this->wdk_sanitizer ? '/**
        * Prevent JS senitizer
        *
        * @since 1.2.4
        * @since 2.8.7 Strips tags before the handler filter and escapes the result for its context.
        *                Uses only functions the generated-widget PHP allowlist accepts, so older plugin versions still import these widgets.
        * */
        function wdk_senitize_js( $input, $context = \'text\' ) {

            if ( is_array( $input ) ) {
                return \'\';
            }

            // Strip tags first, so a payload split by a tag (o<b>nerror=) cannot reassemble below. Literal closers keep the scan linear.
            $input = preg_replace( array( \'@<script[^>]*?>.*?</script>@si\', \'@<style[^>]*?>.*?</style>@si\' ), \'\', (string) $input );
            $input = strip_tags( (string) $input ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- wp_strip_all_tags() is not on the generated-widget allowlist; script and style blocks are removed above.

            // Repeat until nothing changes, so removing one piece cannot rebuild another (&#&#106;106;, jajavascript:vascript:).
            // Capped: each pass rescans the whole value, so deep nesting is refused instead of stalling the page.
            $pass = 0;
            do {
                $before = $input;
                // Control characters, and character references that can spell a scheme (letters, digits, \':\', \'=\', whitespace). Others such as &#039; stay.
                $input = preg_replace( \'/[\\x00-\\x08\\x0B\\x0C\\x0E-\\x1F\\x7F]/\', \'\', (string) $input );
                $input = preg_replace( \'/&#(?:0*(?:\\d|[12]\\d|3[0-2]|4[89]|5[0-8]|61|6[5-9]|[78]\\d|90|9[7-9]|1[01]\\d|12[0-2])(?!\\d)|x0*(?:[01]?[0-9a-f]|20|3[0-9ad]|4[1-9a-f]|5[0-9a]|6[1-9a-f]|7[0-9a])(?![0-9a-f]));?|&(?:colon|tab|newline);/i\', \'\', (string) $input );
                $input = preg_replace( \'/(?:j\\s*a\\s*v\\s*a|v\\s*b)\\s*s\\s*c\\s*r\\s*i\\s*p\\s*t\\s*:/i\', \'\', (string) $input );
                if ( \'url\' !== $context ) {
                    // URLs are escaped by esc_url() inside a quoted attribute, so a query string such as ?one=1 is left alone.
                    $input = preg_replace( \'/\\bon\\w+\\s*=/i\', \'\', (string) $input );
                }
            } while ( null !== $input && $before !== $input && ++$pass < 8 );

            if ( null === $input || $before !== $input ) {
                return \'\';
            }

            $input = trim( (string) $input );

            if ( \'url\' === $context ) {
                // esc_url() empties app links Elementor itself allows (skype:, viber:); keep those, escaped as an attribute.
                if ( \'\' === preg_replace( \'/^(?:skype|viber|whatsapp):\\S*$/i\', \'\', $input ) ) {
                    return esc_attr( $input );
                }

                return esc_url( $input );
            }

            // Escape for where the value lands: quotes can no longer break out of an attribute.
            return esc_attr( $input );
        }' : '' ) . '

    ' . ( ( in_array( 'cpt', $this->dynamic_controller, true ) || in_array( 'product_listing', $this->dynamic_controller, true ) ) ? '
            
        /**
         * Get all posts from wordpress.
         *
         * @since ' . self::esc_comment( $v['version'] ) . '
         */
        private function get_post_query( $type, $per_post, $order, $order_by, $include, $exclude, $cat_count, $tag_count ) {
            
        // Query arguments
            $args = array(
                \'post_type\' => $type,
                \'posts_per_page\'      => $per_post,
                \'order\'               => $order,
                \'orderby\'             => $order_by,
                \'post__in\'            => $include,
                \'post__not_in\'        => $exclude,
            );

            $post_value = array();
        
            $query = new WP_Query($args);

            while ($query->have_posts()) {

                $index = count($post_value);
                $query->the_post();

                $thumbnail_image = has_post_thumbnail() ? get_the_post_thumbnail_url() : \'\';
                $title = get_the_title() ? get_the_title() : \'\';
                $excerpt = get_the_excerpt() ? get_the_excerpt() : \'\';
                $categories = $type === \'product\' ? wp_get_post_terms(get_the_ID(), \'product_cat\') : get_the_category();
                $tags_array = $type === \'product\' ? wp_get_post_terms(get_the_ID(), \'product_tag\') : get_the_tags();
                $custom_fields = get_post_custom() ? get_post_custom() : \'\';
                $post_date = get_the_date() ? get_the_date() : \'\';
                $permalink = get_permalink() ? get_permalink() : \'\';

                $tags_list = array();
                if (!empty($tags_array)) {
                    if(isset($tag_count)){
                        $tags_array = array_slice($tags_array, 0, $tag_count); // Limit the number of tags
                    }
                    foreach ($tags_array as $key =>  $tag) {
                        $tag_name = $tag->name;
                        $tag_url = get_tag_link($tag->term_id);

                        $tags_list[$key] = array(
                            \'name\' => $tag_name,
                            \'url\' => $tag_url,
                        );
                    }
                }

                $categories_list = array();
                if (!empty($categories)) {
                    if(isset($cat_count)){
                        $categories = array_slice($categories, 0, $cat_count); // Limit the number of tags
                    }
                    foreach ($categories as $category) {
                        $category_name = $category->name;
                        $category_url = get_category_link($category->term_id);

                        $categories_list[] = array(
                            \'name\' => $category_name,
                            \'url\' => $category_url,
                        );
                    }
                }

                // Get author details
                $author_id = get_the_author_meta(\'ID\') ? get_the_author_meta(\'ID\') : \'\';
                $author_name = get_the_author_meta(\'display_name\', $author_id) ? get_the_author_meta(\'display_name\', $author_id) : \'\';
                $author_email = get_the_author_meta(\'user_email\', $author_id) ? get_the_author_meta(\'user_email\', $author_id) : \'\';
                $author_url = get_the_author_meta(\'user_url\', $author_id) ? get_the_author_meta(\'user_url\', $author_id) : \'\';
                $author_avatar = get_avatar_url($author_id, 200) ? get_avatar_url($author_id, array(\'size\' => 200)) : \'\';

                $post_value[$index][\'title\'] = $title; 
                $post_value[$index][\'post_link\'] = $permalink; 
                $post_value[$index][\'description\'] = $excerpt; 
                $post_value[$index][\'categories\'] = $categories_list; 
                $post_value[$index][\'tags\'] = $tags_list; 
                $post_value[$index][\'custom_fields\'] = $custom_fields; 
                $post_value[$index][\'image\'] = $thumbnail_image ? $thumbnail_image : \'' . self::esc_sq( $v['plugin_url'] . 'assets/images/jpg/placeholder.png' ) . '\';
                $post_value[$index][\'author_id\'] = $author_id; 
                $post_value[$index][\'author_name\'] = $author_name; 
                $post_value[$index][\'author_email\'] = $author_email; 
                $post_value[$index][\'author_url\'] = $author_url; 
                $post_value[$index][\'author_avatar\'] = $author_avatar; 
                $post_value[$index][\'post_date\'] = $post_date; 
            }

            return $post_value;
        }' : '' ) . '

    ' . ( in_array( 'taxonomy', $this->dynamic_controller, true ) ? '
        
        /**
         * Get all posts from wordpress.
         *
         * @since 1.0.36
         */
        private function get_taxonomy_list( $taxo_type, $post_type, $per_page ) {
            
            $terms = [];

            $taxoomy_list = !empty( get_object_taxonomies( $post_type ) ) ? get_object_taxonomies( $post_type ) : [];
            if ( !in_array($taxo_type, $taxoomy_list) ) {
                return [];
            }
            
            // Query arguments
            $terms = get_terms( array(
                \'taxonomy\' => $taxo_type,
                \'hide_empty\' => false,
                \'number\' => $per_page,
            ) );

            foreach ($terms as $key => $value) {
                $term_link = get_term_link( $value );
                $term_image_id = get_term_meta( $value->term_id );
                
                if ( !empty($term_link) ) {
                    $terms[$key]->front_link = $term_link;
                } else {
                    $terms[$key]->front_link = \'\';
                }
                
                if ( !empty($term_image_id[\'thumbnail_id\'][0]) ) {
                    $img_id = $term_image_id[\'thumbnail_id\'][0];
                    $thumbnail_img = wp_get_attachment_url($img_id);
                    $terms[$key]->thumbnail = $thumbnail_img;
                } else {
                    $terms[$key]->thumbnail = \'\';
                }
            }

            $terms = json_decode(json_encode($terms), true);

            return $terms;
        }' : '' ) . '

    ' . ( ( $v['has_js_link'] || '' !== $v['elementor_js'] ) ? '/**
    * Get Widget Scripts
    *
    * @since ' . self::esc_comment( $v['version'] ) . '
    */
    public function get_script_depends() {
        
        /**External js enqueue*/
        ' . $v['js_link'] . '

        ' . ( '' !== $v['elementor_js'] ? '
        /** Secure upload URL (http/https) */
        $upload_dir = wp_upload_dir();
        $baseurl = set_url_scheme( $upload_dir[\'baseurl\'], is_ssl() ? \'https\' : \'http\' );
        wp_enqueue_script( \'wkit_child_script_' . $v['script_id'] . '\', $baseurl.\'/wdesignkit/elementor/' . self::esc_sq( $this->name_validation( 'folder' ) ) . '/' . self::esc_sq( $this->name_validation( 'file' ) ) . ".js', array(), '" . self::esc_sq( $v['version'] ) . '.' . $this->unique_number() . "', true );" : '' ) . "

        return [ 'wkit_child_script_" . $v['script_id'] . "' ];
    }" : '' ) . '

    ' . ( ( $v['has_css_link'] || '' !== $v['elementor_css'] ) ? '/**
    * Get Widget Styles
    *
    * @since ' . self::esc_comment( $v['version'] ) . '
    */
    public function get_style_depends() {
        
        /**External Css enqueue*/
        ' . $v['css_link'] . '

        ' . ( '' !== $v['elementor_css'] ? '
        /** Secure upload URL (http/https) */
        $upload_dir = wp_upload_dir();
        $baseurl = set_url_scheme( $upload_dir[\'baseurl\'], is_ssl() ? \'https\' : \'http\' );
        wp_enqueue_style( \'wkit_css_1_' . $v['style_id'] . '\', $baseurl.\'/wdesignkit/elementor/' . self::esc_sq( $this->name_validation( 'folder' ) ) . '/' . self::esc_sq( $this->name_validation( 'file' ) ) . ".css', false, '" . self::esc_sq( $v['version'] ) . '.' . $this->unique_number() . "', 'all' );" : '' ) . "

        return [ 'wkit_css_1_" . $v['style_id'] . "' ];
    }" : '' ) . '

    ' . ( ( '' !== $help_link ) ? '/**
    * Widget Support URL.
    *
    * @since ' . self::esc_comment( $v['version'] ) . "
    */
    public function get_custom_help_url() {
        return '" . self::esc_sq( $help_link ) . "';
    }" : '' ) . '

    /**
     * Register controls.
     *
     * @since ' . self::esc_comment( $v['version'] ) . '
     */
    ' . ( ( '' !== $v['layout_data_elementor'] || '' !== $v['style_data_elementor'] ) ? 'protected function register_controls() {

            ' . $v['layout_data_elementor'] . '

            ' . $v['style_data_elementor'] . '

    }' : '' ) . '

    /**
     * Written in PHP and HTML.
     *
     * @since ' . self::esc_comment( $v['version'] ) . '
     */
    protected function render() { 	

        $settings = $this->get_settings_for_display();
        ' . ( $this->php_variable_validation . '
        ' . $this->php_variable . '

        $output = \'\';
        $output .= \'<div class="wkit-wb-Widget_' . self::esc_sq( self::g( $this->wd, 'widget_id' ) ) . '" data-wdkitunique="' . self::esc_sq( self::g( $this->wd, 'widget_id' ) ) . '">\';
            $output .= \'' . $this->data . '\';
        $output .= \'</div>\';

        echo $output;' ) . '
    }
}
    ' . '' . '
';
		}
	}
}
