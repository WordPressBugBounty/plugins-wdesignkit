<?php
/**
 * Server-side Bricks widget generator.
 *
 * Port of src/widget-builder/file-creation/bricks_file.js (+ Bricks_data,
 * SplitSelectorsForBricks, BricksGradientValue and RepeaterDefault from
 * src/widget-builder/components-data/component_custom.js). The browser used
 * to build the widget PHP/JS/CSS as strings and post them; the server now
 * builds the same files from the widget definition JSON only, so a request
 * can never smuggle executable PHP into the uploads folder.
 *
 * Every value taken from the JSON that lands inside generated PHP is emitted
 * as data: string literals are escaped, identifiers are restricted to
 * [A-Za-z0-9_], raw numbers and booleans are validated, PHP operators and
 * sanitizer callbacks come from allowlists. User HTML is only ever placed
 * inside single-quoted PHP string literals.
 *
 * @package wdesignkit
 * @since   2.8.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Wdkit_Generator_Bricks_Html' ) ) {

	/**
	 * Minimal HTML5 parser and serializer used by the Bricks generator.
	 *
	 * The browser generator relied on DOMParser ( 'text/html' ) followed by
	 * head.innerHTML + body.innerHTML, querySelectorAll( '[data-x]' ) and outerHTML.
	 * This class reproduces that tokenizer / tree construction / serialization
	 * (WHATWG HTML, scripting disabled, Chromium attribute escaping) closely enough
	 * that the generated markup is byte-identical for widget templates.
	 *
	 * @since 2.8.7
	 */
	class Wdkit_Generator_Bricks_Html {

		/** Marker entry in the list of active formatting elements. */
		const MARKER = '__wdkit_marker__';

		/**
		 * Input string.
		 *
		 * @var string
		 */
		private $in = '';

		/**
		 * Input length.
		 *
		 * @var int
		 */
		private $len = 0;

		/**
		 * Tokenizer position.
		 *
		 * @var int
		 */
		private $pos = 0;

		/**
		 * Tokenizer content state: data|rcdata|rawtext|script|plaintext.
		 *
		 * @var string
		 */
		private $tstate = 'data';

		/**
		 * Last start tag name, used for appropriate end tags.
		 *
		 * @var string
		 */
		private $last_start = '';

		/**
		 * Document node.
		 *
		 * @var object
		 */
		private $doc;

		/**
		 * Head element pointer.
		 *
		 * @var object|null
		 */
		private $head_el = null;

		/**
		 * Form element pointer.
		 *
		 * @var object|null
		 */
		private $form_el = null;

		/**
		 * Stack of open elements (index 0 = html).
		 *
		 * @var array
		 */
		private $open = array();

		/**
		 * List of active formatting elements.
		 *
		 * @var array
		 */
		private $afe = array();

		/**
		 * Insertion mode.
		 *
		 * @var string
		 */
		private $mode = 'initial';

		/**
		 * Original insertion mode.
		 *
		 * @var string
		 */
		private $orig_mode = '';

		/**
		 * Template insertion modes.
		 *
		 * @var array
		 */
		private $template_modes = array();

		/**
		 * Frameset-ok flag.
		 *
		 * @var bool
		 */
		private $frameset_ok = true;

		/**
		 * Foster parenting flag.
		 *
		 * @var bool
		 */
		private $foster = false;

		/**
		 * Quirks mode flag.
		 *
		 * @var bool
		 */
		private $quirks = false;

		/**
		 * Pending table character tokens.
		 *
		 * @var string
		 */
		private $table_text = '';

		/**
		 * Skip one leading newline (pre, listing, textarea).
		 *
		 * @var bool
		 */
		private $skip_nl = false;

		/**
		 * Parsing stopped.
		 *
		 * @var bool
		 */
		private $stopped = false;

		const SPECIAL = array( 'address', 'applet', 'area', 'article', 'aside', 'base', 'basefont', 'bgsound', 'blockquote', 'body', 'br', 'button', 'caption', 'center', 'col', 'colgroup', 'dd', 'details', 'dir', 'div', 'dl', 'dt', 'embed', 'fieldset', 'figcaption', 'figure', 'footer', 'form', 'frame', 'frameset', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'head', 'header', 'hgroup', 'hr', 'html', 'iframe', 'img', 'input', 'keygen', 'li', 'link', 'listing', 'main', 'marquee', 'menu', 'meta', 'nav', 'noembed', 'noframes', 'noscript', 'object', 'ol', 'p', 'param', 'plaintext', 'pre', 'script', 'search', 'section', 'select', 'source', 'style', 'summary', 'table', 'tbody', 'td', 'template', 'textarea', 'tfoot', 'th', 'thead', 'title', 'tr', 'track', 'ul', 'wbr', 'xmp' );

		const VOID = array( 'area', 'base', 'basefont', 'bgsound', 'br', 'col', 'embed', 'frame', 'hr', 'img', 'input', 'keygen', 'link', 'meta', 'param', 'source', 'track', 'wbr' );

		const RAW_TEXT_PARENTS = array( 'style', 'script', 'xmp', 'iframe', 'noembed', 'noframes', 'plaintext' );

		const IMPLIED_END = array( 'dd', 'dt', 'li', 'optgroup', 'option', 'p', 'rb', 'rp', 'rt', 'rtc' );

		const FORMATTING = array( 'a', 'b', 'big', 'code', 'em', 'font', 'i', 'nobr', 's', 'small', 'strike', 'strong', 'tt', 'u' );

		const HEADINGS = array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' );

		const LEGACY_REFS = array( 'AElig', 'AMP', 'Aacute', 'Acirc', 'Agrave', 'Aring', 'Atilde', 'Auml', 'COPY', 'Ccedil', 'ETH', 'Eacute', 'Ecirc', 'Egrave', 'Euml', 'GT', 'Iacute', 'Icirc', 'Igrave', 'Iuml', 'LT', 'Ntilde', 'Oacute', 'Ocirc', 'Ograve', 'Oslash', 'Otilde', 'Ouml', 'QUOT', 'REG', 'THORN', 'Uacute', 'Ucirc', 'Ugrave', 'Uuml', 'Yacute', 'aacute', 'acirc', 'acute', 'aelig', 'agrave', 'amp', 'aring', 'atilde', 'auml', 'brvbar', 'ccedil', 'cedil', 'cent', 'copy', 'curren', 'deg', 'divide', 'eacute', 'ecirc', 'egrave', 'eth', 'euml', 'frac12', 'frac14', 'frac34', 'gt', 'iacute', 'icirc', 'iexcl', 'igrave', 'iquest', 'iuml', 'laquo', 'lt', 'macr', 'micro', 'middot', 'nbsp', 'not', 'ntilde', 'oacute', 'ocirc', 'ograve', 'ordf', 'ordm', 'oslash', 'otilde', 'ouml', 'para', 'plusmn', 'pound', 'quot', 'raquo', 'reg', 'sect', 'shy', 'sup1', 'sup2', 'sup3', 'szlig', 'thorn', 'times', 'uacute', 'ucirc', 'ugrave', 'uml', 'uuml', 'yacute', 'yen', 'yuml' );

		const C1_MAP = array( 0x80 => 0x20AC, 0x82 => 0x201A, 0x83 => 0x0192, 0x84 => 0x201E, 0x85 => 0x2026, 0x86 => 0x2020, 0x87 => 0x2021, 0x88 => 0x02C6, 0x89 => 0x2030, 0x8A => 0x0160, 0x8B => 0x2039, 0x8C => 0x0152, 0x8E => 0x017D, 0x91 => 0x2018, 0x92 => 0x2019, 0x93 => 0x201C, 0x94 => 0x201D, 0x95 => 0x2022, 0x96 => 0x2013, 0x97 => 0x2014, 0x98 => 0x02DC, 0x99 => 0x2122, 0x9A => 0x0161, 0x9B => 0x203A, 0x9C => 0x0153, 0x9E => 0x017E, 0x9F => 0x0178 );

		const SVG_TAGS = array( 'altglyph' => 'altGlyph', 'altglyphdef' => 'altGlyphDef', 'altglyphitem' => 'altGlyphItem', 'animatecolor' => 'animateColor', 'animatemotion' => 'animateMotion', 'animatetransform' => 'animateTransform', 'clippath' => 'clipPath', 'feblend' => 'feBlend', 'fecolormatrix' => 'feColorMatrix', 'fecomponenttransfer' => 'feComponentTransfer', 'fecomposite' => 'feComposite', 'feconvolvematrix' => 'feConvolveMatrix', 'fediffuselighting' => 'feDiffuseLighting', 'fedisplacementmap' => 'feDisplacementMap', 'fedistantlight' => 'feDistantLight', 'fedropshadow' => 'feDropShadow', 'feflood' => 'feFlood', 'fefunca' => 'feFuncA', 'fefuncb' => 'feFuncB', 'fefuncg' => 'feFuncG', 'fefuncr' => 'feFuncR', 'fegaussianblur' => 'feGaussianBlur', 'feimage' => 'feImage', 'femerge' => 'feMerge', 'femergenode' => 'feMergeNode', 'femorphology' => 'feMorphology', 'feoffset' => 'feOffset', 'fepointlight' => 'fePointLight', 'fespecularlighting' => 'feSpecularLighting', 'fespotlight' => 'feSpotLight', 'fetile' => 'feTile', 'feturbulence' => 'feTurbulence', 'foreignobject' => 'foreignObject', 'glyphref' => 'glyphRef', 'lineargradient' => 'linearGradient', 'radialgradient' => 'radialGradient', 'textpath' => 'textPath' );

		const SVG_ATTRS = array( 'attributename' => 'attributeName', 'attributetype' => 'attributeType', 'basefrequency' => 'baseFrequency', 'baseprofile' => 'baseProfile', 'calcmode' => 'calcMode', 'clippathunits' => 'clipPathUnits', 'diffuseconstant' => 'diffuseConstant', 'edgemode' => 'edgeMode', 'filterunits' => 'filterUnits', 'glyphref' => 'glyphRef', 'gradienttransform' => 'gradientTransform', 'gradientunits' => 'gradientUnits', 'kernelmatrix' => 'kernelMatrix', 'kernelunitlength' => 'kernelUnitLength', 'keypoints' => 'keyPoints', 'keysplines' => 'keySplines', 'keytimes' => 'keyTimes', 'lengthadjust' => 'lengthAdjust', 'limitingconeangle' => 'limitingConeAngle', 'markerheight' => 'markerHeight', 'markerunits' => 'markerUnits', 'markerwidth' => 'markerWidth', 'maskcontentunits' => 'maskContentUnits', 'maskunits' => 'maskUnits', 'numoctaves' => 'numOctaves', 'pathlength' => 'pathLength', 'patterncontentunits' => 'patternContentUnits', 'patterntransform' => 'patternTransform', 'patternunits' => 'patternUnits', 'pointsatx' => 'pointsAtX', 'pointsaty' => 'pointsAtY', 'pointsatz' => 'pointsAtZ', 'preservealpha' => 'preserveAlpha', 'preserveaspectratio' => 'preserveAspectRatio', 'primitiveunits' => 'primitiveUnits', 'refx' => 'refX', 'refy' => 'refY', 'repeatcount' => 'repeatCount', 'repeatdur' => 'repeatDur', 'requiredextensions' => 'requiredExtensions', 'requiredfeatures' => 'requiredFeatures', 'specularconstant' => 'specularConstant', 'specularexponent' => 'specularExponent', 'spreadmethod' => 'spreadMethod', 'startoffset' => 'startOffset', 'stddeviation' => 'stdDeviation', 'stitchtiles' => 'stitchTiles', 'surfacescale' => 'surfaceScale', 'systemlanguage' => 'systemLanguage', 'tablevalues' => 'tableValues', 'targetx' => 'targetX', 'targety' => 'targetY', 'textlength' => 'textLength', 'viewbox' => 'viewBox', 'viewtarget' => 'viewTarget', 'xchannelselector' => 'xChannelSelector', 'ychannelselector' => 'yChannelSelector', 'zoomandpan' => 'zoomAndPan' );

		const BREAKOUT = array( 'b', 'big', 'blockquote', 'body', 'br', 'center', 'code', 'dd', 'div', 'dl', 'dt', 'em', 'embed', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'head', 'hr', 'i', 'img', 'li', 'listing', 'menu', 'meta', 'nobr', 'ol', 'p', 'pre', 'ruby', 's', 'small', 'span', 'strong', 'strike', 'sub', 'sup', 'table', 'tt', 'u', 'ul', 'var' );

		/*
		 * ---------------------------------------------------------------------
		 * Public API.
		 * ---------------------------------------------------------------------
		 */

		/**
		 * Parse a full document the way DOMParser( 'text/html' ) does.
		 *
		 * @param string $html Markup.
		 * @return object Document node with ->head and ->body.
		 */
		public static function parse( $html ) {
			$parser = new self();
			return $parser->run( (string) $html );
		}

		/**
		 * The JS idiom head.innerHTML + body.innerHTML.
		 *
		 * @param string $html Markup.
		 * @return string
		 */
		public static function normalize( $html ) {
			$doc = self::parse( $html );
			return self::inner_html( $doc->head ) . self::inner_html( $doc->body );
		}

		/**
		 * Serialize the children of a node.
		 *
		 * @param object|null $node Node.
		 * @return string
		 */
		public static function inner_html( $node ) {
			if ( null === $node ) {
				return '';
			}
			$out = '';
			foreach ( $node->children as $child ) {
				$out .= self::serialize_node( $child, $node );
			}
			return $out;
		}

		/**
		 * Serialize a node including itself.
		 *
		 * @param object $node Node.
		 * @return string
		 */
		public static function outer_html( $node ) {
			return self::serialize_node( $node, $node->parent );
		}

		/**
		 * Elements below $root (document order) carrying attribute $attr, like querySelectorAll( '[attr]' ).
		 *
		 * @param object $root  Document or element.
		 * @param string $attr  Attribute name.
		 * @param bool   $first Stop at the first match.
		 * @return array
		 */
		public static function query_attr( $root, $attr, $first = false ) {
			$found = array();
			$lower = strtolower( $attr );
			$stack = array_reverse( $root->children );
			while ( ! empty( $stack ) ) {
				$node = array_pop( $stack );
				if ( 'el' !== $node->type ) {
					continue;
				}
				$want = ( 'html' === $node->ns ) ? $lower : $attr;
				if ( array_key_exists( $want, $node->attrs ) ) {
					$found[] = $node;
					if ( $first ) {
						return $found;
					}
				}
				for ( $i = count( $node->children ) - 1; $i >= 0; $i-- ) {
					$stack[] = $node->children[ $i ];
				}
			}
			return $found;
		}

		/*
		 * ---------------------------------------------------------------------
		 * Serialization.
		 * ---------------------------------------------------------------------
		 */

		/**
		 * Serialize one node.
		 *
		 * @param object      $node   Node.
		 * @param object|null $parent Parent node.
		 * @return string
		 */
		private static function serialize_node( $node, $parent ) {
			if ( 'text' === $node->type ) {
				if ( $parent && 'el' === $parent->type && 'html' === $parent->ns && in_array( $parent->name, self::RAW_TEXT_PARENTS, true ) ) {
					return $node->data;
				}
				return str_replace( array( '&', "\xC2\xA0", '<', '>' ), array( '&amp;', '&nbsp;', '&lt;', '&gt;' ), $node->data );
			}
			if ( 'comment' === $node->type ) {
				return '<!--' . $node->data . '-->';
			}
			if ( 'el' !== $node->type ) {
				return '';
			}
			$out = '<' . $node->name;
			foreach ( $node->attrs as $name => $value ) {
				$out .= ' ' . $name . '="' . str_replace( array( '&', "\xC2\xA0", '"', '<', '>' ), array( '&amp;', '&nbsp;', '&quot;', '&lt;', '&gt;' ), $value ) . '"';
			}
			$out .= '>';
			if ( 'html' === $node->ns && in_array( $node->name, self::VOID, true ) ) {
				return $out;
			}
			foreach ( $node->children as $child ) {
				$out .= self::serialize_node( $child, $node );
			}
			return $out . '</' . $node->name . '>';
		}

		/*
		 * ---------------------------------------------------------------------
		 * Nodes.
		 * ---------------------------------------------------------------------
		 */

		/**
		 * Create an element node.
		 *
		 * @param string $name  Tag name.
		 * @param array  $attrs Attributes.
		 * @param string $ns    Namespace (html|svg|math).
		 * @return object
		 */
		private static function make_el( $name, $attrs = array(), $ns = 'html' ) {
			return (object) array(
				'type'     => 'el',
				'name'     => $name,
				'ns'       => $ns,
				'attrs'    => $attrs,
				'children' => array(),
				'parent'   => null,
			);
		}

		/**
		 * Index of a child in its parent.
		 *
		 * @param object $parent Parent.
		 * @param object $child  Child.
		 * @return int
		 */
		private static function child_index( $parent, $child ) {
			foreach ( $parent->children as $i => $c ) {
				if ( $c === $child ) {
					return $i;
				}
			}
			return -1;
		}

		/**
		 * Detach a node from its parent.
		 *
		 * @param object $node Node.
		 */
		private static function detach( $node ) {
			if ( $node->parent ) {
				$i = self::child_index( $node->parent, $node );
				if ( $i > -1 ) {
					array_splice( $node->parent->children, $i, 1 );
				}
				$node->parent = null;
			}
		}

		/**
		 * Insert $node into $parent before $before (or append).
		 *
		 * @param object      $parent Parent.
		 * @param object      $node   Node.
		 * @param object|null $before Reference child.
		 */
		private static function insert_at( $parent, $node, $before = null ) {
			self::detach( $node );
			$node->parent = $parent;
			if ( null === $before ) {
				$parent->children[] = $node;
				return;
			}
			$i = self::child_index( $parent, $before );
			if ( $i < 0 ) {
				$parent->children[] = $node;
			} else {
				array_splice( $parent->children, $i, 0, array( $node ) );
			}
		}

		/*
		 * ---------------------------------------------------------------------
		 * Character references.
		 * ---------------------------------------------------------------------
		 */

		/**
		 * UTF-8 encode a code point.
		 *
		 * @param int $cp Code point.
		 * @return string
		 */
		private static function utf8( $cp ) {
			if ( $cp < 0x80 ) {
				return chr( $cp );
			}
			if ( $cp < 0x800 ) {
				return chr( 0xC0 | ( $cp >> 6 ) ) . chr( 0x80 | ( $cp & 0x3F ) );
			}
			if ( $cp < 0x10000 ) {
				return chr( 0xE0 | ( $cp >> 12 ) ) . chr( 0x80 | ( ( $cp >> 6 ) & 0x3F ) ) . chr( 0x80 | ( $cp & 0x3F ) );
			}
			return chr( 0xF0 | ( $cp >> 18 ) ) . chr( 0x80 | ( ( $cp >> 12 ) & 0x3F ) ) . chr( 0x80 | ( ( $cp >> 6 ) & 0x3F ) ) . chr( 0x80 | ( $cp & 0x3F ) );
		}

		/**
		 * Decode character references in a text run or attribute value.
		 *
		 * @param string $s       Raw text.
		 * @param bool   $in_attr Attribute value mode.
		 * @return string
		 */
		private static function decode( $s, $in_attr ) {
			if ( false === strpos( $s, '&' ) ) {
				return $s;
			}
			$out = '';
			$n   = strlen( $s );
			$i   = 0;
			while ( $i < $n ) {
				$amp = strpos( $s, '&', $i );
				if ( false === $amp ) {
					$out .= substr( $s, $i );
					break;
				}
				$out .= substr( $s, $i, $amp - $i );
				$i    = $amp + 1;
				if ( $i < $n && '#' === $s[ $i ] ) {
					$j   = $i + 1;
					$hex = false;
					if ( $j < $n && ( 'x' === $s[ $j ] || 'X' === $s[ $j ] ) ) {
						$hex = true;
						$j++;
					}
					$k = $j;
					while ( $k < $n && ( $hex ? ctype_xdigit( $s[ $k ] ) : ctype_digit( $s[ $k ] ) ) ) {
						$k++;
					}
					if ( $k === $j ) {
						$out .= '&';
						continue;
					}
					$digits = ltrim( substr( $s, $j, $k - $j ), '0' );
					if ( '' === $digits ) {
						$cp = 0;
					} elseif ( strlen( $digits ) > 8 ) {
						$cp = 0x110000;
					} else {
						$cp = $hex ? hexdec( $digits ) : (int) $digits;
					}
					if ( $k < $n && ';' === $s[ $k ] ) {
						$k++;
					}
					if ( 0 === $cp || $cp > 0x10FFFF || ( $cp >= 0xD800 && $cp <= 0xDFFF ) ) {
						$cp = 0xFFFD;
					} elseif ( isset( self::C1_MAP[ $cp ] ) ) {
						$cp = self::C1_MAP[ $cp ];
					}
					$out .= self::utf8( $cp );
					$i    = $k;
					continue;
				}
				$k = $i;
				while ( $k < $n && ctype_alnum( $s[ $k ] ) ) {
					$k++;
				}
				if ( $k === $i ) {
					$out .= '&';
					continue;
				}
				$name = substr( $s, $i, $k - $i );
				if ( $k < $n && ';' === $s[ $k ] ) {
					$full    = '&' . $name . ';';
					$decoded = html_entity_decode( $full, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
					if ( $decoded !== $full ) {
						$out .= $decoded;
						$i    = $k + 1;
						continue;
					}
				}
				$best = '';
				foreach ( self::LEGACY_REFS as $legacy ) {
					if ( strlen( $legacy ) > strlen( $best ) && 0 === strncmp( $name, $legacy, strlen( $legacy ) ) ) {
						$best = $legacy;
					}
				}
				if ( '' === $best ) {
					$out .= '&';
					continue;
				}
				$after = $i + strlen( $best );
				if ( $in_attr && $after < $n && ( '=' === $s[ $after ] || ctype_alnum( $s[ $after ] ) ) ) {
					$out .= '&';
					continue;
				}
				$out .= html_entity_decode( '&' . $best . ';', ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$i    = $after;
			}
			return $out;
		}

		/*
		 * ---------------------------------------------------------------------
		 * Tokenizer.
		 * ---------------------------------------------------------------------
		 */

		/**
		 * Is the byte HTML whitespace (tab, LF, FF, space)?
		 *
		 * @param string $c Byte.
		 * @return bool
		 */
		private static function is_ws( $c ) {
			return "\t" === $c || "\n" === $c || "\f" === $c || ' ' === $c;
		}

		/**
		 * Next token.
		 *
		 * @return array
		 */
		private function next_token() {
			if ( $this->pos >= $this->len ) {
				return array( 'type' => 'eof' );
			}
			if ( 'plaintext' === $this->tstate ) {
				$text      = substr( $this->in, $this->pos );
				$this->pos = $this->len;
				return array(
					'type' => 'chars',
					'data' => str_replace( "\0", "\xEF\xBF\xBD", $text ),
				);
			}
			if ( 'data' !== $this->tstate ) {
				$p    = $this->pos;
				$name = $this->last_start;
				$nlen = strlen( $name );
				while ( true ) {
					$lt = strpos( $this->in, '</', $p );
					if ( false === $lt ) {
						$end = $this->len;
						break;
					}
					if ( '' !== $name && 0 === strncasecmp( substr( $this->in, $lt + 2, $nlen ), $name, $nlen ) && $lt + 2 + $nlen < $this->len ) {
						$c = $this->in[ $lt + 2 + $nlen ];
						if ( self::is_ws( $c ) || '/' === $c || '>' === $c ) {
							$end = $lt;
							break;
						}
					}
					$p = $lt + 2;
				}
				$text      = substr( $this->in, $this->pos, $end - $this->pos );
				$state     = $this->tstate;
				$this->pos = $end;
				if ( $end < $this->len ) {
					$this->tstate = 'data';
				}
				if ( '' === $text ) {
					return $this->next_token();
				}
				$text = str_replace( "\0", "\xEF\xBF\xBD", $text );
				if ( 'rcdata' === $state ) {
					$text = self::decode( $text, false );
				}
				return array(
					'type' => 'chars',
					'data' => $text,
				);
			}
			if ( '<' !== $this->in[ $this->pos ] ) {
				$lt        = strpos( $this->in, '<', $this->pos );
				$end       = ( false === $lt ) ? $this->len : $lt;
				$text      = substr( $this->in, $this->pos, $end - $this->pos );
				$this->pos = $end;
				return array(
					'type' => 'chars',
					'data' => self::decode( $text, false ),
				);
			}
			return $this->tag_open();
		}

		/**
		 * Tag open state ('<' at $this->pos).
		 *
		 * @return array
		 */
		private function tag_open() {
			$p    = $this->pos;
			$next = ( $p + 1 < $this->len ) ? $this->in[ $p + 1 ] : '';
			if ( '!' === $next ) {
				if ( '--' === substr( $this->in, $p + 2, 2 ) ) {
					return $this->comment( $p + 4 );
				}
				if ( 0 === strcasecmp( substr( $this->in, $p + 2, 7 ), 'doctype' ) ) {
					return $this->doctype( $p + 9 );
				}
				if ( '[CDATA[' === substr( $this->in, $p + 2, 7 ) ) {
					$acn = $this->current();
					if ( $acn && 'html' !== $acn->ns ) {
						$end       = strpos( $this->in, ']]>', $p + 9 );
						$stop      = ( false === $end ) ? $this->len : $end;
						$text      = substr( $this->in, $p + 9, $stop - $p - 9 );
						$this->pos = ( false === $end ) ? $this->len : $end + 3;
						if ( '' === $text ) {
							return $this->next_token();
						}
						return array(
							'type' => 'chars',
							'data' => $text,
						);
					}
				}
				return $this->bogus_comment( $p + 2 );
			}
			if ( '/' === $next ) {
				$c = ( $p + 2 < $this->len ) ? $this->in[ $p + 2 ] : '';
				if ( '' === $c ) {
					$this->pos = $this->len;
					return array(
						'type' => 'chars',
						'data' => '</',
					);
				}
				if ( ctype_alpha( $c ) ) {
					return $this->tag( $p + 2, true );
				}
				if ( '>' === $c ) {
					$this->pos = $p + 3;
					return $this->next_token();
				}
				return $this->bogus_comment( $p + 2 );
			}
			if ( '' !== $next && ctype_alpha( $next ) ) {
				return $this->tag( $p + 1, false );
			}
			if ( '?' === $next ) {
				return $this->bogus_comment( $p + 1 );
			}
			$this->pos = $p + 1;
			return array(
				'type' => 'chars',
				'data' => '<',
			);
		}

		/**
		 * Comment starting after '<!--'.
		 *
		 * @param int $start Offset after '<!--'.
		 * @return array
		 */
		private function comment( $start ) {
			if ( '>' === substr( $this->in, $start, 1 ) ) {
				$this->pos = $start + 1;
				return array(
					'type' => 'comment',
					'data' => '',
				);
			}
			if ( '->' === substr( $this->in, $start, 2 ) ) {
				$this->pos = $start + 2;
				return array(
					'type' => 'comment',
					'data' => '',
				);
			}
			$a = strpos( $this->in, '-->', $start );
			$b = strpos( $this->in, '--!>', $start );
			if ( false === $a && false === $b ) {
				$data = substr( $this->in, $start );
				if ( '--' === substr( $data, -2 ) ) {
					$data = substr( $data, 0, -2 );
				} elseif ( '-' === substr( $data, -1 ) ) {
					$data = substr( $data, 0, -1 );
				}
				$this->pos = $this->len;
			} elseif ( false !== $a && ( false === $b || $a <= $b ) ) {
				$data      = substr( $this->in, $start, $a - $start );
				$this->pos = $a + 3;
			} else {
				$data      = substr( $this->in, $start, $b - $start );
				$this->pos = $b + 4;
			}
			return array(
				'type' => 'comment',
				'data' => str_replace( "\0", "\xEF\xBF\xBD", $data ),
			);
		}

		/**
		 * Bogus comment from $start to the next '>'.
		 *
		 * @param int $start Data start.
		 * @return array
		 */
		private function bogus_comment( $start ) {
			$gt        = strpos( $this->in, '>', $start );
			$end       = ( false === $gt ) ? $this->len : $gt;
			$data      = substr( $this->in, $start, $end - $start );
			$this->pos = ( false === $gt ) ? $this->len : $gt + 1;
			return array(
				'type' => 'comment',
				'data' => str_replace( "\0", "\xEF\xBF\xBD", $data ),
			);
		}

		/**
		 * DOCTYPE after '<!doctype'.
		 *
		 * @param int $start Offset.
		 * @return array
		 */
		private function doctype( $start ) {
			$gt        = strpos( $this->in, '>', $start );
			$end       = ( false === $gt ) ? $this->len : $gt;
			$body      = trim( substr( $this->in, $start, $end - $start ), " \t\n\f" );
			$this->pos = ( false === $gt ) ? $this->len : $gt + 1;
			$parts     = preg_split( '/[\t\n\f ]+/', $body );
			return array(
				'type' => 'doctype',
				'name' => strtolower( (string) $parts[0] ),
				'rest' => count( $parts ) > 1,
				'eof'  => false === $gt,
			);
		}

		/**
		 * Start or end tag beginning with the tag name at $p.
		 *
		 * @param int  $p      Offset of the first name character.
		 * @param bool $is_end End tag.
		 * @return array
		 */
		private function tag( $p, $is_end ) {
			$in    = $this->in;
			$n     = $this->len;
			$name  = '';
			$attrs = array();
			$self  = false;
			while ( $p < $n ) {
				$c = $in[ $p ];
				if ( self::is_ws( $c ) || '/' === $c || '>' === $c ) {
					break;
				}
				$name .= ( "\0" === $c ) ? "\xEF\xBF\xBD" : $c;
				$p++;
			}
			$name = strtolower( $name );
			// Attributes.
			while ( true ) {
				while ( $p < $n && self::is_ws( $in[ $p ] ) ) {
					$p++;
				}
				if ( $p >= $n ) {
					$this->pos = $n;
					return array( 'type' => 'eof' );
				}
				$c = $in[ $p ];
				if ( '>' === $c ) {
					$p++;
					break;
				}
				if ( '/' === $c ) {
					$p++;
					if ( $p < $n && '>' === $in[ $p ] ) {
						$self = true;
						$p++;
						break;
					}
					continue;
				}
				// Attribute name.
				$aname = '';
				if ( '=' === $c ) {
					$aname = '=';
					$p++;
				}
				while ( $p < $n ) {
					$c = $in[ $p ];
					if ( self::is_ws( $c ) || '/' === $c || '>' === $c || '=' === $c ) {
						break;
					}
					$aname .= ( "\0" === $c ) ? "\xEF\xBF\xBD" : $c;
					$p++;
				}
				$aname = strtolower( $aname );
				// After attribute name.
				while ( $p < $n && self::is_ws( $in[ $p ] ) ) {
					$p++;
				}
				$value = '';
				if ( $p < $n && '=' === $in[ $p ] ) {
					$p++;
					while ( $p < $n && self::is_ws( $in[ $p ] ) ) {
						$p++;
					}
					if ( $p >= $n ) {
						$this->pos = $n;
						return array( 'type' => 'eof' );
					}
					$q = $in[ $p ];
					if ( '"' === $q || "'" === $q ) {
						$close = strpos( $in, $q, $p + 1 );
						if ( false === $close ) {
							$this->pos = $n;
							return array( 'type' => 'eof' );
						}
						$value = self::decode( str_replace( "\0", "\xEF\xBF\xBD", substr( $in, $p + 1, $close - $p - 1 ) ), true );
						$p     = $close + 1;
						if ( $p < $n && ! self::is_ws( $in[ $p ] ) && '/' !== $in[ $p ] && '>' !== $in[ $p ] ) {
							// Missing whitespace between attributes: reconsume in before attribute name.
							$p = $p;
						}
					} elseif ( '>' !== $q ) {
						$start = $p;
						while ( $p < $n && ! self::is_ws( $in[ $p ] ) && '>' !== $in[ $p ] ) {
							$p++;
						}
						if ( $p >= $n ) {
							$this->pos = $n;
							return array( 'type' => 'eof' );
						}
						$value = self::decode( str_replace( "\0", "\xEF\xBF\xBD", substr( $in, $start, $p - $start ) ), true );
					}
				}
				if ( '' !== $aname && ! array_key_exists( $aname, $attrs ) ) {
					$attrs[ $aname ] = $value;
				}
			}
			$this->pos = $p;
			if ( $is_end ) {
				return array(
					'type' => 'end',
					'name' => $name,
				);
			}
			$this->last_start = $name;
			return array(
				'type'  => 'start',
				'name'  => $name,
				'attrs' => $attrs,
				'self'  => $self,
			);
		}

		/*
		 * ---------------------------------------------------------------------
		 * Tree construction helpers.
		 * ---------------------------------------------------------------------
		 */

		/**
		 * Current node.
		 *
		 * @return object|null
		 */
		private function current() {
			return empty( $this->open ) ? null : $this->open[ count( $this->open ) - 1 ];
		}

		/**
		 * Is the current node an HTML element with one of the names?
		 *
		 * @param array|string $names Names.
		 * @return bool
		 */
		private function current_is( $names ) {
			$cur = $this->current();
			return $cur && 'html' === $cur->ns && in_array( $cur->name, (array) $names, true );
		}

		/**
		 * Is the element special?
		 *
		 * @param object $el Element.
		 * @return bool
		 */
		private static function is_special( $el ) {
			if ( 'html' === $el->ns ) {
				return in_array( $el->name, self::SPECIAL, true );
			}
			if ( 'math' === $el->ns ) {
				return in_array( $el->name, array( 'mi', 'mo', 'mn', 'ms', 'mtext', 'annotation-xml' ), true );
			}
			return in_array( $el->name, array( 'foreignObject', 'desc', 'title' ), true );
		}

		/**
		 * Element in a given scope.
		 *
		 * @param array|string $names Target names (HTML).
		 * @param string       $scope default|list|button|table|select.
		 * @return bool
		 */
		private function in_scope( $names, $scope = 'default' ) {
			$names = (array) $names;
			for ( $i = count( $this->open ) - 1; $i >= 0; $i-- ) {
				$node = $this->open[ $i ];
				if ( 'html' === $node->ns && in_array( $node->name, $names, true ) ) {
					return true;
				}
				if ( 'select' === $scope ) {
					if ( ! ( 'html' === $node->ns && in_array( $node->name, array( 'optgroup', 'option' ), true ) ) ) {
						return false;
					}
					continue;
				}
				if ( 'table' === $scope ) {
					if ( 'html' === $node->ns && in_array( $node->name, array( 'html', 'table', 'template' ), true ) ) {
						return false;
					}
					continue;
				}
				if ( 'html' === $node->ns ) {
					$boundary = array( 'applet', 'caption', 'html', 'table', 'td', 'th', 'marquee', 'object', 'template' );
					if ( 'list' === $scope ) {
						$boundary[] = 'ol';
						$boundary[] = 'ul';
					}
					if ( 'button' === $scope ) {
						$boundary[] = 'button';
					}
					if ( in_array( $node->name, $boundary, true ) ) {
						return false;
					}
				} elseif ( 'math' === $node->ns ) {
					if ( in_array( $node->name, array( 'mi', 'mo', 'mn', 'ms', 'mtext', 'annotation-xml' ), true ) ) {
						return false;
					}
				} elseif ( in_array( $node->name, array( 'foreignObject', 'desc', 'title' ), true ) ) {
					return false;
				}
			}
			return false;
		}

		/**
		 * Is an element (by identity) in scope?
		 *
		 * @param object $target Element.
		 * @return bool
		 */
		private function el_in_scope( $target ) {
			for ( $i = count( $this->open ) - 1; $i >= 0; $i-- ) {
				$node = $this->open[ $i ];
				if ( $node === $target ) {
					return true;
				}
				if ( 'html' === $node->ns && in_array( $node->name, array( 'applet', 'caption', 'html', 'table', 'td', 'th', 'marquee', 'object', 'template' ), true ) ) {
					return false;
				}
				if ( 'math' === $node->ns && in_array( $node->name, array( 'mi', 'mo', 'mn', 'ms', 'mtext', 'annotation-xml' ), true ) ) {
					return false;
				}
				if ( 'svg' === $node->ns && in_array( $node->name, array( 'foreignObject', 'desc', 'title' ), true ) ) {
					return false;
				}
			}
			return false;
		}

		/**
		 * Index of element in the stack of open elements.
		 *
		 * @param object $el Element.
		 * @return int
		 */
		private function stack_index( $el ) {
			for ( $i = count( $this->open ) - 1; $i >= 0; $i-- ) {
				if ( $this->open[ $i ] === $el ) {
					return $i;
				}
			}
			return -1;
		}

		/**
		 * Is an HTML element with this name on the stack?
		 *
		 * @param string $name Name.
		 * @return bool
		 */
		private function stack_has( $name ) {
			foreach ( $this->open as $node ) {
				if ( 'html' === $node->ns && $name === $node->name ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Pop until an HTML element with one of the names has been popped.
		 *
		 * @param array|string $names Names.
		 */
		private function pop_until( $names ) {
			$names = (array) $names;
			while ( ! empty( $this->open ) ) {
				$node = array_pop( $this->open );
				if ( 'html' === $node->ns && in_array( $node->name, $names, true ) ) {
					return;
				}
			}
		}

		/**
		 * Generate implied end tags.
		 *
		 * @param string $except Name to keep.
		 * @param bool   $thorough Thoroughly (template end).
		 */
		private function implied_end( $except = '', $thorough = false ) {
			$list = self::IMPLIED_END;
			if ( $thorough ) {
				$list = array_merge( $list, array( 'caption', 'colgroup', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr' ) );
			}
			while ( true ) {
				$cur = $this->current();
				if ( $cur && 'html' === $cur->ns && in_array( $cur->name, $list, true ) && $cur->name !== $except ) {
					array_pop( $this->open );
					continue;
				}
				return;
			}
		}

		/**
		 * Close a p element.
		 */
		private function close_p() {
			$this->implied_end( 'p' );
			$this->pop_until( 'p' );
		}

		/**
		 * Close p if in button scope.
		 */
		private function maybe_close_p() {
			if ( $this->in_scope( 'p', 'button' ) ) {
				$this->close_p();
			}
		}

		/**
		 * Appropriate place for inserting a node.
		 *
		 * @param object|null $override Override target.
		 * @return array [ parent, before ]
		 */
		private function insertion_place( $override = null ) {
			$target = $override ? $override : $this->current();
			if ( $this->foster && 'html' === $target->ns && in_array( $target->name, array( 'table', 'tbody', 'tfoot', 'thead', 'tr' ), true ) ) {
				$last_template = -1;
				$last_table    = -1;
				for ( $i = count( $this->open ) - 1; $i >= 0; $i-- ) {
					$node = $this->open[ $i ];
					if ( 'html' === $node->ns && 'template' === $node->name && $last_template < 0 ) {
						$last_template = $i;
					}
					if ( 'html' === $node->ns && 'table' === $node->name && $last_table < 0 ) {
						$last_table = $i;
					}
				}
				if ( $last_template > -1 && ( $last_table < 0 || $last_template > $last_table ) ) {
					return array( $this->open[ $last_template ], null );
				}
				if ( $last_table < 0 ) {
					return array( $this->open[0], null );
				}
				$table = $this->open[ $last_table ];
				if ( $table->parent ) {
					return array( $table->parent, $table );
				}
				return array( $this->open[ $last_table - 1 ], null );
			}
			return array( $target, null );
		}

		/**
		 * Insert characters.
		 *
		 * @param string $data Text.
		 */
		private function insert_text( $data ) {
			if ( '' === $data ) {
				return;
			}
			list( $parent, $before ) = $this->insertion_place();
			if ( 'document' === $parent->type ) {
				return;
			}
			if ( null === $before ) {
				$last = end( $parent->children );
			} else {
				$i    = self::child_index( $parent, $before );
				$last = ( $i > 0 ) ? $parent->children[ $i - 1 ] : false;
			}
			if ( $last && 'text' === $last->type ) {
				$last->data .= $data;
				return;
			}
			$node = (object) array(
				'type'   => 'text',
				'data'   => $data,
				'parent' => null,
			);
			self::insert_at( $parent, $node, $before );
		}

		/**
		 * Insert a comment.
		 *
		 * @param string      $data   Comment data.
		 * @param object|null $parent Explicit parent.
		 */
		private function insert_comment( $data, $parent = null ) {
			$node = (object) array(
				'type'   => 'comment',
				'data'   => $data,
				'parent' => null,
			);
			if ( $parent ) {
				self::insert_at( $parent, $node );
				return;
			}
			list( $p, $before ) = $this->insertion_place();
			self::insert_at( $p, $node, $before );
		}

		/**
		 * Insert an element for a token and push it.
		 *
		 * @param string $name  Name.
		 * @param array  $attrs Attributes.
		 * @param string $ns    Namespace.
		 * @return object
		 */
		private function insert_el( $name, $attrs = array(), $ns = 'html' ) {
			$el                      = self::make_el( $name, $attrs, $ns );
			list( $parent, $before ) = $this->insertion_place();
			self::insert_at( $parent, $el, $before );
			$this->open[] = $el;
			return $el;
		}

		/**
		 * Insert foreign element with SVG / MathML adjustments.
		 *
		 * @param array  $t  Token.
		 * @param string $ns Namespace.
		 */
		private function insert_foreign( $t, $ns ) {
			$name  = $t['name'];
			$attrs = array();
			foreach ( $t['attrs'] as $k => $v ) {
				if ( 'svg' === $ns && isset( self::SVG_ATTRS[ $k ] ) ) {
					$k = self::SVG_ATTRS[ $k ];
				} elseif ( 'math' === $ns && 'definitionurl' === $k ) {
					$k = 'definitionURL';
				}
				$attrs[ $k ] = $v;
			}
			if ( 'svg' === $ns && isset( self::SVG_TAGS[ $name ] ) ) {
				$name = self::SVG_TAGS[ $name ];
			}
			$this->insert_el( $name, $attrs, $ns );
			if ( ! empty( $t['self'] ) ) {
				array_pop( $this->open );
			}
		}

		/**
		 * Push onto the list of active formatting elements (Noah's Ark).
		 *
		 * @param object $el Element.
		 */
		private function push_afe( $el ) {
			$same = array();
			for ( $i = count( $this->afe ) - 1; $i >= 0; $i-- ) {
				$entry = $this->afe[ $i ];
				if ( self::MARKER === $entry ) {
					break;
				}
				if ( $entry->name === $el->name && $entry->ns === $el->ns && self::same_attrs( $entry->attrs, $el->attrs ) ) {
					$same[] = $i;
				}
			}
			if ( count( $same ) >= 3 ) {
				array_splice( $this->afe, end( $same ), 1 );
			}
			$this->afe[] = $el;
		}

		/**
		 * Compare attribute sets.
		 *
		 * @param array $a A.
		 * @param array $b B.
		 * @return bool
		 */
		private static function same_attrs( $a, $b ) {
			if ( count( $a ) !== count( $b ) ) {
				return false;
			}
			foreach ( $a as $k => $v ) {
				if ( ! array_key_exists( $k, $b ) || $b[ $k ] !== $v ) {
					return false;
				}
			}
			return true;
		}

		/**
		 * Index of element in the formatting list.
		 *
		 * @param object $el Element.
		 * @return int
		 */
		private function afe_index( $el ) {
			for ( $i = count( $this->afe ) - 1; $i >= 0; $i-- ) {
				if ( $this->afe[ $i ] === $el ) {
					return $i;
				}
			}
			return -1;
		}

		/**
		 * Reconstruct the active formatting elements.
		 */
		private function reconstruct() {
			$n = count( $this->afe );
			if ( 0 === $n ) {
				return;
			}
			$entry = $this->afe[ $n - 1 ];
			if ( self::MARKER === $entry || $this->stack_index( $entry ) > -1 ) {
				return;
			}
			$i = $n - 1;
			while ( $i > 0 ) {
				$prev = $this->afe[ $i - 1 ];
				if ( self::MARKER === $prev || $this->stack_index( $prev ) > -1 ) {
					break;
				}
				$i--;
			}
			for ( ; $i < $n; $i++ ) {
				$old             = $this->afe[ $i ];
				$new             = $this->insert_el( $old->name, $old->attrs, $old->ns );
				$this->afe[ $i ] = $new;
			}
		}

		/**
		 * Clear the formatting list up to the last marker.
		 */
		private function clear_afe_to_marker() {
			while ( ! empty( $this->afe ) ) {
				$entry = array_pop( $this->afe );
				if ( self::MARKER === $entry ) {
					return;
				}
			}
		}

		/**
		 * Adoption agency algorithm.
		 *
		 * @param string $subject Tag name.
		 * @return bool False when "any other end tag" steps must run.
		 */
		private function adoption( $subject ) {
			$cur = $this->current();
			if ( $cur && 'html' === $cur->ns && $cur->name === $subject && $this->afe_index( $cur ) < 0 ) {
				array_pop( $this->open );
				return true;
			}
			for ( $outer = 0; $outer < 8; $outer++ ) {
				$fe = null;
				for ( $i = count( $this->afe ) - 1; $i >= 0; $i-- ) {
					$entry = $this->afe[ $i ];
					if ( self::MARKER === $entry ) {
						break;
					}
					if ( $entry->name === $subject ) {
						$fe = $entry;
						break;
					}
				}
				if ( null === $fe ) {
					return false;
				}
				$fe_stack = $this->stack_index( $fe );
				if ( $fe_stack < 0 ) {
					array_splice( $this->afe, $this->afe_index( $fe ), 1 );
					return true;
				}
				if ( ! $this->el_in_scope( $fe ) ) {
					return true;
				}
				$fb = null;
				for ( $i = $fe_stack + 1; $i < count( $this->open ); $i++ ) {
					if ( self::is_special( $this->open[ $i ] ) ) {
						$fb = $this->open[ $i ];
						break;
					}
				}
				if ( null === $fb ) {
					while ( count( $this->open ) > $fe_stack ) {
						array_pop( $this->open );
					}
					array_splice( $this->afe, $this->afe_index( $fe ), 1 );
					return true;
				}
				$common    = $this->open[ $fe_stack - 1 ];
				$bookmark  = $this->afe_index( $fe );
				$node      = $fb;
				$last_node = $fb;
				$node_idx  = $this->stack_index( $fb );
				$inner     = 0;
				while ( true ) {
					$inner++;
					$node_idx--;
					$node = $this->open[ $node_idx ];
					if ( $node === $fe ) {
						break;
					}
					$ai = $this->afe_index( $node );
					if ( $inner > 3 && $ai > -1 ) {
						array_splice( $this->afe, $ai, 1 );
						if ( $ai < $bookmark ) {
							$bookmark--;
						}
						$ai = -1;
					}
					if ( $ai < 0 ) {
						array_splice( $this->open, $node_idx, 1 );
						continue;
					}
					$new                        = self::make_el( $node->name, $node->attrs, $node->ns );
					$this->afe[ $ai ]           = $new;
					$this->open[ $node_idx ]    = $new;
					$node                       = $new;
					if ( $last_node === $fb ) {
						$bookmark = $ai + 1;
					}
					self::insert_at( $node, $last_node );
					$last_node = $node;
				}
				list( $parent, $before ) = $this->insertion_place( $common );
				self::insert_at( $parent, $last_node, $before );
				$new = self::make_el( $fe->name, $fe->attrs, $fe->ns );
				foreach ( $fb->children as $child ) {
					$child->parent = $new;
				}
				$new->children = $fb->children;
				$fb->children  = array();
				self::insert_at( $fb, $new );
				$fe_afe = $this->afe_index( $fe );
				array_splice( $this->afe, $fe_afe, 1 );
				if ( $fe_afe < $bookmark ) {
					$bookmark--;
				}
				array_splice( $this->afe, $bookmark, 0, array( $new ) );
				array_splice( $this->open, $this->stack_index( $fe ), 1 );
				array_splice( $this->open, $this->stack_index( $fb ) + 1, 0, array( $new ) );
			}
			return true;
		}

		/**
		 * Reset the insertion mode appropriately.
		 */
		private function reset_mode() {
			for ( $i = count( $this->open ) - 1; $i >= 0; $i-- ) {
				$node = $this->open[ $i ];
				$last = ( 0 === $i );
				$name = ( 'html' === $node->ns ) ? $node->name : '';
				if ( 'select' === $name ) {
					for ( $j = $i - 1; $j > 0; $j-- ) {
						$anc = $this->open[ $j ];
						if ( 'html' === $anc->ns && 'template' === $anc->name ) {
							break;
						}
						if ( 'html' === $anc->ns && 'table' === $anc->name ) {
							$this->mode = 'in_select_in_table';
							return;
						}
					}
					$this->mode = 'in_select';
					return;
				}
				if ( ( 'td' === $name || 'th' === $name ) && ! $last ) {
					$this->mode = 'in_cell';
					return;
				}
				$map = array(
					'tr'       => 'in_row',
					'tbody'    => 'in_table_body',
					'thead'    => 'in_table_body',
					'tfoot'    => 'in_table_body',
					'caption'  => 'in_caption',
					'colgroup' => 'in_column_group',
					'table'    => 'in_table',
					'body'     => 'in_body',
					'frameset' => 'in_frameset',
				);
				if ( isset( $map[ $name ] ) ) {
					$this->mode = $map[ $name ];
					return;
				}
				if ( 'template' === $name ) {
					$this->mode = empty( $this->template_modes ) ? 'in_body' : end( $this->template_modes );
					return;
				}
				if ( 'head' === $name && ! $last ) {
					$this->mode = 'in_head';
					return;
				}
				if ( 'html' === $name ) {
					$this->mode = ( null === $this->head_el ) ? 'before_head' : 'after_head';
					return;
				}
				if ( $last ) {
					$this->mode = 'in_body';
					return;
				}
			}
			$this->mode = 'in_body';
		}

		/*
		 * ---------------------------------------------------------------------
		 * Driver.
		 * ---------------------------------------------------------------------
		 */

		/**
		 * Parse.
		 *
		 * @param string $html Markup.
		 * @return object
		 */
		private function run( $html ) {
			$html      = str_replace( array( "\r\n", "\r" ), "\n", $html );
			$this->in  = $html;
			$this->len = strlen( $html );
			$this->doc = (object) array(
				'type'     => 'document',
				'children' => array(),
				'parent'   => null,
				'head'     => null,
				'body'     => null,
			);
			$guard     = 0;
			while ( ! $this->stopped ) {
				$t = $this->next_token();
				if ( $this->skip_nl ) {
					$this->skip_nl = false;
					if ( 'chars' === $t['type'] && "\n" === substr( $t['data'], 0, 1 ) ) {
						$t['data'] = substr( $t['data'], 1 );
						if ( '' === $t['data'] ) {
							continue;
						}
					}
				}
				$this->dispatch( $t );
				if ( 'eof' === $t['type'] || ++$guard > 2000000 ) {
					break;
				}
			}
			foreach ( $this->doc->children as $child ) {
				if ( 'el' === $child->type && 'html' === $child->name ) {
					foreach ( $child->children as $sub ) {
						if ( 'el' === $sub->type && 'head' === $sub->name && null === $this->doc->head ) {
							$this->doc->head = $sub;
						}
						if ( 'el' === $sub->type && 'body' === $sub->name && null === $this->doc->body ) {
							$this->doc->body = $sub;
						}
					}
				}
			}
			return $this->doc;
		}

		/**
		 * Tree construction dispatcher.
		 *
		 * @param array $t Token.
		 */
		private function dispatch( $t ) {
			$acn = $this->current();
			if ( null === $acn || 'html' === $acn->ns || 'eof' === $t['type'] ) {
				$this->process( $t );
				return;
			}
			$type = $t['type'];
			if ( 'math' === $acn->ns && in_array( $acn->name, array( 'mi', 'mo', 'mn', 'ms', 'mtext' ), true ) ) {
				if ( 'chars' === $type || ( 'start' === $type && ! in_array( $t['name'], array( 'mglyph', 'malignmark' ), true ) ) ) {
					$this->process( $t );
					return;
				}
			}
			if ( 'math' === $acn->ns && 'annotation-xml' === $acn->name && 'start' === $type && 'svg' === $t['name'] ) {
				$this->process( $t );
				return;
			}
			$html_ip = ( 'svg' === $acn->ns && in_array( $acn->name, array( 'foreignObject', 'desc', 'title' ), true ) );
			if ( 'math' === $acn->ns && 'annotation-xml' === $acn->name && isset( $acn->attrs['encoding'] ) && in_array( strtolower( $acn->attrs['encoding'] ), array( 'text/html', 'application/xhtml+xml' ), true ) ) {
				$html_ip = true;
			}
			if ( $html_ip && ( 'start' === $type || 'chars' === $type ) ) {
				$this->process( $t );
				return;
			}
			$this->foreign( $t );
		}

		/**
		 * Rules for parsing tokens in foreign content.
		 *
		 * @param array $t Token.
		 */
		private function foreign( $t ) {
			$type = $t['type'];
			if ( 'chars' === $type ) {
				$data = str_replace( "\0", "\xEF\xBF\xBD", $t['data'] );
				if ( '' !== trim( $data, " \t\n\f\r" ) ) {
					$this->frameset_ok = false;
				}
				$this->insert_text( $data );
				return;
			}
			if ( 'comment' === $type ) {
				$this->insert_comment( $t['data'] );
				return;
			}
			if ( 'doctype' === $type ) {
				return;
			}
			$breakout = false;
			if ( 'start' === $type ) {
				$breakout = in_array( $t['name'], self::BREAKOUT, true ) || ( 'font' === $t['name'] && ( isset( $t['attrs']['color'] ) || isset( $t['attrs']['face'] ) || isset( $t['attrs']['size'] ) ) );
			} elseif ( 'end' === $type ) {
				$breakout = ( 'br' === $t['name'] || 'p' === $t['name'] );
			}
			if ( $breakout ) {
				while ( true ) {
					$cur = $this->current();
					if ( ! $cur || 'html' === $cur->ns ) {
						break;
					}
					if ( 'math' === $cur->ns && in_array( $cur->name, array( 'mi', 'mo', 'mn', 'ms', 'mtext' ), true ) ) {
						break;
					}
					if ( 'svg' === $cur->ns && in_array( $cur->name, array( 'foreignObject', 'desc', 'title' ), true ) ) {
						break;
					}
					if ( 'math' === $cur->ns && 'annotation-xml' === $cur->name && isset( $cur->attrs['encoding'] ) && in_array( strtolower( $cur->attrs['encoding'] ), array( 'text/html', 'application/xhtml+xml' ), true ) ) {
						break;
					}
					array_pop( $this->open );
				}
				$this->process( $t );
				return;
			}
			if ( 'start' === $type ) {
				$this->insert_foreign( $t, $this->current()->ns );
				return;
			}
			// End tag.
			$i = count( $this->open ) - 1;
			while ( $i > 0 ) {
				$node = $this->open[ $i ];
				if ( strtolower( $node->name ) === $t['name'] ) {
					while ( count( $this->open ) > $i ) {
						array_pop( $this->open );
					}
					return;
				}
				$i--;
				if ( 'html' === $this->open[ $i ]->ns ) {
					$this->process( $t );
					return;
				}
			}
		}

		/**
		 * Split leading whitespace off a character token.
		 *
		 * @param string $data Text.
		 * @return array [ whitespace, rest ]
		 */
		private static function split_ws( $data ) {
			$n = strspn( $data, " \t\n\f" );
			return array( substr( $data, 0, $n ), (string) substr( $data, $n ) );
		}

		/**
		 * Process a token in the current insertion mode.
		 *
		 * @param array $t Token.
		 */
		private function process( $t ) {
			$method = 'mode_' . $this->mode;
			$this->$method( $t );
		}

		/**
		 * Initial.
		 *
		 * @param array $t Token.
		 */
		private function mode_initial( $t ) {
			if ( 'chars' === $t['type'] ) {
				list( , $rest ) = self::split_ws( $t['data'] );
				if ( '' === $rest ) {
					return;
				}
				$t['data'] = $rest;
			} elseif ( 'comment' === $t['type'] ) {
				return;
			} elseif ( 'doctype' === $t['type'] ) {
				$this->quirks = ( 'html' !== $t['name'] ) || ! empty( $t['eof'] );
				$this->mode   = 'before_html';
				return;
			}
			$this->quirks = true;
			$this->mode   = 'before_html';
			$this->process( $t );
		}

		/**
		 * Before html.
		 *
		 * @param array $t Token.
		 */
		private function mode_before_html( $t ) {
			if ( 'doctype' === $t['type'] || 'comment' === $t['type'] ) {
				return;
			}
			if ( 'chars' === $t['type'] ) {
				list( , $rest ) = self::split_ws( $t['data'] );
				if ( '' === $rest ) {
					return;
				}
				$t['data'] = $rest;
			}
			if ( 'start' === $t['type'] && 'html' === $t['name'] ) {
				$el = self::make_el( 'html', $t['attrs'] );
				self::insert_at( $this->doc, $el );
				$this->open[] = $el;
				$this->mode   = 'before_head';
				return;
			}
			if ( 'end' === $t['type'] && ! in_array( $t['name'], array( 'head', 'body', 'html', 'br' ), true ) ) {
				return;
			}
			$el = self::make_el( 'html' );
			self::insert_at( $this->doc, $el );
			$this->open[] = $el;
			$this->mode   = 'before_head';
			$this->process( $t );
		}

		/**
		 * Before head.
		 *
		 * @param array $t Token.
		 */
		private function mode_before_head( $t ) {
			if ( 'chars' === $t['type'] ) {
				list( , $rest ) = self::split_ws( $t['data'] );
				if ( '' === $rest ) {
					return;
				}
				$t['data'] = $rest;
			} elseif ( 'comment' === $t['type'] ) {
				$this->insert_comment( $t['data'] );
				return;
			} elseif ( 'doctype' === $t['type'] ) {
				return;
			} elseif ( 'start' === $t['type'] && 'html' === $t['name'] ) {
				$this->mode_in_body( $t );
				return;
			} elseif ( 'start' === $t['type'] && 'head' === $t['name'] ) {
				$this->head_el = $this->insert_el( 'head', $t['attrs'] );
				$this->mode    = 'in_head';
				return;
			} elseif ( 'end' === $t['type'] && ! in_array( $t['name'], array( 'head', 'body', 'html', 'br' ), true ) ) {
				return;
			}
			$this->head_el = $this->insert_el( 'head' );
			$this->mode    = 'in_head';
			$this->process( $t );
		}

		/**
		 * Generic raw text / RCDATA element.
		 *
		 * @param array  $t     Token.
		 * @param string $state Tokenizer state.
		 */
		private function generic_text( $t, $state ) {
			$this->insert_el( $t['name'], $t['attrs'] );
			$this->tstate    = $state;
			$this->orig_mode = $this->mode;
			$this->mode      = 'text';
		}

		/**
		 * In head.
		 *
		 * @param array $t Token.
		 */
		private function mode_in_head( $t ) {
			$type = $t['type'];
			$name = isset( $t['name'] ) ? $t['name'] : '';
			if ( 'chars' === $type ) {
				list( $ws, $rest ) = self::split_ws( $t['data'] );
				$this->insert_text( $ws );
				if ( '' === $rest ) {
					return;
				}
				$t['data'] = $rest;
			} elseif ( 'comment' === $type ) {
				$this->insert_comment( $t['data'] );
				return;
			} elseif ( 'doctype' === $type ) {
				return;
			} elseif ( 'start' === $type ) {
				if ( 'html' === $name ) {
					$this->mode_in_body( $t );
					return;
				}
				if ( in_array( $name, array( 'base', 'basefont', 'bgsound', 'link', 'meta' ), true ) ) {
					$this->insert_el( $name, $t['attrs'] );
					array_pop( $this->open );
					return;
				}
				if ( 'title' === $name ) {
					$this->generic_text( $t, 'rcdata' );
					return;
				}
				if ( 'noscript' === $name ) {
					$this->insert_el( $name, $t['attrs'] );
					$this->mode = 'in_head_noscript';
					return;
				}
				if ( 'noframes' === $name || 'style' === $name ) {
					$this->generic_text( $t, 'rawtext' );
					return;
				}
				if ( 'script' === $name ) {
					$this->generic_text( $t, 'script' );
					return;
				}
				if ( 'template' === $name ) {
					$this->insert_el( $name, $t['attrs'] );
					$this->afe[]             = self::MARKER;
					$this->frameset_ok       = false;
					$this->mode              = 'in_template';
					$this->template_modes[] = 'in_template';
					return;
				}
				if ( 'head' === $name ) {
					return;
				}
			} elseif ( 'end' === $type ) {
				if ( 'head' === $name ) {
					array_pop( $this->open );
					$this->mode = 'after_head';
					return;
				}
				if ( 'template' === $name ) {
					if ( ! $this->stack_has( 'template' ) ) {
						return;
					}
					$this->implied_end( '', true );
					$this->pop_until( 'template' );
					$this->clear_afe_to_marker();
					array_pop( $this->template_modes );
					$this->reset_mode();
					return;
				}
				if ( ! in_array( $name, array( 'body', 'html', 'br' ), true ) ) {
					return;
				}
			}
			array_pop( $this->open );
			$this->mode = 'after_head';
			$this->process( $t );
		}

		/**
		 * In head noscript.
		 *
		 * @param array $t Token.
		 */
		private function mode_in_head_noscript( $t ) {
			$type = $t['type'];
			$name = isset( $t['name'] ) ? $t['name'] : '';
			if ( 'doctype' === $type ) {
				return;
			}
			if ( 'start' === $type && 'html' === $name ) {
				$this->mode_in_body( $t );
				return;
			}
			if ( 'end' === $type && 'noscript' === $name ) {
				array_pop( $this->open );
				$this->mode = 'in_head';
				return;
			}
			if ( 'comment' === $type || ( 'start' === $type && in_array( $name, array( 'basefont', 'bgsound', 'link', 'meta', 'noframes', 'style' ), true ) ) ) {
				$this->mode_in_head( $t );
				return;
			}
			if ( 'chars' === $type ) {
				list( $ws, $rest ) = self::split_ws( $t['data'] );
				$this->insert_text( $ws );
				if ( '' === $rest ) {
					return;
				}
				$t['data'] = $rest;
			}
			if ( 'start' === $type && in_array( $name, array( 'head', 'noscript' ), true ) ) {
				return;
			}
			if ( 'end' === $type && 'br' !== $name ) {
				return;
			}
			array_pop( $this->open );
			$this->mode = 'in_head';
			$this->process( $t );
		}

		/**
		 * After head.
		 *
		 * @param array $t Token.
		 */
		private function mode_after_head( $t ) {
			$type = $t['type'];
			$name = isset( $t['name'] ) ? $t['name'] : '';
			if ( 'chars' === $type ) {
				list( $ws, $rest ) = self::split_ws( $t['data'] );
				$this->insert_text( $ws );
				if ( '' === $rest ) {
					return;
				}
				$t['data'] = $rest;
			} elseif ( 'comment' === $type ) {
				$this->insert_comment( $t['data'] );
				return;
			} elseif ( 'doctype' === $type ) {
				return;
			} elseif ( 'start' === $type ) {
				if ( 'html' === $name ) {
					$this->mode_in_body( $t );
					return;
				}
				if ( 'body' === $name ) {
					$this->insert_el( 'body', $t['attrs'] );
					$this->frameset_ok = false;
					$this->mode        = 'in_body';
					return;
				}
				if ( 'frameset' === $name ) {
					$this->insert_el( 'frameset', $t['attrs'] );
					$this->mode = 'in_frameset';
					return;
				}
				if ( in_array( $name, array( 'base', 'basefont', 'bgsound', 'link', 'meta', 'noframes', 'script', 'style', 'template', 'title' ), true ) ) {
					$this->open[] = $this->head_el;
					$this->mode_in_head( $t );
					$i = $this->stack_index( $this->head_el );
					if ( $i > -1 ) {
						array_splice( $this->open, $i, 1 );
					}
					return;
				}
				if ( 'head' === $name ) {
					return;
				}
			} elseif ( 'end' === $type ) {
				if ( 'template' === $name ) {
					$this->mode_in_head( $t );
					return;
				}
				if ( ! in_array( $name, array( 'body', 'html', 'br' ), true ) ) {
					return;
				}
			}
			$this->insert_el( 'body' );
			$this->mode = 'in_body';
			$this->process( $t );
		}

		/**
		 * Text (raw text / RCDATA content).
		 *
		 * @param array $t Token.
		 */
		private function mode_text( $t ) {
			if ( 'chars' === $t['type'] ) {
				$this->insert_text( $t['data'] );
				return;
			}
			if ( 'eof' === $t['type'] ) {
				array_pop( $this->open );
				$this->mode = $this->orig_mode;
				$this->process( $t );
				return;
			}
			if ( 'end' === $t['type'] ) {
				array_pop( $this->open );
				$this->mode = $this->orig_mode;
			}
		}

		/**
		 * In template (approximated: content parsed as in body).
		 *
		 * @param array $t Token.
		 */
		private function mode_in_template( $t ) {
			if ( 'eof' === $t['type'] ) {
				if ( ! $this->stack_has( 'template' ) ) {
					$this->stopped = true;
					return;
				}
				$this->pop_until( 'template' );
				$this->clear_afe_to_marker();
				array_pop( $this->template_modes );
				$this->reset_mode();
				$this->process( $t );
				return;
			}
			if ( 'start' === $t['type'] ) {
				$name = $t['name'];
				$next = 'in_body';
				if ( in_array( $name, array( 'caption', 'colgroup', 'tbody', 'tfoot', 'thead' ), true ) ) {
					$next = 'in_table';
				} elseif ( 'col' === $name ) {
					$next = 'in_column_group';
				} elseif ( 'tr' === $name ) {
					$next = 'in_table_body';
				} elseif ( 'td' === $name || 'th' === $name ) {
					$next = 'in_row';
				}
				if ( in_array( $name, array( 'base', 'basefont', 'bgsound', 'link', 'meta', 'noframes', 'script', 'style', 'template', 'title' ), true ) ) {
					$this->mode_in_head( $t );
					return;
				}
				array_pop( $this->template_modes );
				$this->template_modes[] = $next;
				$this->mode             = $next;
				$this->process( $t );
				return;
			}
			if ( 'end' === $t['type'] && 'template' === $t['name'] ) {
				$this->mode_in_head( $t );
				return;
			}
			$this->mode_in_body( $t );
		}

		/**
		 * In frameset (content ignored).
		 *
		 * @param array $t Token.
		 */
		private function mode_in_frameset( $t ) {
			if ( 'eof' === $t['type'] ) {
				$this->stopped = true;
			}
		}

		/**
		 * After body.
		 *
		 * @param array $t Token.
		 */
		private function mode_after_body( $t ) {
			$type = $t['type'];
			if ( 'chars' === $type ) {
				list( $ws, $rest ) = self::split_ws( $t['data'] );
				if ( '' !== $ws ) {
					$this->mode_in_body( array( 'type' => 'chars', 'data' => $ws ) );
				}
				if ( '' === $rest ) {
					return;
				}
				$t['data'] = $rest;
			} elseif ( 'comment' === $type ) {
				$this->insert_comment( $t['data'], $this->open[0] );
				return;
			} elseif ( 'doctype' === $type ) {
				return;
			} elseif ( 'start' === $type && 'html' === $t['name'] ) {
				$this->mode_in_body( $t );
				return;
			} elseif ( 'end' === $type && 'html' === $t['name'] ) {
				$this->mode = 'after_after_body';
				return;
			} elseif ( 'eof' === $type ) {
				$this->stopped = true;
				return;
			}
			$this->mode = 'in_body';
			$this->process( $t );
		}

		/**
		 * After after body.
		 *
		 * @param array $t Token.
		 */
		private function mode_after_after_body( $t ) {
			$type = $t['type'];
			if ( 'comment' === $type || 'doctype' === $type ) {
				return;
			}
			if ( 'chars' === $type ) {
				list( $ws, $rest ) = self::split_ws( $t['data'] );
				if ( '' !== $ws ) {
					$this->mode_in_body( array( 'type' => 'chars', 'data' => $ws ) );
				}
				if ( '' === $rest ) {
					return;
				}
				$t['data'] = $rest;
			} elseif ( 'start' === $type && 'html' === $t['name'] ) {
				$this->mode_in_body( $t );
				return;
			} elseif ( 'eof' === $type ) {
				$this->stopped = true;
				return;
			}
			$this->mode = 'in_body';
			$this->process( $t );
		}

		/**
		 * In body.
		 *
		 * @param array $t Token.
		 */
		private function mode_in_body( $t ) {
			$type = $t['type'];
			$name = isset( $t['name'] ) ? $t['name'] : '';
			if ( 'chars' === $type ) {
				$data = str_replace( "\0", '', $t['data'] );
				if ( '' === $data ) {
					return;
				}
				$this->reconstruct();
				$this->insert_text( $data );
				if ( '' !== trim( $data, " \t\n\f" ) ) {
					$this->frameset_ok = false;
				}
				return;
			}
			if ( 'comment' === $type ) {
				$this->insert_comment( $t['data'] );
				return;
			}
			if ( 'doctype' === $type ) {
				return;
			}
			if ( 'eof' === $type ) {
				if ( ! empty( $this->template_modes ) ) {
					$this->mode_in_template( $t );
					return;
				}
				$this->stopped = true;
				return;
			}
			if ( 'start' === $type ) {
				$this->body_start( $t, $name );
				return;
			}
			$this->body_end( $t, $name );
		}

		/**
		 * In body: start tags.
		 *
		 * @param array  $t    Token.
		 * @param string $name Tag name.
		 */
		private function body_start( $t, $name ) {
			if ( 'html' === $name ) {
				if ( $this->stack_has( 'template' ) ) {
					return;
				}
				foreach ( $t['attrs'] as $k => $v ) {
					if ( ! array_key_exists( $k, $this->open[0]->attrs ) ) {
						$this->open[0]->attrs[ $k ] = $v;
					}
				}
				return;
			}
			if ( in_array( $name, array( 'base', 'basefont', 'bgsound', 'link', 'meta', 'noframes', 'script', 'style', 'template', 'title' ), true ) ) {
				$this->mode_in_head( $t );
				return;
			}
			if ( 'body' === $name ) {
				if ( count( $this->open ) < 2 || 'body' !== $this->open[1]->name || $this->stack_has( 'template' ) ) {
					return;
				}
				$this->frameset_ok = false;
				foreach ( $t['attrs'] as $k => $v ) {
					if ( ! array_key_exists( $k, $this->open[1]->attrs ) ) {
						$this->open[1]->attrs[ $k ] = $v;
					}
				}
				return;
			}
			if ( 'frameset' === $name ) {
				return;
			}
			if ( in_array( $name, array( 'address', 'article', 'aside', 'blockquote', 'center', 'details', 'dialog', 'dir', 'div', 'dl', 'fieldset', 'figcaption', 'figure', 'footer', 'header', 'hgroup', 'main', 'menu', 'nav', 'ol', 'p', 'search', 'section', 'summary', 'ul' ), true ) ) {
				$this->maybe_close_p();
				$this->insert_el( $name, $t['attrs'] );
				return;
			}
			if ( in_array( $name, self::HEADINGS, true ) ) {
				$this->maybe_close_p();
				if ( $this->current_is( self::HEADINGS ) ) {
					array_pop( $this->open );
				}
				$this->insert_el( $name, $t['attrs'] );
				return;
			}
			if ( 'pre' === $name || 'listing' === $name ) {
				$this->maybe_close_p();
				$this->insert_el( $name, $t['attrs'] );
				$this->skip_nl     = true;
				$this->frameset_ok = false;
				return;
			}
			if ( 'form' === $name ) {
				$has_template = $this->stack_has( 'template' );
				if ( $this->form_el && ! $has_template ) {
					return;
				}
				$this->maybe_close_p();
				$el = $this->insert_el( $name, $t['attrs'] );
				if ( ! $has_template ) {
					$this->form_el = $el;
				}
				return;
			}
			if ( 'li' === $name || 'dd' === $name || 'dt' === $name ) {
				$this->frameset_ok = false;
				$targets           = ( 'li' === $name ) ? array( 'li' ) : array( 'dd', 'dt' );
				for ( $i = count( $this->open ) - 1; $i >= 0; $i-- ) {
					$node = $this->open[ $i ];
					if ( 'html' === $node->ns && in_array( $node->name, $targets, true ) ) {
						$this->implied_end( $node->name );
						$this->pop_until( $node->name );
						break;
					}
					if ( self::is_special( $node ) && ! ( 'html' === $node->ns && in_array( $node->name, array( 'address', 'div', 'p' ), true ) ) ) {
						break;
					}
				}
				$this->maybe_close_p();
				$this->insert_el( $name, $t['attrs'] );
				return;
			}
			if ( 'plaintext' === $name ) {
				$this->maybe_close_p();
				$this->insert_el( $name, $t['attrs'] );
				$this->tstate = 'plaintext';
				return;
			}
			if ( 'button' === $name ) {
				if ( $this->in_scope( 'button' ) ) {
					$this->implied_end();
					$this->pop_until( 'button' );
				}
				$this->reconstruct();
				$this->insert_el( $name, $t['attrs'] );
				$this->frameset_ok = false;
				return;
			}
			if ( 'a' === $name ) {
				for ( $i = count( $this->afe ) - 1; $i >= 0; $i-- ) {
					$entry = $this->afe[ $i ];
					if ( self::MARKER === $entry ) {
						break;
					}
					if ( 'a' === $entry->name ) {
						$this->adoption( 'a' );
						$ai = $this->afe_index( $entry );
						if ( $ai > -1 ) {
							array_splice( $this->afe, $ai, 1 );
						}
						$si = $this->stack_index( $entry );
						if ( $si > -1 ) {
							array_splice( $this->open, $si, 1 );
						}
						break;
					}
				}
				$this->reconstruct();
				$this->push_afe( $this->insert_el( $name, $t['attrs'] ) );
				return;
			}
			if ( in_array( $name, array( 'b', 'big', 'code', 'em', 'font', 'i', 's', 'small', 'strike', 'strong', 'tt', 'u' ), true ) ) {
				$this->reconstruct();
				$this->push_afe( $this->insert_el( $name, $t['attrs'] ) );
				return;
			}
			if ( 'nobr' === $name ) {
				$this->reconstruct();
				if ( $this->in_scope( 'nobr' ) ) {
					$this->adoption( 'nobr' );
					$this->reconstruct();
				}
				$this->push_afe( $this->insert_el( $name, $t['attrs'] ) );
				return;
			}
			if ( in_array( $name, array( 'applet', 'marquee', 'object' ), true ) ) {
				$this->reconstruct();
				$this->insert_el( $name, $t['attrs'] );
				$this->afe[]       = self::MARKER;
				$this->frameset_ok = false;
				return;
			}
			if ( 'table' === $name ) {
				if ( ! $this->quirks ) {
					$this->maybe_close_p();
				}
				$this->insert_el( $name, $t['attrs'] );
				$this->frameset_ok = false;
				$this->mode        = 'in_table';
				return;
			}
			if ( in_array( $name, array( 'area', 'br', 'embed', 'img', 'keygen', 'wbr' ), true ) ) {
				$this->reconstruct();
				$this->insert_el( $name, $t['attrs'] );
				array_pop( $this->open );
				$this->frameset_ok = false;
				return;
			}
			if ( 'input' === $name ) {
				$this->reconstruct();
				$this->insert_el( $name, $t['attrs'] );
				array_pop( $this->open );
				if ( ! isset( $t['attrs']['type'] ) || 'hidden' !== strtolower( $t['attrs']['type'] ) ) {
					$this->frameset_ok = false;
				}
				return;
			}
			if ( in_array( $name, array( 'param', 'source', 'track' ), true ) ) {
				$this->insert_el( $name, $t['attrs'] );
				array_pop( $this->open );
				return;
			}
			if ( 'hr' === $name ) {
				$this->maybe_close_p();
				$this->insert_el( $name, $t['attrs'] );
				array_pop( $this->open );
				$this->frameset_ok = false;
				return;
			}
			if ( 'image' === $name ) {
				$t['name'] = 'img';
				$this->body_start( $t, 'img' );
				return;
			}
			if ( 'textarea' === $name ) {
				$this->insert_el( $name, $t['attrs'] );
				$this->skip_nl     = true;
				$this->tstate      = 'rcdata';
				$this->orig_mode   = $this->mode;
				$this->frameset_ok = false;
				$this->mode        = 'text';
				return;
			}
			if ( 'xmp' === $name ) {
				$this->maybe_close_p();
				$this->reconstruct();
				$this->frameset_ok = false;
				$this->generic_text( $t, 'rawtext' );
				return;
			}
			if ( 'iframe' === $name ) {
				$this->frameset_ok = false;
				$this->generic_text( $t, 'rawtext' );
				return;
			}
			if ( 'noembed' === $name ) {
				$this->generic_text( $t, 'rawtext' );
				return;
			}
			if ( 'select' === $name ) {
				$this->reconstruct();
				$this->insert_el( $name, $t['attrs'] );
				$this->frameset_ok = false;
				$this->mode        = in_array( $this->mode, array( 'in_table', 'in_caption', 'in_table_body', 'in_row', 'in_cell' ), true ) ? 'in_select_in_table' : 'in_select';
				return;
			}
			if ( 'optgroup' === $name || 'option' === $name ) {
				if ( $this->current_is( 'option' ) ) {
					array_pop( $this->open );
				}
				$this->reconstruct();
				$this->insert_el( $name, $t['attrs'] );
				return;
			}
			if ( 'rb' === $name || 'rtc' === $name ) {
				if ( $this->in_scope( 'ruby' ) ) {
					$this->implied_end();
				}
				$this->insert_el( $name, $t['attrs'] );
				return;
			}
			if ( 'rp' === $name || 'rt' === $name ) {
				if ( $this->in_scope( 'ruby' ) ) {
					$this->implied_end( 'rtc' );
				}
				$this->insert_el( $name, $t['attrs'] );
				return;
			}
			if ( 'math' === $name || 'svg' === $name ) {
				$this->reconstruct();
				$this->insert_foreign( $t, $name );
				return;
			}
			if ( in_array( $name, array( 'caption', 'col', 'colgroup', 'frame', 'head', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr' ), true ) ) {
				return;
			}
			$this->reconstruct();
			$this->insert_el( $name, $t['attrs'] );
		}

		/**
		 * In body: end tags.
		 *
		 * @param array  $t    Token.
		 * @param string $name Tag name.
		 */
		private function body_end( $t, $name ) {
			if ( 'template' === $name ) {
				$this->mode_in_head( $t );
				return;
			}
			if ( 'body' === $name || 'html' === $name ) {
				if ( ! $this->in_scope( 'body' ) ) {
					return;
				}
				$this->mode = 'after_body';
				if ( 'html' === $name ) {
					$this->process( $t );
				}
				return;
			}
			if ( in_array( $name, array( 'address', 'article', 'aside', 'blockquote', 'button', 'center', 'details', 'dialog', 'dir', 'div', 'dl', 'fieldset', 'figcaption', 'figure', 'footer', 'header', 'hgroup', 'listing', 'main', 'menu', 'nav', 'ol', 'pre', 'search', 'section', 'summary', 'ul' ), true ) ) {
				if ( ! $this->in_scope( $name ) ) {
					return;
				}
				$this->implied_end();
				$this->pop_until( $name );
				return;
			}
			if ( 'form' === $name ) {
				if ( ! $this->stack_has( 'template' ) ) {
					$node          = $this->form_el;
					$this->form_el = null;
					if ( null === $node || ! $this->el_in_scope( $node ) ) {
						return;
					}
					$this->implied_end();
					$i = $this->stack_index( $node );
					if ( $i > -1 ) {
						array_splice( $this->open, $i, 1 );
					}
					return;
				}
				if ( ! $this->in_scope( 'form' ) ) {
					return;
				}
				$this->implied_end();
				$this->pop_until( 'form' );
				return;
			}
			if ( 'p' === $name ) {
				if ( ! $this->in_scope( 'p', 'button' ) ) {
					$this->insert_el( 'p' );
				}
				$this->close_p();
				return;
			}
			if ( 'li' === $name ) {
				if ( ! $this->in_scope( 'li', 'list' ) ) {
					return;
				}
				$this->implied_end( 'li' );
				$this->pop_until( 'li' );
				return;
			}
			if ( 'dd' === $name || 'dt' === $name ) {
				if ( ! $this->in_scope( $name ) ) {
					return;
				}
				$this->implied_end( $name );
				$this->pop_until( $name );
				return;
			}
			if ( in_array( $name, self::HEADINGS, true ) ) {
				if ( ! $this->in_scope( self::HEADINGS ) ) {
					return;
				}
				$this->implied_end();
				$this->pop_until( self::HEADINGS );
				return;
			}
			if ( in_array( $name, self::FORMATTING, true ) ) {
				if ( $this->adoption( $name ) ) {
					return;
				}
			} elseif ( in_array( $name, array( 'applet', 'marquee', 'object' ), true ) ) {
				if ( ! $this->in_scope( $name ) ) {
					return;
				}
				$this->implied_end();
				$this->pop_until( $name );
				$this->clear_afe_to_marker();
				return;
			} elseif ( 'br' === $name ) {
				$this->body_start(
					array(
						'type'  => 'start',
						'name'  => 'br',
						'attrs' => array(),
						'self'  => false,
					),
					'br'
				);
				return;
			}
			// Any other end tag.
			for ( $i = count( $this->open ) - 1; $i >= 0; $i-- ) {
				$node = $this->open[ $i ];
				if ( 'html' === $node->ns && $node->name === $name ) {
					$this->implied_end( $name );
					while ( count( $this->open ) > $i ) {
						array_pop( $this->open );
					}
					return;
				}
				if ( self::is_special( $node ) ) {
					return;
				}
			}
		}

		/**
		 * Clear the stack back to a context.
		 *
		 * @param array $names Context names.
		 */
		private function clear_to( $names ) {
			while ( ! $this->current_is( $names ) && count( $this->open ) > 1 ) {
				array_pop( $this->open );
			}
		}

		/**
		 * In table.
		 *
		 * @param array $t Token.
		 */
		private function mode_in_table( $t ) {
			$type = $t['type'];
			$name = isset( $t['name'] ) ? $t['name'] : '';
			if ( 'chars' === $type && $this->current_is( array( 'table', 'tbody', 'template', 'tfoot', 'thead', 'tr' ) ) ) {
				$this->table_text = '';
				$this->orig_mode  = $this->mode;
				$this->mode       = 'in_table_text';
				$this->process( $t );
				return;
			}
			if ( 'comment' === $type ) {
				$this->insert_comment( $t['data'] );
				return;
			}
			if ( 'doctype' === $type ) {
				return;
			}
			$ctx = array( 'table', 'template', 'html' );
			if ( 'start' === $type ) {
				if ( 'caption' === $name ) {
					$this->clear_to( $ctx );
					$this->afe[] = self::MARKER;
					$this->insert_el( $name, $t['attrs'] );
					$this->mode = 'in_caption';
					return;
				}
				if ( 'colgroup' === $name ) {
					$this->clear_to( $ctx );
					$this->insert_el( $name, $t['attrs'] );
					$this->mode = 'in_column_group';
					return;
				}
				if ( 'col' === $name ) {
					$this->clear_to( $ctx );
					$this->insert_el( 'colgroup' );
					$this->mode = 'in_column_group';
					$this->process( $t );
					return;
				}
				if ( in_array( $name, array( 'tbody', 'tfoot', 'thead' ), true ) ) {
					$this->clear_to( $ctx );
					$this->insert_el( $name, $t['attrs'] );
					$this->mode = 'in_table_body';
					return;
				}
				if ( in_array( $name, array( 'td', 'th', 'tr' ), true ) ) {
					$this->clear_to( $ctx );
					$this->insert_el( 'tbody' );
					$this->mode = 'in_table_body';
					$this->process( $t );
					return;
				}
				if ( 'table' === $name ) {
					if ( ! $this->in_scope( 'table', 'table' ) ) {
						return;
					}
					$this->pop_until( 'table' );
					$this->reset_mode();
					$this->process( $t );
					return;
				}
				if ( in_array( $name, array( 'style', 'script', 'template' ), true ) ) {
					$this->mode_in_head( $t );
					return;
				}
				if ( 'input' === $name && isset( $t['attrs']['type'] ) && 'hidden' === strtolower( $t['attrs']['type'] ) ) {
					$this->insert_el( $name, $t['attrs'] );
					array_pop( $this->open );
					return;
				}
				if ( 'form' === $name ) {
					if ( $this->stack_has( 'template' ) || $this->form_el ) {
						return;
					}
					$this->form_el = $this->insert_el( $name, $t['attrs'] );
					array_pop( $this->open );
					return;
				}
			} elseif ( 'end' === $type ) {
				if ( 'table' === $name ) {
					if ( ! $this->in_scope( 'table', 'table' ) ) {
						return;
					}
					$this->pop_until( 'table' );
					$this->reset_mode();
					return;
				}
				if ( in_array( $name, array( 'body', 'caption', 'col', 'colgroup', 'html', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr' ), true ) ) {
					return;
				}
				if ( 'template' === $name ) {
					$this->mode_in_head( $t );
					return;
				}
			} elseif ( 'eof' === $type ) {
				$this->mode_in_body( $t );
				return;
			}
			$this->foster = true;
			$this->mode_in_body( $t );
			$this->foster = false;
		}

		/**
		 * In table text.
		 *
		 * @param array $t Token.
		 */
		private function mode_in_table_text( $t ) {
			if ( 'chars' === $t['type'] ) {
				$this->table_text .= str_replace( "\0", '', $t['data'] );
				return;
			}
			$text             = $this->table_text;
			$this->table_text = '';
			if ( '' !== $text ) {
				if ( '' !== trim( $text, " \t\n\f" ) ) {
					$this->foster = true;
					$this->reconstruct();
					$this->insert_text( $text );
					$this->foster      = false;
					$this->frameset_ok = false;
				} else {
					$this->insert_text( $text );
				}
			}
			$this->mode = $this->orig_mode;
			$this->process( $t );
		}

		/**
		 * In caption.
		 *
		 * @param array $t Token.
		 */
		private function mode_in_caption( $t ) {
			$type = $t['type'];
			$name = isset( $t['name'] ) ? $t['name'] : '';
			$reprocess = ( 'start' === $type && in_array( $name, array( 'caption', 'col', 'colgroup', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr' ), true ) ) || ( 'end' === $type && 'table' === $name );
			if ( ( 'end' === $type && 'caption' === $name ) || $reprocess ) {
				if ( ! $this->in_scope( 'caption', 'table' ) ) {
					return;
				}
				$this->implied_end();
				$this->pop_until( 'caption' );
				$this->clear_afe_to_marker();
				$this->mode = 'in_table';
				if ( $reprocess ) {
					$this->process( $t );
				}
				return;
			}
			if ( 'end' === $type && in_array( $name, array( 'body', 'col', 'colgroup', 'html', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr' ), true ) ) {
				return;
			}
			$this->mode_in_body( $t );
		}

		/**
		 * In column group.
		 *
		 * @param array $t Token.
		 */
		private function mode_in_column_group( $t ) {
			$type = $t['type'];
			$name = isset( $t['name'] ) ? $t['name'] : '';
			if ( 'chars' === $type ) {
				list( $ws, $rest ) = self::split_ws( $t['data'] );
				$this->insert_text( $ws );
				if ( '' === $rest ) {
					return;
				}
				$t['data'] = $rest;
			} elseif ( 'comment' === $type ) {
				$this->insert_comment( $t['data'] );
				return;
			} elseif ( 'doctype' === $type ) {
				return;
			} elseif ( 'start' === $type && 'html' === $name ) {
				$this->mode_in_body( $t );
				return;
			} elseif ( 'start' === $type && 'col' === $name ) {
				$this->insert_el( $name, $t['attrs'] );
				array_pop( $this->open );
				return;
			} elseif ( 'end' === $type && 'colgroup' === $name ) {
				if ( ! $this->current_is( 'colgroup' ) ) {
					return;
				}
				array_pop( $this->open );
				$this->mode = 'in_table';
				return;
			} elseif ( 'end' === $type && 'col' === $name ) {
				return;
			} elseif ( ( 'start' === $type || 'end' === $type ) && 'template' === $name ) {
				$this->mode_in_head( $t );
				return;
			} elseif ( 'eof' === $type ) {
				$this->mode_in_body( $t );
				return;
			}
			if ( ! $this->current_is( 'colgroup' ) ) {
				return;
			}
			array_pop( $this->open );
			$this->mode = 'in_table';
			$this->process( $t );
		}

		/**
		 * In table body.
		 *
		 * @param array $t Token.
		 */
		private function mode_in_table_body( $t ) {
			$type = $t['type'];
			$name = isset( $t['name'] ) ? $t['name'] : '';
			$ctx  = array( 'tbody', 'tfoot', 'thead', 'template', 'html' );
			if ( 'start' === $type && 'tr' === $name ) {
				$this->clear_to( $ctx );
				$this->insert_el( $name, $t['attrs'] );
				$this->mode = 'in_row';
				return;
			}
			if ( 'start' === $type && ( 'th' === $name || 'td' === $name ) ) {
				$this->clear_to( $ctx );
				$this->insert_el( 'tr' );
				$this->mode = 'in_row';
				$this->process( $t );
				return;
			}
			if ( 'end' === $type && in_array( $name, array( 'tbody', 'tfoot', 'thead' ), true ) ) {
				if ( ! $this->in_scope( $name, 'table' ) ) {
					return;
				}
				$this->clear_to( $ctx );
				array_pop( $this->open );
				$this->mode = 'in_table';
				return;
			}
			if ( ( 'start' === $type && in_array( $name, array( 'caption', 'col', 'colgroup', 'tbody', 'tfoot', 'thead' ), true ) ) || ( 'end' === $type && 'table' === $name ) ) {
				if ( ! $this->in_scope( array( 'tbody', 'thead', 'tfoot' ), 'table' ) ) {
					return;
				}
				$this->clear_to( $ctx );
				array_pop( $this->open );
				$this->mode = 'in_table';
				$this->process( $t );
				return;
			}
			if ( 'end' === $type && in_array( $name, array( 'body', 'caption', 'col', 'colgroup', 'html', 'td', 'th', 'tr' ), true ) ) {
				return;
			}
			$this->mode_in_table( $t );
		}

		/**
		 * In row.
		 *
		 * @param array $t Token.
		 */
		private function mode_in_row( $t ) {
			$type = $t['type'];
			$name = isset( $t['name'] ) ? $t['name'] : '';
			$ctx  = array( 'tr', 'template', 'html' );
			if ( 'start' === $type && ( 'th' === $name || 'td' === $name ) ) {
				$this->clear_to( $ctx );
				$this->insert_el( $name, $t['attrs'] );
				$this->mode  = 'in_cell';
				$this->afe[] = self::MARKER;
				return;
			}
			$close_row = false;
			$reprocess = false;
			if ( 'end' === $type && 'tr' === $name ) {
				$close_row = true;
			} elseif ( ( 'start' === $type && in_array( $name, array( 'caption', 'col', 'colgroup', 'tbody', 'tfoot', 'thead', 'tr' ), true ) ) || ( 'end' === $type && 'table' === $name ) ) {
				$close_row = true;
				$reprocess = true;
			} elseif ( 'end' === $type && in_array( $name, array( 'tbody', 'tfoot', 'thead' ), true ) ) {
				if ( ! $this->in_scope( $name, 'table' ) ) {
					return;
				}
				$close_row = true;
				$reprocess = true;
			} elseif ( 'end' === $type && in_array( $name, array( 'body', 'caption', 'col', 'colgroup', 'html', 'td', 'th' ), true ) ) {
				return;
			}
			if ( $close_row ) {
				if ( ! $this->in_scope( 'tr', 'table' ) ) {
					return;
				}
				$this->clear_to( $ctx );
				array_pop( $this->open );
				$this->mode = 'in_table_body';
				if ( $reprocess ) {
					$this->process( $t );
				}
				return;
			}
			$this->mode_in_table( $t );
		}

		/**
		 * In cell.
		 *
		 * @param array $t Token.
		 */
		private function mode_in_cell( $t ) {
			$type = $t['type'];
			$name = isset( $t['name'] ) ? $t['name'] : '';
			if ( 'end' === $type && ( 'td' === $name || 'th' === $name ) ) {
				if ( ! $this->in_scope( $name, 'table' ) ) {
					return;
				}
				$this->implied_end();
				$this->pop_until( $name );
				$this->clear_afe_to_marker();
				$this->mode = 'in_row';
				return;
			}
			$close = false;
			if ( 'start' === $type && in_array( $name, array( 'caption', 'col', 'colgroup', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr' ), true ) ) {
				if ( ! $this->in_scope( array( 'td', 'th' ), 'table' ) ) {
					return;
				}
				$close = true;
			} elseif ( 'end' === $type && in_array( $name, array( 'body', 'caption', 'col', 'colgroup', 'html' ), true ) ) {
				return;
			} elseif ( 'end' === $type && in_array( $name, array( 'table', 'tbody', 'tfoot', 'thead', 'tr' ), true ) ) {
				if ( ! $this->in_scope( $name, 'table' ) ) {
					return;
				}
				$close = true;
			}
			if ( $close ) {
				$this->implied_end();
				$this->pop_until( array( 'td', 'th' ) );
				$this->clear_afe_to_marker();
				$this->mode = 'in_row';
				$this->process( $t );
				return;
			}
			$this->mode_in_body( $t );
		}

		/**
		 * In select.
		 *
		 * @param array $t Token.
		 */
		private function mode_in_select( $t ) {
			$type = $t['type'];
			$name = isset( $t['name'] ) ? $t['name'] : '';
			if ( 'chars' === $type ) {
				$this->insert_text( str_replace( "\0", '', $t['data'] ) );
				return;
			}
			if ( 'comment' === $type ) {
				$this->insert_comment( $t['data'] );
				return;
			}
			if ( 'doctype' === $type ) {
				return;
			}
			if ( 'eof' === $type ) {
				$this->mode_in_body( $t );
				return;
			}
			if ( 'start' === $type ) {
				if ( 'html' === $name ) {
					$this->mode_in_body( $t );
					return;
				}
				if ( 'option' === $name ) {
					if ( $this->current_is( 'option' ) ) {
						array_pop( $this->open );
					}
					$this->insert_el( $name, $t['attrs'] );
					return;
				}
				if ( 'optgroup' === $name ) {
					if ( $this->current_is( 'option' ) ) {
						array_pop( $this->open );
					}
					if ( $this->current_is( 'optgroup' ) ) {
						array_pop( $this->open );
					}
					$this->insert_el( $name, $t['attrs'] );
					return;
				}
				if ( 'hr' === $name ) {
					if ( $this->current_is( 'option' ) ) {
						array_pop( $this->open );
					}
					if ( $this->current_is( 'optgroup' ) ) {
						array_pop( $this->open );
					}
					$this->insert_el( $name, $t['attrs'] );
					array_pop( $this->open );
					return;
				}
				if ( 'select' === $name ) {
					if ( $this->in_scope( 'select', 'select' ) ) {
						$this->pop_until( 'select' );
						$this->reset_mode();
					}
					return;
				}
				if ( in_array( $name, array( 'input', 'keygen', 'textarea' ), true ) ) {
					if ( ! $this->in_scope( 'select', 'select' ) ) {
						return;
					}
					$this->pop_until( 'select' );
					$this->reset_mode();
					$this->process( $t );
					return;
				}
				if ( 'script' === $name || 'template' === $name ) {
					$this->mode_in_head( $t );
				}
				return;
			}
			if ( 'optgroup' === $name ) {
				$n = count( $this->open );
				if ( $this->current_is( 'option' ) && $n > 1 && 'optgroup' === $this->open[ $n - 2 ]->name ) {
					array_pop( $this->open );
				}
				if ( $this->current_is( 'optgroup' ) ) {
					array_pop( $this->open );
				}
				return;
			}
			if ( 'option' === $name ) {
				if ( $this->current_is( 'option' ) ) {
					array_pop( $this->open );
				}
				return;
			}
			if ( 'select' === $name ) {
				if ( ! $this->in_scope( 'select', 'select' ) ) {
					return;
				}
				$this->pop_until( 'select' );
				$this->reset_mode();
				return;
			}
			if ( 'template' === $name ) {
				$this->mode_in_head( $t );
			}
		}

		/**
		 * In select in table.
		 *
		 * @param array $t Token.
		 */
		private function mode_in_select_in_table( $t ) {
			$type   = $t['type'];
			$name   = isset( $t['name'] ) ? $t['name'] : '';
			$tables = array( 'caption', 'table', 'tbody', 'tfoot', 'thead', 'tr', 'td', 'th' );
			if ( 'start' === $type && in_array( $name, $tables, true ) ) {
				$this->pop_until( 'select' );
				$this->reset_mode();
				$this->process( $t );
				return;
			}
			if ( 'end' === $type && in_array( $name, $tables, true ) ) {
				if ( ! $this->in_scope( $name, 'table' ) ) {
					return;
				}
				$this->pop_until( 'select' );
				$this->reset_mode();
				$this->process( $t );
				return;
			}
			$this->mode_in_select( $t );
		}
	}
}

if ( ! class_exists( 'Wdkit_Generator_Bricks' ) ) {

	/**
	 * Builds the Bricks element files (PHP, JS, CSS) for a widget definition.
	 *
	 * @since 2.8.7
	 */
	class Wdkit_Generator_Bricks {

		/** Text domain used inside generated files. */
		const TEXTDOMAIN = 'wdesignkit';

		/** JS \s character class (PCRE, /u). */
		const WS = '[\s\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]';

		/** Upper bound for repeater default rows (the JS had none; it would hang the browser). */
		const MAX_REPEATER_ROWS = 100;

		/** Sanitizer callbacks a control may name (custom sanitizers fall back to wdk_senitize_js). */
		const SANITIZERS = array( 'wdk_senitize_js', 'esc_url', 'esc_attr', 'esc_html', 'wp_kses_post', 'sanitize_text_field', 'esc_textarea', 'sanitize_textarea_field', 'sanitize_title', 'sanitize_key', 'sanitize_email', 'wp_strip_all_tags', 'absint', 'intval', 'floatval' );

		/** Comparison operators allowed in generated render conditions. */
		const OPERATORS = array( '==', '!=', '===', '!==', '<', '>', '<=', '>=' );

		/*
		 * Templates copied verbatim from the JS generator (whitespace included).
		 * {@key@} marks an interpolation; see fill().
		 */
		const T_COND_ITEM_SECTION = <<<'WDKIT_TPL'
['{@replaceinpvalue_cd_data_name@}', '{@cd_data_operator_cd_data_operator@}', {@cd_data_value_true_cd_data_value_false_cd_data_value_true_cd@}],

WDKIT_TPL;
		const T_COND_REQUIRED     = <<<'WDKIT_TPL'
'required' =>  [{@cd@}],
WDKIT_TPL;
		const T_LOOP_REP_FIELDS   = <<<'WDKIT_TPL'
${@loopdata_name_uniqueid@} .= '{@new_html_0@}';
WDKIT_TPL;
		const T_LOOP_REPEATER     = <<<'WDKIT_TPL'
${@loopdata_name_uniqueid@} = '';
                            if ( !empty($this->settings['{@loopdata_name@}']) {@loopdata_condition_loopdata_condition@}) {
                                foreach ( $this->settings['{@loopdata_name@}'] as $key => $r_item ) {
                                    {@repeater_variable_loopdata_name_repeater_variable_loopdata_n@}
                                    {@fields@}
                                }
                            }
WDKIT_TPL;
		const T_CAT_VAR           = <<<'WDKIT_TPL'
${@catlist_unique_cpt@} = '';

WDKIT_TPL;
		const T_CAT_HTML          = <<<'WDKIT_TPL'
${@catlist_unique_cpt@} .= '{@c_html@}';

WDKIT_TPL;
		const T_CAT_LOOP          = <<<'WDKIT_TPL'

                                    {@inside_var@}
                                    if( !empty ($p_item['categories']) ){
                                        foreach( $p_item['categories'] as $cat){
                                            {@inside_html@}
                                        }
                                    }
WDKIT_TPL;
		const T_TAG_VAR           = <<<'WDKIT_TPL'
${@taglist_unique_cpt@} = '';

WDKIT_TPL;
		const T_TAG_HTML          = <<<'WDKIT_TPL'
${@taglist_unique_cpt@} .= '{@t_html@}';

WDKIT_TPL;
		const T_TAG_LOOP          = <<<'WDKIT_TPL'

                                    {@inside_var@}
                                    if( !empty ($p_item['tags']) ){
                                        foreach( $p_item['tags'] as $tag){
                                            {@inside_html@}
                                        }
                                    }
WDKIT_TPL;
		const T_LOOP_CPT          = <<<'WDKIT_TPL'
${@loopdata_name_uniqueid@} = '';
                                if(!empty($this->settings['post_type_{@loopdata_unique_id@}'])){

                                $type = $this->settings['post_type_{@loopdata_unique_id@}'];
                                $per_page = isset($this->settings['max_post_{@loopdata_unique_id@}']) ? $this->settings['max_post_{@loopdata_unique_id@}'] : '10';
                                $order = !empty($this->settings['order_{@loopdata_unique_id@}']) ? $this->settings['order_{@loopdata_unique_id@}'] : 'DESC'; 
                                $order_by = !empty($this->settings['order_by_{@loopdata_unique_id@}']) ? $this->settings['order_by_{@loopdata_unique_id@}'] : 'date'; 
                                $include = !empty( $this->settings['include_{@loopdata_unique_id@}'] ) ? explode( ',', $this->settings['include_{@loopdata_unique_id@}'] ) : array();
                                $exclude = !empty( $this->settings['exclude_{@loopdata_unique_id@}'] ) ? explode( ',', $this->settings['exclude_{@loopdata_unique_id@}'] ) : array();
                                $cat_count = isset( $this->settings['max_cat_{@loopdata_unique_id@}'] ) ? $this->settings['max_cat_{@loopdata_unique_id@}'] : 3;
                                $tag_count = isset( $this->settings['max_tag_{@loopdata_unique_id@}'] ) ? $this->settings['max_tag_{@loopdata_unique_id@}'] : 3;


                                    ${@loopdata_name_uniqueid_array@} = !empty($this->get_post_query($type, $per_page, $order, $order_by, $include, $exclude, $cat_count, $tag_count)) ? $this->get_post_query($type, $per_page, $order, $order_by, $include, $exclude, $cat_count, $tag_count) : [];
                                    
                                    if ( !empty(${@loopdata_name_uniqueid_array@}) ) {        
                                        foreach ( ${@loopdata_name_uniqueid_array@} as $p_item ) {
                                            {@cat_loop@}
                                            {@tag_loop@}
                                            ${@loopdata_name_uniqueid@} .= '{@cpt_html@}';
                                        }
                                    } else {
                                        ${@loopdata_name_uniqueid@} .= '<h6 style="color: red;text-align: center;display: block;">No Result Found</h6>';
                                    }
                                }
WDKIT_TPL;
		const T_LOOP_PRODUCT      = <<<'WDKIT_TPL'
${@loopdata_name_uniqueid@} = '';

                                $per_page = isset($this->settings['max_post_{@loopdata_unique_id@}']) ? $this->settings['max_post_{@loopdata_unique_id@}'] : '10';
                                $order = !empty($this->settings['order_{@loopdata_unique_id@}']) ? $this->settings['order_{@loopdata_unique_id@}'] : 'DESC'; 
                                $order_by = !empty($this->settings['order_by_{@loopdata_unique_id@}']) ? $this->settings['order_by_{@loopdata_unique_id@}'] : 'date'; 
                                $include = !empty( $this->settings['include_{@loopdata_unique_id@}'] ) ? explode( ',', $this->settings['include_{@loopdata_unique_id@}'] ) : array();
                                $exclude = !empty( $this->settings['exclude_{@loopdata_unique_id@}'] ) ? explode( ',', $this->settings['exclude_{@loopdata_unique_id@}'] ) : array();
                                $cat_count = isset( $this->settings['max_cat_{@loopdata_unique_id@}'] ) ? $this->settings['max_cat_{@loopdata_unique_id@}'] : 3;
                                $tag_count = isset( $this->settings['max_tag_{@loopdata_unique_id@}'] ) ? $this->settings['max_tag_{@loopdata_unique_id@}'] : 3;


                                    ${@loopdata_name_uniqueid_array@} = !empty($this->get_post_query('product', $per_page, $order, $order_by, $include, $exclude, $cat_count, $tag_count)) ? $this->get_post_query('product', $per_page, $order, $order_by, $include, $exclude, $cat_count, $tag_count) : [];
                                    if ( !empty(${@loopdata_name_uniqueid_array@}) ) {
                                        foreach ( ${@loopdata_name_uniqueid_array@} as $p_item ) {
                                            {@cat_loop@}
                                            {@tag_loop@}
                                            ${@loopdata_name_uniqueid@} .= '{@cpt_html@}';
                                        }
                                    } else {
                                        ${@loopdata_name_uniqueid@} .= '<h6 style="color: red;text-align: center;display: block;">No Result Found</h6>';
                                    }
WDKIT_TPL;
		const T_LOOP_GALLERY_R    = <<<'WDKIT_TPL'
${@loopdata_name_uniqueid@} = '';
                                if(!empty($r_item['{@loopdata_name@}']) {@loopdata_condition_loopdata_condition@}){
                                    foreach ( {@loopdata_repeater_r_item_this_settings@}['{@loopdata_name@}']['images'] as $image ) {
                                        ${@loopdata_name@} = {@handlesanitizevalue_loopdata_image_url@};
                                        ${@loopdata_name_uniqueid@} .= '{@new_html_0@}';
                                    }
                                }
WDKIT_TPL;
		const T_LOOP_GALLERY      = <<<'WDKIT_TPL'
${@loopdata_name_uniqueid@} = '';
                                if( !empty ($this->settings['{@loopdata_name@}']) {@loopdata_condition_loopdata_condition@}){
                                    foreach ( {@loopdata_repeater_r_item_this_settings@}['{@loopdata_name@}']['images'] as $image ) {
                                        ${@loopdata_name@} = {@handlesanitizevalue_loopdata_image_url@};
                                        ${@loopdata_name_uniqueid@} .= '{@new_html_0@}';
                                    }
                                }
WDKIT_TPL;
		const T_LOOP_SEL2_R_MULTI = <<<'WDKIT_TPL'
${@loopdata_name_uniqueid@} = '';
                                    if ( !empty($r_item['{@loopdata_name@}']) {@loopdata_condition_loopdata_condition@}) {
                                        foreach ( $r_item['{@loopdata_name@}'] as $s_item  ) {
                                            ${@loopdata_name_uniqueid@} .= '{@new_html_0@}';
                                        }
                                    }
WDKIT_TPL;
		const T_LOOP_SEL2_R       = <<<'WDKIT_TPL'
${@loopdata_name_uniqueid@} = '';
                                    if ( !empty($r_item['{@loopdata_name@}']) {@loopdata_condition_loopdata_condition@}) {
                                            ${@loopdata_name_uniqueid@} .= '{@new_html_0@}';
                                    }
WDKIT_TPL;
		const T_LOOP_SEL2_MULTI   = <<<'WDKIT_TPL'
${@loopdata_name_uniqueid@} = '';
                                    if (  !empty($this->settings['{@loopdata_name@}']) {@loopdata_condition_loopdata_condition@}) {
                                        foreach (  $this->settings['{@loopdata_name@}'] as $s_item  ) {
                                            ${@loopdata_name_uniqueid@} .= '{@new_html_0@}';
                                        }
                                    }
WDKIT_TPL;
		const T_LOOP_SEL2         = <<<'WDKIT_TPL'
${@loopdata_name_uniqueid@} = '';
                                    if (  !empty($this->settings['{@loopdata_name@}']) {@loopdata_condition_loopdata_condition@}) {
                                            ${@loopdata_name_uniqueid@} .= '{@new_html_0@}';
                                    }
WDKIT_TPL;
		const T_LOOP_HEADING_R    = <<<'WDKIT_TPL'
${@loopdata_name_uniqueid@} = '';
                                if(!empty($r_item['{@loopdata_name@}']) {@loopdata_condition_loopdata_condition@}){
                                    ${@loopdata_name_uniqueid@} = '{@htag@}';
                                }
WDKIT_TPL;
		const T_LOOP_HEADING      = <<<'WDKIT_TPL'
${@loopdata_name_uniqueid@} = '';
                                if(!empty($this->settings['{@loopdata_name@}']) {@loopdata_condition_loopdata_condition@}){
                                    ${@loopdata_name_uniqueid@} = '{@htag@}';
                                }
WDKIT_TPL;
		const T_LOOP_TAXONOMY     = <<<'WDKIT_TPL'
${@loopdata_name_uniqueid@} = '';
                                if(!empty($this->settings['taxonomy_{@loopdata_unique_id@}'])){

                                    $taxo_type = $this->settings['taxonomy_{@loopdata_unique_id@}'];
                                    $post_type = !empty($this->settings['post_type_{@loopdata_unique_id@}']) ? $this->settings['post_type_{@loopdata_unique_id@}'] : 'post';
                                    $per_page = !empty($this->settings['max_post_{@loopdata_unique_id@}']) ? $this->settings['max_post_{@loopdata_unique_id@}'] : '10'; 

                                    ${@loopdata_name_uniqueid_array@} = !empty($this->get_taxonomy_list($taxo_type, $post_type, $per_page)) ? $this->get_taxonomy_list($taxo_type, $post_type, $per_page) : [];

                                    if ( !empty(${@loopdata_name_uniqueid_array@}) ) {
                                        foreach ( ${@loopdata_name_uniqueid_array@} as $t_item ) {
                                            ${@loopdata_name_uniqueid@} .= '{@cpt_html@}';
                                        }
                                    } else {
                                        ${@loopdata_name_uniqueid@} .= '<h6 style="color: red;text-align: center;display: block;">No Result Found</h6>';
                                    }
                                }
WDKIT_TPL;
		const T_CC_VALUE_R        = <<<'WDKIT_TPL'
!empty($r_item['{@cnd_name@}']) && $r_item['{@cnd_name@}'] {@cnd_operator@} {@cnd_value_true_cnd_value_false_cnd_value_cnd_value@}
WDKIT_TPL;
		const T_CC_VALUE          = <<<'WDKIT_TPL'
!empty($this->settings['{@cnd_name@}']) && $this->settings['{@cnd_name@}'] {@cnd_operator@} {@cnd_value_true_cnd_value_false_cnd_value_cnd_value@}
WDKIT_TPL;
		const T_URL_R_1           = <<<'WDKIT_TPL'
${@compo_name@}_is_external = isset($r_item['{@compo_name@}']) && !empty($r_item['{@compo_name@}']['newTab']) {@condition_controller_compo_repeater@} ? '_blank' : '';

WDKIT_TPL;
		const T_URL_R_2           = <<<'WDKIT_TPL'
${@compo_name@}_url = isset($r_item['{@compo_name@}']) && !empty($r_item['{@compo_name@}']['url']) {@condition_controller_compo_repeater@} ? {@handlesanitizevalue_compo_r_item_compo_name_url@} : '';

WDKIT_TPL;
		const T_URL_R_3           = <<<'WDKIT_TPL'
${@compo_name@}_nofollow = isset($r_item['{@compo_name@}']) && !empty($r_item['{@compo_name@}']['rel']) {@condition_controller_compo_repeater@} ? esc_attr( preg_replace( '/[^a-zA-Z -]/', '', (string) $r_item['{@compo_name@}']['rel'] ) ) : '';

WDKIT_TPL;
		const T_URL_R_4           = <<<'WDKIT_TPL'
${@compo_name@}_arialabel = isset( $r_item['{@compo_name@}']) && !empty( $r_item['{@compo_name@}']['ariaLabel']) {@condition_controller_compo_repeater@} ?  'aria-label="'.esc_attr( $r_item['{@compo_name@}']['ariaLabel'] ).'"' : '';

WDKIT_TPL;
		const T_URL_R_5           = <<<'WDKIT_TPL'
${@compo_name@}_title = isset( $r_item['{@compo_name@}']) && !empty( $r_item['{@compo_name@}']['title']) {@condition_controller_compo_repeater@} ?  'title="'.esc_attr( $r_item['{@compo_name@}']['title'] ).'"' : '';

WDKIT_TPL;
		const T_URL_1             = <<<'WDKIT_TPL'
${@compo_name@}_is_external = isset( $this->settings['{@compo_name@}']) && !empty( $this->settings['{@compo_name@}']['newTab']) {@condition_controller_compo@} ?  '_blank' : '';

WDKIT_TPL;
		const T_URL_2             = <<<'WDKIT_TPL'
${@compo_name@}_url = isset( $this->settings['{@compo_name@}']) && !empty( $this->settings['{@compo_name@}']['url']) {@condition_controller_compo@} ?  {@handlesanitizevalue_compo_this_settings_compo_name_url@} : '';

WDKIT_TPL;
		const T_URL_3             = <<<'WDKIT_TPL'
${@compo_name@}_nofollow = isset( $this->settings['{@compo_name@}']) && !empty( $this->settings['{@compo_name@}']['rel']) {@condition_controller_compo@}?  esc_attr( preg_replace( '/[^a-zA-Z -]/', '', (string) $this->settings['{@compo_name@}']['rel'] ) ) : '';

WDKIT_TPL;
		const T_URL_4             = <<<'WDKIT_TPL'
${@compo_name@}_arialabel = isset( $this->settings['{@compo_name@}']) && !empty( $this->settings['{@compo_name@}']['ariaLabel']) {@condition_controller_compo@} ?  'aria-label="'.esc_attr( $this->settings['{@compo_name@}']['ariaLabel'] ).'"' : '';

WDKIT_TPL;
		const T_URL_5             = <<<'WDKIT_TPL'
${@compo_name@}_title = isset( $this->settings['{@compo_name@}']) && !empty( $this->settings['{@compo_name@}']['title']) {@condition_controller_compo@} ?  'title="'.esc_attr( $this->settings['{@compo_name@}']['title'] ).'"' : '';

WDKIT_TPL;
		const T_MEDIA_R           = <<<'WDKIT_TPL'
${@compo_name@} = isset($r_item['{@compo_name@}']) && !empty($r_item['{@compo_name@}']['url']) {@condition_controller_compo_repeater@} ?  {@handlesanitizevalue_compo_r_item_compo_name_url@} : '';

WDKIT_TPL;
		const T_MEDIA             = <<<'WDKIT_TPL'
${@compo_name@} = isset($this->settings['{@compo_name@}']) && !empty($this->settings['{@compo_name@}']['url']) {@condition_controller_compo@} ? {@handlesanitizevalue_compo_this_settings_compo_name_url@} : '';

WDKIT_TPL;
		const T_ICON_INNER_R_SPAN = <<<'WDKIT_TPL'
<span class="tp-title-icon"><i class="'.$r_item['{@compo_name@}']['icon'].'"></i></span>
WDKIT_TPL;
		const T_ICON_INNER_R      = <<<'WDKIT_TPL'
<i class="'.$r_item['{@compo_name@}']['icon'].'"></i>
WDKIT_TPL;
		const T_ICON_R            = <<<'WDKIT_TPL'
${@compo_name@} = isset( $r_item['{@compo_name@}'] ) && ! empty( $r_item['{@compo_name@}'] ) ? ( ! empty( $r_item['{@compo_name@}']['icon'] ) && ( $r_item['{@compo_name@}']['library'] != 'svg' ) ? '{@icon_inner@}' : ( method_exists( '\Bricks\Element', 'render_icon' ) ? '<span class="tp-title-icon">' . \Bricks\Element::render_icon( $r_item['{@compo_name@}'], [] ) . '</span>' : '' ) ) : ''; 

WDKIT_TPL;
		const T_ICON_INNER_SPAN   = <<<'WDKIT_TPL'
<span class="tp-title-icon"><i class="'.$this->settings['{@compo_name@}']['icon'].'"></i></span>
WDKIT_TPL;
		const T_ICON_INNER        = <<<'WDKIT_TPL'
<i class="'.$this->settings['{@compo_name@}']['icon'].'"></i>
WDKIT_TPL;
		const T_ICON              = <<<'WDKIT_TPL'
${@compo_name@} = isset( $this->settings['{@compo_name@}'] ) && ! empty( $this->settings['{@compo_name@}'] ) ? ( ! empty( $this->settings['{@compo_name@}']['icon'] ) && ( $this->settings['{@compo_name@}']['library'] != 'svg' ) ? '{@icon_inner@}' : ( method_exists( '\Bricks\Element', 'render_icon' ) ? '<span class="tp-title-icon">' . \Bricks\Element::render_icon( $this->settings['{@compo_name@}'], [] ) . '</span>' : '' ) ) : ''; 

WDKIT_TPL;
		const T_SVG_R             = <<<'WDKIT_TPL'
${@compo_name@} = isset( $r_item['{@compo_name@}']['url'] ) {@condition_controller_compo_repeater@} ? ( preg_match( '#^https?://#i', (string) $r_item['{@compo_name@}']['url'] ) ? file_get_contents( esc_url( $r_item['{@compo_name@}']['url'] ) ) : '' ) : '';

WDKIT_TPL;
		const T_SVG               = <<<'WDKIT_TPL'
${@compo_name@} =
                isset( $this->settings['{@compo_name@}']['url'] ) {@condition_controller_compo@} ? ( preg_match( '#^https?://#i', (string) $this->settings['{@compo_name@}']['url'] ) ? file_get_contents( esc_url( $this->settings['{@compo_name@}']['url'] ) ) : '' ) : '';

WDKIT_TPL;
		const T_QUERY_R           = <<<'WDKIT_TPL'
$query_args = $this->settings['{@compo_name@}'];
                    $posts_query = new WP_Query( $query_args );

                    if ( $posts_query->have_posts() ) :
                        while ( $posts_query->have_posts() ) : $posts_query->the_post();
                        the_title( '<h5>', '</h5>' );
                        the_post_thumbnail( 'thumbnail' );
                        endwhile;
                        wp_reset_postdata();
                    else : 
                        esc_html_e( 'No posts matched your criteria.', 'bricks' );
                        endif;;

WDKIT_TPL;
		const T_QUERY             = <<<'WDKIT_TPL'
$query_args = $this->settings['{@compo_name@}'];
                    $posts_query = new WP_Query( $query_args );

                    if ( $posts_query->have_posts() ) :
                        while ( $posts_query->have_posts() ) : $posts_query->the_post();
                        the_title( '<h5>', '</h5>' );
                        the_post_thumbnail( 'thumbnail' );
                        endwhile;
                        wp_reset_postdata();
                    else : 
                        esc_html_e( 'No posts matched your criteria.', 'bricks' );
                        endif;

WDKIT_TPL;
		const T_COLOR_R           = <<<'WDKIT_TPL'
${@compo_name@} = !empty($r_item['{@compo_name@}']['hex']) {@condition_controller_compo_repeater@} ? $r_item['{@compo_name@}']['hex'] : '';

WDKIT_TPL;
		const T_COLOR             = <<<'WDKIT_TPL'
${@compo_name@} =
                isset( $this->settings['{@compo_name@}']['hex'] ) {@condition_controller_compo@} ? $this->settings['{@compo_name@}']['hex'] : '';

WDKIT_TPL;
		const T_TEXT_R            = <<<'WDKIT_TPL'
${@compo_name@} = !empty($r_item['{@compo_name@}']) {@condition_controller_compo_repeater@} ? {@handlesanitizevalue_compo_r_item_compo_name@} : '';

WDKIT_TPL;
		const T_TEXT              = <<<'WDKIT_TPL'
${@compo_name@} = isset( $this->settings['{@compo_name@}'] ) {@condition_controller_compo@} ? {@handlesanitizevalue_compo_this_settings_compo_name@} : '';

WDKIT_TPL;
		const T_JS_LINK           = <<<'WDKIT_TPL'
wp_enqueue_script( 'my_child_script_{@keyuniqueid@}', '{@links@}', [], '{@wdkitdata_wdkit_version@}.{@uniquenumber@}', true );

WDKIT_TPL;
		const T_CSS_LINK          = <<<'WDKIT_TPL'
wp_enqueue_style( 'wd_css_ex_1_{@keyuniqueid@}', '{@links@}', false, '{@wdkitdata_wdkit_version@}.{@uniquenumber@}', 'all' );

WDKIT_TPL;
		const T_GROUP_CONTENT     = <<<'WDKIT_TPL'
$this->control_groups['{@section_data_section@}'] =
            [
                'title' => esc_html__( '{@section_data_section@}', '{@textdomain@}' ),
                'tab' => 'content',
                {@section_data_conditions_condition_function_section_data@}
            ];
        

WDKIT_TPL;
		const T_GROUP_STYLE       = <<<'WDKIT_TPL'
$this->control_groups['{@section_data_section@}'] =
            [
                'title' => esc_html__( '{@section_data_section@}', '{@textdomain@}' ),
                'tab' => 'style',
                {@section_data_conditions_condition_function_section_data@}
            ];
        

WDKIT_TPL;
		const T_JS_INIT_JQUERY    = <<<'WDKIT_TPL'
var $this = this;
    setTimeout(() => {
        let main_html = jQuery('.wkit-wb-Widget_{@all_files_wcarddata_widgetdata_widget_id@}');

        jQuery.each(main_html, function (idx, scope) {
            $this.main_function_{@unique_class@}(jQuery(scope));
        });
    }, 800);
WDKIT_TPL;
		const T_JS_INIT           = <<<'WDKIT_TPL'
setTimeout(() => {
        let main_html = document.querySelectorAll(".wkit-wb-Widget_{@all_files_wcarddata_widgetdata_widget_id@}")    
            main_html.forEach(element => {
                this.main_function_{@unique_class@}([element])
            });
    }, 800);
WDKIT_TPL;
		const T_BRICKS_JS         = <<<'WDKIT_TPL'
class MyClass_{@unique_class@} {
        constructor() {
            this.initialize();
            this.observeMutations();
        }

        initialize() {
            {@javascript@}
        }

    main_function_{@unique_class@}($scope) {
        let is_editable = window.location.search.includes('bricks=run');
        {@json_parse_js@}
    }

    observeMutations() {
    const observer = new MutationObserver((mutations) => {
        for (const mutation of mutations) {
            mutation.addedNodes.forEach(node => {
                if (node.nodeType === 1 && node.matches('.wkit-wb-Widget_{@all_files_wcarddata_widgetdata_widget_id@}')) {
                    this.initialize();
                }
            });
        }
    });
    observer.observe(document.body, {
        childList: true,
        subtree: true
    });
}
}

new MyClass_{@unique_class@}();
WDKIT_TPL;
		const T_BRICKS_PHP        = <<<'WDKIT_TPL'
<?php

    /** 
     * Exit if accessed directly.
     */
    if ( ! defined( 'ABSPATH' ) ) {
        exit; 
    } 
    
    if ( ! class_exists( '{@dlpfx@}{@namevalidation_file_replaceall@}' ) ) {

    class {@dlpfx@}{@namevalidation_file_replaceall@} extends \Bricks\Element {
        
      // Element properties
      public $category     = '{@all_files_wcarddata_widgetdata_category@}'; // Use predefined element category 'general'
      public $name         = '{@dlpfx@}wb-{@all_files_wcarddata_widgetdata_widget_id@}'; // Make sure to prefix your elements
      public $icon         = '{@all_files_wcarddata_widgetdata_w_icon@} tpae-wdkit-logo'; // Themify icon font class
      public $css_selector = '.wkit-wb-Widget_{@all_files_wcarddata_widgetdata_widget_id@}'; // Default CSS selector
      public $scripts      = {@bricks_js_array_namevalidation_file_js@} // Script(s) run when element is rendered on frontend or updated in builder
    
      // Return localised bricks label.
      public function get_label() {
        return esc_html__( '{@namevalidation@}', 'Bricks' );
      }

    {@dynamic_controller_length_0_get_dynamic_listing_data_as_per@}

        {@wdk_sanitizer_prevent_js_senitizer_since_1_2_4_since_2_8_7_s@}

        {@dynamic_controller_includes_cpt_dynamic_controller_includes@}

        {@dynamic_controller_includes_taxonomy_get_all_posts_from_word@}
    
      // Set builder control groups.
      public function set_control_groups() {
        {@layout_data_bricks@}
      }
     
      // Set builder controls.
      public function set_controls() {
        {@layout_data@}
      }
      public function enqueue_scripts() {

        {@js_link@}
        {@bricks_js_secure_upload_url_http_https_upload_dir_wp_upload@}
        
        {@css_link@}
        {@bricks_css_secure_upload_url_http_https_upload_dir_wp_upload@}
      }

      // Render element HTML
      public function render() {
        // Set element attributes
        $root_classes[] = 'wkit-wb-Widget_{@all_files_wcarddata_widgetdata_widget_id@}';
        
        if ( ! empty( $this->settings['type'] ) ) {
          $root_classes[] = "color-{$this->settings['type']}";
        }
    
        // Add 'class' attribute to element root tag
        $this->set_attribute( '_root', 'class', $root_classes );
        
        // Render element HTML
        {@null_authored_body_authored_body_php_variable_validation_php@}
      }
    }
    }
WDKIT_TPL;
		const T_PHP_DYNAMIC       = <<<'WDKIT_TPL'

        /**
        * Get dynamic listing data as per query.
        *
        * @since 1.0.38
        */
        private function set_options($type){
            $ctp = [];

            if(class_exists('Wdkit_Dynamic_Listing_Files')){
                $wdkit_widget = new Wdkit_Dynamic_Listing_Files();
                
                if('post_list' == $type){
                    if ( method_exists($wdkit_widget, 'Get_post_list')) {
                        $ctp = $wdkit_widget->Get_post_list();
                    }
                } else if ('order_by' == $type){    
                    if (method_exists($wdkit_widget, 'Get_orderBy_List')) {
                        $ctp = $wdkit_widget->Get_orderBy_List();
                    }
                }
            }

            $cpt_array = array();

            foreach ($ctp as $key => $value) {
                $cpt_array[$value['name']] = $value['label'];
            }

            return $cpt_array;
        }
WDKIT_TPL;
		const T_PHP_SANITIZER     = <<<'WDKIT_TPL'
/**
        * Prevent JS senitizer
        *
        * @since 1.2.4
        * @since 2.8.7 Strips tags before the handler filter and escapes the result for its context.
        *                Uses only functions the generated-widget PHP allowlist accepts, so older plugin versions still import these widgets.
        * */
        function wdk_senitize_js( $input, $context = 'text' ) {

            if ( is_array( $input ) ) {
                return '';
            }

            // Strip tags first, so a payload split by a tag (o<b>nerror=) cannot reassemble below. Literal closers keep the scan linear.
            $input = preg_replace( array( '@<script[^>]*?>.*?</script>@si', '@<style[^>]*?>.*?</style>@si' ), '', (string) $input );
            $input = strip_tags( (string) $input ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- wp_strip_all_tags() is not on the generated-widget allowlist; script and style blocks are removed above.

            // Repeat until nothing changes, so removing one piece cannot rebuild another (&#&#106;106;, jajavascript:vascript:).
            // Capped: each pass rescans the whole value, so deep nesting is refused instead of stalling the page.
            $pass = 0;
            do {
                $before = $input;
                // Control characters, and character references that can spell a scheme (letters, digits, ':', '=', whitespace). Others such as &#039; stay.
                $input = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', (string) $input );
                $input = preg_replace( '/&#(?:0*(?:\d|[12]\d|3[0-2]|4[89]|5[0-8]|61|6[5-9]|[78]\d|90|9[7-9]|1[01]\d|12[0-2])(?!\d)|x0*(?:[01]?[0-9a-f]|20|3[0-9ad]|4[1-9a-f]|5[0-9a]|6[1-9a-f]|7[0-9a])(?![0-9a-f]));?|&(?:colon|tab|newline);/i', '', (string) $input );
                $input = preg_replace( '/(?:j\s*a\s*v\s*a|v\s*b)\s*s\s*c\s*r\s*i\s*p\s*t\s*:/i', '', (string) $input );
                if ( 'url' !== $context ) {
                    // URLs are escaped by esc_url() inside a quoted attribute, so a query string such as ?one=1 is left alone.
                    $input = preg_replace( '/\bon\w+\s*=/i', '', (string) $input );
                }
            } while ( null !== $input && $before !== $input && ++$pass < 8 );

            if ( null === $input || $before !== $input ) {
                return '';
            }

            $input = trim( (string) $input );

            if ( 'url' === $context ) {
                // esc_url() empties app links Elementor itself allows (skype:, viber:); keep those, escaped as an attribute.
                if ( '' === preg_replace( '/^(?:skype|viber|whatsapp):\S*$/i', '', $input ) ) {
                    return esc_attr( $input );
                }

                return esc_url( $input );
            }

            // Escape for where the value lands: quotes can no longer break out of an attribute.
            return esc_attr( $input );
        }
WDKIT_TPL;
		const T_PHP_POST_QUERY    = <<<'WDKIT_TPL'

            
        /**
         * Get all posts from wordpress.
         *
         * @since {@wdkitdata_wdkit_version@}
         */
        private function get_post_query( $type, $per_post, $order, $order_by, $include, $exclude, $cat_count, $tag_count ) {
            
        // Query arguments
            $args = array(
                'post_type' => $type,
                'posts_per_page'      => $per_post,
                'order'               => $order,
                'orderby'             => $order_by,
                'post__in'            => $include,
                'post__not_in'        => $exclude,
            );

            $post_value = array();
        
            $query = new WP_Query($args);

            while ($query->have_posts()) {

                $index = count($post_value);
                $query->the_post();

                $thumbnail_image = has_post_thumbnail() ? get_the_post_thumbnail_url() : '';
                $title = get_the_title() ? get_the_title() : '';
                $excerpt = get_the_excerpt() ? get_the_excerpt() : '';
                $categories = $type === 'product' ? wp_get_post_terms(get_the_ID(), 'product_cat') : get_the_category();
                $tags_array = $type === 'product' ? wp_get_post_terms(get_the_ID(), 'product_tag') : get_the_tags();
                $custom_fields = get_post_custom() ? get_post_custom() : '';
                $post_date = get_the_date() ? get_the_date() : '';
                $permalink = get_permalink() ? get_permalink() : '';

                $tags_list = array();
                if (!empty($tags_array)) {
                    if(isset($tag_count)){
                        $tags_array = array_slice($tags_array, 0, $tag_count); // Limit the number of tags
                    }
                    foreach ($tags_array as $key =>  $tag) {
                        $tag_name = $tag->name;
                        $tag_url = get_tag_link($tag->term_id);

                        $tags_list[$key] = array(
                            'name' => $tag_name,
                            'url' => $tag_url,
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
                            'name' => $category_name,
                            'url' => $category_url,
                        );
                    }
                }

                // Get author details
                $author_id = get_the_author_meta('ID') ? get_the_author_meta('ID') : '';
                $author_name = get_the_author_meta('display_name', $author_id) ? get_the_author_meta('display_name', $author_id) : '';
                $author_email = get_the_author_meta('user_email', $author_id) ? get_the_author_meta('user_email', $author_id) : '';
                $author_url = get_the_author_meta('user_url', $author_id) ? get_the_author_meta('user_url', $author_id) : '';
                $author_avatar = get_avatar_url($author_id, 200) ? get_avatar_url($author_id, array('size' => 200)) : '';

                $post_value[$index]['title'] = $title; 
                $post_value[$index]['post_link'] = $permalink; 
                $post_value[$index]['description'] = $excerpt; 
                $post_value[$index]['categories'] = $categories_list; 
                $post_value[$index]['tags'] = $tags_list; 
                $post_value[$index]['custom_fields'] = $custom_fields; 
                $post_value[$index]['image'] = $thumbnail_image ? $thumbnail_image : '{@wdkitdata_wdkit_url_assets_images_jpg_placeholder_png@}';
                $post_value[$index]['author_id'] = $author_id; 
                $post_value[$index]['author_name'] = $author_name; 
                $post_value[$index]['author_email'] = $author_email; 
                $post_value[$index]['author_url'] = $author_url; 
                $post_value[$index]['author_avatar'] = $author_avatar; 
                $post_value[$index]['post_date'] = $post_date; 
            }

            return $post_value;
            }
WDKIT_TPL;
		const T_PHP_TAXONOMY      = <<<'WDKIT_TPL'

        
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
                    'taxonomy' => $taxo_type,
                    'hide_empty' => false,
                    'number' => $per_page,
                ) );
    
                foreach ($terms as $key => $value) {
                    $term_link = get_term_link( $value );
                    $term_image_id = get_term_meta( $value->term_id );
                    
                    if ( !empty($term_link) ) {
                        $terms[$key]->front_link = $term_link;
                    } else {
                        $terms[$key]->front_link = '';
                    }
                    
                    if ( !empty($term_image_id['thumbnail_id'][0]) ) {
                        $img_id = $term_image_id['thumbnail_id'][0];
                        $thumbnail_img = wp_get_attachment_url($img_id);
                        $terms[$key]->thumbnail = $thumbnail_img;
                    } else {
                        $terms[$key]->thumbnail = '';
                    }
                }
    
                $terms = json_decode(json_encode($terms), true);
    
                return $terms;
            }
WDKIT_TPL;
		const T_PHP_ENQUEUE_JS    = <<<'WDKIT_TPL'

            /** Secure upload URL (http/https) */
            $upload_dir = wp_upload_dir();
            $baseurl = set_url_scheme( $upload_dir['baseurl'], is_ssl() ? 'https' : 'http' );
            wp_enqueue_script( 'wkit_child_script_{@script_id@}', $baseurl.'/wdesignkit/bricks/{@namevalidation_folder@}/{@namevalidation_file@}.js', {@jqueryload@}, '{@wdkitdata_wdkit_version@}.{@uniquenumber@}', true  );
WDKIT_TPL;
		const T_PHP_ENQUEUE_CSS   = <<<'WDKIT_TPL'

            /** Secure upload URL (http/https) */
            $upload_dir = wp_upload_dir();
            $baseurl = set_url_scheme( $upload_dir['baseurl'], is_ssl() ? 'https' : 'http' );
            wp_enqueue_style( 'wkit_child_script_{@script_id@}', $baseurl.'/wdesignkit/bricks/{@namevalidation_folder@}/{@namevalidation_file@}.css', [], '{@wdkitdata_wdkit_version@}.{@uniquenumber@}', false  );
WDKIT_TPL;
		const T_PHP_RENDER        = <<<'WDKIT_TPL'

        {@php_variable_validation@}
        {@php_variable@}

        // '_root' attribute is required since Bricks 1.4 (contains element ID, class, etc.)
        $output = '';
        $output .= '<div ' . $this->render_attributes('_root') . ' data-wdkitunique="{@all_files_wcarddata_widgetdata_widget_id@}">';
        $output .= '{@widgethtml@}';
        $output .= '</div>';
        echo $output;
WDKIT_TPL;
		const T_CSS_PROP          = <<<'WDKIT_TPL'
'css' => [
                [
                    'property' => '{@replaceinpvalue_property@}',
                ],
            ],
WDKIT_TPL;
		const T_CSS_PROP_SEL      = <<<'WDKIT_TPL'
'css' => [
                [
                    'property' => '{@replaceinpvalue_property@}',
                    'selector' => '{@replaceinpvalue_selectorarray_0@}',
                ],
            ],
WDKIT_TPL;
		const T_CSS_SEL           = <<<'WDKIT_TPL'
'css' => [
                [
                    'selector' => '{@replaceinpvalue_selectorarray_0@}',
                ],
            ],
WDKIT_TPL;
		const T_CSS_ENTRY_PROP    = <<<'WDKIT_TPL'
[
                    'property' => '{@replaceinpvalue_property@}',
                    'selector' => '{@replaceinpvalue_selector@}',
                ],
                
WDKIT_TPL;
		const T_CSS_ENTRY         = <<<'WDKIT_TPL'
[
                    'selector' => '{@replaceinpvalue_selector@}',
                ],
                
WDKIT_TPL;
		const T_CSS_WRAP          = <<<'WDKIT_TPL'
'css' => [
                {@cssentries@}
            ],
WDKIT_TPL;
		const T_GRAD_COLOR        = <<<'WDKIT_TPL'
array( 'color' => array( '{@colorkey@}' => '{@replaceinpvalue_color@}' ),{@stop_stop_replaceinpvalue_stop@} )
WDKIT_TPL;
		const T_GRAD              = <<<'WDKIT_TPL'
array(
                'gradientType' => '{@gradienttype@}',
                {@gradienttype_linear_angle_angle@}
                'applyTo' => 'background',
                'colors' => array(
                    {@colors_join_n@}
                ),
            )
WDKIT_TPL;
		const T_RD_SELECT         = <<<'WDKIT_TPL'
'{@controller_name@}' => '{@replaceinpvalue_controller_select_defaultvalue_0@}',

WDKIT_TPL;
		const T_RD_CHOOSE         = <<<'WDKIT_TPL'
'{@controller_name@}' => '{@replaceinpvalue_controller_align_defaultvalue@}',

WDKIT_TPL;
		const T_RD_EMPTY          = <<<'WDKIT_TPL'
'{@controller_name@}' => '',

WDKIT_TPL;
		const T_RD_TEMPLATE       = <<<'WDKIT_TPL'
'{@controller_name@}' => '{@controller_s_template_defaultvalue@}',

WDKIT_TPL;
		const T_RD_SWITCHER       = <<<'WDKIT_TPL'
'{@controller_name@}' => {@replaceinpvalue_controller_defaultvalue_replaceinpvalue_cont@},

WDKIT_TPL;
		const T_RD_MEDIA          = <<<'WDKIT_TPL'
'{@controller_name@}' =>  array(
                    'id' => '0',
                    'url' => '{@replaceinpvalue_controller_defaultvalue@}',
                ),
WDKIT_TPL;
		const T_RD_GALLERY        = <<<'WDKIT_TPL'
'{@controller_name@}' => array(
                'images' => [
                    array( 'url' => '{@replaceinpvalue_controller_defaultvalue@}' )
                ]),
WDKIT_TPL;
		const T_RD_URL            = <<<'WDKIT_TPL'
'{@controller_name@}' => array(
            'type' => 'external',
            'url' => '{@replaceinpvalue_controller_defaultvalue@}',
            'newTab' => {@controller_is_external@}
        ),
WDKIT_TPL;
		const T_RD_ICON           = <<<'WDKIT_TPL'
'{@controller_name@}' => array(
            'library' => 'fontawesomeRegular',
            'icon' => '{@replaceinpvalue_controller_defaultvalue@}',
        ), 

WDKIT_TPL;
		const T_RD_ESC            = <<<'WDKIT_TPL'
'{@controller_name@}' => esc_html__('{@d_val@}', '{@textdomain@}'), 

WDKIT_TPL;
		const T_RD_GRADIENT       = <<<'WDKIT_TPL'
'{@controller_name@}' => {@bricksgradientvalue_controller_defaultvalue@},

WDKIT_TPL;
		const T_RD_PLAIN          = <<<'WDKIT_TPL'
'{@controller_name@}' => '{@d_val@}', 

WDKIT_TPL;
		const T_COND_ITEM         = <<<'WDKIT_TPL'
['{@replaceinpvalue_cd_data_name@}','{@cd_data_operator_cd_data_operator@}', {@cd_data_value_true_cd_data_value_false_cd_data_value_true_cd@}],

WDKIT_TPL;
		const T_WRAP_REPEATER     = <<<'WDKIT_TPL'
'{@item_name@}' => [
                {@layout_array@}
            ],
WDKIT_TPL;
		const T_WRAP_CONTROL      = <<<'WDKIT_TPL'
$this->controls['{@item_name@}'] = [
                {@layout_array@}
            ]
            ;

WDKIT_TPL;
		const T_C_TEXT            = <<<'WDKIT_TPL'

            'tab' => '{@tabs@}',
            {@repeater_group_replaceinpvalue_section_data_section@}
            {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
            'type' => 'text',
            'spellcheck' => true,
            {@item_description_description_esc_html_replaceinpvalue_item_d@}
            {@item_lableblock_undefined_item_lableblock_inline_true@}
            {@item_defaultvalue_default_esc_html_replaceinpvalue_item_defa@}
            {@item_placeholder_placeholder_esc_html_replaceinpvalue_item_p@}
            {@condition_function_item@}
        
WDKIT_TPL;
		const T_C_NUMBER          = <<<'WDKIT_TPL'

            'tab' => '{@tabs@}',
            {@repeater_group_replaceinpvalue_section_data_section@}
            {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
            'type' => 'number',
            'min' => {@item_number_setting_min_item_number_setting_min@},
            'max' => {@item_number_setting_max_item_number_setting_max@},
            'step' => {@item_number_setting_step_item_number_setting_step@},
            'default' => {@item_defaultvalue_item_defaultvalue_0@},
            {@item_description_description_esc_html_replaceinpvalue_item_d@}
            {@item_lableblock_undefined_item_lableblock_inline_true@}
            {@condition_function_item@}
            {@item_lableblock_false_inline_item_lableblock@}
            {@item_placeholder_placeholder_esc_html_replaceinpvalue_item_p@}
            {@item_selector_value_item_selectors_splitselectorsforbricks_i@}
        
WDKIT_TPL;
		const T_C_REPEATER        = <<<'WDKIT_TPL'

            $this->controls['{@item_name@}'] = [
                'tab' =>  '{@tabs@}',
                {@repeater_group_replaceinpvalue_section_data_section@}
                {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
				'type' => 'repeater',
                {@item_title_field_titleproperty_replaceinpvalue_item_title_fi@}
                {@repeater_default_value_default_repeater_default_value@}
                {@item_description_description_esc_html_replaceinpvalue_item_d@}
                'inline' => false,
                {@item_placeholder_placeholder_esc_html_replaceinpvalue_item_p@}
                'fields' => {@fields_fields@}
                {@condition_function_item@}
            ];
        
WDKIT_TPL;
		const T_C_TEXTAREA        = <<<'WDKIT_TPL'

            'tab' => '{@tabs@}',
            {@repeater_group_replaceinpvalue_section_data_section@}
            {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
            'type' => 'textarea',
            'rows' => '{@item_rows@}',
            'spellcheck' => true,
            {@item_description_description_esc_html_replaceinpvalue_item_d@}
            {@item_lableblock_undefined_item_lableblock_inline_true@}
            {@item_placeholder_placeholder_esc_html_replaceinpvalue_item_p@}
            {@item_defaultvalue_default_replaceinpvalue_item_defaultvalue@}
            {@condition_function_item@}
        
WDKIT_TPL;
		const T_C_COLOR           = <<<'WDKIT_TPL'

            'tab' => '{@tabs@}',
            {@repeater_group_replaceinpvalue_section_data_section@}
            {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
            'type' => 'color',
            {@item_description_description_esc_html_replaceinpvalue_item_d@}
            {@item_lableblock_undefined_item_lableblock_inline_true@}
            {@item_selector_value_item_selectors_splitselectorsforbricks_i@}            
            {@item_defaultvalue_default_hex_replaceinpvalue_item_defaultva@}
            {@condition_function_item@}
        
WDKIT_TPL;
		const T_C_COLOR_DEFAULT   = <<<'WDKIT_TPL'
'default' => [
              'hex' => '{@replaceinpvalue_item_defaultvalue@}',
            ],
WDKIT_TPL;
		const T_C_SELECT_OPT      = <<<'WDKIT_TPL'
'{@data_value@}'  => esc_html__( '{@data_lable@}', '{@textdomain@}' ),
WDKIT_TPL;
		const T_C_SELECT          = <<<'WDKIT_TPL'

            'tab' => '{@tabs@}',
            {@repeater_group_replaceinpvalue_section_data_section@}
            {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
            'type' => 'select',
            {@select_opt_options_select_opt_options_array_opt@}
            {@item_description_description_esc_html_replaceinpvalue_item_d@}
            {@item_lableblock_undefined_item_lableblock_inline_true@}
            {@item_placeholder_placeholder_esc_html_replaceinpvalue_item_p@}
            'multiple' => false, 
            'searchable' => true,
            'clearable' => true,
            {@item_select_defaultvalue_0_default_replaceinpvalue_item_sele@}
            {@condition_function_item@}
            
WDKIT_TPL;
		const T_C_SELECT2_OPT     = <<<'WDKIT_TPL'
'{@replaceinpvalue_data_value@}'  => esc_html__( '{@replaceinpvalue_data_lable@}', '{@textdomain@}' ),
WDKIT_TPL;
		const T_C_SELECT2         = <<<'WDKIT_TPL'

            'tab' => '{@tabs@}',
            {@repeater_group_replaceinpvalue_section_data_section@}
            {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
            'type' => 'select',
            'options' => [ {@opt@} ],
            {@item_description_description_esc_html_replaceinpvalue_item_d@}
            {@item_lableblock_undefined_item_lableblock_inline_true@}
            {@item_placeholder_placeholder_esc_html_replaceinpvalue_item_p@}
            'multiple' => true, 
            'searchable' => true,
            'clearable' => true,
            {@d_val_default_array_d_val@}
            {@condition_function_item@}

        
WDKIT_TPL;
		const T_C_URL             = <<<'WDKIT_TPL'

       
            'tab'         => '{@tabs@}',
            {@repeater_group_replaceinpvalue_section_data_section@}
            {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
            {@item_description_description_esc_html_replaceinpvalue_item_d@}
            {@item_lableblock_undefined_item_lableblock_inline_true@}
            'type'        => 'link',
            'default'     => array(
                'type' => 'external',
                'url' => '{@replaceinpvalue_item_defaultvalue@}',
                'newTab' => {@item_is_external@}
            ),
            'pasteStyles' => false,
            {@item_placeholder_placeholder_esc_html_replaceinpvalue_item_p@}
            {@condition_function_item@}
        
WDKIT_TPL;
		const T_C_MEDIA           = <<<'WDKIT_TPL'

        
            'tab' => '{@tabs@}',
            {@repeater_group_replaceinpvalue_section_data_section@}
            {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
            {@item_description_description_esc_html_replaceinpvalue_item_d@}
            {@item_lableblock_undefined_item_lableblock_inline_true@}
            'type' => 'image',
            {@item_defaultvalue_default_url_replaceinpvalue_item_defaultva@}
            {@condition_function_item@}
        
WDKIT_TPL;
		const T_C_MEDIA_DEFAULT   = <<<'WDKIT_TPL'

            'default' => [
                        'url'      => '{@replaceinpvalue_item_defaultvalue@}',
                        ],
                
WDKIT_TPL;
		const T_C_ICON            = <<<'WDKIT_TPL'

        
            'tab' => '{@tabs@}',
            {@repeater_group_replaceinpvalue_section_data_section@}
            {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
            'type' => 'icon',
            'default' => [
              'library' => 'fontawesomeRegular',
              'icon' => '{@replaceinpvalue_item_defaultvalue@}',
            ],
            {@item_description_description_esc_html_replaceinpvalue_item_d@}
            {@item_lableblock_undefined_item_lableblock_inline_true@}
            {@condition_function_item@}
            {@item_selectors_splitselectorsforbricks_item_selectors@}
        
WDKIT_TPL;
		const T_C_SLIDER_UNIT     = <<<'WDKIT_TPL'
'{@unit_type@}' => [
						'min' => {@unit_min_unit_min_0_unit_min_0@},
						'max' => {@unit_max_unit_max_0_unit_max_1000@},
						'step' => {@unit_step_unit_step_0_unit_step_1@},
					],
WDKIT_TPL;
		const T_C_SLIDER          = <<<'WDKIT_TPL'

            'tab' => '{@tabs@}',
            {@repeater_group_replaceinpvalue_section_data_section@}
            {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
            'type' => 'slider',
            {@item_description_description_esc_html_replaceinpvalue_item_d@}
            {@item_lableblock_undefined_item_lableblock_inline_true@}
            {@item_selector_value_item_selectors_splitselectorsforbricks_i@}
            {@units@}
            
            'default' => '{@item_slider_defaultvalue_1@}{@replaceinpvalue_item_slider_defaultvalue_0@}',
            {@item_description_description_esc_html_replaceinpvalue_item_d@}
            {@condition_function_item@}
        
WDKIT_TPL;
		const T_C_DIM_LINKED      = <<<'WDKIT_TPL'
[
                    'top' => '{@item_dimension_defaultvalue_top@}',
                    'right' => '{@item_dimension_defaultvalue_top@}',
                    'bottom' => '{@item_dimension_defaultvalue_top@}',
                    'left' => '{@item_dimension_defaultvalue_top@}',
                ]
WDKIT_TPL;
		const T_C_DIM_UNLINKED    = <<<'WDKIT_TPL'
[
                    'top' => '{@item_dimension_defaultvalue_top@}',
                    'right' => '{@item_dimension_defaultvalue_right@}',
                    'bottom' => '{@item_dimension_defaultvalue_bottom@}',
                    'left' => '{@item_dimension_defaultvalue_left@}',
                ]
WDKIT_TPL;
		const T_C_DIMENSION       = <<<'WDKIT_TPL'


            'tab' => '{@tabs@}',
            {@repeater_group_replaceinpvalue_section_data_section@}
            {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
            'type' => 'dimensions',
            {@item_selector_value_item_selectors_splitselectorsforbricks_i@}
            {@item_description_description_esc_html_replaceinpvalue_item_d@}
            {@item_lableblock_undefined_item_lableblock_inline_true@}
            {@default_val_default_default_val@}
            {@condition_function_item@}
        
WDKIT_TPL;
		const T_C_BACKGROUND      = <<<'WDKIT_TPL'

    
        'tab' => '{@tabs@}',
        {@repeater_group_replaceinpvalue_section_data_section@}
        {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
        'type' => 'background',
        {@item_selector_splitselectorsforbricks_item_selector_backgrou@}
        'exclude' => [
            'videoUrl',
            'videoScale',
        ],
        'small' => true,
        {@item_lableblock_undefined_item_lableblock_inline_true@}
        {@condition_function_item@}
WDKIT_TPL;
		const T_C_BORDER          = <<<'WDKIT_TPL'

        
            'tab' => '{@tabs@}',
            {@repeater_group_replaceinpvalue_section_data_section@}
            {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
            'type' => 'border',
            {@item_selector_splitselectorsforbricks_item_selector_border@}
            'small' => true,
            {@item_lableblock_undefined_item_lableblock_inline_true@}
            {@condition_function_item@}
        
WDKIT_TPL;
		const T_C_TYPOGRAPHY      = <<<'WDKIT_TPL'

        
            'tab' => '{@tabs@}',
            {@repeater_group_replaceinpvalue_section_data_section@}
            {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
            'type' => 'typography',
            {@item_selector_splitselectorsforbricks_item_selector_typograp@}
            'inline' => true,
            {@condition_function_item@}
            'popup' => true, 
        
WDKIT_TPL;
		const T_C_TEXTSHADOW      = <<<'WDKIT_TPL'

       
            'tab' => '{@tabs@}',
            {@repeater_group_replaceinpvalue_section_data_section@}
            {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
            'type' => 'text-shadow',
            {@item_selector_splitselectorsforbricks_item_selector_text_sha@}
            {@item_lableblock_undefined_item_lableblock_inline_true@}
            {@condition_function_item@}
        
WDKIT_TPL;
		const T_C_BOXSHADOW       = <<<'WDKIT_TPL'

        
            'tab' => '{@tabs@}',
            {@repeater_group_replaceinpvalue_section_data_section@}
            {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
            'type' => 'box-shadow',
            {@item_selector_splitselectorsforbricks_item_selector_box_shad@}
            'small' => true,
            {@item_lableblock_undefined_item_lableblock_inline_true@}
            {@condition_function_item@}
        
WDKIT_TPL;
		const T_C_CSSFILTER       = <<<'WDKIT_TPL'

       
            'tab' => '{@tabs@}',
            {@repeater_group_replaceinpvalue_section_data_section@}
            {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
            'type' => 'filters',
            {@item_selector_splitselectorsforbricks_item_selector_filter@}
            'inline' => true,
            {@condition_function_item@}
        
WDKIT_TPL;
		const T_C_SVG             = <<<'WDKIT_TPL'

       
        'tab' => '{@tabs@}',
        {@repeater_group_replaceinpvalue_section_data_section@}
        'type' => 'svg',
        {@item_description_description_esc_html_replaceinpvalue_item_d@}
        {@item_lableblock_undefined_item_lableblock_inline_true@}
        {@condition_function_item@}
        
WDKIT_TPL;
		const T_C_DATETIME        = <<<'WDKIT_TPL'

       
        'tab' => '{@tabs@}',
        {@repeater_group_replaceinpvalue_section_data_section@}
        {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
        'type' => 'datepicker',
        {@item_description_description_esc_html_replaceinpvalue_item_d@}
        {@item_lableblock_undefined_item_lableblock_inline_true@}
        {@item_defaultvalue_default_esc_html_replaceinpvalue_item_defa@}
        {@condition_function_item@}
        
WDKIT_TPL;
		const T_C_CODE            = <<<'WDKIT_TPL'

       
        'tab' => '{@tabs@}',
        {@repeater_group_replaceinpvalue_section_data_section@}
        {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
        'type' => 'code',
        'mode' => '{@item_language@}',
        {@item_description_description_esc_html_replaceinpvalue_item_d@}
        {@item_lableblock_undefined_item_lableblock_inline_true@}
        {@item_defaultvalue_default_replaceinpvalue_item_defaultvalue@}
        {@condition_function_item@}
        
WDKIT_TPL;
		const T_C_GALLERY         = <<<'WDKIT_TPL'


        'tab' => '{@tabs@}',
        {@repeater_group_replaceinpvalue_section_data_section@}
        {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
        'type' => 'image-gallery',
        {@item_description_description_esc_html_replaceinpvalue_item_d@}
        'inline' => false,
         {@item_defaultvalue_default_array_images_array_url_replaceinpv@}
        {@condition_function_item@}
        
WDKIT_TPL;
		const T_C_GALLERY_DEFAULT = <<<'WDKIT_TPL'

                'default' => array(
                'images' => [
                    array(
                        'url' => '{@replaceinpvalue_item_defaultvalue@}'
                        )
                ]
                ),
                
WDKIT_TPL;
		const T_C_ALIGN           = <<<'WDKIT_TPL'


        'tab' => '{@tabs@}',
        {@repeater_group_replaceinpvalue_section_data_section@}
        {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
        'type'  => '{@selectedaligntype@}',
        'options' => [
          'textAlign' => esc_html__( 'Text Align', 'bricks' ),
          'justifyContent' => esc_html__( 'Justify Content', 'bricks' ),
          'alignItems' => esc_html__( 'Align Items', 'bricks' ),
        ],
        {@item_description_description_esc_html_replaceinpvalue_item_d@}
        {@item_lableblock_undefined_item_lableblock_inline_true@}
        {@condition_function_item@}
        {@selectedaligntype_item_selectors_splitselectorsforbricks_ite@}
        
        
WDKIT_TPL;
		const T_C_HEADINGTAGS     = <<<'WDKIT_TPL'

        
            'tab' => '{@tabs@}',
            {@repeater_group_replaceinpvalue_section_data_section@}
            {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
            'type' => 'select',
            'options' => [ {@opt@} ],
            {@item_description_description_esc_html_replaceinpvalue_item_d@}
            {@item_lableblock_undefined_item_lableblock_inline_true@}
            {@item_placeholder_placeholder_esc_html_replaceinpvalue_item_p@}
            'multiple' => false, 
            'searchable' => false,
            'clearable' => false,
            {@item_select_defaultvalue_0_default_replaceinpvalue_item_sele@}
            {@condition_function_item@}
        
WDKIT_TPL;
		const T_C_HEADING         = <<<'WDKIT_TPL'


        'tab' => '{@tabs@}',
        {@repeater_group_replaceinpvalue_section_data_section@}
        {@item_lable_item_headingtype_normal_rawhtml_content_replacein@}
        'type' => 'info',
        {@condition_function_item@}
        
WDKIT_TPL;
		const T_C_SWITCHER        = <<<'WDKIT_TPL'


        'tab' => '{@tabs@}',
        {@repeater_group_replaceinpvalue_section_data_section@}
        {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
        'type' => 'checkbox',
        {@item_description_description_esc_html_replaceinpvalue_item_d@}
        {@item_lableblock_undefined_item_lableblock_inline_true@}
        {@item_defaultvalue_default_item_defaultvalue@}
        {@condition_function_item@}

        
WDKIT_TPL;
		const T_C_WYSIWYG         = <<<'WDKIT_TPL'


        'tab' => '{@tabs@}',
        {@repeater_group_replaceinpvalue_section_data_section@}
        {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
        'type' => 'editor',
        'inlineEditing' => [
            'selector' => '.text-editor',
            'toolbar' => true,
        ],
        {@item_description_description_esc_html_replaceinpvalue_item_d@}
        {@item_lableblock_undefined_item_lableblock_inline_true@}
        {@item_defaultvalue_default_esc_html_replaceinpvalue_item_defa@} 
        {@condition_function_item@}
        
WDKIT_TPL;
		const T_C_QUERY           = <<<'WDKIT_TPL'


        'tab' => '{@tabs@}',
        {@repeater_group_replaceinpvalue_section_data_section@}
        {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
        'type' => 'query',
        'default' => [
            'post_type' => 'post',
        ],
        {@item_description_description_esc_html_replaceinpvalue_item_d@}
        {@item_lableblock_undefined_item_lableblock_inline_true@}
        {@condition_function_item@}

        
WDKIT_TPL;
		const T_C_DIVIDER         = <<<'WDKIT_TPL'


        'tab' => '{@tabs@}',
        {@repeater_group_replaceinpvalue_section_data_section@}
        'type' => 'separator',
        {@condition_function_item@}
        
WDKIT_TPL;
		const T_C_GRADIENT        = <<<'WDKIT_TPL'


        'tab' => '{@tabs@}',
        {@repeater_group_replaceinpvalue_section_data_section@}
        {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
        'type' => 'gradient',
        {@item_selectors_splitselectorsforbricks_item_selectors_backgr@}
          {@item_description_description_esc_html_replaceinpvalue_item_d@}
        {@repeater_item_defaultvalue_default_bricksgradientvalue_item@}
        'inline' => false,
        {@condition_function_item@}
        
WDKIT_TPL;
		const T_C_CPT             = <<<'WDKIT_TPL'

            'tab' => '{@tabs@}',
            'group' => '{@replaceinpvalue_section_data_section@}',
            {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
            'type' => 'select',
            'options' => $this->set_options("post_list"),
            {@item_description_description_esc_html_replaceinpvalue_item_d@}
            {@item_lableblock_undefined_item_lableblock_inline_true@}
            'multiple' => false, 
            'default' => 'post',
            {@condition_function_item@}
            
WDKIT_TPL;
		const T_C_CPT_WRAP        = <<<'WDKIT_TPL'
$this->controls['post_type_{@item_unique_id@}'] = [
                {@layout_array@}
            ];
            {@feilds@}
            

WDKIT_TPL;
		const T_C_TAXONOMY        = <<<'WDKIT_TPL'
$this->controls['{@item_name@}'] = [
            'tab' => '{@tabs@}',
            {@item_lable_label_esc_html_replaceinpvalue_item_lable_textdom@}
            'group' => '{@replaceinpvalue_section_data_section@}',
            'type' => 'select',
            'options' => get_taxonomies(),
            {@item_description_description_esc_html_replaceinpvalue_item_d@}
            {@item_lableblock_undefined_item_lableblock_inline_true@}
            {@item_placeholder_placeholder_esc_html_replaceinpvalue_item_p@}
            'multiple' => false, 
            'searchable' => true,
            'clearable' => true,
            'default' => 'category',
            {@condition_function_item@}
        ]
        ;

        
        {@feilds@}
WDKIT_TPL;

		/**
		 * Widget data (widget_data.widgetdata).
		 *
		 * @var array
		 */
		private $wd = array();

		/**
		 * Working copy of the widget markup (escaped for a single-quoted PHP string).
		 *
		 * @var string
		 */
		private $widget_html = '';

		/**
		 * Generated render variables (php_variable in JS).
		 *
		 * @var string
		 */
		private $php_variable = '';

		/**
		 * Generated render variables (php_variable_validation in JS).
		 *
		 * @var string
		 */
		private $php_variable_validation = '';

		/**
		 * Per-repeater item code.
		 *
		 * @var array
		 */
		private $repeater_variable = array();

		/**
		 * Loop controls (Loopvar in JS).
		 *
		 * @var array
		 */
		private $loopvar = array();

		/**
		 * Switcher control names.
		 *
		 * @var array
		 */
		private $switchers = array();

		/**
		 * Dynamic listing controls used (cpt, product_listing, taxonomy).
		 *
		 * @var array
		 */
		private $dynamic = array();

		/**
		 * Whether the generated class needs wdk_senitize_js().
		 *
		 * @var bool
		 */
		private $wdk_sanitizer = false;

		/**
		 * Stand-in for JS `undefined`.
		 *
		 * @var object|null
		 */
		private static $undef = null;

		/*
		 * =====================================================================
		 * Public API.
		 * =====================================================================
		 */

		/**
		 * Generate the Bricks element files for a widget definition.
		 *
		 * @param array $widget Decoded json_file: section_data, widget_data, Editor_Link, Editor_data{html,css,js}.
		 * @param array $args   'call' => 'import'|'add'|'update'|'sync' (default 'import'), 'old_folder' => string.
		 * @return array|WP_Error Keys bricks_php_file, bricks_js, bricks_css, file_name, folder_name.
		 */
		public static function generate( array $widget, array $args = array() ) {
			$generator = new self();
			try {
				return $generator->run( $widget, $args );
			} catch ( Throwable $e ) {
				return new WP_Error( 'wdkit_generator_failed', $e->getMessage() );
			}
		}

		/*
		 * =====================================================================
		 * JavaScript value semantics.
		 * =====================================================================
		 */

		/**
		 * The JS `undefined` stand-in.
		 *
		 * @return object
		 */
		private static function undef() {
			if ( null === self::$undef ) {
				self::$undef = new stdClass();
			}
			return self::$undef;
		}

		/**
		 * Optional-chaining property read: $a?.[$k].
		 *
		 * @param mixed      $a Container.
		 * @param string|int $k Key.
		 * @return mixed
		 */
		private static function g( $a, $k ) {
			if ( is_array( $a ) && array_key_exists( $k, $a ) ) {
				return $a[ $k ];
			}
			return self::undef();
		}

		/**
		 * Is the value JS undefined or null?
		 *
		 * @param mixed $v Value.
		 * @return bool
		 */
		private static function nullish( $v ) {
			return null === $v || self::undef() === $v;
		}

		/**
		 * JS truthiness.
		 *
		 * @param mixed $v Value.
		 * @return bool
		 */
		private static function truthy( $v ) {
			if ( self::nullish( $v ) || false === $v ) {
				return false;
			}
			if ( is_int( $v ) || is_float( $v ) ) {
				return 0 != $v && ! is_nan( (float) $v ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual
			}
			if ( is_string( $v ) ) {
				return '' !== $v;
			}
			return true;
		}

		/**
		 * JS number to string.
		 *
		 * @param int|float $n Number.
		 * @return string
		 */
		private static function num_str( $n ) {
			if ( is_int( $n ) ) {
				return (string) $n;
			}
			if ( is_nan( $n ) ) {
				return 'NaN';
			}
			if ( is_infinite( $n ) ) {
				return $n > 0 ? 'Infinity' : '-Infinity';
			}
			if ( floor( $n ) === $n && abs( $n ) < 1e21 ) {
				return 0.0 === $n ? '0' : sprintf( '%.0f', $n );
			}
			$s = (string) $n;
			if ( false !== stripos( $s, 'e' ) ) {
				$s = preg_replace( '/\.0(?=[eE])/', '', $s );
				$s = str_replace( array( 'E+', 'E-' ), array( 'e+', 'e-' ), $s );
			}
			return $s;
		}

		/**
		 * JS String( value ) / template interpolation.
		 *
		 * @param mixed $v Value.
		 * @return string
		 */
		private static function str( $v ) {
			if ( self::undef() === $v ) {
				return 'undefined';
			}
			if ( null === $v ) {
				return 'null';
			}
			if ( true === $v ) {
				return 'true';
			}
			if ( false === $v ) {
				return 'false';
			}
			if ( is_int( $v ) || is_float( $v ) ) {
				return self::num_str( $v );
			}
			if ( is_array( $v ) ) {
				if ( array() === $v || array_keys( $v ) === range( 0, count( $v ) - 1 ) ) {
					$items = array();
					foreach ( $v as $item ) {
						$items[] = self::nullish( $item ) ? '' : self::str( $item );
					}
					return implode( ',', $items );
				}
				return '[object Object]';
			}
			if ( is_object( $v ) ) {
				return '[object Object]';
			}
			return (string) $v;
		}

		/**
		 * JS String.prototype.trim().
		 *
		 * @param string $s String.
		 * @return string
		 */
		private static function js_trim( $s ) {
			$out = preg_replace( '/^[\s\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]+|[\s\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]+$/u', '', (string) $s );
			return null === $out ? trim( (string) $s ) : $out;
		}

		/**
		 * JS ToNumber() for the loose comparisons the generator uses.
		 *
		 * @param mixed $v Value.
		 * @return float
		 */
		private static function to_number( $v ) {
			if ( self::undef() === $v ) {
				return NAN;
			}
			if ( null === $v || false === $v ) {
				return 0.0;
			}
			if ( true === $v ) {
				return 1.0;
			}
			if ( is_int( $v ) || is_float( $v ) ) {
				return (float) $v;
			}
			$s = self::js_trim( is_array( $v ) || is_object( $v ) ? self::str( $v ) : (string) $v );
			if ( '' === $s ) {
				return 0.0;
			}
			if ( preg_match( '/^[+-]?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?$/', $s ) ) {
				return (float) $s;
			}
			if ( preg_match( '/^0[xX]([0-9a-fA-F]+)$/', $s, $m ) ) {
				return (float) hexdec( $m[1] );
			}
			if ( preg_match( '/^0[bB]([01]+)$/', $s, $m ) ) {
				return (float) bindec( $m[1] );
			}
			if ( preg_match( '/^0[oO]([0-7]+)$/', $s, $m ) ) {
				return (float) octdec( $m[1] );
			}
			if ( preg_match( '/^([+-]?)Infinity$/', $s, $m ) ) {
				return '-' === $m[1] ? -INF : INF;
			}
			return NAN;
		}

		/**
		 * JS `v == true` / `v == false`.
		 *
		 * @param mixed $v    Value.
		 * @param bool  $bool Boolean.
		 * @return bool
		 */
		private static function loose_bool( $v, $bool ) {
			if ( self::nullish( $v ) ) {
				return false;
			}
			if ( is_bool( $v ) ) {
				return $v === $bool;
			}
			return self::to_number( $v ) === ( $bool ? 1.0 : 0.0 );
		}

		/**
		 * JS `v == 'string'`.
		 *
		 * @param mixed  $v Value.
		 * @param string $s String.
		 * @return bool
		 */
		private static function loose_str( $v, $s ) {
			if ( self::nullish( $v ) ) {
				return false;
			}
			if ( is_string( $v ) ) {
				return $v === $s;
			}
			if ( is_array( $v ) ) {
				return self::str( $v ) === $s;
			}
			$n = self::to_number( $s );
			return ! is_nan( $n ) && self::to_number( $v ) === $n;
		}

		/**
		 * JS parseFloat().
		 *
		 * @param string $s String.
		 * @return float
		 */
		private static function parse_float( $s ) {
			if ( preg_match( '/^[\s]*([+-]?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?)/', (string) $s, $m ) ) {
				return (float) $m[1];
			}
			return NAN;
		}

		/*
		 * =====================================================================
		 * Safe emitters.
		 * =====================================================================
		 */

		/**
		 * Escape a value for a single-quoted PHP string (backslash and quote).
		 *
		 * @param mixed $v Value (interpolated the JS way).
		 * @return string
		 */
		private static function q( $v ) {
			return addcslashes( is_string( $v ) ? $v : self::str( $v ), "\\'" );
		}

		/**
		 * Replaceinpvalue() from component_custom.js (undefined/null become ''), escaped.
		 *
		 * @param mixed $v Value.
		 * @return string
		 */
		private static function rv( $v ) {
			return self::nullish( $v ) ? '' : self::q( $v );
		}

		/**
		 * Replaceinpvalue() from bricks_file.js (undefined stays 'undefined'), escaped.
		 *
		 * @param mixed $v Value.
		 * @return string
		 */
		private static function rv_raw( $v ) {
			return self::q( $v );
		}

		/**
		 * Restrict a control / repeater name to a PHP identifier ([A-Za-z_][A-Za-z0-9_]*).
		 *
		 * @param mixed $v Name.
		 * @return string
		 */
		private static function ident( $v ) {
			$id = (string) preg_replace( '/[^A-Za-z0-9_]/', '', self::str( $v ) );
			if ( '' === $id || ctype_digit( $id[0] ) ) {
				// Not a usable PHP variable name (empty or digit first): prefix it.
				$id = 'wdk_' . $id;
			}
			return $id;
		}

		/**
		 * Raw numeric literal (JS interpolated a number straight into PHP).
		 *
		 * @param mixed $v Value.
		 * @return string
		 */
		private static function num( $v ) {
			$s = self::str( $v );
			if ( preg_match( '/^-?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?$/', $s ) ) {
				return $s;
			}
			if ( self::nullish( $v ) ) {
				return 'null';
			}
			return "'" . self::q( $s ) . "'";
		}

		/**
		 * Raw boolean-ish literal (JS interpolated a value straight into PHP).
		 *
		 * @param mixed $v Value.
		 * @return string
		 */
		private static function lit( $v ) {
			if ( self::nullish( $v ) ) {
				return 'null';
			}
			$s = self::str( $v );
			if ( is_bool( $v ) || preg_match( '/^(?:true|false|null)$/i', $s ) || preg_match( '/^-?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?$/', $s ) ) {
				return $s;
			}
			return "'" . self::q( $s ) . "'";
		}

		/**
		 * The raw value branch of the `required` condition ( v == true || v == false || v == 'true' || v == 'false' ).
		 *
		 * @param mixed $v Value.
		 * @return string|null Literal, or null when the value must be quoted.
		 */
		private static function cond_raw_value( $v ) {
			$is_true  = self::loose_bool( $v, true );
			$is_false = self::loose_bool( $v, false );
			if ( ! $is_true && ! $is_false && ! self::loose_str( $v, 'true' ) && ! self::loose_str( $v, 'false' ) ) {
				return null;
			}
			$s = self::str( $v );
			if ( preg_match( '/^[ \t\n\r]*(?:true|false|[+-]?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?|0[xX][0-9a-fA-F]+|0[bB][01]+)?[ \t\n\r]*$/', $s ) ) {
				return $s;
			}
			if ( 'true' === $s || 'false' === $s ) {
				return $s;
			}
			return $is_true ? '1' : '0';
		}

		/**
		 * PHP comparison operator from the allowlist.
		 *
		 * @param mixed $op Operator.
		 * @return string
		 */
		private static function operator( $op ) {
			$op = self::str( $op );
			return in_array( $op, self::OPERATORS, true ) ? $op : '==';
		}

		/**
		 * Fill a template: replace each {@key@} with $map[ key ].
		 *
		 * @param string $tpl Template.
		 * @param array  $map Values.
		 * @return string
		 * @throws Exception When a template key has no value (programming error).
		 */
		private static function fill( $tpl, $map ) {
			return preg_replace_callback(
				'/\{@([a-z0-9_]+)@\}/',
				function ( $m ) use ( $map ) {
					if ( ! array_key_exists( $m[1], $map ) ) {
						throw new Exception( 'Missing template value: ' . esc_html( $m[1] ) );
					}
					return (string) $map[ $m[1] ];
				},
				$tpl
			);
		}

		/**
		 * Random lowercase base36 string.
		 *
		 * @param int $len Length.
		 * @return string
		 */
		private static function rand36( $len ) {
			$chars = 'abcdefghijklmnopqrstuvwxyz0123456789';
			$out   = '';
			for ( $i = 0; $i < $len; $i++ ) {
				$out .= $chars[ random_int( 0, 35 ) ];
			}
			return $out;
		}

		/**
		 * KeyUniqueID(): 6 random chars + 2-digit year.
		 *
		 * @return string
		 */
		private static function key_unique_id() {
			return self::rand36( 6 ) . gmdate( 'y' );
		}

		/**
		 * ThreeDigitUnique(): 2 random chars + 2-digit year.
		 *
		 * @return string
		 */
		private static function three_digit_unique() {
			return self::rand36( 2 ) . gmdate( 'y' );
		}

		/**
		 * UniqueNumber(): 0..999999.
		 *
		 * @return string
		 */
		private static function unique_number() {
			return (string) random_int( 0, 999999 );
		}

		/**
		 * JS str.replace( search, replace ) with a string pattern (first occurrence).
		 *
		 * @param string $search  Search.
		 * @param string $replace Replacement.
		 * @param string $subject Subject.
		 * @return string
		 */
		private static function replace_first( $search, $replace, $subject ) {
			$pos = strpos( $subject, $search );
			if ( false === $pos ) {
				return $subject;
			}
			return substr( $subject, 0, $pos ) . $replace . substr( $subject, $pos + strlen( $search ) );
		}

		/**
		 * JS str.replaceAll( search, replace ) with a string pattern.
		 *
		 * @param string $search  Search.
		 * @param string $replace Replacement.
		 * @param string $subject Subject.
		 * @return string
		 */
		private static function replace_all( $search, $replace, $subject ) {
			if ( '' === $search ) {
				return $subject;
			}
			return str_replace( $search, $replace, $subject );
		}

		/*
		 * =====================================================================
		 * Main.
		 * =====================================================================
		 */

		/**
		 * Build the files.
		 *
		 * @param array $widget Widget JSON.
		 * @param array $args   Arguments.
		 * @return array|WP_Error
		 */
		private function run( array $widget, array $args ) {
			$widget = json_decode( wp_json_encode( $widget ), true );
			if ( ! is_array( $widget ) ) {
				return new WP_Error( 'wdkit_invalid_widget', 'Invalid widget definition.' );
			}
			$wd = self::g( self::g( $widget, 'widget_data' ), 'widgetdata' );
			if ( ! is_array( $wd ) || ! is_string( self::g( $wd, 'name' ) ) ) {
				return new WP_Error( 'wdkit_invalid_widget', 'Invalid widget definition.' );
			}
			$this->wd = $wd;

			$editor_data = self::g( $widget, 'Editor_data' );
			if ( $this->is_php_widget( $wd, $editor_data ) ) {
				return new WP_Error( 'wdkit_php_widget', 'This widget uses the PHP Editor, which needs the WDesignKit Pro add-on. It was not saved.' );
			}

			$card   = self::g( self::g( $widget, 'section_data' ), 0 );
			$layout = self::g( $card, 'layout' );
			$style  = self::g( $card, 'style' );
			if ( ! is_array( $layout ) || ! is_array( $style ) ) {
				return new WP_Error( 'wdkit_invalid_widget', 'Invalid widget controls.' );
			}

			// The JS read all_files.Editor_data.links; json_file stores the same list as Editor_Link.links.
			$links_root   = self::g( self::g( self::g( $widget, 'Editor_Link' ), 'links' ), 0 );
			if ( ! is_array( $links_root ) ) {
				$links_root = self::g( self::g( $editor_data, 'links' ), 0 );
			}
			$external_cdn = self::g( $links_root, 'external_cdn' );
			$external_cdn = is_array( $external_cdn ) ? $external_cdn : array();

			$html = self::g( $editor_data, 'html' );
			$css  = self::g( $editor_data, 'css' );
			$js   = self::g( $editor_data, 'js' );
			$js   = self::nullish( $js ) ? '' : $js;

			$widget_id   = $this->widget_id();
			$script_id   = self::key_unique_id();
			$unique_cls  = self::key_unique_id();
			$file_name   = $this->name_validation( 'file' );
			$folder_name = $this->name_validation( 'folder' );
			$class_name  = $this->class_name( $file_name );

			// HtmlValidation(): DOMParser round trip, then escape for a single-quoted PHP string.
			$this->widget_html = self::q( Wdkit_Generator_Bricks_Html::normalize( is_string( $html ) ? $html : self::str( $html ) ) );

			// External JS / CSS links.
			$js_link  = '';
			$css_link = '';
			$js_list  = self::g( $links_root, 'js' );
			if ( is_array( $js_list ) ) {
				foreach ( $js_list as $link ) {
					if ( self::truthy( $link ) ) {
						$js_link .= self::fill(
							self::T_JS_LINK,
							array(
								'keyuniqueid'             => self::key_unique_id(),
								'links'                   => self::q( $link ),
								'wdkitdata_wdkit_version' => self::q( WDKIT_VERSION ),
								'uniquenumber'            => self::unique_number(),
							)
						);
					}
				}
			}
			$css_list = self::g( $links_root, 'css' );
			if ( is_array( $css_list ) ) {
				foreach ( $css_list as $link ) {
					if ( self::truthy( $link ) ) {
						$css_link .= self::fill(
							self::T_CSS_LINK,
							array(
								'keyuniqueid'             => self::key_unique_id(),
								'links'                   => self::q( $link ),
								'wdkitdata_wdkit_version' => self::q( WDKIT_VERSION ),
								'uniquenumber'            => self::unique_number(),
							)
						);
					}
				}
			}

			// Switcher names (used by render conditions).
			foreach ( array( $layout, $style ) as $tab ) {
				foreach ( $tab as $section ) {
					$inner = self::g( $section, 'inner_sec' );
					if ( ! is_array( $inner ) ) {
						continue;
					}
					foreach ( $inner as $controller ) {
						$type = self::g( $controller, 'type' );
						if ( 'switcher' === $type ) {
							$this->switchers[] = self::ident( self::g( $controller, 'name' ) );
						}
						if ( in_array( $type, array( 'repeater', 'normalhover', 'popover' ), true ) ) {
							$fields = self::g( $controller, 'fields' );
							foreach ( is_array( $fields ) ? $fields : array() as $field ) {
								if ( 'switcher' === self::g( $field, 'type' ) ) {
									$this->switchers[] = self::ident( self::g( $field, 'name' ) );
								}
							}
						}
					}
				}
			}

			// Render variables for every control.
			foreach ( array( $layout, $style ) as $tab ) {
				foreach ( $tab as $section ) {
					$inner = self::g( $section, 'inner_sec' );
					foreach ( is_array( $inner ) ? $inner : array() as $compo ) {
						$type = self::g( $compo, 'type' );
						if ( in_array( $type, array( 'cpt', 'product_listing', 'taxonomy' ), true ) && ! in_array( $type, $this->dynamic, true ) ) {
							$this->dynamic[] = $type;
						}
						$this->php_variable .= $this->controller_html_loop( $compo, null );
					}
				}
			}

			foreach ( $this->loopvar as $loop ) {
				$this->check_loop( $loop['name'] );
			}

			// Control groups and controls.
			$layout_data_bricks = '';
			$layout_data        = '';
			foreach ( array( 'content' => $layout, 'style' => $style ) as $tab_name => $tab ) {
				foreach ( $tab as $section_data ) {
					$layout_data_bricks .= self::fill(
						'content' === $tab_name ? self::T_GROUP_CONTENT : self::T_GROUP_STYLE,
						array(
							'section_data_section' => self::q( self::g( $section_data, 'section' ) ),
							'textdomain'           => self::TEXTDOMAIN,
							'section_data_conditions_condition_function_section_data' => self::truthy( self::g( $section_data, 'conditions' ) ) ? self::section_condition( $section_data ) : '',
						)
					);
					$inner = self::g( $section_data, 'inner_sec' );
					foreach ( is_array( $inner ) ? $inner : array() as $compo ) {
						$layout_data .= $this->bricks_data( $compo, $tab_name, self::undef(), $section_data, null );
					}
				}
			}

			$this->php_variable_validation = str_replace( 'wdk_senitize_js', '$this->wdk_senitize_js', $this->php_variable_validation );
			$this->php_variable            = str_replace( 'wdk_senitize_js', '$this->wdk_senitize_js', $this->php_variable );

			$has_jquery  = in_array( 'jQuery', $external_cdn, true );
			$jquery_load = $has_jquery ? "array('jquery')" : '[]';
			$javascript  = self::fill(
				$has_jquery ? self::T_JS_INIT_JQUERY : self::T_JS_INIT,
				array(
					'all_files_wcarddata_widgetdata_widget_id' => $widget_id,
					'unique_class'                             => $unique_cls,
				)
			);

			$bricks_js = '';
			if ( '' !== $js ) {
				$bricks_js = self::fill(
					self::T_BRICKS_JS,
					array(
						'unique_class'                             => $unique_cls,
						'javascript'                               => $javascript,
						'json_parse_js'                            => is_string( $js ) ? $js : self::str( $js ),
						'all_files_wcarddata_widgetdata_widget_id' => $widget_id,
					)
				);
			}

			$bricks_css = $this->css_validation( $css );

			$render = self::fill(
				self::T_PHP_RENDER,
				array(
					'php_variable_validation'                  => $this->php_variable_validation,
					'php_variable'                             => $this->php_variable,
					'all_files_wcarddata_widgetdata_widget_id' => $widget_id,
					'widgethtml'                               => $this->widget_html,
				)
			);

			$enqueue_map = array(
				'script_id'               => $script_id,
				'namevalidation_folder'   => self::q( $folder_name ),
				'namevalidation_file'     => self::q( $file_name ),
				'jqueryload'              => $jquery_load,
				'wdkitdata_wdkit_version' => self::q( WDKIT_VERSION ),
			);

			$bricks_php = self::fill(
				self::T_BRICKS_PHP,
				array(
					'dlpfx'                                    => '',
					'namevalidation_file_replaceall'           => $class_name,
					'all_files_wcarddata_widgetdata_category'  => self::q( self::g( $wd, 'category' ) ),
					'all_files_wcarddata_widgetdata_widget_id' => $widget_id,
					'all_files_wcarddata_widgetdata_w_icon'    => self::q( self::g( $wd, 'w_icon' ) ),
					'bricks_js_array_namevalidation_file_js'   => '' !== $bricks_js ? "array('" . self::q( $file_name ) . ".js');" : "'';",
					'namevalidation'                           => self::q( $this->name_validation( '' ) ),
					'dynamic_controller_length_0_get_dynamic_listing_data_as_per' => ! empty( $this->dynamic ) ? self::T_PHP_DYNAMIC : '',
					'wdk_sanitizer_prevent_js_senitizer_since_1_2_4_since_2_8_7_s' => $this->wdk_sanitizer ? self::T_PHP_SANITIZER : '',
					'dynamic_controller_includes_cpt_dynamic_controller_includes' => ( in_array( 'cpt', $this->dynamic, true ) || in_array( 'product_listing', $this->dynamic, true ) ) ? self::fill(
						self::T_PHP_POST_QUERY,
						array(
							'wdkitdata_wdkit_version' => self::q( WDKIT_VERSION ),
							'wdkitdata_wdkit_url_assets_images_jpg_placeholder_png' => self::q( WDKIT_URL . 'assets/images/jpg/placeholder.png' ),
						)
					) : '',
					'dynamic_controller_includes_taxonomy_get_all_posts_from_word' => in_array( 'taxonomy', $this->dynamic, true ) ? self::T_PHP_TAXONOMY : '',
					'layout_data_bricks'                       => $layout_data_bricks,
					'layout_data'                              => $layout_data,
					'js_link'                                  => $js_link,
					'bricks_js_secure_upload_url_http_https_upload_dir_wp_upload' => '' !== $bricks_js ? self::fill( self::T_PHP_ENQUEUE_JS, $enqueue_map + array( 'uniquenumber' => self::unique_number() ) ) : '',
					'css_link'                                 => $css_link,
					'bricks_css_secure_upload_url_http_https_upload_dir_wp_upload' => '' !== $bricks_css ? self::fill( self::T_PHP_ENQUEUE_CSS, $enqueue_map + array( 'uniquenumber' => self::unique_number() ) ) : '',
					'null_authored_body_authored_body_php_variable_validation_php' => $render,
				)
			);

			$check = self::verify_php( $bricks_php );
			if ( is_wp_error( $check ) ) {
				return $check;
			}

			return array(
				'bricks_php_file' => $bricks_php,
				'bricks_js'       => $bricks_js,
				'bricks_css'      => $bricks_css,
				'file_name'       => $file_name,
				'folder_name'     => $folder_name,
			);
		}

		/**
		 * Whether the widget carries authored PHP (PHP Editor), which the free plugin does not generate.
		 *
		 * Mirrors getAuthoredRender(): a widget whose editor is not 'html' needs an add-on,
		 * and any add-on editor pane (Editor_data keys beyond html/css/js, e.g. php) marks authored code.
		 *
		 * @param array $wd          Widget data.
		 * @param mixed $editor_data Editor_data.
		 * @return bool
		 */
		private function is_php_widget( $wd, $editor_data ) {
			$editor = self::g( $wd, 'editor' );
			if ( self::truthy( $editor ) && 'html' !== $editor ) {
				return true;
			}
			if ( is_array( $editor_data ) ) {
				foreach ( $editor_data as $key => $value ) {
					if ( in_array( $key, array( 'html', 'css', 'js' ), true ) ) {
						continue;
					}
					if ( is_string( $value ) ? '' !== trim( $value ) : ! self::nullish( $value ) ) {
						return true;
					}
				}
			}
			return false;
		}

		/**
		 * Last-line check: the generated file must be one PHP block that parses.
		 *
		 * @param string $php Generated PHP.
		 * @return true|WP_Error
		 */
		private static function verify_php( $php ) {
			try {
				$tokens = token_get_all( $php, defined( 'TOKEN_PARSE' ) ? TOKEN_PARSE : 0 );
			} catch ( ParseError $e ) {
				return new WP_Error( 'wdkit_generator_invalid_php', 'Generated widget code did not parse: ' . $e->getMessage() );
			}
			$open = 0;
			foreach ( $tokens as $token ) {
				if ( ! is_array( $token ) ) {
					continue;
				}
				if ( T_INLINE_HTML === $token[0] || T_CLOSE_TAG === $token[0] || T_OPEN_TAG_WITH_ECHO === $token[0] || T_HALT_COMPILER === $token[0] ) {
					return new WP_Error( 'wdkit_generator_invalid_php', 'Generated widget code is not a single PHP block.' );
				}
				if ( T_OPEN_TAG === $token[0] ) {
					$open++;
				}
			}
			if ( 1 !== $open ) {
				return new WP_Error( 'wdkit_generator_invalid_php', 'Generated widget code is not a single PHP block.' );
			}
			return true;
		}

		/*
		 * =====================================================================
		 * Names.
		 * =====================================================================
		 */

		/**
		 * Widget id restricted to [A-Za-z0-9_-].
		 *
		 * @return string
		 */
		private function widget_id() {
			return (string) preg_replace( '/[^A-Za-z0-9_-]/', '', self::str( self::g( $this->wd, 'widget_id' ) ) );
		}

		/**
		 * NameValidation(): file / folder / display name.
		 *
		 * @param string $type 'file', 'folder' or ''.
		 * @return string
		 */
		private function name_validation( $type ) {
			$name = self::js_trim( self::g( $this->wd, 'name' ) );
			if ( 'file' === $type || 'folder' === $type ) {
				// Path separators and characters that are unsafe in file names never reach the file system.
				$safe = preg_replace( '/[\/\\\\:*?"<>|\x00-\x1F\x7F]/', '', $name );
				$safe = ltrim( str_replace( '..', '', (string) $safe ), '.' );
				return str_replace( ' ', 'file' === $type ? '_' : '-', $safe ) . '_' . $this->widget_id();
			}
			return $name;
		}

		/**
		 * PHP class name for the element.
		 *
		 * @param string $file_name File name.
		 * @return string
		 */
		private function class_name( $file_name ) {
			$class = (string) preg_replace( '/[^A-Za-z0-9_]/', '', str_replace( '-', '_', $file_name ) );
			if ( '' === $class || ctype_digit( $class[0] ) ) {
				$class = 'Wdkit_' . $class;
			}
			return $class;
		}

		/*
		 * =====================================================================
		 * CSS.
		 * =====================================================================
		 */

		/**
		 * CssValidation(): scope the widget CSS under the widget class.
		 *
		 * @param mixed $css Editor CSS.
		 * @return string
		 */
		private function css_validation( $css ) {
			$parent = '.wkit-wb-Widget_' . $this->widget_id();
			if ( ! self::truthy( $css ) ) {
				return '';
			}
			$css_data = is_string( $css ) ? $css : self::str( $css );
			$css_data = str_replace( '{{parent-class}}', $parent, $css_data );
			if ( ! self::loose_bool( self::g( $this->wd, 'css_parent_node' ), true ) ) {
				return $css_data;
			}
			$final = '';
			foreach ( explode( '}', $css_data ) as $chunk ) {
				$data = self::js_trim( $chunk );
				if ( false !== strpos( $data, '{' ) ) {
					$first = (string) substr( $data, 0, 1 );
					if ( false !== strpos( $data, '@import' ) ) {
						$final .= $data . '}';
					} elseif ( '.' === $first ) {
						$data = self::replace_first( '.', $parent . ' .', $data );
						if ( preg_match( '/,' . self::WS . '*\./u', $data ) && preg_match( '/,[^\n\r\x{2028}\x{2029}]*\{/u', $data ) ) {
							$data = preg_replace( '/,' . self::WS . '*\./u', ', ' . $parent . ' .', $data );
						}
						$final .= $data . '}';
					} elseif ( preg_match( '/^[a-zA-Z]/', $first ) && 0 !== strpos( $data, 'body' ) ) {
						$data   = $parent . ' ' . $data;
						$final .= $data . '}';
					} elseif ( '*' === $first ) {
						$data   = self::replace_first( '*', $parent . ' ', $data );
						$final .= $data . '}';
					} elseif ( 0 === strpos( $data, 'body' ) ) {
						$data   = self::replace_first( 'body', $parent . ' ', $data );
						$final .= $data . '}';
					} elseif ( false !== strpos( $data, '@media' ) ) {
						$brace  = strpos( $data, '{' );
						$inner  = self::js_trim( substr( $data, $brace + 1 ) );
						$scoped = 0 === strpos( $inner, $parent ) && ! preg_match( '/^[\w-]/', (string) substr( $inner, strlen( $parent ) ) );
						$joiner = preg_match( '/^[:[]/', $inner ) ? '' : ' ';
						$data   = substr( $data, 0, $brace ) . ' {  ' . ( $scoped ? $inner : $parent . $joiner . $inner );
						$final .= $data . '}';
					} else {
						$final .= $data . '}';
					}
				} else {
					$final .= '}';
				}
			}
			return (string) substr( $final, 0, -1 );
		}

		/*
		 * =====================================================================
		 * Markup helpers (GetLoopHtml and friends).
		 * =====================================================================
		 */

		/**
		 * GetLoopHtml(): outerHTML of every element carrying data-$name (re-serializing the markup).
		 *
		 * @param string $name Control name.
		 * @return array|null
		 */
		private function get_loop_html( $name ) {
			$doc   = Wdkit_Generator_Bricks_Html::parse( $this->widget_html );
			$found = Wdkit_Generator_Bricks_Html::query_attr( $doc, 'data-' . $name );
			if ( empty( $found ) ) {
				return null;
			}
			$this->widget_html = Wdkit_Generator_Bricks_Html::inner_html( $doc->head ) . Wdkit_Generator_Bricks_Html::inner_html( $doc->body );
			$out               = array();
			foreach ( $found as $el ) {
				$out[] = Wdkit_Generator_Bricks_Html::outer_html( $el );
			}
			return $out;
		}

		/**
		 * Does markup contain an element with data-$name (querySelectorAll on a parsed document)?
		 *
		 * @param string $html Markup.
		 * @param string $name Attribute suffix.
		 * @return array outerHTML list.
		 */
		private static function find_attr( $html, $name ) {
			$doc = Wdkit_Generator_Bricks_Html::parse( $html );
			$out = array();
			foreach ( Wdkit_Generator_Bricks_Html::query_attr( $doc, 'data-' . $name ) as $el ) {
				$out[] = Wdkit_Generator_Bricks_Html::outer_html( $el );
			}
			return $out;
		}

		/*
		 * =====================================================================
		 * Render conditions / sanitizers.
		 * =====================================================================
		 */

		/**
		 * Condition_function() for control groups (bricks_file.js flavour).
		 *
		 * @param array $data Section.
		 * @return string
		 */
		private static function section_condition( $data ) {
			$required = '';
			$cd       = '';
			if ( self::loose_bool( self::g( $data, 'conditions' ), true ) ) {
				$values = self::g( self::g( $data, 'condition_value' ), 'values' );
				foreach ( is_array( $values ) ? $values : array() as $cd_data ) {
					if ( self::truthy( self::g( $cd_data, 'name' ) ) && self::truthy( self::g( $cd_data, 'operator' ) ) ) {
						$cd .= self::cond_item( self::T_COND_ITEM_SECTION, $cd_data, false );
					}
				}
				if ( '' !== $cd ) {
					$required .= self::fill( self::T_COND_REQUIRED, array( 'cd' => $cd ) );
				}
			}
			return $required;
		}

		/**
		 * One `required` entry.
		 *
		 * @param string $tpl     Template.
		 * @param array  $cd_data Condition.
		 * @param bool   $guarded Replaceinpvalue flavour (component_custom.js guards undefined).
		 * @return string
		 */
		private static function cond_item( $tpl, $cd_data, $guarded ) {
			$value = self::g( $cd_data, 'value' );
			$raw   = self::cond_raw_value( $value );
			$op    = self::g( $cd_data, 'operator' );
			return self::fill(
				$tpl,
				array(
					'replaceinpvalue_cd_data_name'      => $guarded ? self::rv( self::g( $cd_data, 'name' ) ) : self::rv_raw( self::g( $cd_data, 'name' ) ),
					'cd_data_operator_cd_data_operator' => self::q( '==' === $op ? '=' : $op ),
					'cd_data_value_true_cd_data_value_false_cd_data_value_true_cd' => null !== $raw ? $raw : "'" . ( $guarded ? self::rv( $value ) : self::rv_raw( $value ) ) . "'",
				)
			);
		}

		/**
		 * Condition_controller(): render-time guard for a control.
		 *
		 * @param array $controller Control.
		 * @param mixed $parent     Repeater name (truthy inside a repeater).
		 * @return string
		 */
		private function condition_controller( $controller, $parent ) {
			$out    = '';
			$values = self::g( self::g( $controller, 'condition_value' ), 'values' );
			if ( self::truthy( self::g( $controller, 'conditions' ) ) && is_array( $values ) && count( $values ) > 0 ) {
				$relation = self::g( self::g( $controller, 'condition_value' ), 'relation' );
				foreach ( $values as $cnd ) {
					$name = self::g( $cnd, 'name' );
					$op   = self::g( $cnd, 'operator' );
					if ( self::truthy( $name ) && self::truthy( $op ) ) {
						$key = self::q( self::ident( $name ) );
						if ( in_array( self::ident( $name ), $this->switchers, true ) ) {
							$not  = ( '!=' === $op ) ? '!' : '';
							$out .= self::truthy( $parent ) ? $not . "isset(\$r_item['" . $key . "'])" : $not . "isset(\$this->settings['" . $key . "'])";
						} else {
							$value = self::g( $cnd, 'value' );
							$out  .= self::fill(
								self::truthy( $parent ) ? self::T_CC_VALUE_R : self::T_CC_VALUE,
								array(
									'cnd_name'     => $key,
									'cnd_operator' => self::operator( $op ),
									'cnd_value_true_cnd_value_false_cnd_value_cnd_value' => ( 'true' === $value || 'false' === $value ) ? $value : "'" . self::q( $value ) . "'",
								)
							);
						}
						$out .= ( 'or' === $relation ) ? '||' : '&&';
					}
				}
			}
			// The JS appended the relation after every emitted entry but the last index, so a skipped last entry left a dangling operator.
			$out = (string) preg_replace( '/(?:\|\||&&)$/', '', $out );
			return '' !== $out ? '&& (' . $out . ') ' : '';
		}

		/**
		 * HandleSanitizeValue(): wrap a value expression in the control's sanitizer.
		 *
		 * @param array  $compo Control (or loop entry).
		 * @param string $data  PHP expression.
		 * @return string
		 */
		private function sanitize_value( $compo, $data ) {
			$value    = self::g( $compo, 'sanitizer_value' );
			$dropdown = self::g( $compo, 'sanitizer_dropdown_value' );
			$value    = self::truthy( $value ) ? self::str( $value ) : '';
			if ( ! self::truthy( $dropdown ) ) {
				$value = 'wdk_senitize_js';
			}
			if ( 'none' === $value || '' === self::js_trim( $value ) ) {
				return $data;
			}
			$fn = self::js_trim( $value );
			if ( ! in_array( $fn, self::SANITIZERS, true ) ) {
				$fn = 'wdk_senitize_js';
			}
			if ( 'wdk_senitize_js' === $fn ) {
				$this->wdk_sanitizer = true;
				if ( in_array( self::g( $compo, 'type' ), array( 'media', 'gallery', 'url' ), true ) ) {
					return $fn . '(' . $data . ", 'url')";
				}
			}
			return $fn . '(' . $data . ')';
		}

		/**
		 * Append item code for a repeater.
		 *
		 * @param string $repeater Repeater name.
		 * @param string $code     Code.
		 */
		private function add_repeater_code( $repeater, $code ) {
			if ( isset( $this->repeater_variable[ $repeater ] ) && self::truthy( $this->repeater_variable[ $repeater ] ) ) {
				$code = $this->repeater_variable[ $repeater ] . $code;
			}
			$this->repeater_variable[ $repeater ] = $code;
		}

		/*
		 * =====================================================================
		 * ControllerHtmlLoop.
		 * =====================================================================
		 */

		/**
		 * ControllerHtmlLoop(): render variables and placeholder replacement for one control.
		 *
		 * @param array       $compo    Control.
		 * @param string|null $repeater Parent repeater name.
		 * @return string
		 */
		private function controller_html_loop( $compo, $repeater ) {
			$settings = '';
			$type     = self::g( $compo, 'type' );
			$name     = self::ident( self::g( $compo, 'name' ) );
			$is_rep   = null !== $repeater && '' !== $repeater;
			$qn       = self::q( $name );
			$cc       = $this->condition_controller( $compo, $is_rep ? $repeater : null );
			$base     = array(
				'compo_name'                          => $qn,
				'condition_controller_compo_repeater' => $cc,
				'condition_controller_compo'          => $cc,
			);

			if ( 'url' === $type ) {
				if ( $is_rep ) {
					$base['handlesanitizevalue_compo_r_item_compo_name_url'] = $this->sanitize_value( $compo, "\$r_item['" . $qn . "']['url']" );
					$code = self::fill( self::T_URL_R_1, $base ) . self::fill( self::T_URL_R_2, $base ) . self::fill( self::T_URL_R_3, $base ) . self::fill( self::T_URL_R_4, $base ) . self::fill( self::T_URL_R_5, $base );
					$this->add_repeater_code( $repeater, $code );
				} else {
					$base['handlesanitizevalue_compo_this_settings_compo_name_url'] = $this->sanitize_value( $compo, "\$this->settings['" . $qn . "']['url']" );
					$this->php_variable_validation .= self::fill( self::T_URL_1, $base ) . self::fill( self::T_URL_2, $base ) . self::fill( self::T_URL_3, $base ) . self::fill( self::T_URL_4, $base ) . self::fill( self::T_URL_5, $base );
				}
				$this->widget_html = self::replace_all( '{{' . $name . '-is_external}}', "'.\$" . $name . "_is_external.'", $this->widget_html );
				$this->widget_html = self::replace_all( '{{' . $name . '-url}}', "'.\$" . $name . "_url.'", $this->widget_html );
				$this->widget_html = self::replace_all( '{{' . $name . '-nofollow}}', "'.\$" . $name . "_nofollow.'", $this->widget_html );
				$this->widget_html = self::replace_all( '{{' . $name . '-custom_atr}}=""', "'.\$" . $name . "_arialabel.' '.\$" . $name . "_title.'", $this->widget_html );
			} elseif ( 'media' === $type ) {
				$pos = strpos( $this->widget_html, $name );
				if ( false !== $pos && $pos >= 1 ) {
					if ( $is_rep ) {
						$base['handlesanitizevalue_compo_r_item_compo_name_url'] = $this->sanitize_value( $compo, "\$r_item['" . $qn . "']['url']" );
						$this->add_repeater_code( $repeater, self::fill( self::T_MEDIA_R, $base ) );
					} else {
						$base['handlesanitizevalue_compo_this_settings_compo_name_url'] = $this->sanitize_value( $compo, "\$this->settings['" . $qn . "']['url']" );
						$this->php_variable_validation .= self::fill( self::T_MEDIA, $base );
					}
					$this->widget_html = self::replace_all( '{{' . $name . '}}', "'.\$" . $name . ".'", $this->widget_html );
				}
			} elseif ( 'repeater' === $type ) {
				$this->loopvar[] = array(
					'type'      => $type,
					'name'      => $name,
					'repeater'  => $repeater,
					'condition' => $cc,
				);
				$html = $this->get_loop_html( $name );
				if ( null !== $html ) {
					$fields = self::g( $compo, 'fields' );
					$fields = is_array( $fields ) ? $fields : array();
					foreach ( $html as $index => $html_data ) {
						$repeater_html                    = $html_data;
						$this->repeater_variable[ $name ] = '';
						foreach ( $fields as $field ) {
							$settings  .= $this->controller_html_loop( $field, $name );
							$field_name = self::ident( self::g( $field, 'name' ) );
							$field_type = self::g( $field, 'type' );
							if ( '' === $repeater_html ) {
								continue;
							}
							if ( false !== strpos( $html_data, 'data-' . $field_name . '="{' . $field_name . '}"' ) ) {
								$doc   = Wdkit_Generator_Bricks_Html::parse( $repeater_html );
								$found = Wdkit_Generator_Bricks_Html::query_attr( $doc->body, 'data-' . $field_name, true );
								if ( ! empty( $found ) ) {
									$r_html            = Wdkit_Generator_Bricks_Html::outer_html( $found[0] );
									$this->widget_html = self::replace_all( $r_html, "'.\$" . $field_name . $index . ".'", $this->widget_html );
								}
							} elseif ( 'media' === $field_type || 'iconscontrol' === $field_type || 'svg' === $field_type ) {
								$this->widget_html = self::replace_all( '{{' . $field_name . '}}', "' . \$" . $field_name . " . '", $this->widget_html );
							} elseif ( 'url' === $field_type ) {
								$this->widget_html = self::replace_all( '{{' . $field_name . '-url}}', "' . \$" . $field_name . "_url . '", $this->widget_html );
								$this->widget_html = self::replace_all( '{{' . $field_name . '-is_external}}', "' . \$" . $field_name . "_is_external . '", $this->widget_html );
								$this->widget_html = self::replace_all( '{{' . $field_name . '-nofollow}}', "' . \$" . $field_name . "_nofollow . '", $this->widget_html );
							} else {
								$this->widget_html = self::replace_all( '{{' . $field_name . '}}', "' . \$r_item['" . self::q( $field_name ) . "'] . '", $this->widget_html );
							}
							$this->widget_html = self::replace_all( '{loop-class-repeater}', "bricks-repeater-item-' .(!empty(\$r_item['id']) ? esc_attr(\$r_item['id']) : '') . ' repeater-item", $this->widget_html );
							$this->widget_html = self::replace_all( '{{' . $name . '_index}}', "'.\$key.'", $this->widget_html );
							$this->widget_html = self::replace_all( '{{' . $name . '_UID}}', "'.(!empty(\$r_item['id']) ? esc_attr(\$r_item['id']) : '') .'", $this->widget_html );
							$this->widget_html = self::replace_all( '{{' . $name . '-custom_atr}}=""', "'.\$" . $name . "_arialabel.' '.\$" . $name . "_title.'", $this->widget_html );
						}
					}
				}
			} elseif ( 'cpt' === $type || 'product_listing' === $type || 'taxonomy' === $type ) {
				$this->loopvar[] = array(
					'type'      => $type,
					'name'      => $name,
					'repeater'  => $repeater,
					'unique_id' => self::ident( self::g( $compo, 'unique_id' ) ),
				);
				$html = $this->get_loop_html( $name );
				if ( null !== $html ) {
					if ( 'taxonomy' === $type ) {
						$map = array(
							'title_'      => "'.\$t_item['name'].'",
							'description_' => "'.\$t_item['description'].'",
							'taxo_image_' => "'.\$t_item['thumbnail'].'",
							'taxo_link_'  => "'.\$t_item['front_link'].'",
							'taxo_slug_'  => "'.\$t_item['slug'].'",
						);
					} else {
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
					}
					foreach ( $html as $html_data ) {
						if ( '' === $html_data ) {
							continue;
						}
						foreach ( $map as $prefix => $replacement ) {
							$this->widget_html = self::replace_all( '{{' . $prefix . $name . '}}', $replacement, $this->widget_html );
						}
					}
				}
			} elseif ( 'gallery' === $type ) {
				$this->loopvar[] = array(
					'type'                     => $type,
					'name'                     => $name,
					'repeater'                 => $repeater,
					'sanitizer_value'          => self::g( $compo, 'sanitizer_value' ),
					'sanitizer_dropdown_value' => self::g( $compo, 'sanitizer_dropdown_value' ),
					'condition'                => $cc,
				);
				$html = $this->get_loop_html( $name );
				if ( null !== $html ) {
					foreach ( $html as $html_data ) {
						if ( '' !== $html_data ) {
							$this->widget_html = self::replace_all( '{{' . $name . '}}', "' . \$" . $name . " . '", $this->widget_html );
						}
					}
				}
			} elseif ( 'select2' === $type ) {
				$this->loopvar[] = array(
					'type'      => $type,
					'name'      => $name,
					'repeater'  => $repeater,
					'multiple'  => self::g( $compo, 'multiple' ),
					'condition' => $cc,
				);
				$html = $this->get_loop_html( $name );
				if ( null !== $html ) {
					foreach ( $html as $html_data ) {
						if ( '' === $html_data ) {
							continue;
						}
						if ( self::truthy( self::g( $compo, 'multiple' ) ) ) {
							$expr = $this->sanitize_value( $compo, '$s_item' );
						} else {
							$expr = $this->sanitize_value( $compo, ( $is_rep ? '$r_item' : '$this->settings' ) . "['" . $qn . "']" );
						}
						$this->widget_html = self::replace_all( '{{' . $name . '}}', "' ." . $expr . ". '", $this->widget_html );
					}
				}
			} elseif ( 'iconscontrol' === $type ) {
				$pos = strpos( $this->widget_html, $name );
				if ( false !== $pos && $pos >= 1 ) {
					$parent_class = self::g( $compo, 'parent_class' );
					$span         = self::truthy( $parent_class ) || self::nullish( $parent_class );
					if ( $is_rep ) {
						$base['icon_inner'] = self::fill( $span ? self::T_ICON_INNER_R_SPAN : self::T_ICON_INNER_R, $base );
						$this->add_repeater_code( $repeater, self::fill( self::T_ICON_R, $base ) );
					} else {
						$base['icon_inner']             = self::fill( $span ? self::T_ICON_INNER_SPAN : self::T_ICON_INNER, $base );
						$this->php_variable_validation .= self::fill( self::T_ICON, $base );
					}
					$this->widget_html = self::replace_all( '{{' . $name . '}}', "'.\$" . $name . ".'", $this->widget_html );
				}
			} elseif ( 'svg' === $type ) {
				if ( $is_rep ) {
					$this->add_repeater_code( $repeater, self::fill( self::T_SVG_R, $base ) );
				} else {
					$this->php_variable_validation .= self::fill( self::T_SVG, $base );
					$this->widget_html              = self::replace_all( '{{' . $name . '}}', "'.\$" . $name . ".'", $this->widget_html );
				}
			} elseif ( 'headingtags' === $type ) {
				$this->loopvar[] = array(
					'type'      => $type,
					'name'      => $name,
					'repeater'  => $repeater,
					'condition' => $cc,
				);
			} elseif ( 'query' === $type ) {
				if ( $is_rep ) {
					$this->add_repeater_code( $repeater, self::fill( self::T_QUERY_R, $base ) );
				} else {
					$this->php_variable_validation .= self::fill( self::T_QUERY, $base );
				}
				$this->widget_html = self::replace_all( '{{' . $name . '}}', "'.\$" . $name . ".'", $this->widget_html );
			} elseif ( 'color' === $type ) {
				if ( $is_rep ) {
					$this->widget_html = self::replace_all( '{{' . $name . '}}', "' . \$" . $name . " . '", $this->widget_html );
					$this->add_repeater_code( $repeater, self::fill( self::T_COLOR_R, $base ) );
				} else {
					$this->php_variable_validation .= self::fill( self::T_COLOR, $base );
					$this->widget_html              = self::replace_all( '{{' . $name . '}}', "'.\$" . $name . ".'", $this->widget_html );
				}
			} else {
				// text, number, textarea, select, choose, wysiwyg, rawhtml and every other type.
				if ( $is_rep ) {
					$this->widget_html = self::replace_all( '{{' . $name . '}}', "' . \$" . $name . " . '", $this->widget_html );
					$base['handlesanitizevalue_compo_r_item_compo_name'] = $this->sanitize_value( $compo, "\$r_item['" . $qn . "']" );
					$this->add_repeater_code( $repeater, self::fill( self::T_TEXT_R, $base ) );
				} else {
					$base['handlesanitizevalue_compo_this_settings_compo_name'] = $this->sanitize_value( $compo, "\$this->settings['" . $qn . "']" );
					$this->php_variable_validation .= self::fill( self::T_TEXT, $base );
					$this->widget_html              = self::replace_all( '{{' . $name . '}}', "'.\$" . $name . ".'", $this->widget_html );
				}
			}

			return $settings;
		}

		/*
		 * =====================================================================
		 * CheckLoop.
		 * =====================================================================
		 */

		/**
		 * CheckLoop(): wrap loop markup in PHP loops. Runs isolated, like the un-awaited async JS call.
		 *
		 * @param string $loop_name Loop control name.
		 */
		private function check_loop( $loop_name ) {
			try {
				$this->check_loop_body( $loop_name );
			} catch ( Wdkit_Generator_Bricks_Abort $e ) {
				// The JS promise rejected here (no matching markup left); later loops still run.
				return;
			}
		}

		/**
		 * CheckLoop() body.
		 *
		 * @param string $loop_name Loop control name.
		 * @throws Wdkit_Generator_Bricks_Abort When the loop markup vanished (JS TypeError).
		 */
		private function check_loop_body( $loop_name ) {
			if ( '' === $loop_name ) {
				return;
			}
			$loop_html = $this->get_loop_html( $loop_name );
			if ( null === $loop_html ) {
				return;
			}
			foreach ( $loop_html as $sl_html ) {
				if ( '' === $sl_html ) {
					continue;
				}
				foreach ( $this->loopvar as $loop ) {
					if ( $loop['name'] !== $loop_name && ! empty( self::find_attr( $sl_html, $loop['name'] ) ) ) {
						$this->check_loop( $loop['name'] );
					}
				}

				$new_html = $this->get_loop_html( $loop_name );
				if ( null === $new_html ) {
					throw new Wdkit_Generator_Bricks_Abort();
				}

				$loop_data = null;
				foreach ( $this->loopvar as $loop ) {
					if ( $loop['name'] === $loop_name ) {
						$loop_data = $loop;
						break;
					}
				}
				$lname    = $loop_data['name'];
				$cond     = isset( $loop_data['condition'] ) && self::truthy( $loop_data['condition'] ) ? $loop_data['condition'] : '';
				$is_rep   = isset( $loop_data['repeater'] ) && null !== $loop_data['repeater'] && '' !== $loop_data['repeater'];
				$var      = $lname . '_' . self::three_digit_unique();
				$replace  = "'.\$" . $var . ".'";
				$base_map = array(
					'loopdata_name_uniqueid'                => $var,
					'loopdata_name'                         => self::q( $lname ),
					'loopdata_condition_loopdata_condition' => $cond,
					'new_html_0'                            => $new_html[0],
				);

				switch ( $loop_data['type'] ) {
					case 'repeater':
						$item_code                   = isset( $this->repeater_variable[ $lname ] ) && self::truthy( $this->repeater_variable[ $lname ] ) ? $this->repeater_variable[ $lname ] : '';
						$base_map['fields']          = self::fill( self::T_LOOP_REP_FIELDS, $base_map );
						$base_map['repeater_variable_loopdata_name_repeater_variable_loopdata_n'] = $item_code;
						$this->php_variable         .= self::fill( self::T_LOOP_REPEATER, $base_map );
						$this->widget_html           = self::replace_first( $new_html[0], $replace, $this->widget_html );
						break;

					case 'cpt':
					case 'product_listing':
						$cpt_html = $new_html[0];
						$cat_html = self::find_attr( $cpt_html, $lname . '_cat' );
						$tag_html = self::find_attr( $cpt_html, $lname . '_tag' );
						$cat_loop = '';
						if ( ! empty( $cat_html ) ) {
							$inside_var  = '';
							$inside_html = '';
							foreach ( $cat_html as $c_html ) {
								$unique       = array( 'catlist_unique_cpt' => 'catList_' . self::three_digit_unique() );
								$inside_var  .= self::fill( self::T_CAT_VAR, $unique );
								$cpt_html     = self::replace_first( $c_html, "'.\$" . $unique['catlist_unique_cpt'] . ".'", $cpt_html );
								$inside_html .= self::fill( self::T_CAT_HTML, $unique + array( 'c_html' => $c_html ) );
							}
							$cat_loop .= self::fill(
								self::T_CAT_LOOP,
								array(
									'inside_var'  => $inside_var,
									'inside_html' => $inside_html,
								)
							);
						}
						$tag_loop = '';
						if ( ! empty( $tag_html ) ) {
							$inside_var  = '';
							$inside_html = '';
							foreach ( $tag_html as $t_html ) {
								$unique       = array( 'taglist_unique_cpt' => 'tagList_' . self::three_digit_unique() );
								$inside_var  .= self::fill( self::T_TAG_VAR, $unique );
								$cpt_html     = self::replace_first( $t_html, "'.\$" . $unique['taglist_unique_cpt'] . ".'", $cpt_html );
								$inside_html .= self::fill( self::T_TAG_HTML, $unique + array( 't_html' => $t_html ) );
							}
							$tag_loop .= self::fill(
								self::T_TAG_LOOP,
								array(
									'inside_var'  => $inside_var,
									'inside_html' => $inside_html,
								)
							);
						}
						$this->php_variable_validation .= self::fill(
							'cpt' === $loop_data['type'] ? self::T_LOOP_CPT : self::T_LOOP_PRODUCT,
							array(
								'loopdata_name_uniqueid'       => $var,
								'loopdata_unique_id'           => self::q( $loop_data['unique_id'] ),
								'loopdata_name_uniqueid_array' => $var . '_array',
								'cat_loop'                     => $cat_loop,
								'tag_loop'                     => $tag_loop,
								'cpt_html'                     => $cpt_html,
							)
						);
						$this->widget_html = self::replace_first( $new_html[0], $replace, $this->widget_html );
						break;

					case 'gallery':
						$base_map['loopdata_repeater_r_item_this_settings'] = self::truthy( $loop_data['repeater'] ) ? '$r_item' : '$this->settings';
						$base_map['handlesanitizevalue_loopdata_image_url'] = $this->sanitize_value( $loop_data, "\$image['url']" );
						if ( $is_rep ) {
							$this->add_repeater_code( $loop_data['repeater'], self::fill( self::T_LOOP_GALLERY_R, $base_map ) );
						} else {
							$this->php_variable_validation .= self::fill( self::T_LOOP_GALLERY, $base_map );
						}
						$this->widget_html = self::replace_first( $new_html[0], $replace, $this->widget_html );
						break;

					case 'select2':
						$multiple = self::truthy( $loop_data['multiple'] );
						if ( $is_rep ) {
							$this->add_repeater_code( $loop_data['repeater'], self::fill( $multiple ? self::T_LOOP_SEL2_R_MULTI : self::T_LOOP_SEL2_R, $base_map ) );
						} else {
							$this->php_variable_validation .= self::fill( $multiple ? self::T_LOOP_SEL2_MULTI : self::T_LOOP_SEL2, $base_map );
						}
						$this->widget_html = self::replace_first( $new_html[0], $replace, $this->widget_html );
						break;

					case 'headingtags':
						$h_tag = $new_html[0];
						if ( $is_rep ) {
							$h_tag            = self::replace_all( $lname, "'.\$r_item[\"" . $lname . "\"].'", $h_tag );
							$base_map['htag'] = $h_tag;
							$this->add_repeater_code( $loop_data['repeater'], self::fill( self::T_LOOP_HEADING_R, $base_map ) );
						} else {
							$marker                         = self::key_unique_id();
							$h_tag                          = self::replace_all( 'data-' . $lname, $marker, $h_tag );
							$h_tag                          = self::replace_all( $lname, "'.\$this->settings[\"" . $lname . "\"].'", $h_tag );
							$h_tag                          = self::replace_all( $marker, 'data-' . $lname, $h_tag );
							$base_map['htag']               = $h_tag;
							$this->php_variable_validation .= self::fill( self::T_LOOP_HEADING, $base_map );
						}
						$this->widget_html = self::replace_first( $new_html[0], $replace, $this->widget_html );
						break;

					case 'taxonomy':
						$this->php_variable_validation .= self::fill(
							self::T_LOOP_TAXONOMY,
							array(
								'loopdata_name_uniqueid'       => $var,
								'loopdata_unique_id'           => self::q( $loop_data['unique_id'] ),
								'loopdata_name_uniqueid_array' => $var . '_array',
								'cpt_html'                     => $new_html[0],
							)
						);
						$this->widget_html = self::replace_first( $new_html[0], $replace, $this->widget_html );
						break;
				}
			}
		}

		/*
		 * =====================================================================
		 * Bricks controls (Bricks_data).
		 * =====================================================================
		 */

		/**
		 * SplitSelectorsForBricks().
		 *
		 * @param mixed  $selectors Selector string.
		 * @param string $property  CSS property.
		 * @return string
		 */
		private static function split_selectors( $selectors, $property = '' ) {
			$empty = ! self::truthy( $selectors ) || ( is_string( $selectors ) && '' === self::js_trim( $selectors ) );
			if ( $empty && self::truthy( $property ) ) {
				return self::fill( self::T_CSS_PROP, array( 'replaceinpvalue_property' => self::rv( $property ) ) );
			}
			if ( $empty || ! is_string( $selectors ) ) {
				return '';
			}
			$list = array();
			foreach ( explode( ',', $selectors ) as $sel ) {
				$sel = str_replace( array( '{{WRAPPER}}', '{{PLUS_WRAP}}' ), '', $sel );
				$sel = preg_replace( '/[\s\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]+/u', ' ', $sel );
				$sel = self::js_trim( (string) $sel );
				if ( '' !== $sel ) {
					$list[] = $sel;
				}
			}
			if ( empty( $list ) ) {
				return self::truthy( $property ) ? self::fill( self::T_CSS_PROP, array( 'replaceinpvalue_property' => self::rv( $property ) ) ) : '';
			}
			if ( 1 === count( $list ) ) {
				if ( self::truthy( $property ) ) {
					return self::fill(
						self::T_CSS_PROP_SEL,
						array(
							'replaceinpvalue_property'        => self::rv( $property ),
							'replaceinpvalue_selectorarray_0' => self::rv( $list[0] ),
						)
					);
				}
				return self::fill( self::T_CSS_SEL, array( 'replaceinpvalue_selectorarray_0' => self::rv( $list[0] ) ) );
			}
			$entries = '';
			foreach ( $list as $sel ) {
				if ( self::truthy( $property ) ) {
					$entries .= self::fill(
						self::T_CSS_ENTRY_PROP,
						array(
							'replaceinpvalue_property' => self::rv( $property ),
							'replaceinpvalue_selector' => self::rv( $sel ),
						)
					);
				} else {
					$entries .= self::fill( self::T_CSS_ENTRY, array( 'replaceinpvalue_selector' => self::rv( $sel ) ) );
				}
			}
			return self::fill( self::T_CSS_WRAP, array( 'cssentries' => $entries ) );
		}

		/**
		 * BricksGradientValue(): CSS gradient string to a Bricks gradient array literal.
		 *
		 * @param mixed $str Gradient CSS.
		 * @return string
		 */
		private static function gradient_value( $str ) {
			if ( ! self::truthy( $str ) || ! is_string( $str ) ) {
				return "''";
			}
			$norm = strtolower( (string) preg_replace( '/[\s\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]+/u', '', $str ) );
			if ( false !== strpos( $norm, 'rgb(6,147,227)' ) && false !== strpos( $norm, 'rgb(155,81,224)' ) ) {
				return "''";
			}
			if ( ! preg_match( '/^(linear|radial|conic)-gradient\s*\(([\s\S]*)\)\s*$/i', self::js_trim( $str ), $match ) ) {
				return "''";
			}
			$gradient_type = strtolower( $match[1] );
			$depth         = 0;
			$buffer        = '';
			$parts         = array();
			$body          = $match[2];
			$len           = strlen( $body );
			for ( $i = 0; $i < $len; $i++ ) {
				$ch = $body[ $i ];
				if ( '(' === $ch ) {
					$depth++;
				} elseif ( ')' === $ch ) {
					$depth--;
				}
				if ( ',' === $ch && 0 === $depth ) {
					$parts[] = self::js_trim( $buffer );
					$buffer  = '';
				} else {
					$buffer .= $ch;
				}
			}
			if ( '' !== self::js_trim( $buffer ) ) {
				$parts[] = self::js_trim( $buffer );
			}
			$angle = 90;
			if ( 'linear' === $gradient_type && ! empty( $parts ) ) {
				if ( preg_match( '/^([\d.]+)deg$/i', $parts[0], $am ) ) {
					$angle = self::parse_float( $am[1] );
					array_shift( $parts );
				} elseif ( preg_match( '/^to\s+/i', $parts[0] ) ) {
					array_shift( $parts );
				}
			}
			$colors = array();
			foreach ( $parts as $part ) {
				$color = $part;
				$stop  = '';
				if ( preg_match( '/\s+(-?[\d.]+%?)$/', $part, $sm ) ) {
					$stop  = self::replace_first( '%', '', $sm[1] );
					$color = self::js_trim( substr( $part, 0, strlen( $part ) - strlen( $sm[0] ) ) );
				}
				if ( '' === $color ) {
					continue;
				}
				$colors[] = self::fill(
					self::T_GRAD_COLOR,
					array(
						'colorkey'                       => '#' === $color[0] ? 'hex' : 'rgb',
						'replaceinpvalue_color'          => self::rv( $color ),
						'stop_stop_replaceinpvalue_stop' => '' !== $stop ? " 'stop' => '" . self::rv( $stop ) . "'," : '',
					)
				);
			}
			if ( empty( $colors ) ) {
				return "''";
			}
			return self::fill(
				self::T_GRAD,
				array(
					'gradienttype'                    => $gradient_type,
					'gradienttype_linear_angle_angle' => 'linear' === $gradient_type ? "'angle' => " . self::num( is_float( $angle ) ? $angle : (int) $angle ) . ',' : '',
					'colors_join_n'                   => implode( ",\n                    ", $colors ),
				)
			);
		}

		/**
		 * RepeaterDefault( controller, 'bricks' ).
		 *
		 * @param array $controller Field.
		 * @return string
		 */
		private static function repeater_default( $controller ) {
			$type = self::g( $controller, 'type' );
			$map  = array( 'controller_name' => self::q( self::ident( self::g( $controller, 'name' ) ) ) );
			$dv   = self::g( $controller, 'defaultValue' );
			switch ( $type ) {
				case 'select':
					return self::fill( self::T_RD_SELECT, $map + array( 'replaceinpvalue_controller_select_defaultvalue_0' => self::rv( self::g( self::g( $controller, 'select_defaultValue' ), 0 ) ) ) );
				case 'choose':
					return self::fill( self::T_RD_CHOOSE, $map + array( 'replaceinpvalue_controller_align_defaultvalue' => self::rv( self::g( $controller, 'align_defaultValue' ) ) ) );
				case 'select2':
					return '';
				case 'dimension':
				case 'slider':
					return self::fill( self::T_RD_EMPTY, $map );
				case 'selecttemplate':
					return self::fill( self::T_RD_TEMPLATE, $map + array( 'controller_s_template_defaultvalue' => self::q( self::g( $controller, 's_template_defaultValue' ) ) ) );
				case 'switcher':
					return self::fill( self::T_RD_SWITCHER, $map + array( 'replaceinpvalue_controller_defaultvalue_replaceinpvalue_cont' => ( ! self::nullish( $dv ) && self::truthy( $dv ) ) ? self::lit( $dv ) : 'false' ) );
				case 'media':
					return self::fill( self::T_RD_MEDIA, $map + array( 'replaceinpvalue_controller_defaultvalue' => self::rv( $dv ) ) );
				case 'gallery':
					return self::fill( self::T_RD_GALLERY, $map + array( 'replaceinpvalue_controller_defaultvalue' => self::rv( $dv ) ) );
				case 'url':
					return self::fill(
						self::T_RD_URL,
						$map + array(
							'replaceinpvalue_controller_defaultvalue' => self::rv( $dv ),
							'controller_is_external'                  => self::lit( self::g( $controller, 'is_external' ) ),
						)
					);
				case 'iconscontrol':
					return self::fill( self::T_RD_ICON, $map + array( 'replaceinpvalue_controller_defaultvalue' => self::rv( $dv ) ) );
				case 'headingtags':
					$d_val = self::rv( self::g( self::g( $controller, 'select_defaultValue' ), 0 ) );
					return self::fill(
						self::T_RD_ESC,
						$map + array(
							'd_val'      => self::truthy( self::g( self::g( $controller, 'select_defaultValue' ), 0 ) ) ? $d_val : '',
							'textdomain' => self::TEXTDOMAIN,
						)
					);
				case 'gradientcolor':
					return self::fill( self::T_RD_GRADIENT, $map + array( 'bricksgradientvalue_controller_defaultvalue' => self::gradient_value( $dv ) ) );
			}
			$d_val = ( ! self::nullish( $dv ) && self::truthy( $dv ) ) ? self::rv( $dv ) : '';
			if ( in_array( $type, array( 'text', 'textarea', 'number', 'headingtags', 'heading' ), true ) ) {
				return self::fill(
					self::T_RD_ESC,
					$map + array(
						'd_val'      => $d_val,
						'textdomain' => self::TEXTDOMAIN,
					)
				);
			}
			return self::fill( self::T_RD_PLAIN, $map + array( 'd_val' => $d_val ) );
		}

		/**
		 * Condition_function() for a control (component_custom.js flavour).
		 *
		 * @param array $item Control.
		 * @return string
		 */
		private static function item_condition( $item ) {
			$required = '';
			$cd       = '';
			if ( self::loose_bool( self::g( $item, 'conditions' ), true ) ) {
				$values = self::g( self::g( $item, 'condition_value' ), 'values' );
				foreach ( is_array( $values ) ? $values : array() as $cd_data ) {
					$name = self::g( $cd_data, 'name' );
					$op   = self::g( $cd_data, 'operator' );
					if ( ! ( self::loose_str( $name, '' ) || self::loose_str( $op, '' ) ) ) {
						$cd .= self::cond_item( self::T_COND_ITEM, $cd_data, true );
					}
				}
				if ( '' !== $cd ) {
					$required .= self::fill( self::T_COND_REQUIRED, array( 'cd' => $cd ) );
				}
			}
			return $required;
		}

		/**
		 * Bricks_data(): control definition for one control.
		 *
		 * @param array       $item         Control.
		 * @param string      $tabs         Tab ('content', 'style' or '' inside a repeater).
		 * @param mixed       $repeater     Repeater flag (undefined at top level).
		 * @param mixed       $section_data Section.
		 * @param string|null $select_opt   Options expression for dynamic selects.
		 * @return string
		 */
		private function bricks_data( $item, $tabs, $repeater, $section_data, $select_opt ) {
			$type   = self::g( $item, 'type' );
			$in_rep = self::truthy( $repeater );
			$td     = self::TEXTDOMAIN;

			$lable       = self::g( $item, 'lable' );
			$description = self::g( $item, 'description' );
			$lable_block = self::g( $item, 'lableBlock' );
			$placeholder = self::g( $item, 'placeHolder' );
			$dv          = self::g( $item, 'defaultValue' );

			$common = array(
				'tabs'                                                         => self::q( $tabs ),
				'repeater_group_replaceinpvalue_section_data_section'          => $in_rep ? '' : "'group' => '" . self::rv( self::g( $section_data, 'section' ) ) . "',",
				'replaceinpvalue_section_data_section'                         => self::rv( self::g( $section_data, 'section' ) ),
				'item_lable_label_esc_html_replaceinpvalue_item_lable_textdom' => self::truthy( $lable ) ? "'label' => esc_html__( '" . self::rv( $lable ) . "', '" . $td . "' )," : '',
				'item_description_description_esc_html_replaceinpvalue_item_d' => self::truthy( $description ) ? "'description' => esc_html__( '" . self::rv( $description ) . "', '" . $td . "' )," : '',
				'item_lableblock_undefined_item_lableblock_inline_true'        => ( ! self::nullish( $lable_block ) && ! self::truthy( $lable_block ) ) ? "'inline' => true," : '',
				'item_placeholder_placeholder_esc_html_replaceinpvalue_item_p' => self::truthy( $placeholder ) ? "'placeholder' => esc_html__( '" . self::rv( $placeholder ) . "', '" . $td . "' )," : '',
				'condition_function_item'                                      => self::item_condition( $item ),
				'item_name'                                                    => self::q( self::ident( self::g( $item, 'name' ) ) ),
			);

			$sel_value  = self::g( $item, 'selector_value' );
			$sel_values = self::g( $item, 'selectors' );
			$selector   = self::g( $item, 'selector' );
			$css_split  = ( self::truthy( $sel_value ) || self::truthy( $sel_values ) ) ? self::split_selectors( self::truthy( $sel_values ) ? $sel_values : '', self::truthy( $sel_value ) ? $sel_value : '' ) : '';

			$tpl = null;
			$map = $common;

			switch ( $type ) {
				case 'text':
					$tpl = self::T_C_TEXT;
					$map['item_defaultvalue_default_esc_html_replaceinpvalue_item_defa'] = self::truthy( $dv ) ? "'default' => esc_html__( '" . self::rv( $dv ) . "', '" . $td . "' )," : '';
					break;

				case 'number':
					$setting = self::g( $item, 'number_setting' );
					$tpl     = self::T_C_NUMBER;
					$map    += array(
						'item_number_setting_min_item_number_setting_min'   => self::truthy( self::g( $setting, 'min' ) ) ? self::num( self::g( $setting, 'min' ) ) : '""',
						'item_number_setting_max_item_number_setting_max'   => self::truthy( self::g( $setting, 'max' ) ) ? self::num( self::g( $setting, 'max' ) ) : '""',
						'item_number_setting_step_item_number_setting_step' => self::truthy( self::g( $setting, 'step' ) ) ? self::num( self::g( $setting, 'step' ) ) : '""',
						'item_defaultvalue_item_defaultvalue_0'             => self::truthy( $dv ) ? self::num( $dv ) : '0',
						'item_lableblock_false_inline_item_lableblock'      => false === $lable_block ? '' : "'inline' =>" . self::lit( $lable_block ) . ',',
						'item_selector_value_item_selectors_splitselectorsforbricks_i' => $css_split,
					);
					break;

				case 'repeater':
					$fields   = self::g( $item, 'fields' );
					$fields   = is_array( $fields ) ? $fields : array();
					$defaults = '';
					if ( self::truthy( self::g( $item, 'fields' ) ) ) {
						$defaults .= '[';
						$count     = self::to_number( self::g( $item, 'defaultCount' ) );
						$count     = is_nan( $count ) ? 0 : (int) min( ceil( $count ), self::MAX_REPEATER_ROWS );
						for ( $i = 0; $i < $count; $i++ ) {
							if ( count( $fields ) > 0 ) {
								$defaults .= '[';
								foreach ( $fields as $controller ) {
									$defaults .= self::repeater_default( $controller );
								}
								$defaults .= "],\n";
							}
						}
						$defaults .= ']';
					}
					$field_code = '';
					if ( count( $fields ) > 0 ) {
						$field_code = '[';
						foreach ( $fields as $data ) {
							if ( ! in_array( self::g( $data, 'type' ), array( 'textstrocke', 'imagesize' ), true ) ) {
								$field_code .= "\n " . $this->bricks_data( $data, '', 'repeater', self::undef(), null );
							}
						}
						$field_code .= '],';
					}
					$title_field = self::g( $item, 'title_field' );
					return self::fill(
						self::T_C_REPEATER,
						$common + array(
							'item_title_field_titleproperty_replaceinpvalue_item_title_fi' => self::truthy( $title_field ) ? "'titleProperty' => '" . self::rv( $title_field ) . "'," : '',
							'repeater_default_value_default_repeater_default_value' => '' !== $defaults ? "'default' => " . $defaults . ',' : '',
							// JS emitted '[]' with no comma, which broke the array when a condition followed.
							'fields_fields' => '' !== $field_code ? $field_code : '[],',
						)
					);

				case 'textarea':
					$tpl = self::T_C_TEXTAREA;
					$map['item_rows'] = self::q( self::g( $item, 'rows' ) );
					$map['item_defaultvalue_default_replaceinpvalue_item_defaultvalue'] = self::truthy( $dv ) ? "'default' => '" . self::rv( $dv ) . "'," : '';
					break;

				case 'color':
					$tpl = self::T_C_COLOR;
					$map['item_selector_value_item_selectors_splitselectorsforbricks_i'] = $css_split;
					$map['item_defaultvalue_default_hex_replaceinpvalue_item_defaultva'] = self::truthy( $dv ) ? self::fill( self::T_C_COLOR_DEFAULT, array( 'replaceinpvalue_item_defaultvalue' => self::rv( $dv ) ) ) : '';
					break;

				case 'select':
				case 'headingtags':
					if ( 'select' === $type ) {
						$options = self::g( $item, 'options' );
					} else {
						$options = array();
						foreach ( array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ) as $h ) {
							$options[] = array(
								'value' => $h,
								'lable' => strtoupper( $h ),
							);
						}
					}
					$opt = '';
					foreach ( is_array( $options ) ? $options : array() as $data ) {
						$opt .= self::fill(
							self::T_C_SELECT_OPT,
							array(
								'data_value' => self::q( self::g( $data, 'value' ) ),
								'data_lable' => self::q( self::g( $data, 'lable' ) ),
								'textdomain' => $td,
							)
						);
					}
					$first = self::g( self::g( $item, 'select_defaultValue' ), 0 );
					$map['item_select_defaultvalue_0_default_replaceinpvalue_item_sele'] = self::truthy( $first ) ? "'default' => '" . self::rv( $first ) . "'," : '';
					if ( 'select' === $type ) {
						$tpl = self::T_C_SELECT;
						$map['select_opt_options_select_opt_options_array_opt'] = ( null !== $select_opt ) ? "'options' => " . $select_opt . ',' : "'options' => array( " . $opt . ' ),';
					} else {
						$tpl        = self::T_C_HEADINGTAGS;
						$map['opt'] = $opt;
					}
					break;

				case 'select2':
					$opt     = '';
					$options = self::g( $item, 'options' );
					foreach ( is_array( $options ) ? $options : array() as $data ) {
						$opt .= self::fill(
							self::T_C_SELECT2_OPT,
							array(
								'replaceinpvalue_data_value' => self::rv( self::g( $data, 'value' ) ),
								'replaceinpvalue_data_lable' => self::rv( self::g( $data, 'lable' ) ),
								'textdomain'                 => $td,
							)
						);
					}
					$d_val    = array();
					$defaults = self::g( $item, 'select2_defaultValue' );
					if ( is_array( $defaults ) ) {
						foreach ( $defaults as $data ) {
							$d_val[] = "'" . self::rv( self::g( $data, 'value' ) ) . "'";
						}
					}
					$tpl        = self::T_C_SELECT2;
					$map['opt'] = $opt;
					$map['d_val_default_array_d_val'] = "'default' => array(" . implode( ',', $d_val ) . '),';
					break;

				case 'url':
					$tpl = self::T_C_URL;
					$map['replaceinpvalue_item_defaultvalue'] = self::rv( $dv );
					$map['item_is_external']                  = self::lit( self::g( $item, 'is_external' ) );
					break;

				case 'media':
					$tpl = self::T_C_MEDIA;
					$map['item_defaultvalue_default_url_replaceinpvalue_item_defaultva'] = self::truthy( $dv ) ? self::fill( self::T_C_MEDIA_DEFAULT, array( 'replaceinpvalue_item_defaultvalue' => self::rv( $dv ) ) ) : '';
					break;

				case 'iconscontrol':
					$tpl = self::T_C_ICON;
					$map['replaceinpvalue_item_defaultvalue']                   = self::rv( $dv );
					$map['item_selectors_splitselectorsforbricks_item_selectors'] = self::truthy( $sel_values ) ? self::split_selectors( $sel_values ) : '';
					break;

				case 'slider':
					$units      = '';
					$size_units = self::g( $item, 'size_units' );
					if ( ! self::loose_str( $size_units, '' ) && ! self::nullish( $size_units ) && is_array( $size_units ) ) {
						$unit_list = '';
						$has_size  = false;
						foreach ( $size_units as $unit ) {
							if ( true === self::g( $unit, 'checked' ) || self::loose_bool( self::g( $unit, 'checked' ), true ) ) {
								$has_size   = true;
								$unit_list .= self::fill(
									self::T_C_SLIDER_UNIT,
									array(
										'unit_type'                         => self::q( self::g( $unit, 'type' ) ),
										'unit_min_unit_min_0_unit_min_0'    => self::unit_bound( self::g( $unit, 'min' ), '0' ),
										'unit_max_unit_max_0_unit_max_1000' => self::unit_bound( self::g( $unit, 'max' ), '1000' ),
										'unit_step_unit_step_0_unit_step_1' => self::unit_bound( self::g( $unit, 'step' ), '1' ),
									)
								);
							}
						}
						if ( $has_size && '' !== $unit_list ) {
							$units = "'units' => [" . $unit_list . '],';
						}
					}
					$slider_dv = self::g( $item, 'slider_defaultValue' );
					$tpl       = self::T_C_SLIDER;
					$map      += array(
						'item_selector_value_item_selectors_splitselectorsforbricks_i' => $css_split,
						'units'                                     => $units,
						'item_slider_defaultvalue_1'                => self::q( self::g( $slider_dv, 1 ) ),
						'replaceinpvalue_item_slider_defaultvalue_0' => self::rv( self::g( $slider_dv, 0 ) ),
					);
					break;

				case 'dimension':
					$default_val = '';
					$dim         = self::g( $item, 'dimension_defaultValue' );
					if ( self::truthy( $dim ) ) {
						$linked = self::g( $dim, 'isLinked' );
						if ( self::loose_bool( $linked, true ) ) {
							$default_val = self::fill( self::T_C_DIM_LINKED, array( 'item_dimension_defaultvalue_top' => self::q( self::g( $dim, 'top' ) ) ) );
						} elseif ( self::loose_bool( $linked, false ) ) {
							$default_val = self::fill(
								self::T_C_DIM_UNLINKED,
								array(
									'item_dimension_defaultvalue_top'    => self::q( self::g( $dim, 'top' ) ),
									'item_dimension_defaultvalue_right'  => self::q( self::g( $dim, 'right' ) ),
									'item_dimension_defaultvalue_bottom' => self::q( self::g( $dim, 'bottom' ) ),
									'item_dimension_defaultvalue_left'   => self::q( self::g( $dim, 'left' ) ),
								)
							);
						}
					}
					$tpl  = self::T_C_DIMENSION;
					$map += array(
						'item_selector_value_item_selectors_splitselectorsforbricks_i' => $css_split,
						'default_val_default_default_val' => '' !== $default_val ? "'default' => " . $default_val . ',' : '',
					);
					break;

				case 'background':
				case 'border':
				case 'typography':
				case 'textshadow':
				case 'boxshadow':
				case 'cssfilter':
					$props = array(
						'background' => array( self::T_C_BACKGROUND, 'item_selector_splitselectorsforbricks_item_selector_backgrou', 'background' ),
						'border'     => array( self::T_C_BORDER, 'item_selector_splitselectorsforbricks_item_selector_border', 'border' ),
						'typography' => array( self::T_C_TYPOGRAPHY, 'item_selector_splitselectorsforbricks_item_selector_typograp', 'typography' ),
						'textshadow' => array( self::T_C_TEXTSHADOW, 'item_selector_splitselectorsforbricks_item_selector_text_sha', 'text-shadow' ),
						'boxshadow'  => array( self::T_C_BOXSHADOW, 'item_selector_splitselectorsforbricks_item_selector_box_shad', 'box-shadow' ),
						'cssfilter'  => array( self::T_C_CSSFILTER, 'item_selector_splitselectorsforbricks_item_selector_filter', 'filter' ),
					);
					$tpl                         = $props[ $type ][0];
					$map[ $props[ $type ][1] ]   = self::truthy( $selector ) ? self::split_selectors( $selector, $props[ $type ][2] ) : '';
					break;

				case 'svg':
					$tpl = self::T_C_SVG;
					break;

				case 'datetime':
					$tpl = self::T_C_DATETIME;
					$map['item_defaultvalue_default_esc_html_replaceinpvalue_item_defa'] = self::truthy( $dv ) ? "'default' =>  esc_html__( '" . self::rv( $dv ) . "', '" . $td . "' )," : '';
					break;

				case 'code':
					$tpl = self::T_C_CODE;
					$map['item_language'] = self::q( self::g( $item, 'language' ) );
					$map['item_defaultvalue_default_replaceinpvalue_item_defaultvalue'] = self::truthy( $dv ) ? "'default' => '" . self::rv( $dv ) . "'," : '';
					break;

				case 'gallery':
					$tpl = self::T_C_GALLERY;
					$map['item_defaultvalue_default_array_images_array_url_replaceinpv'] = self::truthy( $dv ) ? self::fill( self::T_C_GALLERY_DEFAULT, array( 'replaceinpvalue_item_defaultvalue' => self::rv( $dv ) ) ) : '';
					break;

				case 'align':
					$align_map  = array(
						'text-align'      => 'text-align',
						'justify-content' => 'justify-content',
						'align-items'     => 'align-items',
						'flex-direction'  => 'direction',
					);
					$align_type = self::js_trim( self::str( self::g( $item, 'alignType' ) ) );
					$selected   = isset( $align_map[ $align_type ] ) ? $align_map[ $align_type ] : self::undef();
					$tpl        = self::T_C_ALIGN;
					$map       += array(
						'selectedaligntype' => self::q( $selected ),
						'selectedaligntype_item_selectors_splitselectorsforbricks_ite' => ( self::truthy( $selected ) || self::truthy( $sel_values ) ) ? self::split_selectors( self::truthy( $sel_values ) ? $sel_values : '', $align_type ) : '',
					);
					break;

				case 'heading':
					$tpl = self::T_C_HEADING;
					$heading_type = self::g( $item, 'headingType' );
					$heading_type = self::truthy( $heading_type ) ? $heading_type : 'normal';
					$map['item_lable_item_headingtype_normal_rawhtml_content_replacein'] = self::truthy( $lable ) ? ( 'rawhtml' === $heading_type ? "'content' => '" . self::rv( $lable ) . "'," : "'label' => esc_html__( '" . self::rv( $lable ) . "', '" . $td . "' )," ) : '';
					break;

				case 'switcher':
					$tpl = self::T_C_SWITCHER;
					$map['item_defaultvalue_default_item_defaultvalue'] = self::truthy( $dv ) ? "'default' => " . self::lit( $dv ) . ',' : '';
					break;

				case 'wysiwyg':
					$tpl = self::T_C_WYSIWYG;
					$map['item_defaultvalue_default_esc_html_replaceinpvalue_item_defa'] = self::truthy( $dv ) ? "'default' => esc_html__( '" . self::rv( $dv ) . "', '" . $td . "' )," : '';
					break;

				case 'query':
					$tpl = self::T_C_QUERY;
					break;

				case 'divider':
					$tpl = self::T_C_DIVIDER;
					break;

				case 'gradientcolor':
					$tpl = self::T_C_GRADIENT;
					$map['item_selectors_splitselectorsforbricks_item_selectors_backgr'] = self::truthy( $sel_values ) ? self::split_selectors( $sel_values, 'background-image' ) : '';
					$map['repeater_item_defaultvalue_default_bricksgradientvalue_item']  = ( ! $in_rep && self::truthy( $dv ) ) ? "'default' => " . self::gradient_value( $dv ) . ',' : '';
					break;

				case 'cpt':
				case 'product_listing':
				case 'taxonomy':
					return $this->bricks_dynamic( $item, $tabs, $section_data, $common );

				default:
					return '';
			}

			$layout_array = self::fill( $tpl, $map );
			return self::fill(
				$in_rep ? self::T_WRAP_REPEATER : self::T_WRAP_CONTROL,
				array(
					'item_name'    => $common['item_name'],
					'layout_array' => $layout_array,
				)
			);
		}

		/**
		 * Slider unit bound: ( v || v == 0 ) ? v : fallback, as a numeric literal.
		 *
		 * @param mixed  $v        Value.
		 * @param string $fallback Fallback literal.
		 * @return string
		 */
		private static function unit_bound( $v, $fallback ) {
			if ( self::truthy( $v ) || self::loose_bool( $v, false ) ) {
				return self::num( $v );
			}
			return $fallback;
		}

		/**
		 * Bricks_data() for cpt / product_listing / taxonomy controls.
		 *
		 * @param array  $item         Control.
		 * @param string $tabs         Tab.
		 * @param mixed  $section_data Section.
		 * @param array  $common       Common template values.
		 * @return string
		 */
		private function bricks_dynamic( $item, $tabs, $section_data, $common ) {
			$type      = self::g( $item, 'type' );
			$unique_id = self::ident( self::g( $item, 'unique_id' ) );
			$fields    = self::g( $item, 'fields' );
			$feilds    = '';
			foreach ( is_array( $fields ) ? $fields : array() as $cpt_con ) {
				$con_name = self::str( self::g( $cpt_con, 'name' ) );
				if ( 'taxonomy' === $type ) {
					$feilds .= $this->bricks_data( $cpt_con, $tabs, self::undef(), $section_data, 'post_type_' . $unique_id === $con_name ? '$this->set_options("post_listing")' : null );
				} elseif ( 'post_type_' . $unique_id !== $con_name ) {
					$feilds .= $this->bricks_data( $cpt_con, $tabs, self::undef(), $section_data, 'order_by_' . $unique_id === $con_name ? '$this->set_options("order_by")' : null );
				}
			}
			if ( 'product_listing' === $type ) {
				return $feilds;
			}
			if ( 'taxonomy' === $type ) {
				return self::fill( self::T_C_TAXONOMY, $common + array( 'feilds' => $feilds ) );
			}
			return self::fill(
				self::T_C_CPT_WRAP,
				array(
					'item_unique_id' => $unique_id,
					'layout_array'   => self::fill( self::T_C_CPT, $common ),
					'feilds'         => $feilds,
				)
			);
		}
	}
}

if ( ! class_exists( 'Wdkit_Generator_Bricks_Abort' ) ) {

	/**
	 * Internal: mirrors a JS TypeError that rejected an un-awaited CheckLoop() call.
	 *
	 * @since 2.8.7
	 */
	class Wdkit_Generator_Bricks_Abort extends Exception {
	}
}
