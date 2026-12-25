<?php
/**
 * Finds the functions and classes a widget file declares.
 *
 * Two widget files that declare the same name cannot be loaded together: PHP stops with
 * "Cannot redeclare", which no try/catch can contain, and every page goes down. Knowing the
 * names beforehand lets the loaders skip the one widget, and lets the write paths refuse it.
 *
 * @link       https://posimyth.com/
 * @since      2.9.0
 *
 * @package    Wdesignkit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Wdkit_Widget_Symbols' ) ) {

	/**
	 * Works on tokens and never runs the code.
	 *
	 * @since 2.9.0
	 */
	class Wdkit_Widget_Symbols {

		/**
		 * Names the code declares when it is loaded.
		 *
		 * Methods, and names declared inside a function body, are left out: loading the file
		 * does not declare them.
		 *
		 * Each name comes with the checks that keep it from being declared twice: names whose
		 * existence makes the file skip the declaration, as in
		 * `if ( ! class_exists( 'A' ) ) { class A {} }`. Only names this same code declares along
		 * with it count, because a check for anything else does not stop a second declaration.
		 * A condition that is not understood counts as no check. A check is written as its kind,
		 * "|" and the name, because `class_exists()` does not see an interface.
		 *
		 * @since 2.9.0
		 *
		 * @param string $php PHP source.
		 *
		 * @return array<string,string[]> Lower-case name (functions end in "()") => checks, empty when nothing guards it.
		 */
		public static function declared( $php ) {
			if ( ! function_exists( 'token_get_all' ) ) {
				return array();
			}

			$tokens    = self::significant_tokens( $php );
			$count     = count( $tokens );
			$ends      = array( T_ENDIF, T_ENDWHILE, T_ENDFOR, T_ENDFOREACH, T_ENDSWITCH );
			$found     = array();
			$own       = array(); // What the code declares, in the form read_check() returns => blocks it is in, exits before it.
			$exits     = 0; // Ways out of the file so far.
			$namespace = '';
			$returned  = array(); // Checks that made the file return before this point.

			/*
			 * Blocks. "in": names known to be absent inside it. "out": names known to be absent when
			 * it was skipped, or null when it always runs. "chain": the same two for an else that follows.
			 */
			$plain   = array(
				'in'    => array(),
				'out'   => null,
				'chain' => null,
			);
			$unknown = array_merge( $plain, array( 'out' => array() ) );
			$pending = $plain; // The statement or "{" that comes next.
			$blocks  = array();
			$opened  = 0;
			$last    = null; // Chain of the if that just ended.

			for ( $i = 0; $i < $count; $i++ ) {
				list( $id, $text ) = $tokens[ $i ];

				$prev = $i > 0 ? $tokens[ $i - 1 ][0] : 0;
				$next = isset( $tokens[ $i + 1 ] ) ? $tokens[ $i + 1 ] : array( 0, '' );
				$kind = self::declaration_kind( $id );

				if ( T_CURLY_OPEN === $id || T_DOLLAR_OPEN_CURLY_BRACES === $id ) {
					// Inside a string.
					$i = self::closing( $tokens, $i );
				} elseif ( 0 === $id && '{' === $text ) {
					$blocks[ ++$opened ] = $pending;
					$pending             = $plain;
				} elseif ( 0 === $id && '}' === $text ) {
					$block   = array_pop( $blocks );
					$last    = $block ? $block['chain'] : null;
					$pending = $plain;
				} elseif ( 0 === $id && ';' === $text ) {
					$last    = $pending['chain'];
					$pending = $plain;
				} elseif ( T_NAMESPACE === $id && T_NS_SEPARATOR !== $next[0] ) {
					$namespace = '';

					while ( isset( $tokens[ $i + 1 ] ) && ! in_array( $tokens[ $i + 1 ][1], array( ';', '{' ), true ) ) {
						$namespace .= $tokens[ ++$i ][1];
					}

					$namespace = '' === $namespace ? '' : $namespace . '\\';
				} elseif ( T_USE === $id ) {
					// `use function a\b;` names a function without declaring one.
					while ( isset( $tokens[ $i + 1 ] ) && ';' !== $tokens[ $i + 1 ][1] ) {
						++$i;
					}
				} elseif ( in_array( $id, array( T_IF, T_ELSEIF, T_WHILE, T_FOR, T_FOREACH, T_SWITCH ), true ) && '(' === $next[1] ) {
					$end    = self::closing( $tokens, $i + 1 );
					$colon  = isset( $tokens[ $end + 1 ] ) && ':' === $tokens[ $end + 1 ][1];
					$branch = T_ELSEIF === $id || ( T_IF === $id && T_ELSE === $prev );

					if ( T_ELSEIF === $id && $colon ) {
						$block = array_pop( $blocks );
						$last  = $block ? $block['chain'] : null;
					}

					if ( $branch || ( T_IF === $id && $pending === $plain ) ) {
						$absent  = self::absent_names( array_slice( $tokens, $i + 2, $end - $i - 2 ), $namespace );
						$pending = self::branch( $branch ? $last : null, $absent, $branch );
					} elseif ( T_IF === $id ) {
						// An if as the whole body of another statement: too rare to work out.
						$pending = self::branch( null, array( array(), array() ), true );
					} else {
						$pending = $unknown;
					}

					$i = $end;

					if ( $colon ) {
						$blocks[ ++$opened ] = $pending;
						$pending             = $plain;
						++$i;
					}
				} elseif ( T_ELSE === $id && T_IF !== $next[0] ) {
					if ( ':' === $next[1] ) {
						$block = array_pop( $blocks );
						$last  = $block ? $block['chain'] : null;
					}

					$pending = $unknown;

					if ( $last ) {
						$pending['in']  = $last['none'];
						$pending['out'] = $last['some'];
					}

					if ( ':' === $next[1] ) {
						$blocks[ ++$opened ] = $pending;
						$pending             = $plain;
						++$i;
					}
				} elseif ( in_array( $id, $ends, true ) ) {
					array_pop( $blocks );
				} elseif ( in_array( $id, array( T_DO, T_TRY, T_CATCH, T_FINALLY ), true ) ) {
					$pending = $unknown;
				} elseif ( T_THROW === $id ) {
					++$exits;
				} elseif ( T_RETURN === $id ) {
					++$exits;

					// `if ( class_exists( 'A' ) ) { return; }` guards a later class, though never a
					// function: PHP declares those before it runs the first line.
					$skipped = null;

					foreach ( array_merge( $blocks, array( $pending ) ) as $block ) {
						if ( null !== $block['out'] ) {
							$skipped = null === $skipped ? $block['out'] : array_intersect( $skipped, $block['out'] );
						}
					}

					$returned = array_merge( $returned, (array) $skipped );
				} elseif ( T_CONST === $id ) {
					while ( isset( $tokens[ $i + 1 ] ) && ';' !== $tokens[ $i + 1 ][1] ) {
						++$i;

						if ( T_STRING === $tokens[ $i ][0] && isset( $tokens[ $i + 1 ] ) && '=' === $tokens[ $i + 1 ][1] ) {
							$own[ 'const|#' . $namespace . $tokens[ $i ][1] ][] = array( array_keys( $blocks ), $exits );
						}
					}
				} elseif ( 0 === strcasecmp( 'define', ltrim( $text, '\\' ) ) && '(' === $next[1]
					&& isset( $tokens[ $i + 2 ] ) && T_CONSTANT_ENCAPSED_STRING === $tokens[ $i + 2 ][0] ) {
					// Without braces, as in `if ( ! defined( 'A' ) ) define( 'A', 1 );`, it is in a block of its own.
					$own[ 'const|#' . self::string_name( $tokens[ $i + 2 ][1] ) ][] = array( array_merge( array_keys( $blocks ), $pending === $plain ? array() : array( 0 ) ), $exits );
				} elseif ( '' !== $kind && T_DOUBLE_COLON !== $prev && ':' !== $next[1] ) {
					$at = $i + ( '&' === $next[1] ? 2 : 1 );

					// Closures and `new class` have no name.
					if ( isset( $tokens[ $at ] ) && T_STRING === $tokens[ $at ][0] ) {
						$key    = strtolower( $namespace . $tokens[ $at ][1] ) . ( 'function' === $kind ? '()' : '' );
						$around = array_merge( 'function' === $kind ? array() : $returned, ...array_column( $blocks, 'in' ) );

						$inside = array_keys( $blocks );

						$found[ $key ][]             = array( $around, $inside, $exits );
						$own[ $kind . '|' . $key ][] = array( $inside, $exits );

						if ( 'enum' === $kind ) {
							$own[ 'class|' . $key ][] = array( $inside, $exits );
						}
					}

					$i = self::body_end( $tokens, $i );
				}
			}

			foreach ( $found as $key => $declarations ) {
				$guards = null;

				foreach ( $declarations as list( $around, $inside, $exits ) ) {
					$names = array();

					foreach ( array_unique( $around ) as $check ) {
						foreach ( isset( $own[ $check ] ) ? $own[ $check ] : array() as list( $outer, $exits_before ) ) {
							// Declared in the same block or one around it, with no way out in between, so never without the other.
							if ( $exits_before <= $exits && array_slice( $inside, 0, count( $outer ) ) === $outer ) {
								$names[] = $check;
								break;
							}
						}
					}

					$guards = null === $guards ? $names : array_intersect( $guards, $names );
				}

				$found[ $key ] = array_values( $guards );
			}

			return $found;
		}

		/**
		 * Names the code declares without a check that keeps it from declaring them twice.
		 *
		 * @since 2.9.0
		 *
		 * @param string $php PHP source.
		 *
		 * @return string[]
		 */
		public static function unguarded( $php ) {
			return array_keys( self::declared( $php ), array(), true );
		}

		/**
		 * The first name two files would both declare.
		 *
		 * Sharing a check makes it safe: whichever file runs second skips the declaration.
		 *
		 * @since 2.9.0
		 *
		 * @param array $first  Result of declared().
		 * @param array $second Result of declared() for the other file.
		 *
		 * @return string Name, or ''.
		 */
		public static function clash( $first, $second ) {
			foreach ( $first as $symbol => $checks ) {
				if ( isset( $second[ $symbol ] ) && ! array_intersect( $checks, $second[ $symbol ] ) ) {
					return (string) $symbol;
				}
			}

			return '';
		}

		/**
		 * Whether declaring this name now would fail: it exists, and no check skips it.
		 *
		 * @since 2.9.0
		 *
		 * @param string   $symbol   Name as returned by declared().
		 * @param string[] $checks   Its checks.
		 * @param bool     $autoload Whether a class may be autoloaded to find out.
		 *
		 * @return bool
		 */
		public static function is_taken( $symbol, $checks, $autoload = false ) {
			if ( ! self::exists( $symbol, $autoload ) ) {
				return false;
			}

			foreach ( $checks as $check ) {
				if ( self::exists( $check, $autoload ) ) {
					return false;
				}
			}

			return true;
		}

		/**
		 * Whether something with this name exists right now.
		 *
		 * @since 2.9.0
		 *
		 * @param string $symbol   Name or check as returned by declared(); a constant starts with "#".
		 * @param bool   $autoload Whether a class may be autoloaded to find out.
		 *
		 * @return bool
		 */
		public static function exists( $symbol, $autoload = false ) {
			$kind = strstr( $symbol, '|', true );

			if ( false !== $kind ) {
				$symbol = substr( $symbol, strlen( $kind ) + 1 );
			}

			if ( '#' === $symbol[0] ) {
				return defined( substr( $symbol, 1 ) );
			}

			if ( '()' === substr( $symbol, -2 ) ) {
				return function_exists( substr( $symbol, 0, -2 ) );
			}

			if ( $kind ) {
				$exists = $kind . '_exists';

				return function_exists( $exists ) && $exists( $symbol, $autoload );
			}

			return class_exists( $symbol, $autoload ) || interface_exists( $symbol, $autoload ) || trait_exists( $symbol, $autoload );
		}

		/**
		 * The file an existing name was declared in.
		 *
		 * @since 2.9.0
		 *
		 * @param string $symbol Name for which exists() is true.
		 *
		 * @return string Absolute path, or '' when PHP itself declares it.
		 */
		public static function file_of( $symbol ) {
			try {
				$found = '()' === substr( $symbol, -2 )
					? new \ReflectionFunction( substr( $symbol, 0, -2 ) )
					: new \ReflectionClass( $symbol );
			} catch ( \ReflectionException $e ) {
				return '';
			}

			return (string) $found->getFileName();
		}

		/**
		 * The kind of name a keyword declares.
		 *
		 * @since 2.9.0
		 *
		 * @param int $id Token id.
		 *
		 * @return string function, class, interface, trait, enum or ''.
		 */
		private static function declaration_kind( $id ) {
			$kinds = array(
				T_FUNCTION  => 'function',
				T_CLASS     => 'class',
				T_INTERFACE => 'interface',
				T_TRAIT     => 'trait',
			);

			if ( defined( 'T_ENUM' ) ) {
				$kinds[ T_ENUM ] = 'enum';
			}

			return isset( $kinds[ $id ] ) ? $kinds[ $id ] : '';
		}

		/**
		 * The block of an if or elseif.
		 *
		 * @since 2.9.0
		 *
		 * @param array|null $chain  Chain of the branches before it, null when unknown or none.
		 * @param array[]    $absent Result of absent_names() for its condition.
		 * @param bool       $follows Whether there are branches before it.
		 *
		 * @return array See declared().
		 */
		private static function branch( $chain, $absent, $follows ) {
			list( $when_true, $when_false ) = $absent;

			$none = $follows && $chain ? $chain['none'] : array();
			$some = $follows ? ( $chain ? $chain['some'] : array() ) : null;

			return array(
				'in'    => array_merge( $none, $when_true ),
				'out'   => null === $some ? $when_false : array_intersect( $some, $when_false ),
				'chain' => array(
					'none' => array_merge( $none, $when_false ), // No branch ran.
					'some' => null === $some ? $when_true : array_intersect( $some, $when_true ), // One of them ran.
				),
			);
		}

		/**
		 * Which names a condition proves to be absent.
		 *
		 * @since 2.9.0
		 *
		 * @param array  $tokens    Tokens of the condition.
		 * @param string $namespace Current namespace with its trailing separator, or ''.
		 *
		 * @return array[] Names absent when it is true, names absent when it is false; see read_check().
		 */
		private static function absent_names( $tokens, $namespace ) {
			$nothing = array( array(), array() );

			if ( ! $tokens ) {
				return $nothing;
			}

			if ( '(' === $tokens[0][1] && count( $tokens ) - 1 === self::closing( $tokens, 0 ) ) {
				return self::absent_names( array_slice( $tokens, 1, -1 ), $namespace );
			}

			// From the operator that binds least to the one that binds most.
			foreach ( array( 'or', 'xor', 'and', '?', '||', '&&' ) as $operator ) {
				$parts = self::split( $tokens, array( $operator ) );

				if ( count( $parts ) < 2 ) {
					continue;
				}

				if ( 'xor' === $operator || '?' === $operator ) {
					return $nothing;
				}

				$result = null;
				$all    = 'and' === $operator || '&&' === $operator ? 0 : 1; // For "and" all parts hold when it is true, for "or" all fail when it is false.

				foreach ( $parts as $part ) {
					$absent = self::absent_names( $part, $namespace );

					if ( null === $result ) {
						$result = $absent;
					} else {
						$result[ $all ]     = array_merge( $result[ $all ], $absent[ $all ] );
						$result[ 1 - $all ] = array_intersect( $result[ 1 - $all ], $absent[ 1 - $all ] );
					}
				}

				return $result;
			}

			// `false === class_exists( 'A' )`.
			$parts = self::split( $tokens, array( '===', '==', '!==', '!=', '<>' ) );

			if ( 2 === count( $parts ) ) {
				foreach ( array( 0, 1 ) as $side ) {
					$value = 1 === count( $parts[ $side ] ) ? strtolower( ltrim( $parts[ $side ][0][1], '\\' ) ) : '';

					if ( 'true' === $value || 'false' === $value ) {
						$operator = $tokens[ count( $parts[0] ) ][1];
						$absent   = self::absent_names( $parts[ 1 - $side ], $namespace );

						return ( 'true' === $value ) === ( '=' === $operator[0] ) ? $absent : array_reverse( $absent );
					}
				}

				return $nothing;
			}

			if ( '!' === $tokens[0][1] ) {
				return array_reverse( self::absent_names( array_slice( $tokens, 1 ), $namespace ) );
			}

			$check = self::read_check( $tokens, $namespace );

			return '' === $check ? $nothing : array( array(), array( $check ) );
		}

		/**
		 * The name a `class_exists()`, `function_exists()` or `defined()` call looks for.
		 *
		 * @since 2.9.0
		 *
		 * @param array  $tokens    Tokens of the call, and nothing else.
		 * @param string $namespace Current namespace with its trailing separator, or ''.
		 *
		 * @return string Kind, "|" and the name in the form exists() takes; '' when this is no such call.
		 */
		private static function read_check( $tokens, $namespace ) {
			$text = '';

			foreach ( $tokens as $token ) {
				// Quotes mark a string; everything else is written as in the source.
				$text .= $token[1];
			}

			$name = '(?:[a-z_\x80-\xff][\w\x80-\xff]*\\\\)*[a-z_\x80-\xff][\w\x80-\xff]*';

			if ( ! preg_match(
				'/^\\\\?(?:(function|class|interface|trait|enum)_exists|(defined|is_callable))\((?:(__NAMESPACE__\.)?([\'"])([^\'"$]+)\4|(\\\\|namespace\\\\)?(' . $name . ')::class)(?:,(?:true|false))?,?\)$/i',
				$text,
				$call
			) ) {
				return '';
			}

			$kind = strtolower( $call[1] );

			if ( ! empty( $call[7] ) ) {
				$found = ( '\\' === $call[6] ? '' : $namespace ) . $call[7];
			} else {
				$found = ( '' === $call[3] ? '' : $namespace ) . self::string_name( $call[4] . $call[5] . $call[4] );
			}

			if ( 0 === strcasecmp( 'defined', $call[2] ) ) {
				return 'const|#' . $found;
			}

			$kind = '' === $kind ? 'function' : $kind;

			return $kind . '|' . strtolower( $found ) . ( 'function' === $kind ? '()' : '' );
		}

		/**
		 * The name written in a quoted string.
		 *
		 * @since 2.9.0
		 *
		 * @param string $quoted String with its quotes.
		 *
		 * @return string
		 */
		private static function string_name( $quoted ) {
			return ltrim( str_replace( '\\\\', '\\', substr( $quoted, 1, -1 ) ), '\\' );
		}

		/**
		 * Splits an expression at operators outside any bracket.
		 *
		 * @since 2.9.0
		 *
		 * @param array    $tokens    Tokens.
		 * @param string[] $operators Operators.
		 *
		 * @return array[] Tokens of each part.
		 */
		private static function split( $tokens, $operators ) {
			$parts = array( array() );
			$count = count( $tokens );

			for ( $i = 0; $i < $count; $i++ ) {
				if ( T_CONSTANT_ENCAPSED_STRING !== $tokens[ $i ][0] && in_array( strtolower( $tokens[ $i ][1] ), $operators, true ) ) {
					$parts[] = array();
					continue;
				}

				$end = self::closing( $tokens, $i );

				while ( $i < $end ) {
					$parts[ count( $parts ) - 1 ][] = $tokens[ $i++ ];
				}

				$parts[ count( $parts ) - 1 ][] = $tokens[ $i ];
			}

			return $parts;
		}

		/**
		 * The last token of a function or class body.
		 *
		 * @since 2.9.0
		 *
		 * @param array $tokens Tokens.
		 * @param int   $i      Index of the keyword.
		 *
		 * @return int Index.
		 */
		private static function body_end( $tokens, $i ) {
			$count = count( $tokens );

			for ( ++$i; $i < $count; $i++ ) {
				if ( 0 === $tokens[ $i ][0] && '{' === $tokens[ $i ][1] ) {
					return self::closing( $tokens, $i );
				}

				// Skip the parameters, whose defaults may hold braces.
				$i = self::closing( $tokens, $i );
			}

			return $count - 1;
		}

		/**
		 * The bracket that closes the one at this position.
		 *
		 * @since 2.9.0
		 *
		 * @param array $tokens Tokens.
		 * @param int   $i      Index.
		 *
		 * @return int Index; $i itself when there is no opening bracket there.
		 */
		private static function closing( $tokens, $i ) {
			$depth = 0;
			$count = count( $tokens );
			$opens = array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES );

			if ( defined( 'T_ATTRIBUTE' ) ) {
				$opens[] = T_ATTRIBUTE;
			}

			for ( $j = $i; $j < $count; $j++ ) {
				list( $id, $text ) = $tokens[ $j ];

				if ( in_array( $id, $opens, true ) || ( 0 === $id && in_array( $text, array( '(', '[', '{' ), true ) ) ) {
					++$depth;
				} elseif ( 0 === $id && in_array( $text, array( ')', ']', '}' ), true ) ) {
					--$depth;
				}

				if ( $depth < 1 ) {
					return $j === $i || 0 === $depth ? $j : $i;
				}
			}

			return $count - 1;
		}

		/**
		 * Tokens without white space and comments, all in one shape.
		 *
		 * @since 2.9.0
		 *
		 * @param string $php PHP source.
		 *
		 * @return array[] Each: token id (0 for a single character), text.
		 */
		private static function significant_tokens( $php ) {
			$tokens = array();

			foreach ( token_get_all( (string) $php ) as $token ) {
				if ( ! is_array( $token ) ) {
					$tokens[] = array( 0, $token );
				} elseif ( T_CLOSE_TAG === $token[0] ) {
					// Ends a statement, like a semicolon.
					$tokens[] = array( 0, ';' );
				} elseif ( ! in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG, T_INLINE_HTML ), true ) ) {
					$tokens[] = array( $token[0], $token[1] );
				}
			}

			return $tokens;
		}
	}
}
