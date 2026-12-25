<?php
/**
 * Server-side generator for WDesignKit Gutenberg (custom block) widgets.
 *
 * Port of src/widget-builder/file-creation/gutenberg_file.js (and the Temp_component /
 * RepeaterDefault helpers of src/widget-builder/components-data/component_custom.js).
 * The widget files are built on the server from the widget definition JSON, so a request
 * can no longer write arbitrary PHP: every value taken from the JSON is emitted as escaped
 * data (PHP/JS string literals, sanitized identifiers, cast numbers).
 *
 * @package wdesignkit
 * @since   2.8.6
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Wdkit_Generator_Gutenberg_Node' ) ) {

	/**
	 * Minimal DOM node used by the Gutenberg generator's HTML parser.
	 *
	 * @since 2.8.6
	 */
	class Wdkit_Generator_Gutenberg_Node {

		/**
		 * Node type: 1 element, 3 text, 8 comment, 9 document, 10 doctype.
		 *
		 * @var int
		 */
		public $type = 1;

		/**
		 * Local name as serialized (SVG names keep their case).
		 *
		 * @var string
		 */
		public $name = '';

		/**
		 * Namespace: html, svg or math.
		 *
		 * @var string
		 */
		public $ns = 'html';

		/**
		 * Attributes as a list of array( name, value ).
		 *
		 * @var array
		 */
		public $attrs = array();

		/**
		 * Child nodes.
		 *
		 * @var Wdkit_Generator_Gutenberg_Node[]
		 */
		public $children = array();

		/**
		 * Parent node.
		 *
		 * @var Wdkit_Generator_Gutenberg_Node|null
		 */
		public $parent = null;

		/**
		 * Text / comment data.
		 *
		 * @var string
		 */
		public $data = '';

		/**
		 * Constructor.
		 *
		 * @param int    $type Node type.
		 * @param string $name Local name.
		 * @param string $ns   Namespace.
		 */
		public function __construct( $type, $name = '', $ns = 'html' ) {
			$this->type = $type;
			$this->name = $name;
			$this->ns   = $ns;
		}

		/**
		 * Attribute value or null.
		 *
		 * @param string $name Attribute name.
		 * @return string|null
		 */
		public function get_attr( $name ) {
			foreach ( $this->attrs as $attr ) {
				if ( $attr[0] === $name ) {
					return $attr[1];
				}
			}
			return null;
		}

		/**
		 * Set (or append) an attribute, like Element.setAttribute().
		 *
		 * @param string $name  Attribute name.
		 * @param string $value Value.
		 */
		public function set_attr( $name, $value ) {
			foreach ( $this->attrs as $i => $attr ) {
				if ( $attr[0] === $name ) {
					$this->attrs[ $i ][1] = $value;
					return;
				}
			}
			$this->attrs[] = array( $name, $value );
		}
	}
}

if ( ! class_exists( 'Wdkit_Generator_Gutenberg_Dom' ) ) {

	/**
	 * HTML parser and serializer that follows the WHATWG parsing algorithm closely enough to
	 * reproduce what the browser's DOMParser + innerHTML/outerHTML returned to the old JS generator.
	 *
	 * @since 2.8.6
	 */
	class Wdkit_Generator_Gutenberg_Dom {

		const VOID_ELEMENTS = array( 'area', 'base', 'basefont', 'bgsound', 'br', 'col', 'embed', 'frame', 'hr', 'img', 'input', 'keygen', 'link', 'meta', 'param', 'source', 'track', 'wbr' );

		const RAW_TEXT_PARENTS = array( 'style', 'script', 'xmp', 'iframe', 'noembed', 'noframes', 'plaintext' );

		const SPECIAL = array( 'address', 'applet', 'area', 'article', 'aside', 'base', 'basefont', 'bgsound', 'blockquote', 'body', 'br', 'button', 'caption', 'center', 'col', 'colgroup', 'dd', 'details', 'dir', 'div', 'dl', 'dt', 'embed', 'fieldset', 'figcaption', 'figure', 'footer', 'form', 'frame', 'frameset', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'head', 'header', 'hgroup', 'hr', 'html', 'iframe', 'img', 'input', 'keygen', 'li', 'link', 'listing', 'main', 'marquee', 'menu', 'meta', 'nav', 'noembed', 'noframes', 'noscript', 'object', 'ol', 'p', 'param', 'plaintext', 'pre', 'script', 'search', 'section', 'select', 'source', 'style', 'summary', 'table', 'tbody', 'td', 'template', 'textarea', 'tfoot', 'th', 'thead', 'title', 'tr', 'track', 'ul', 'wbr', 'xmp' );

		const FORMATTING = array( 'a', 'b', 'big', 'code', 'em', 'font', 'i', 'nobr', 's', 'small', 'strike', 'strong', 'tt', 'u' );

		const IMPLIED_END = array( 'dd', 'dt', 'li', 'optgroup', 'option', 'p', 'rb', 'rp', 'rt', 'rtc' );

		const CLOSE_P_BLOCKS = array( 'address', 'article', 'aside', 'blockquote', 'center', 'details', 'dialog', 'dir', 'div', 'dl', 'fieldset', 'figcaption', 'figure', 'footer', 'header', 'hgroup', 'main', 'menu', 'nav', 'ol', 'p', 'search', 'section', 'summary', 'ul' );

		const HEADINGS = array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' );

		const LEGACY_ENTITIES = array( 'AElig', 'AMP', 'Aacute', 'Acirc', 'Agrave', 'Aring', 'Atilde', 'Auml', 'COPY', 'Ccedil', 'ETH', 'Eacute', 'Ecirc', 'Egrave', 'Euml', 'GT', 'Iacute', 'Icirc', 'Igrave', 'Iuml', 'LT', 'Ntilde', 'Oacute', 'Ocirc', 'Ograve', 'Oslash', 'Otilde', 'Ouml', 'QUOT', 'REG', 'THORN', 'Uacute', 'Ucirc', 'Ugrave', 'Uuml', 'Yacute', 'aacute', 'acirc', 'acute', 'aelig', 'agrave', 'amp', 'aring', 'atilde', 'auml', 'brvbar', 'ccedil', 'cedil', 'cent', 'copy', 'curren', 'deg', 'divide', 'eacute', 'ecirc', 'egrave', 'eth', 'euml', 'frac12', 'frac14', 'frac34', 'gt', 'iacute', 'icirc', 'iexcl', 'igrave', 'iquest', 'iuml', 'laquo', 'lt', 'macr', 'micro', 'middot', 'nbsp', 'not', 'ntilde', 'oacute', 'ocirc', 'ograve', 'ordf', 'ordm', 'oslash', 'otilde', 'ouml', 'para', 'plusmn', 'pound', 'quot', 'raquo', 'reg', 'sect', 'shy', 'sup1', 'sup2', 'sup3', 'szlig', 'thorn', 'times', 'uacute', 'ucirc', 'ugrave', 'uml', 'uuml', 'yacute', 'yen', 'yuml' );

		const WIN1252 = array(
			0x80 => 0x20AC,
			0x82 => 0x201A,
			0x83 => 0x0192,
			0x84 => 0x201E,
			0x85 => 0x2026,
			0x86 => 0x2020,
			0x87 => 0x2021,
			0x88 => 0x02C6,
			0x89 => 0x2030,
			0x8A => 0x0160,
			0x8B => 0x2039,
			0x8C => 0x0152,
			0x8E => 0x017D,
			0x91 => 0x2018,
			0x92 => 0x2019,
			0x93 => 0x201C,
			0x94 => 0x201D,
			0x95 => 0x2022,
			0x96 => 0x2013,
			0x97 => 0x2014,
			0x98 => 0x02DC,
			0x99 => 0x2122,
			0x9A => 0x0161,
			0x9B => 0x203A,
			0x9C => 0x0153,
			0x9E => 0x017E,
			0x9F => 0x0178,
		);

		const SVG_TAGS = array( 'altglyph' => 'altGlyph', 'altglyphdef' => 'altGlyphDef', 'altglyphitem' => 'altGlyphItem', 'animatecolor' => 'animateColor', 'animatemotion' => 'animateMotion', 'animatetransform' => 'animateTransform', 'clippath' => 'clipPath', 'feblend' => 'feBlend', 'fecolormatrix' => 'feColorMatrix', 'fecomponenttransfer' => 'feComponentTransfer', 'fecomposite' => 'feComposite', 'feconvolvematrix' => 'feConvolveMatrix', 'fediffuselighting' => 'feDiffuseLighting', 'fedisplacementmap' => 'feDisplacementMap', 'fedistantlight' => 'feDistantLight', 'fedropshadow' => 'feDropShadow', 'feflood' => 'feFlood', 'fefunca' => 'feFuncA', 'fefuncb' => 'feFuncB', 'fefuncg' => 'feFuncG', 'fefuncr' => 'feFuncR', 'fegaussianblur' => 'feGaussianBlur', 'feimage' => 'feImage', 'femerge' => 'feMerge', 'femergenode' => 'feMergeNode', 'femorphology' => 'feMorphology', 'feoffset' => 'feOffset', 'fepointlight' => 'fePointLight', 'fespecularlighting' => 'feSpecularLighting', 'fespotlight' => 'feSpotLight', 'fetile' => 'feTile', 'feturbulence' => 'feTurbulence', 'foreignobject' => 'foreignObject', 'glyphref' => 'glyphRef', 'lineargradient' => 'linearGradient', 'radialgradient' => 'radialGradient', 'textpath' => 'textPath' );

		const SVG_ATTRS = array( 'attributename' => 'attributeName', 'attributetype' => 'attributeType', 'basefrequency' => 'baseFrequency', 'baseprofile' => 'baseProfile', 'calcmode' => 'calcMode', 'clippathunits' => 'clipPathUnits', 'diffuseconstant' => 'diffuseConstant', 'edgemode' => 'edgeMode', 'filterunits' => 'filterUnits', 'glyphref' => 'glyphRef', 'gradienttransform' => 'gradientTransform', 'gradientunits' => 'gradientUnits', 'kernelmatrix' => 'kernelMatrix', 'kernelunitlength' => 'kernelUnitLength', 'keypoints' => 'keyPoints', 'keysplines' => 'keySplines', 'keytimes' => 'keyTimes', 'lengthadjust' => 'lengthAdjust', 'limitingconeangle' => 'limitingConeAngle', 'markerheight' => 'markerHeight', 'markerunits' => 'markerUnits', 'markerwidth' => 'markerWidth', 'maskcontentunits' => 'maskContentUnits', 'maskunits' => 'maskUnits', 'numoctaves' => 'numOctaves', 'pathlength' => 'pathLength', 'patterncontentunits' => 'patternContentUnits', 'patterntransform' => 'patternTransform', 'patternunits' => 'patternUnits', 'pointsatx' => 'pointsAtX', 'pointsaty' => 'pointsAtY', 'pointsatz' => 'pointsAtZ', 'preservealpha' => 'preserveAlpha', 'preserveaspectratio' => 'preserveAspectRatio', 'primitiveunits' => 'primitiveUnits', 'refx' => 'refX', 'refy' => 'refY', 'repeatcount' => 'repeatCount', 'repeatdur' => 'repeatDur', 'requiredextensions' => 'requiredExtensions', 'requiredfeatures' => 'requiredFeatures', 'specularconstant' => 'specularConstant', 'specularexponent' => 'specularExponent', 'spreadmethod' => 'spreadMethod', 'startoffset' => 'startOffset', 'stddeviation' => 'stdDeviation', 'stitchtiles' => 'stitchTiles', 'surfacescale' => 'surfaceScale', 'systemlanguage' => 'systemLanguage', 'tablevalues' => 'tableValues', 'targetx' => 'targetX', 'targety' => 'targetY', 'textlength' => 'textLength', 'viewbox' => 'viewBox', 'viewtarget' => 'viewTarget', 'xchannelselector' => 'xChannelSelector', 'ychannelselector' => 'yChannelSelector', 'zoomandpan' => 'zoomAndPan' );

		const BREAKOUT = array( 'b', 'big', 'blockquote', 'body', 'br', 'center', 'code', 'dd', 'div', 'dl', 'dt', 'em', 'embed', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'head', 'hr', 'i', 'img', 'li', 'listing', 'menu', 'meta', 'nobr', 'ol', 'p', 'pre', 'ruby', 's', 'small', 'span', 'strong', 'strike', 'sub', 'sup', 'table', 'tt', 'u', 'ul', 'var' );

		/**
		 * Input string.
		 *
		 * @var string
		 */
		private $s = '';

		/**
		 * Input length.
		 *
		 * @var int
		 */
		private $len = 0;

		/**
		 * Read position.
		 *
		 * @var int
		 */
		private $pos = 0;

		/**
		 * Document node.
		 *
		 * @var Wdkit_Generator_Gutenberg_Node
		 */
		private $doc;

		/**
		 * Html element.
		 *
		 * @var Wdkit_Generator_Gutenberg_Node|null
		 */
		private $html_el = null;

		/**
		 * Head element.
		 *
		 * @var Wdkit_Generator_Gutenberg_Node|null
		 */
		private $head_el = null;

		/**
		 * Body element.
		 *
		 * @var Wdkit_Generator_Gutenberg_Node|null
		 */
		private $body_el = null;

		/**
		 * Form element pointer.
		 *
		 * @var Wdkit_Generator_Gutenberg_Node|null
		 */
		private $form_el = null;

		/**
		 * Stack of open elements.
		 *
		 * @var Wdkit_Generator_Gutenberg_Node[]
		 */
		private $stack = array();

		/**
		 * Active formatting elements (null = marker).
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
		 * Original insertion mode (text mode / table text).
		 *
		 * @var string
		 */
		private $orig_mode = '';

		/**
		 * Quirks mode flag.
		 *
		 * @var bool
		 */
		private $quirks = true;

		/**
		 * Foster parenting flag.
		 *
		 * @var bool
		 */
		private $foster = false;

		/**
		 * Skip a leading newline (pre, listing, textarea).
		 *
		 * @var bool
		 */
		private $skip_nl = false;

		/**
		 * Pending table character tokens.
		 *
		 * @var string
		 */
		private $table_text = '';

		/**
		 * Parse a full document like DOMParser.parseFromString( str, 'text/html' ).
		 *
		 * @param string $html Markup.
		 * @return Wdkit_Generator_Gutenberg_Node Document node.
		 */
		public static function parse( $html ) {
			$parser = new self();
			return $parser->run( (string) $html );
		}

		/**
		 * The head element of a parsed document.
		 *
		 * @param Wdkit_Generator_Gutenberg_Node $doc Document.
		 * @return Wdkit_Generator_Gutenberg_Node
		 */
		public static function head( $doc ) {
			return self::find_child( self::find_child( $doc, 'html' ), 'head' );
		}

		/**
		 * The body element of a parsed document.
		 *
		 * @param Wdkit_Generator_Gutenberg_Node $doc Document.
		 * @return Wdkit_Generator_Gutenberg_Node
		 */
		public static function body( $doc ) {
			return self::find_child( self::find_child( $doc, 'html' ), 'body' );
		}

		/**
		 * First element child with a name.
		 *
		 * @param Wdkit_Generator_Gutenberg_Node|null $node Parent.
		 * @param string                              $name Name.
		 * @return Wdkit_Generator_Gutenberg_Node
		 */
		private static function find_child( $node, $name ) {
			if ( $node ) {
				foreach ( $node->children as $child ) {
					if ( 1 === $child->type && $name === $child->name && 'html' === $child->ns ) {
						return $child;
					}
				}
			}
			return new Wdkit_Generator_Gutenberg_Node( 1, $name );
		}

		/**
		 * Elements carrying an attribute, in document order: querySelectorAll( '[name]' ).
		 *
		 * @param Wdkit_Generator_Gutenberg_Node $root Root (not matched itself).
		 * @param string                         $attr Attribute name.
		 * @return Wdkit_Generator_Gutenberg_Node[]
		 */
		public static function query_attr( $root, $attr ) {
			$attr = strtolower( $attr );
			$out  = array();
			self::query_walk( $root, $attr, $out );
			return $out;
		}

		/**
		 * Elements with a local name, in document order: querySelectorAll( 'a' ).
		 *
		 * @param Wdkit_Generator_Gutenberg_Node $root Root.
		 * @param string                         $tag  Tag name.
		 * @return Wdkit_Generator_Gutenberg_Node[]
		 */
		public static function query_tag( $root, $tag ) {
			$out = array();
			self::tag_walk( $root, $tag, $out );
			return $out;
		}

		/**
		 * Recursive helper for query_tag().
		 *
		 * @param Wdkit_Generator_Gutenberg_Node $node Node.
		 * @param string                         $tag  Tag.
		 * @param array                          $out  Matches.
		 */
		private static function tag_walk( $node, $tag, &$out ) {
			foreach ( $node->children as $child ) {
				if ( 1 !== $child->type ) {
					continue;
				}
				if ( $child->name === $tag ) {
					$out[] = $child;
				}
				if ( ! ( 'template' === $child->name && 'html' === $child->ns ) ) {
					self::tag_walk( $child, $tag, $out );
				}
			}
		}

		/**
		 * Recursive helper for query_attr().
		 *
		 * @param Wdkit_Generator_Gutenberg_Node $node Node.
		 * @param string                         $attr Attribute.
		 * @param array                          $out  Matches.
		 */
		private static function query_walk( $node, $attr, &$out ) {
			foreach ( $node->children as $child ) {
				if ( 1 !== $child->type ) {
					continue;
				}
				foreach ( $child->attrs as $a ) {
					$name = ( 'html' === $child->ns ) ? $a[0] : strtolower( $a[0] );
					if ( $name === $attr || ( 'html' !== $child->ns && $a[0] === $attr ) ) {
						$out[] = $child;
						break;
					}
				}
				if ( ! ( 'template' === $child->name && 'html' === $child->ns ) ) {
					self::query_walk( $child, $attr, $out );
				}
			}
		}

		/**
		 * Serialize the children of a node (innerHTML).
		 *
		 * @param Wdkit_Generator_Gutenberg_Node $node Node.
		 * @return string
		 */
		public static function inner_html( $node ) {
			$out = '';
			foreach ( $node->children as $child ) {
				$out .= self::outer_html( $child, $node );
			}
			return $out;
		}

		/**
		 * Serialize a node (outerHTML).
		 *
		 * @param Wdkit_Generator_Gutenberg_Node      $node   Node.
		 * @param Wdkit_Generator_Gutenberg_Node|null $parent Parent used for raw-text detection.
		 * @return string
		 */
		public static function outer_html( $node, $parent = null ) {
			if ( null === $parent ) {
				$parent = $node->parent;
			}
			if ( 3 === $node->type ) {
				if ( $parent && 'html' === $parent->ns && in_array( $parent->name, self::RAW_TEXT_PARENTS, true ) ) {
					return $node->data;
				}
				return str_replace( array( '&', "\xC2\xA0", '<', '>' ), array( '&amp;', '&nbsp;', '&lt;', '&gt;' ), $node->data );
			}
			if ( 8 === $node->type ) {
				return '<!--' . $node->data . '-->';
			}
			if ( 10 === $node->type ) {
				return '<!DOCTYPE ' . $node->name . '>';
			}
			if ( 1 !== $node->type ) {
				return self::inner_html( $node );
			}
			$out = '<' . $node->name;
			foreach ( $node->attrs as $a ) {
				$out .= ' ' . $a[0] . '="' . str_replace( array( '&', "\xC2\xA0", '"', '<', '>' ), array( '&amp;', '&nbsp;', '&quot;', '&lt;', '&gt;' ), $a[1] ) . '"';
			}
			$out .= '>';
			if ( 'html' === $node->ns && in_array( $node->name, self::VOID_ELEMENTS, true ) ) {
				return $out;
			}
			return $out . self::inner_html( $node ) . '</' . $node->name . '>';
		}

		/**
		 * Run the parser.
		 *
		 * @param string $html Markup.
		 * @return Wdkit_Generator_Gutenberg_Node
		 */
		private function run( $html ) {
			$html      = str_replace( array( "\r\n", "\r" ), "\n", $html );
			$this->s   = $html;
			$this->len = strlen( $html );
			$this->doc = new Wdkit_Generator_Gutenberg_Node( 9, '#document' );
			$this->tokenize();
			$this->process( array( 'type' => 'eof' ) );
			return $this->doc;
		}

		/* ------------------------------------------------------------------ Tokenizer */

		/**
		 * Tokenize the whole input and feed the tree builder.
		 */
		private function tokenize() {
			$s   = $this->s;
			$len = $this->len;
			while ( $this->pos < $len ) {
				$lt = strpos( $s, '<', $this->pos );
				$end = ( false === $lt ) ? $len : $lt;
				if ( $end > $this->pos ) {
					$this->emit_text( $this->decode_refs( substr( $s, $this->pos, $end - $this->pos ), false ) );
					$this->pos = $end;
				}
				if ( false === $lt ) {
					break;
				}
				$this->tag_open();
			}
		}

		/**
		 * Emit a character token run.
		 *
		 * @param string $text Text.
		 */
		private function emit_text( $text ) {
			if ( '' === $text ) {
				return;
			}
			$text = str_replace( "\0", '', $text );
			if ( '' !== $text ) {
				$this->process(
					array(
						'type' => 'chars',
						'data' => $text,
					)
				);
			}
		}

		/**
		 * Handle "<" at the current position.
		 */
		private function tag_open() {
			$s   = $this->s;
			$pos = $this->pos;
			$c   = isset( $s[ $pos + 1 ] ) ? $s[ $pos + 1 ] : '';
			if ( '!' === $c ) {
				$this->markup_declaration();
				return;
			}
			if ( '/' === $c ) {
				$c2 = isset( $s[ $pos + 2 ] ) ? $s[ $pos + 2 ] : '';
				if ( ctype_alpha( $c2 ) ) {
					$this->pos = $pos + 2;
					$this->read_tag( true );
					return;
				}
				if ( '>' === $c2 ) {
					$this->pos = $pos + 3;
					return;
				}
				if ( '' === $c2 ) {
					$this->emit_text( '</' );
					$this->pos = $this->len;
					return;
				}
				$this->pos = $pos + 2;
				$this->bogus_comment();
				return;
			}
			if ( '' !== $c && ctype_alpha( $c ) ) {
				$this->pos = $pos + 1;
				$this->read_tag( false );
				return;
			}
			if ( '?' === $c ) {
				$this->pos = $pos + 1;
				$this->bogus_comment();
				return;
			}
			$this->emit_text( '<' );
			$this->pos = $pos + 1;
		}

		/**
		 * Bogus comment until ">".
		 */
		private function bogus_comment() {
			$gt = strpos( $this->s, '>', $this->pos );
			if ( false === $gt ) {
				$data      = substr( $this->s, $this->pos );
				$this->pos = $this->len;
			} else {
				$data      = substr( $this->s, $this->pos, $gt - $this->pos );
				$this->pos = $gt + 1;
			}
			$this->process(
				array(
					'type' => 'comment',
					'data' => str_replace( "\0", "\xEF\xBF\xBD", $data ),
				)
			);
		}

		/**
		 * "<!" handling: comments, doctype, CDATA.
		 */
		private function markup_declaration() {
			$s   = $this->s;
			$pos = $this->pos + 2;
			if ( '--' === substr( $s, $pos, 2 ) ) {
				$start = $pos + 2;
				if ( '>' === substr( $s, $start, 1 ) ) {
					$this->pos = $start + 1;
					$this->process(
						array(
							'type' => 'comment',
							'data' => '',
						)
					);
					return;
				}
				if ( '->' === substr( $s, $start, 2 ) ) {
					$this->pos = $start + 2;
					$this->process(
						array(
							'type' => 'comment',
							'data' => '',
						)
					);
					return;
				}
				$i = $start;
				while ( true ) {
					$dd = strpos( $s, '--', $i );
					if ( false === $dd ) {
						$data      = substr( $s, $start );
						$this->pos = $this->len;
						break;
					}
					if ( '>' === substr( $s, $dd + 2, 1 ) ) {
						$data      = substr( $s, $start, $dd - $start );
						$this->pos = $dd + 3;
						break;
					}
					if ( '!>' === substr( $s, $dd + 2, 2 ) ) {
						$data      = substr( $s, $start, $dd - $start );
						$this->pos = $dd + 4;
						break;
					}
					$i = $dd + 1;
				}
				$this->process(
					array(
						'type' => 'comment',
						'data' => str_replace( "\0", "\xEF\xBF\xBD", $data ),
					)
				);
				return;
			}
			if ( 0 === strcasecmp( substr( $s, $pos, 7 ), 'doctype' ) ) {
				$gt = strpos( $s, '>', $pos );
				$raw = ( false === $gt ) ? substr( $s, $pos + 7 ) : substr( $s, $pos + 7, $gt - $pos - 7 );
				$this->pos = ( false === $gt ) ? $this->len : $gt + 1;
				$parts = preg_split( '/[\t\n\f ]+/', trim( $raw, "\t\n\f " ) );
				$this->process(
					array(
						'type'  => 'doctype',
						'name'  => strtolower( isset( $parts[0] ) ? $parts[0] : '' ),
						'extra' => count( $parts ) > 1,
					)
				);
				return;
			}
			if ( '[CDATA[' === substr( $s, $pos, 7 ) ) {
				$cur = $this->adjusted_current();
				if ( $cur && 'html' !== $cur->ns ) {
					$end = strpos( $s, ']]>', $pos + 7 );
					if ( false === $end ) {
						$data      = substr( $s, $pos + 7 );
						$this->pos = $this->len;
					} else {
						$data      = substr( $s, $pos + 7, $end - $pos - 7 );
						$this->pos = $end + 3;
					}
					$this->emit_text( $data );
					return;
				}
			}
			$this->pos = $pos;
			$this->bogus_comment();
		}

		/**
		 * Read a start or end tag starting at the tag name.
		 *
		 * @param bool $is_end End tag.
		 * @param bool $emit   Feed the token to the tree builder.
		 */
		private function read_tag( $is_end, $emit = true ) {
			$s    = $this->s;
			$len  = $this->len;
			$pos  = $this->pos;
			$n    = strcspn( $s, "\t\n\f />", $pos );
			$name = strtolower( substr( $s, $pos, $n ) );
			$name = str_replace( "\0", "\xEF\xBF\xBD", $name );
			$pos += $n;
			$attrs        = array();
			$seen         = array();
			$self_closing = false;
			while ( true ) {
				$pos += strspn( $s, "\t\n\f ", $pos );
				if ( $pos >= $len ) {
					// EOF in tag: the token is dropped.
					$this->pos = $len;
					return;
				}
				$c = $s[ $pos ];
				if ( '>' === $c ) {
					++$pos;
					break;
				}
				if ( '/' === $c ) {
					if ( '>' === substr( $s, $pos + 1, 1 ) ) {
						$self_closing = true;
						$pos         += 2;
						break;
					}
					++$pos;
					continue;
				}
				// Attribute name (a leading "=" is part of the name).
				$start = $pos;
				if ( '=' === $c ) {
					++$pos;
				}
				$pos  += strcspn( $s, "\t\n\f />=", $pos );
				$aname = strtolower( str_replace( "\0", "\xEF\xBF\xBD", substr( $s, $start, $pos - $start ) ) );
				$value = '';
				$ws    = strspn( $s, "\t\n\f ", $pos );
				if ( '=' === substr( $s, $pos + $ws, 1 ) ) {
					$pos += $ws + 1;
					$pos += strspn( $s, "\t\n\f ", $pos );
					$q    = substr( $s, $pos, 1 );
					if ( '"' === $q || "'" === $q ) {
						$close = strpos( $s, $q, $pos + 1 );
						if ( false === $close ) {
							$this->pos = $len;
							return;
						}
						$value = substr( $s, $pos + 1, $close - $pos - 1 );
						$pos   = $close + 1;
					} elseif ( '>' === $q ) {
						$value = '';
					} else {
						$vn    = strcspn( $s, "\t\n\f >", $pos );
						$value = substr( $s, $pos, $vn );
						$pos  += $vn;
					}
					$value = str_replace( "\0", "\xEF\xBF\xBD", $this->decode_refs( $value, true ) );
				}
				if ( ! isset( $seen[ $aname ] ) ) {
					$seen[ $aname ] = true;
					$attrs[]        = array( $aname, $value );
				}
			}
			$this->pos = $pos;
			if ( ! $emit ) {
				return;
			}
			$token = array(
				'type'  => $is_end ? 'end' : 'start',
				'name'  => $name,
				'attrs' => $attrs,
				'self'  => $self_closing,
			);
			$this->process( $token );
		}

		/**
		 * Switch the tokenizer to RAWTEXT / RCDATA / script / plaintext for the element just inserted.
		 *
		 * @param string $name  Element name.
		 * @param bool   $rcdata Decode character references.
		 */
		private function raw_text( $name, $rcdata ) {
			$s   = $this->s;
			$len = $this->len;
			$pos = $this->pos;
			$end = $len;
			$after = $len;
			if ( 'plaintext' !== $name ) {
				$search = $pos;
				$nlen   = strlen( $name );
				while ( true ) {
					$i = stripos( $s, '</' . $name, $search );
					if ( false === $i ) {
						break;
					}
					$c = substr( $s, $i + 2 + $nlen, 1 );
					if ( "\t" === $c || "\n" === $c || "\f" === $c || ' ' === $c || '/' === $c || '>' === $c ) {
						$end = $i;
						break;
					}
					$search = $i + 2;
				}
			}
			$text = substr( $s, $pos, $end - $pos );
			if ( $this->skip_nl ) {
				$this->skip_nl = false;
				if ( "\n" === substr( $text, 0, 1 ) ) {
					$text = substr( $text, 1 );
				}
			}
			if ( $rcdata ) {
				$text = $this->decode_refs( $text, false );
			}
			$text = str_replace( "\0", "\xEF\xBF\xBD", $text );
			if ( '' !== $text ) {
				$this->insert_text( $text );
			}
			$this->pos = $end;
			if ( $end < $len ) {
				// Consume the end tag ("text" insertion mode: any end tag pops the element).
				$this->pos = $end + 2;
				$this->read_tag( true, false );
			} else {
				$this->pos = $after;
			}
			array_pop( $this->stack );
		}

		/**
		 * Decode character references.
		 *
		 * @param string $text Raw text.
		 * @param bool   $attr In an attribute value.
		 * @return string
		 */
		private function decode_refs( $text, $attr ) {
			if ( false === strpos( $text, '&' ) ) {
				return $text;
			}
			$out = '';
			$len = strlen( $text );
			$i   = 0;
			while ( $i < $len ) {
				$amp = strpos( $text, '&', $i );
				if ( false === $amp ) {
					$out .= substr( $text, $i );
					break;
				}
				$out .= substr( $text, $i, $amp - $i );
				$i    = $amp + 1;
				if ( '#' === substr( $text, $i, 1 ) ) {
					$hex = ( 'x' === strtolower( substr( $text, $i + 1, 1 ) ) );
					$j   = $i + ( $hex ? 2 : 1 );
					$dn  = $hex ? strspn( $text, '0123456789abcdefABCDEF', $j ) : strspn( $text, '0123456789', $j );
					if ( 0 === $dn ) {
						$out .= '&';
						continue;
					}
					$digits = substr( $text, $j, $dn );
					$j     += $dn;
					if ( ';' === substr( $text, $j, 1 ) ) {
						++$j;
					}
					$digits = ltrim( $digits, '0' );
					if ( strlen( $digits ) > 8 ) {
						$cp = 0x110000;
					} else {
						$cp = ( '' === $digits ) ? 0 : ( $hex ? hexdec( $digits ) : (int) $digits );
					}
					$out .= self::code_point( $cp );
					$i    = $j;
					continue;
				}
				$an = strspn( $text, 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789', $i );
				if ( 0 === $an ) {
					$out .= '&';
					continue;
				}
				$run = substr( $text, $i, $an );
				if ( ';' === substr( $text, $i + $an, 1 ) ) {
					$dec = html_entity_decode( '&' . $run . ';', ENT_QUOTES | ENT_HTML5, 'UTF-8' );
					if ( '&' . $run . ';' !== $dec ) {
						$out .= $dec;
						$i   += $an + 1;
						continue;
					}
				}
				// Longest legacy (no semicolon) entity that prefixes the run.
				$best = '';
				foreach ( self::LEGACY_ENTITIES as $legacy ) {
					if ( strlen( $legacy ) > strlen( $best ) && 0 === strncmp( $run, $legacy, strlen( $legacy ) ) ) {
						$best = $legacy;
					}
				}
				if ( '' === $best ) {
					$out .= '&';
					continue;
				}
				$next = substr( $text, $i + strlen( $best ), 1 );
				if ( $attr && ( '=' === $next || ( '' !== $next && ctype_alnum( $next ) ) ) ) {
					$out .= '&';
					continue;
				}
				$out .= html_entity_decode( '&' . $best . ';', ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$i   += strlen( $best );
			}
			return $out;
		}

		/**
		 * UTF-8 for a numeric character reference.
		 *
		 * @param int $cp Code point.
		 * @return string
		 */
		private static function code_point( $cp ) {
			if ( isset( self::WIN1252[ $cp ] ) ) {
				$cp = self::WIN1252[ $cp ];
			}
			if ( 0 === $cp || $cp > 0x10FFFF || ( $cp >= 0xD800 && $cp <= 0xDFFF ) ) {
				$cp = 0xFFFD;
			}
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

		/* ------------------------------------------------------------------ Tree helpers */

		/**
		 * Current node.
		 *
		 * @return Wdkit_Generator_Gutenberg_Node|null
		 */
		private function current() {
			return empty( $this->stack ) ? null : $this->stack[ count( $this->stack ) - 1 ];
		}

		/**
		 * Adjusted current node (no fragment parsing here, so the current node).
		 *
		 * @return Wdkit_Generator_Gutenberg_Node|null
		 */
		private function adjusted_current() {
			return $this->current();
		}

		/**
		 * Is the node an HTML element with one of the names.
		 *
		 * @param Wdkit_Generator_Gutenberg_Node|null $node  Node.
		 * @param array|string                        $names Names.
		 * @return bool
		 */
		private static function is( $node, $names ) {
			if ( ! $node || 1 !== $node->type || 'html' !== $node->ns ) {
				return false;
			}
			return is_array( $names ) ? in_array( $node->name, $names, true ) : $node->name === $names;
		}

		/**
		 * Special element check.
		 *
		 * @param Wdkit_Generator_Gutenberg_Node $node Node.
		 * @return bool
		 */
		private static function is_special( $node ) {
			if ( 'html' === $node->ns ) {
				return in_array( $node->name, self::SPECIAL, true );
			}
			if ( 'math' === $node->ns ) {
				return in_array( $node->name, array( 'mi', 'mo', 'mn', 'ms', 'mtext', 'annotation-xml' ), true );
			}
			return in_array( $node->name, array( 'foreignObject', 'desc', 'title' ), true );
		}

		/**
		 * Append a child.
		 *
		 * @param Wdkit_Generator_Gutenberg_Node $parent Parent.
		 * @param Wdkit_Generator_Gutenberg_Node $child  Child.
		 * @param Wdkit_Generator_Gutenberg_Node $before Insert before this node.
		 */
		private static function append( $parent, $child, $before = null ) {
			$child->parent = $parent;
			if ( null === $before ) {
				$parent->children[] = $child;
				return;
			}
			$idx = array_search( $before, $parent->children, true );
			array_splice( $parent->children, false === $idx ? count( $parent->children ) : $idx, 0, array( $child ) );
		}

		/**
		 * Remove a node from its parent.
		 *
		 * @param Wdkit_Generator_Gutenberg_Node $node Node.
		 */
		private static function detach( $node ) {
			if ( $node->parent ) {
				$idx = array_search( $node, $node->parent->children, true );
				if ( false !== $idx ) {
					array_splice( $node->parent->children, $idx, 1 );
				}
				$node->parent = null;
			}
		}

		/**
		 * Appropriate place for inserting a node: array( parent, before ).
		 *
		 * @param Wdkit_Generator_Gutenberg_Node|null $override Target override.
		 * @return array
		 */
		private function insertion_place( $override = null ) {
			$target = $override ? $override : $this->current();
			if ( $this->foster && self::is( $target, array( 'table', 'tbody', 'tfoot', 'thead', 'tr' ) ) ) {
				$last_table = null;
				$idx        = -1;
				for ( $i = count( $this->stack ) - 1; $i >= 0; $i-- ) {
					if ( self::is( $this->stack[ $i ], 'table' ) ) {
						$last_table = $this->stack[ $i ];
						$idx        = $i;
						break;
					}
				}
				if ( ! $last_table ) {
					return array( $this->stack[0], null );
				}
				if ( $last_table->parent ) {
					return array( $last_table->parent, $last_table );
				}
				return array( $this->stack[ $idx - 1 ], null );
			}
			return array( $target, null );
		}

		/**
		 * Insert characters at the appropriate place.
		 *
		 * @param string $text Text.
		 */
		private function insert_text( $text ) {
			list( $parent, $before ) = $this->insertion_place();
			if ( 9 === $parent->type ) {
				return;
			}
			if ( null === $before ) {
				$last = end( $parent->children );
			} else {
				$idx  = array_search( $before, $parent->children, true );
				$last = ( $idx > 0 ) ? $parent->children[ $idx - 1 ] : false;
			}
			if ( $last && 3 === $last->type ) {
				$last->data .= $text;
				return;
			}
			$node       = new Wdkit_Generator_Gutenberg_Node( 3, '#text' );
			$node->data = $text;
			self::append( $parent, $node, $before );
		}

		/**
		 * Insert a comment.
		 *
		 * @param string                              $data   Comment text.
		 * @param Wdkit_Generator_Gutenberg_Node|null $parent Explicit parent.
		 */
		private function insert_comment( $data, $parent = null ) {
			$node       = new Wdkit_Generator_Gutenberg_Node( 8, '#comment' );
			$node->data = $data;
			if ( $parent ) {
				self::append( $parent, $node );
				return;
			}
			list( $p, $before ) = $this->insertion_place();
			self::append( $p, $node, $before );
		}

		/**
		 * Create and insert an element for a token, pushing it on the stack.
		 *
		 * @param array  $token Start tag token.
		 * @param string $ns    Namespace.
		 * @return Wdkit_Generator_Gutenberg_Node
		 */
		private function insert_element( $token, $ns = 'html' ) {
			$el        = new Wdkit_Generator_Gutenberg_Node( 1, $token['name'], $ns );
			$el->attrs = $token['attrs'];
			list( $parent, $before ) = $this->insertion_place();
			self::append( $parent, $el, $before );
			$this->stack[] = $el;
			return $el;
		}

		/**
		 * Insert an element and pop it straight away.
		 *
		 * @param array $token Token.
		 */
		private function insert_void( $token ) {
			$this->insert_element( $token );
			array_pop( $this->stack );
		}

		/**
		 * Element in a scope.
		 *
		 * @param string|array $names Target names.
		 * @param string       $scope default|list|button|table|select.
		 * @return bool
		 */
		private function in_scope( $names, $scope = 'default' ) {
			$names = (array) $names;
			for ( $i = count( $this->stack ) - 1; $i >= 0; $i-- ) {
				$node = $this->stack[ $i ];
				if ( 'html' === $node->ns && in_array( $node->name, $names, true ) ) {
					return true;
				}
				if ( 'select' === $scope ) {
					if ( ! self::is( $node, array( 'optgroup', 'option' ) ) ) {
						return false;
					}
					continue;
				}
				if ( 'table' === $scope ) {
					if ( self::is( $node, array( 'html', 'table', 'template' ) ) ) {
						return false;
					}
					continue;
				}
				$boundary = array( 'applet', 'caption', 'html', 'table', 'td', 'th', 'marquee', 'object', 'template' );
				if ( 'list' === $scope ) {
					$boundary[] = 'ol';
					$boundary[] = 'ul';
				}
				if ( 'button' === $scope ) {
					$boundary[] = 'button';
				}
				if ( self::is( $node, $boundary ) ) {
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
		 * Generate implied end tags.
		 *
		 * @param string $except Tag to leave open.
		 * @param bool   $thorough Thoroughly (adds caption, colgroup, tbody, td, ...).
		 */
		private function implied_end( $except = '', $thorough = false ) {
			$list = self::IMPLIED_END;
			if ( $thorough ) {
				$list = array_merge( $list, array( 'caption', 'colgroup', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr' ) );
			}
			while ( true ) {
				$cur = $this->current();
				if ( $cur && self::is( $cur, $list ) && $cur->name !== $except ) {
					array_pop( $this->stack );
					continue;
				}
				break;
			}
		}

		/**
		 * Pop until an HTML element with one of the names has been popped.
		 *
		 * @param string|array $names Names.
		 */
		private function pop_until( $names ) {
			while ( ! empty( $this->stack ) ) {
				$node = array_pop( $this->stack );
				if ( self::is( $node, $names ) ) {
					return;
				}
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
		 * Push onto the list of active formatting elements (Noah's Ark clause).
		 *
		 * @param Wdkit_Generator_Gutenberg_Node $el Element.
		 */
		private function push_afe( $el ) {
			$count = 0;
			for ( $i = count( $this->afe ) - 1; $i >= 0; $i-- ) {
				$e = $this->afe[ $i ];
				if ( null === $e ) {
					break;
				}
				if ( $e->name === $el->name && $e->ns === $el->ns && self::same_attrs( $e, $el ) ) {
					++$count;
					if ( $count >= 3 ) {
						array_splice( $this->afe, $i, 1 );
						break;
					}
				}
			}
			$this->afe[] = $el;
		}

		/**
		 * Same attribute set.
		 *
		 * @param Wdkit_Generator_Gutenberg_Node $a A.
		 * @param Wdkit_Generator_Gutenberg_Node $b B.
		 * @return bool
		 */
		private static function same_attrs( $a, $b ) {
			if ( count( $a->attrs ) !== count( $b->attrs ) ) {
				return false;
			}
			foreach ( $a->attrs as $attr ) {
				if ( $b->get_attr( $attr[0] ) !== $attr[1] ) {
					return false;
				}
			}
			return true;
		}

		/**
		 * Reconstruct the active formatting elements.
		 */
		private function reconstruct_afe() {
			$n = count( $this->afe );
			if ( 0 === $n ) {
				return;
			}
			$entry = $this->afe[ $n - 1 ];
			if ( null === $entry || in_array( $entry, $this->stack, true ) ) {
				return;
			}
			$i = $n - 1;
			while ( $i > 0 ) {
				$prev = $this->afe[ $i - 1 ];
				if ( null === $prev || in_array( $prev, $this->stack, true ) ) {
					break;
				}
				--$i;
			}
			for ( ; $i < $n; $i++ ) {
				$old              = $this->afe[ $i ];
				$el               = $this->insert_element(
					array(
						'name'  => $old->name,
						'attrs' => $old->attrs,
					),
					$old->ns
				);
				$this->afe[ $i ] = $el;
			}
		}

		/**
		 * Clear the active formatting elements up to the last marker.
		 */
		private function clear_afe_to_marker() {
			while ( ! empty( $this->afe ) ) {
				$e = array_pop( $this->afe );
				if ( null === $e ) {
					break;
				}
			}
		}

		/**
		 * Adoption agency algorithm.
		 *
		 * @param array $token End tag token (or start tag "a"/"nobr").
		 * @return bool False when "any other end tag" handling should run.
		 */
		private function adoption_agency( $token ) {
			$subject = $token['name'];
			$cur     = $this->current();
			if ( self::is( $cur, $subject ) && ! in_array( $cur, $this->afe, true ) ) {
				array_pop( $this->stack );
				return true;
			}
			for ( $outer = 0; $outer < 8; $outer++ ) {
				$fe     = null;
				$fe_idx = -1;
				for ( $i = count( $this->afe ) - 1; $i >= 0; $i-- ) {
					$e = $this->afe[ $i ];
					if ( null === $e ) {
						break;
					}
					if ( self::is( $e, $subject ) ) {
						$fe     = $e;
						$fe_idx = $i;
						break;
					}
				}
				if ( ! $fe ) {
					return false;
				}
				$stack_idx = array_search( $fe, $this->stack, true );
				if ( false === $stack_idx ) {
					array_splice( $this->afe, $fe_idx, 1 );
					return true;
				}
				if ( ! $this->in_scope( $fe->name ) ) {
					return true;
				}
				$furthest     = null;
				$furthest_idx = -1;
				for ( $i = $stack_idx + 1; $i < count( $this->stack ); $i++ ) {
					if ( self::is_special( $this->stack[ $i ] ) ) {
						$furthest     = $this->stack[ $i ];
						$furthest_idx = $i;
						break;
					}
				}
				if ( ! $furthest ) {
					while ( count( $this->stack ) > $stack_idx ) {
						array_pop( $this->stack );
					}
					array_splice( $this->afe, $fe_idx, 1 );
					return true;
				}
				$common   = $this->stack[ $stack_idx - 1 ];
				$bookmark = $fe_idx;
				$node     = $furthest;
				$last     = $furthest;
				$node_idx = $furthest_idx;
				$inner    = 0;
				while ( true ) {
					++$inner;
					--$node_idx;
					$node = $this->stack[ $node_idx ];
					if ( $node === $fe ) {
						break;
					}
					$afe_idx = array_search( $node, $this->afe, true );
					if ( $inner > 3 && false !== $afe_idx ) {
						array_splice( $this->afe, $afe_idx, 1 );
						if ( $afe_idx < $bookmark ) {
							--$bookmark;
						}
						$afe_idx = false;
					}
					if ( false === $afe_idx ) {
						array_splice( $this->stack, $node_idx, 1 );
						continue;
					}
					$new                    = new Wdkit_Generator_Gutenberg_Node( 1, $node->name, $node->ns );
					$new->attrs             = $node->attrs;
					$this->afe[ $afe_idx ]  = $new;
					$this->stack[ $node_idx ] = $new;
					$node                   = $new;
					if ( $last === $furthest ) {
						$bookmark = $afe_idx + 1;
					}
					self::detach( $last );
					self::append( $node, $last );
					$last = $node;
				}
				self::detach( $last );
				if ( self::is( $common, array( 'table', 'tbody', 'tfoot', 'thead', 'tr' ) ) ) {
					$this->foster = true;
					list( $p, $before ) = $this->insertion_place( $common );
					$this->foster = false;
					self::append( $p, $last, $before );
				} else {
					self::append( $common, $last );
				}
				$new        = new Wdkit_Generator_Gutenberg_Node( 1, $fe->name, $fe->ns );
				$new->attrs = $fe->attrs;
				foreach ( $furthest->children as $child ) {
					$child->parent = $new;
				}
				$new->children      = $furthest->children;
				$furthest->children = array();
				self::append( $furthest, $new );
				$fe_idx = array_search( $fe, $this->afe, true );
				array_splice( $this->afe, $fe_idx, 1 );
				if ( $fe_idx < $bookmark ) {
					--$bookmark;
				}
				array_splice( $this->afe, min( $bookmark, count( $this->afe ) ), 0, array( $new ) );
				$sidx = array_search( $fe, $this->stack, true );
				array_splice( $this->stack, $sidx, 1 );
				$fidx = array_search( $furthest, $this->stack, true );
				array_splice( $this->stack, $fidx + 1, 0, array( $new ) );
			}
			return true;
		}

		/**
		 * Reset the insertion mode appropriately.
		 */
		private function reset_mode() {
			for ( $i = count( $this->stack ) - 1; $i >= 0; $i-- ) {
				$node = $this->stack[ $i ];
				$last = ( 0 === $i );
				if ( 'html' !== $node->ns ) {
					if ( $last ) {
						$this->mode = 'in_body';
						return;
					}
					continue;
				}
				switch ( $node->name ) {
					case 'td':
					case 'th':
						if ( ! $last ) {
							$this->mode = 'in_cell';
							return;
						}
						break;
					case 'tr':
						$this->mode = 'in_row';
						return;
					case 'tbody':
					case 'thead':
					case 'tfoot':
						$this->mode = 'in_table_body';
						return;
					case 'caption':
						$this->mode = 'in_caption';
						return;
					case 'colgroup':
						$this->mode = 'in_column_group';
						return;
					case 'table':
						$this->mode = 'in_table';
						return;
					case 'head':
						if ( ! $last ) {
							$this->mode = 'in_head';
							return;
						}
						break;
					case 'body':
						$this->mode = 'in_body';
						return;
					case 'html':
						$this->mode = $this->head_el ? 'after_head' : 'before_head';
						return;
				}
				if ( $last ) {
					$this->mode = 'in_body';
					return;
				}
			}
			$this->mode = 'in_body';
		}

		/* ------------------------------------------------------------------ Tree construction */

		/**
		 * Dispatch a token.
		 *
		 * @param array $token Token.
		 */
		private function process( $token ) {
			$cur = $this->adjusted_current();
			if ( $cur && 'html' !== $cur->ns && 'eof' !== $token['type'] && ! $this->html_content_allowed( $cur, $token ) ) {
				$this->foreign( $token );
				return;
			}
			$this->dispatch( $token );
		}

		/**
		 * Whether the token is handled by the HTML rules although the current node is foreign.
		 *
		 * @param Wdkit_Generator_Gutenberg_Node $cur   Current node.
		 * @param array                          $token Token.
		 * @return bool
		 */
		private function html_content_allowed( $cur, $token ) {
			$is_start = ( 'start' === $token['type'] );
			$is_chars = ( 'chars' === $token['type'] );
			if ( 'math' === $cur->ns && in_array( $cur->name, array( 'mi', 'mo', 'mn', 'ms', 'mtext' ), true ) ) {
				if ( $is_chars || ( $is_start && ! in_array( $token['name'], array( 'mglyph', 'malignmark' ), true ) ) ) {
					return true;
				}
			}
			if ( 'math' === $cur->ns && 'annotation-xml' === $cur->name && $is_start && 'svg' === $token['name'] ) {
				return true;
			}
			$html_ip = ( 'svg' === $cur->ns && in_array( $cur->name, array( 'foreignObject', 'desc', 'title' ), true ) );
			if ( 'math' === $cur->ns && 'annotation-xml' === $cur->name ) {
				$enc = strtolower( (string) $cur->get_attr( 'encoding' ) );
				if ( 'text/html' === $enc || 'application/xhtml+xml' === $enc ) {
					$html_ip = true;
				}
			}
			return $html_ip && ( $is_start || $is_chars );
		}

		/**
		 * Rules for parsing tokens in foreign content.
		 *
		 * @param array $token Token.
		 */
		private function foreign( $token ) {
			switch ( $token['type'] ) {
				case 'chars':
					$this->insert_text( $token['data'] );
					return;
				case 'comment':
					$this->insert_comment( $token['data'] );
					return;
				case 'doctype':
					return;
				case 'start':
					$name     = $token['name'];
					$breakout = in_array( $name, self::BREAKOUT, true );
					if ( 'font' === $name ) {
						foreach ( $token['attrs'] as $a ) {
							if ( in_array( $a[0], array( 'color', 'face', 'size' ), true ) ) {
								$breakout = true;
							}
						}
					}
					if ( $breakout ) {
						$this->pop_foreign();
						$this->dispatch( $token );
						return;
					}
					$this->insert_foreign( $token, $this->current()->ns );
					return;
				case 'end':
					if ( 'br' === $token['name'] || 'p' === $token['name'] ) {
						$this->pop_foreign();
						$this->dispatch( $token );
						return;
					}
					for ( $i = count( $this->stack ) - 1; $i >= 0; $i-- ) {
						$node = $this->stack[ $i ];
						if ( 0 === $i ) {
							return;
						}
						if ( strtolower( $node->name ) === $token['name'] ) {
							while ( count( $this->stack ) > $i ) {
								array_pop( $this->stack );
							}
							return;
						}
						if ( 'html' === $this->stack[ $i - 1 ]->ns ) {
							$this->dispatch( $token );
							return;
						}
					}
					return;
			}
		}

		/**
		 * Pop foreign elements until an HTML element or integration point is current.
		 */
		private function pop_foreign() {
			while ( true ) {
				$cur = $this->current();
				if ( ! $cur || 'html' === $cur->ns ) {
					return;
				}
				if ( 'math' === $cur->ns && in_array( $cur->name, array( 'mi', 'mo', 'mn', 'ms', 'mtext' ), true ) ) {
					return;
				}
				if ( 'svg' === $cur->ns && in_array( $cur->name, array( 'foreignObject', 'desc', 'title' ), true ) ) {
					return;
				}
				array_pop( $this->stack );
			}
		}

		/**
		 * Insert a foreign (svg/math) element.
		 *
		 * @param array  $token Token.
		 * @param string $ns    Namespace.
		 */
		private function insert_foreign( $token, $ns ) {
			if ( 'svg' === $ns ) {
				if ( isset( self::SVG_TAGS[ $token['name'] ] ) ) {
					$token['name'] = self::SVG_TAGS[ $token['name'] ];
				}
				foreach ( $token['attrs'] as $i => $a ) {
					if ( isset( self::SVG_ATTRS[ $a[0] ] ) ) {
						$token['attrs'][ $i ][0] = self::SVG_ATTRS[ $a[0] ];
					}
				}
			} elseif ( 'math' === $ns ) {
				foreach ( $token['attrs'] as $i => $a ) {
					if ( 'definitionurl' === $a[0] ) {
						$token['attrs'][ $i ][0] = 'definitionURL';
					}
				}
			}
			$this->insert_element( $token, $ns );
			if ( ! empty( $token['self'] ) ) {
				array_pop( $this->stack );
			}
		}

		/**
		 * Dispatch to the current insertion mode.
		 *
		 * @param array $token Token.
		 */
		private function dispatch( $token ) {
			switch ( $this->mode ) {
				case 'initial':
					$this->mode_initial( $token );
					return;
				case 'before_html':
					$this->mode_before_html( $token );
					return;
				case 'before_head':
					$this->mode_before_head( $token );
					return;
				case 'in_head':
					$this->mode_in_head( $token );
					return;
				case 'in_head_noscript':
					$this->mode_in_head_noscript( $token );
					return;
				case 'after_head':
					$this->mode_after_head( $token );
					return;
				case 'in_table':
					$this->mode_in_table( $token );
					return;
				case 'in_table_body':
					$this->mode_in_table_body( $token );
					return;
				case 'in_row':
					$this->mode_in_row( $token );
					return;
				case 'in_cell':
					$this->mode_in_cell( $token );
					return;
				case 'in_caption':
					$this->mode_in_caption( $token );
					return;
				case 'in_column_group':
					$this->mode_in_column_group( $token );
					return;
				case 'after_body':
				case 'after_after_body':
					$this->mode_after_body( $token );
					return;
				default:
					$this->mode_in_body( $token );
			}
		}

		/**
		 * Split leading whitespace from a chars token.
		 *
		 * @param array $token Token.
		 * @return array array( whitespace, rest )
		 */
		private static function split_ws( $token ) {
			$n = strspn( $token['data'], "\t\n\f\r " );
			return array( substr( $token['data'], 0, $n ), (string) substr( $token['data'], $n ) );
		}

		/**
		 * Initial mode.
		 *
		 * @param array $token Token.
		 */
		private function mode_initial( $token ) {
			if ( 'chars' === $token['type'] ) {
				list( , $rest ) = self::split_ws( $token );
				if ( '' === $rest ) {
					return;
				}
				$token['data'] = $rest;
			} elseif ( 'comment' === $token['type'] ) {
				$this->insert_comment( $token['data'], $this->doc );
				return;
			} elseif ( 'doctype' === $token['type'] ) {
				$this->quirks = ( 'html' !== $token['name'] || $token['extra'] );
				$dt           = new Wdkit_Generator_Gutenberg_Node( 10, $token['name'] );
				self::append( $this->doc, $dt );
				$this->mode = 'before_html';
				return;
			}
			$this->quirks = true;
			$this->mode   = 'before_html';
			$this->dispatch( $token );
		}

		/**
		 * Before html mode.
		 *
		 * @param array $token Token.
		 */
		private function mode_before_html( $token ) {
			if ( 'doctype' === $token['type'] ) {
				return;
			}
			if ( 'comment' === $token['type'] ) {
				$this->insert_comment( $token['data'], $this->doc );
				return;
			}
			if ( 'chars' === $token['type'] ) {
				list( , $rest ) = self::split_ws( $token );
				if ( '' === $rest ) {
					return;
				}
				$token['data'] = $rest;
			}
			if ( 'start' === $token['type'] && 'html' === $token['name'] ) {
				$this->html_el        = new Wdkit_Generator_Gutenberg_Node( 1, 'html' );
				$this->html_el->attrs = $token['attrs'];
				self::append( $this->doc, $this->html_el );
				$this->stack[] = $this->html_el;
				$this->mode    = 'before_head';
				return;
			}
			if ( 'end' === $token['type'] && ! in_array( $token['name'], array( 'head', 'body', 'html', 'br' ), true ) ) {
				return;
			}
			$this->html_el = new Wdkit_Generator_Gutenberg_Node( 1, 'html' );
			self::append( $this->doc, $this->html_el );
			$this->stack[] = $this->html_el;
			$this->mode    = 'before_head';
			$this->dispatch( $token );
		}

		/**
		 * Before head mode.
		 *
		 * @param array $token Token.
		 */
		private function mode_before_head( $token ) {
			if ( 'chars' === $token['type'] ) {
				list( , $rest ) = self::split_ws( $token );
				if ( '' === $rest ) {
					return;
				}
				$token['data'] = $rest;
			} elseif ( 'comment' === $token['type'] ) {
				$this->insert_comment( $token['data'] );
				return;
			} elseif ( 'doctype' === $token['type'] ) {
				return;
			} elseif ( 'start' === $token['type'] && 'html' === $token['name'] ) {
				$this->mode_in_body( $token );
				return;
			} elseif ( 'start' === $token['type'] && 'head' === $token['name'] ) {
				$this->head_el = $this->insert_element( $token );
				$this->mode    = 'in_head';
				return;
			} elseif ( 'end' === $token['type'] && ! in_array( $token['name'], array( 'head', 'body', 'html', 'br' ), true ) ) {
				return;
			}
			$this->head_el = $this->insert_element(
				array(
					'name'  => 'head',
					'attrs' => array(),
				)
			);
			$this->mode    = 'in_head';
			$this->dispatch( $token );
		}

		/**
		 * In head mode.
		 *
		 * @param array $token Token.
		 */
		private function mode_in_head( $token ) {
			$type = $token['type'];
			if ( 'chars' === $type ) {
				list( $ws, $rest ) = self::split_ws( $token );
				if ( '' !== $ws ) {
					$this->insert_text( $ws );
				}
				if ( '' === $rest ) {
					return;
				}
				$token['data'] = $rest;
			} elseif ( 'comment' === $type ) {
				$this->insert_comment( $token['data'] );
				return;
			} elseif ( 'doctype' === $type ) {
				return;
			} elseif ( 'start' === $type ) {
				$name = $token['name'];
				if ( 'html' === $name ) {
					$this->mode_in_body( $token );
					return;
				}
				if ( in_array( $name, array( 'base', 'basefont', 'bgsound', 'link', 'meta' ), true ) ) {
					$this->insert_void( $token );
					return;
				}
				if ( 'title' === $name ) {
					$this->generic_raw( $token, true );
					return;
				}
				if ( 'noscript' === $name ) {
					$this->insert_element( $token );
					$this->mode = 'in_head_noscript';
					return;
				}
				if ( in_array( $name, array( 'noframes', 'style', 'script' ), true ) ) {
					$this->generic_raw( $token, false );
					return;
				}
				if ( 'template' === $name ) {
					$this->insert_element( $token );
					$this->afe[] = null;
					$this->mode  = 'in_body';
					return;
				}
				if ( 'head' === $name ) {
					return;
				}
			} elseif ( 'end' === $type ) {
				$name = $token['name'];
				if ( 'head' === $name ) {
					array_pop( $this->stack );
					$this->mode = 'after_head';
					return;
				}
				if ( 'template' === $name ) {
					$this->end_template();
					return;
				}
				if ( ! in_array( $name, array( 'body', 'html', 'br' ), true ) ) {
					return;
				}
			}
			array_pop( $this->stack );
			$this->mode = 'after_head';
			$this->dispatch( $token );
		}

		/**
		 * End tag template (simplified).
		 */
		private function end_template() {
			$found = false;
			foreach ( $this->stack as $node ) {
				if ( self::is( $node, 'template' ) ) {
					$found = true;
				}
			}
			if ( ! $found ) {
				return;
			}
			$this->implied_end( '', true );
			$this->pop_until( 'template' );
			$this->clear_afe_to_marker();
			$this->reset_mode();
		}

		/**
		 * In head noscript mode (scripting disabled, as in DOMParser documents).
		 *
		 * @param array $token Token.
		 */
		private function mode_in_head_noscript( $token ) {
			$type = $token['type'];
			if ( 'doctype' === $type ) {
				return;
			}
			if ( 'start' === $type && 'html' === $token['name'] ) {
				$this->mode_in_body( $token );
				return;
			}
			if ( 'end' === $type && 'noscript' === $token['name'] ) {
				array_pop( $this->stack );
				$this->mode = 'in_head';
				return;
			}
			if ( 'chars' === $type ) {
				list( $ws, $rest ) = self::split_ws( $token );
				if ( '' !== $ws ) {
					$this->insert_text( $ws );
				}
				if ( '' === $rest ) {
					return;
				}
				$token['data'] = $rest;
			} elseif ( 'comment' === $type || ( 'start' === $type && in_array( $token['name'], array( 'basefont', 'bgsound', 'link', 'meta', 'noframes', 'style' ), true ) ) ) {
				$this->mode_in_head( $token );
				return;
			} elseif ( 'start' === $type && in_array( $token['name'], array( 'head', 'noscript' ), true ) ) {
				return;
			} elseif ( 'end' === $type && 'br' !== $token['name'] ) {
				return;
			}
			array_pop( $this->stack );
			$this->mode = 'in_head';
			$this->dispatch( $token );
		}

		/**
		 * After head mode.
		 *
		 * @param array $token Token.
		 */
		private function mode_after_head( $token ) {
			$type = $token['type'];
			if ( 'chars' === $type ) {
				list( $ws, $rest ) = self::split_ws( $token );
				if ( '' !== $ws ) {
					$this->insert_text( $ws );
				}
				if ( '' === $rest ) {
					return;
				}
				$token['data'] = $rest;
			} elseif ( 'comment' === $type ) {
				$this->insert_comment( $token['data'] );
				return;
			} elseif ( 'doctype' === $type ) {
				return;
			} elseif ( 'start' === $type ) {
				$name = $token['name'];
				if ( 'html' === $name ) {
					$this->mode_in_body( $token );
					return;
				}
				if ( 'body' === $name ) {
					$this->body_el = $this->insert_element( $token );
					$this->mode    = 'in_body';
					return;
				}
				if ( in_array( $name, array( 'base', 'basefont', 'bgsound', 'link', 'meta', 'noframes', 'script', 'style', 'template', 'title' ), true ) ) {
					$this->stack[] = $this->head_el;
					$this->mode_in_head( $token );
					$idx = array_search( $this->head_el, $this->stack, true );
					if ( false !== $idx ) {
						array_splice( $this->stack, $idx, 1 );
					}
					return;
				}
				if ( 'head' === $name ) {
					return;
				}
			} elseif ( 'end' === $type ) {
				if ( 'template' === $token['name'] ) {
					$this->mode_in_head( $token );
					return;
				}
				if ( ! in_array( $token['name'], array( 'body', 'html', 'br' ), true ) ) {
					return;
				}
			}
			$this->body_el = $this->insert_element(
				array(
					'name'  => 'body',
					'attrs' => array(),
				)
			);
			$this->mode    = 'in_body';
			$this->dispatch( $token );
		}

		/**
		 * Generic raw text / RCDATA element parsing.
		 *
		 * @param array $token  Token.
		 * @param bool  $rcdata RCDATA.
		 */
		private function generic_raw( $token, $rcdata ) {
			$this->insert_element( $token );
			$this->raw_text( $token['name'], $rcdata );
		}

		/**
		 * In body mode.
		 *
		 * @param array $token Token.
		 */
		private function mode_in_body( $token ) {
			$type = $token['type'];
			if ( 'chars' === $type ) {
				$data = $token['data'];
				if ( $this->skip_nl ) {
					$this->skip_nl = false;
					if ( "\n" === $data[0] ) {
						$data = substr( $data, 1 );
						if ( '' === $data ) {
							return;
						}
					}
				}
				$this->reconstruct_afe();
				$this->insert_text( $data );
				return;
			}
			$this->skip_nl = false;
			if ( 'comment' === $type ) {
				$this->insert_comment( $token['data'] );
				return;
			}
			if ( 'doctype' === $type || 'eof' === $type ) {
				return;
			}
			$name = $token['name'];
			if ( 'start' === $type ) {
				$this->body_start( $token, $name );
				return;
			}
			$this->body_end( $token, $name );
		}

		/**
		 * In body: start tags.
		 *
		 * @param array  $token Token.
		 * @param string $name  Tag name.
		 */
		private function body_start( $token, $name ) {
			if ( 'html' === $name ) {
				foreach ( $token['attrs'] as $a ) {
					if ( null === $this->stack[0]->get_attr( $a[0] ) ) {
						$this->stack[0]->attrs[] = $a;
					}
				}
				return;
			}
			if ( in_array( $name, array( 'base', 'basefont', 'bgsound', 'link', 'meta' ), true ) ) {
				$this->insert_void( $token );
				return;
			}
			if ( 'title' === $name ) {
				$this->generic_raw( $token, true );
				return;
			}
			if ( in_array( $name, array( 'noframes', 'style', 'script' ), true ) ) {
				$this->generic_raw( $token, false );
				return;
			}
			if ( 'template' === $name ) {
				$this->insert_element( $token );
				$this->afe[] = null;
				return;
			}
			if ( 'body' === $name ) {
				if ( isset( $this->stack[1] ) && self::is( $this->stack[1], 'body' ) ) {
					foreach ( $token['attrs'] as $a ) {
						if ( null === $this->stack[1]->get_attr( $a[0] ) ) {
							$this->stack[1]->attrs[] = $a;
						}
					}
				}
				return;
			}
			if ( 'frameset' === $name ) {
				return;
			}
			if ( in_array( $name, self::CLOSE_P_BLOCKS, true ) ) {
				$this->maybe_close_p();
				$this->insert_element( $token );
				return;
			}
			if ( in_array( $name, self::HEADINGS, true ) ) {
				$this->maybe_close_p();
				if ( self::is( $this->current(), self::HEADINGS ) ) {
					array_pop( $this->stack );
				}
				$this->insert_element( $token );
				return;
			}
			if ( 'pre' === $name || 'listing' === $name ) {
				$this->maybe_close_p();
				$this->insert_element( $token );
				$this->skip_nl = true;
				return;
			}
			if ( 'form' === $name ) {
				$has_template = false;
				foreach ( $this->stack as $node ) {
					if ( self::is( $node, 'template' ) ) {
						$has_template = true;
					}
				}
				if ( $this->form_el && ! $has_template ) {
					return;
				}
				$this->maybe_close_p();
				$el = $this->insert_element( $token );
				if ( ! $has_template ) {
					$this->form_el = $el;
				}
				return;
			}
			if ( 'li' === $name || 'dd' === $name || 'dt' === $name ) {
				$targets = ( 'li' === $name ) ? array( 'li' ) : array( 'dd', 'dt' );
				for ( $i = count( $this->stack ) - 1; $i >= 0; $i-- ) {
					$node = $this->stack[ $i ];
					if ( self::is( $node, $targets ) ) {
						$this->implied_end( $node->name );
						$this->pop_until( $node->name );
						break;
					}
					if ( self::is_special( $node ) && ! self::is( $node, array( 'address', 'div', 'p' ) ) ) {
						break;
					}
				}
				$this->maybe_close_p();
				$this->insert_element( $token );
				return;
			}
			if ( 'plaintext' === $name ) {
				$this->maybe_close_p();
				$this->insert_element( $token );
				$this->raw_text( 'plaintext', false );
				return;
			}
			if ( 'button' === $name ) {
				if ( $this->in_scope( 'button' ) ) {
					$this->implied_end();
					$this->pop_until( 'button' );
				}
				$this->reconstruct_afe();
				$this->insert_element( $token );
				return;
			}
			if ( 'a' === $name ) {
				for ( $i = count( $this->afe ) - 1; $i >= 0; $i-- ) {
					$e = $this->afe[ $i ];
					if ( null === $e ) {
						break;
					}
					if ( self::is( $e, 'a' ) ) {
						$this->adoption_agency(
							array(
								'type' => 'end',
								'name' => 'a',
							)
						);
						$idx = array_search( $e, $this->afe, true );
						if ( false !== $idx ) {
							array_splice( $this->afe, $idx, 1 );
						}
						$idx = array_search( $e, $this->stack, true );
						if ( false !== $idx ) {
							array_splice( $this->stack, $idx, 1 );
						}
						break;
					}
				}
				$this->reconstruct_afe();
				$this->push_afe( $this->insert_element( $token ) );
				return;
			}
			if ( in_array( $name, array( 'b', 'big', 'code', 'em', 'font', 'i', 's', 'small', 'strike', 'strong', 'tt', 'u' ), true ) ) {
				$this->reconstruct_afe();
				$this->push_afe( $this->insert_element( $token ) );
				return;
			}
			if ( 'nobr' === $name ) {
				$this->reconstruct_afe();
				if ( $this->in_scope( 'nobr' ) ) {
					$this->adoption_agency(
						array(
							'type' => 'end',
							'name' => 'nobr',
						)
					);
					$this->reconstruct_afe();
				}
				$this->push_afe( $this->insert_element( $token ) );
				return;
			}
			if ( in_array( $name, array( 'applet', 'marquee', 'object' ), true ) ) {
				$this->reconstruct_afe();
				$this->insert_element( $token );
				$this->afe[] = null;
				return;
			}
			if ( 'table' === $name ) {
				if ( ! $this->quirks ) {
					$this->maybe_close_p();
				}
				$this->insert_element( $token );
				$this->mode = 'in_table';
				return;
			}
			if ( in_array( $name, array( 'area', 'br', 'embed', 'img', 'keygen', 'wbr', 'input' ), true ) ) {
				$this->reconstruct_afe();
				$this->insert_void( $token );
				return;
			}
			if ( in_array( $name, array( 'param', 'source', 'track' ), true ) ) {
				$this->insert_void( $token );
				return;
			}
			if ( 'hr' === $name ) {
				$this->maybe_close_p();
				$this->insert_void( $token );
				return;
			}
			if ( 'image' === $name ) {
				$token['name'] = 'img';
				$this->body_start( $token, 'img' );
				return;
			}
			if ( 'textarea' === $name ) {
				$this->insert_element( $token );
				$this->skip_nl = true;
				$this->raw_text( 'textarea', true );
				$this->skip_nl = false;
				return;
			}
			if ( 'xmp' === $name ) {
				$this->maybe_close_p();
				$this->reconstruct_afe();
				$this->generic_raw( $token, false );
				return;
			}
			if ( 'iframe' === $name || 'noembed' === $name ) {
				$this->generic_raw( $token, false );
				return;
			}
			if ( 'select' === $name ) {
				if ( $this->in_scope( 'select' ) ) {
					$this->pop_until( 'select' );
					return;
				}
				$this->reconstruct_afe();
				$this->insert_element( $token );
				return;
			}
			if ( 'option' === $name || 'optgroup' === $name ) {
				if ( self::is( $this->current(), 'option' ) ) {
					array_pop( $this->stack );
				}
				$this->reconstruct_afe();
				$this->insert_element( $token );
				return;
			}
			if ( in_array( $name, array( 'rb', 'rtc', 'rp', 'rt' ), true ) ) {
				if ( $this->in_scope( 'ruby' ) ) {
					$this->implied_end( ( 'rp' === $name || 'rt' === $name ) ? 'rtc' : '' );
				}
				$this->insert_element( $token );
				return;
			}
			if ( 'math' === $name || 'svg' === $name ) {
				$this->reconstruct_afe();
				$this->insert_foreign( $token, ( 'math' === $name ) ? 'math' : 'svg' );
				return;
			}
			if ( in_array( $name, array( 'caption', 'col', 'colgroup', 'frame', 'head', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr' ), true ) ) {
				return;
			}
			$this->reconstruct_afe();
			$this->insert_element( $token );
		}

		/**
		 * In body: end tags.
		 *
		 * @param array  $token Token.
		 * @param string $name  Tag name.
		 */
		private function body_end( $token, $name ) {
			if ( 'template' === $name ) {
				$this->end_template();
				return;
			}
			if ( 'body' === $name || 'html' === $name ) {
				if ( ! $this->in_scope( 'body' ) ) {
					return;
				}
				$this->mode = 'after_body';
				if ( 'html' === $name ) {
					$this->dispatch( $token );
				}
				return;
			}
			if ( in_array( $name, self::CLOSE_P_BLOCKS, true ) && 'p' !== $name || in_array( $name, array( 'button', 'listing', 'pre', 'dialog' ), true ) ) {
				if ( ! $this->in_scope( $name ) ) {
					return;
				}
				$this->implied_end();
				$this->pop_until( $name );
				return;
			}
			if ( 'form' === $name ) {
				$node          = $this->form_el;
				$this->form_el = null;
				if ( ! $node || ! in_array( $node, $this->stack, true ) ) {
					return;
				}
				$this->implied_end();
				$idx = array_search( $node, $this->stack, true );
				array_splice( $this->stack, $idx, 1 );
				return;
			}
			if ( 'p' === $name ) {
				if ( ! $this->in_scope( 'p', 'button' ) ) {
					$this->insert_element(
						array(
							'name'  => 'p',
							'attrs' => array(),
						)
					);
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
				if ( ! $this->adoption_agency( $token ) ) {
					$this->any_other_end( $name );
				}
				return;
			}
			if ( in_array( $name, array( 'applet', 'marquee', 'object' ), true ) ) {
				if ( ! $this->in_scope( $name ) ) {
					return;
				}
				$this->implied_end();
				$this->pop_until( $name );
				$this->clear_afe_to_marker();
				return;
			}
			if ( 'br' === $name ) {
				$this->body_start(
					array(
						'type'  => 'start',
						'name'  => 'br',
						'attrs' => array(),
					),
					'br'
				);
				return;
			}
			$this->any_other_end( $name );
		}

		/**
		 * In body: any other end tag.
		 *
		 * @param string $name Tag name.
		 */
		private function any_other_end( $name ) {
			for ( $i = count( $this->stack ) - 1; $i >= 0; $i-- ) {
				$node = $this->stack[ $i ];
				if ( self::is( $node, $name ) ) {
					$this->implied_end( $name );
					while ( count( $this->stack ) > $i ) {
						array_pop( $this->stack );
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
			while ( ! self::is( $this->current(), $names ) ) {
				array_pop( $this->stack );
			}
		}

		/**
		 * In table mode.
		 *
		 * @param array $token Token.
		 */
		private function mode_in_table( $token ) {
			$type = $token['type'];
			if ( 'chars' === $type && self::is( $this->current(), array( 'table', 'tbody', 'template', 'tfoot', 'thead', 'tr' ) ) ) {
				if ( '' === trim( $token['data'], "\t\n\f\r " ) ) {
					$this->insert_text( $token['data'] );
					return;
				}
				$this->foster = true;
				$this->mode_in_body( $token );
				$this->foster = false;
				return;
			}
			if ( 'comment' === $type ) {
				$this->insert_comment( $token['data'] );
				return;
			}
			if ( 'doctype' === $type ) {
				return;
			}
			if ( 'start' === $type ) {
				$name = $token['name'];
				if ( 'caption' === $name ) {
					$this->clear_to( array( 'table', 'template', 'html' ) );
					$this->afe[] = null;
					$this->insert_element( $token );
					$this->mode = 'in_caption';
					return;
				}
				if ( 'colgroup' === $name ) {
					$this->clear_to( array( 'table', 'template', 'html' ) );
					$this->insert_element( $token );
					$this->mode = 'in_column_group';
					return;
				}
				if ( 'col' === $name ) {
					$this->clear_to( array( 'table', 'template', 'html' ) );
					$this->insert_element(
						array(
							'name'  => 'colgroup',
							'attrs' => array(),
						)
					);
					$this->mode = 'in_column_group';
					$this->dispatch( $token );
					return;
				}
				if ( in_array( $name, array( 'tbody', 'tfoot', 'thead' ), true ) ) {
					$this->clear_to( array( 'table', 'template', 'html' ) );
					$this->insert_element( $token );
					$this->mode = 'in_table_body';
					return;
				}
				if ( in_array( $name, array( 'td', 'th', 'tr' ), true ) ) {
					$this->clear_to( array( 'table', 'template', 'html' ) );
					$this->insert_element(
						array(
							'name'  => 'tbody',
							'attrs' => array(),
						)
					);
					$this->mode = 'in_table_body';
					$this->dispatch( $token );
					return;
				}
				if ( 'table' === $name ) {
					if ( ! $this->in_scope( 'table', 'table' ) ) {
						return;
					}
					$this->pop_until( 'table' );
					$this->reset_mode();
					$this->dispatch( $token );
					return;
				}
				if ( in_array( $name, array( 'style', 'script', 'template' ), true ) ) {
					$this->mode_in_head( $token );
					return;
				}
				if ( 'input' === $name ) {
					$input_type = null;
					foreach ( $token['attrs'] as $a ) {
						if ( 'type' === $a[0] ) {
							$input_type = $a[1];
						}
					}
					if ( null !== $input_type && 0 === strcasecmp( $input_type, 'hidden' ) ) {
						$this->insert_void( $token );
						return;
					}
				}
				if ( 'form' === $name ) {
					if ( $this->form_el ) {
						return;
					}
					$this->form_el = $this->insert_element( $token );
					array_pop( $this->stack );
					return;
				}
			} elseif ( 'end' === $type ) {
				$name = $token['name'];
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
					$this->mode_in_head( $token );
					return;
				}
			} elseif ( 'eof' === $type ) {
				return;
			}
			$this->foster = true;
			$this->mode_in_body( $token );
			$this->foster = false;
		}

		/**
		 * In table body mode.
		 *
		 * @param array $token Token.
		 */
		private function mode_in_table_body( $token ) {
			$type = $token['type'];
			$name = isset( $token['name'] ) ? $token['name'] : '';
			if ( 'start' === $type && 'tr' === $name ) {
				$this->clear_to( array( 'tbody', 'tfoot', 'thead', 'template', 'html' ) );
				$this->insert_element( $token );
				$this->mode = 'in_row';
				return;
			}
			if ( 'start' === $type && ( 'th' === $name || 'td' === $name ) ) {
				$this->clear_to( array( 'tbody', 'tfoot', 'thead', 'template', 'html' ) );
				$this->insert_element(
					array(
						'name'  => 'tr',
						'attrs' => array(),
					)
				);
				$this->mode = 'in_row';
				$this->dispatch( $token );
				return;
			}
			if ( 'end' === $type && in_array( $name, array( 'tbody', 'tfoot', 'thead' ), true ) ) {
				if ( ! $this->in_scope( $name, 'table' ) ) {
					return;
				}
				$this->clear_to( array( 'tbody', 'tfoot', 'thead', 'template', 'html' ) );
				array_pop( $this->stack );
				$this->mode = 'in_table';
				return;
			}
			if ( ( 'start' === $type && in_array( $name, array( 'caption', 'col', 'colgroup', 'tbody', 'tfoot', 'thead' ), true ) ) || ( 'end' === $type && 'table' === $name ) ) {
				if ( ! $this->in_scope( array( 'tbody', 'thead', 'tfoot' ), 'table' ) ) {
					return;
				}
				$this->clear_to( array( 'tbody', 'tfoot', 'thead', 'template', 'html' ) );
				array_pop( $this->stack );
				$this->mode = 'in_table';
				$this->dispatch( $token );
				return;
			}
			if ( 'end' === $type && in_array( $name, array( 'body', 'caption', 'col', 'colgroup', 'html', 'td', 'th', 'tr' ), true ) ) {
				return;
			}
			$this->mode_in_table( $token );
		}

		/**
		 * In row mode.
		 *
		 * @param array $token Token.
		 */
		private function mode_in_row( $token ) {
			$type = $token['type'];
			$name = isset( $token['name'] ) ? $token['name'] : '';
			if ( 'start' === $type && ( 'th' === $name || 'td' === $name ) ) {
				$this->clear_to( array( 'tr', 'template', 'html' ) );
				$this->insert_element( $token );
				$this->mode  = 'in_cell';
				$this->afe[] = null;
				return;
			}
			if ( 'end' === $type && 'tr' === $name ) {
				if ( ! $this->in_scope( 'tr', 'table' ) ) {
					return;
				}
				$this->clear_to( array( 'tr', 'template', 'html' ) );
				array_pop( $this->stack );
				$this->mode = 'in_table_body';
				return;
			}
			if ( ( 'start' === $type && in_array( $name, array( 'caption', 'col', 'colgroup', 'tbody', 'tfoot', 'thead', 'tr' ), true ) ) || ( 'end' === $type && 'table' === $name ) ) {
				if ( ! $this->in_scope( 'tr', 'table' ) ) {
					return;
				}
				$this->clear_to( array( 'tr', 'template', 'html' ) );
				array_pop( $this->stack );
				$this->mode = 'in_table_body';
				$this->dispatch( $token );
				return;
			}
			if ( 'end' === $type && in_array( $name, array( 'tbody', 'tfoot', 'thead' ), true ) ) {
				if ( ! $this->in_scope( $name, 'table' ) || ! $this->in_scope( 'tr', 'table' ) ) {
					return;
				}
				$this->clear_to( array( 'tr', 'template', 'html' ) );
				array_pop( $this->stack );
				$this->mode = 'in_table_body';
				$this->dispatch( $token );
				return;
			}
			if ( 'end' === $type && in_array( $name, array( 'body', 'caption', 'col', 'colgroup', 'html', 'td', 'th' ), true ) ) {
				return;
			}
			$this->mode_in_table( $token );
		}

		/**
		 * Close the current cell.
		 */
		private function close_cell() {
			$this->implied_end();
			$this->pop_until( array( 'td', 'th' ) );
			$this->clear_afe_to_marker();
			$this->mode = 'in_row';
		}

		/**
		 * In cell mode.
		 *
		 * @param array $token Token.
		 */
		private function mode_in_cell( $token ) {
			$type = $token['type'];
			$name = isset( $token['name'] ) ? $token['name'] : '';
			if ( 'end' === $type && ( 'td' === $name || 'th' === $name ) ) {
				if ( ! $this->in_scope( $name, 'table' ) ) {
					return;
				}
				$this->close_cell();
				return;
			}
			if ( 'start' === $type && in_array( $name, array( 'caption', 'col', 'colgroup', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr' ), true ) ) {
				if ( ! $this->in_scope( array( 'td', 'th' ), 'table' ) ) {
					return;
				}
				$this->close_cell();
				$this->dispatch( $token );
				return;
			}
			if ( 'end' === $type && in_array( $name, array( 'body', 'caption', 'col', 'colgroup', 'html' ), true ) ) {
				return;
			}
			if ( 'end' === $type && in_array( $name, array( 'table', 'tbody', 'tfoot', 'thead', 'tr' ), true ) ) {
				if ( ! $this->in_scope( $name, 'table' ) ) {
					return;
				}
				$this->close_cell();
				$this->dispatch( $token );
				return;
			}
			$this->mode_in_body( $token );
		}

		/**
		 * In caption mode.
		 *
		 * @param array $token Token.
		 */
		private function mode_in_caption( $token ) {
			$type = $token['type'];
			$name = isset( $token['name'] ) ? $token['name'] : '';
			$closing = ( 'end' === $type && 'caption' === $name );
			$reproc  = ( 'start' === $type && in_array( $name, array( 'caption', 'col', 'colgroup', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr' ), true ) ) || ( 'end' === $type && 'table' === $name );
			if ( $closing || $reproc ) {
				if ( ! $this->in_scope( 'caption', 'table' ) ) {
					return;
				}
				$this->implied_end();
				$this->pop_until( 'caption' );
				$this->clear_afe_to_marker();
				$this->mode = 'in_table';
				if ( $reproc ) {
					$this->dispatch( $token );
				}
				return;
			}
			if ( 'end' === $type && in_array( $name, array( 'body', 'col', 'colgroup', 'html', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr' ), true ) ) {
				return;
			}
			$this->mode_in_body( $token );
		}

		/**
		 * In column group mode.
		 *
		 * @param array $token Token.
		 */
		private function mode_in_column_group( $token ) {
			$type = $token['type'];
			$name = isset( $token['name'] ) ? $token['name'] : '';
			if ( 'chars' === $type ) {
				list( $ws, $rest ) = self::split_ws( $token );
				if ( '' !== $ws ) {
					$this->insert_text( $ws );
				}
				if ( '' === $rest ) {
					return;
				}
				$token['data'] = $rest;
			} elseif ( 'comment' === $type ) {
				$this->insert_comment( $token['data'] );
				return;
			} elseif ( 'start' === $type && 'col' === $name ) {
				$this->insert_void( $token );
				return;
			} elseif ( 'end' === $type && 'colgroup' === $name ) {
				if ( self::is( $this->current(), 'colgroup' ) ) {
					array_pop( $this->stack );
					$this->mode = 'in_table';
				}
				return;
			} elseif ( 'end' === $type && 'col' === $name ) {
				return;
			} elseif ( 'eof' === $type ) {
				return;
			}
			if ( ! self::is( $this->current(), 'colgroup' ) ) {
				return;
			}
			array_pop( $this->stack );
			$this->mode = 'in_table';
			$this->dispatch( $token );
		}

		/**
		 * After body mode.
		 *
		 * @param array $token Token.
		 */
		private function mode_after_body( $token ) {
			$type = $token['type'];
			if ( 'chars' === $type && '' === trim( $token['data'], "\t\n\f\r " ) ) {
				$this->mode_in_body( $token );
				return;
			}
			if ( 'comment' === $type ) {
				$this->insert_comment( $token['data'], ( 'after_after_body' === $this->mode ) ? $this->doc : $this->stack[0] );
				return;
			}
			if ( 'doctype' === $type || 'eof' === $type ) {
				return;
			}
			if ( 'end' === $type && 'html' === $token['name'] && 'after_body' === $this->mode ) {
				$this->mode = 'after_after_body';
				return;
			}
			$this->mode = 'in_body';
			$this->dispatch( $token );
		}
	}
}

if ( ! class_exists( 'Wdkit_Generator_Gutenberg' ) ) {

	/**
	 * Builds the Gutenberg widget files (block PHP, block editor JS, front-end JS, CSS).
	 *
	 * @since 2.8.6
	 */
	class Wdkit_Generator_Gutenberg {

		const TEXTDOMAIN = 'wdesignkit';

		const JS_OPERATORS = array( '==', '!=', '===', '!==', '<', '>', '<=', '>=' );

		/**
		 * The "undefined" sentinel.
		 *
		 * @var stdClass|null
		 */
		private static $undef = null;

		/**
		 * Decoded widget JSON.
		 *
		 * @var array
		 */
		private $w = array();

		/**
		 * The widgetdata object.
		 *
		 * @var array
		 */
		private $wd = array();

		/**
		 * Section data ( cardData[0] ).
		 *
		 * @var array
		 */
		private $card = array();

		/**
		 * Two digit year used by the random ids.
		 *
		 * @var string
		 */
		private $year = '';

		/**
		 * Plugin version written into the files.
		 *
		 * @var string
		 */
		private $version = '';

		/**
		 * Working HTML template (the JS "data").
		 *
		 * @var string
		 */
		private $data = '';

		/**
		 * Loop variables (the JS "php_variable").
		 *
		 * @var string
		 */
		private $php_variable = '';

		/**
		 * Per-repeater variables.
		 *
		 * @var array
		 */
		private $repeater_variable = array();

		/**
		 * Loop controllers.
		 *
		 * @var array
		 */
		private $loopvar = array();

		/**
		 * Extra JS functions.
		 *
		 * @var string
		 */
		private $extra_functions = '';

		/**
		 * Extra JS states.
		 *
		 * @var string
		 */
		private $extra_states = '';

		/**
		 * Front-end functions.
		 *
		 * @var string
		 */
		private $frontend_function = '';

		/**
		 * On load calls.
		 *
		 * @var string
		 */
		private $onload_call = '';

		/**
		 * Controller variables.
		 *
		 * @var string
		 */
		private $controller_html = '';

		/**
		 * Switcher controller names.
		 *
		 * @var array
		 */
		private $switcher_array = array();

		/**
		 * CPT / product listing names.
		 *
		 * @var array
		 */
		private $cpt_check = array();

		/**
		 * Dynamic controller types.
		 *
		 * @var array
		 */
		private $dynamic_controller = array();

		/**
		 * CheckLoop recursion depth.
		 *
		 * @var int
		 */
		private $loop_depth = 0;

		/**
		 * Generate the Gutenberg widget files.
		 *
		 * @param array $widget Decoded json_file: section_data, widget_data, Editor_Link, Editor_data{html,css,js}.
		 * @param array $args   'call' => 'import'|'add'|'update'|'sync' (default 'import'), 'old_folder' => string,
		 *                      optional 'file_name' / 'folder_name' overrides (final sanitized names used on disk).
		 * @return array|WP_Error Keys: gutenberg_js, gutenberg_php_file, gutenberg_css, external_js_file, file_name, folder_name, plugin.
		 */
		public static function generate( array $widget, array $args = array() ) {
			$widget = json_decode( wp_json_encode( $widget ), true );
			if ( ! is_array( $widget ) ) {
				return new WP_Error( 'wdkit_invalid_widget', __( 'The widget data is not valid.', 'wdesignkit' ) );
			}

			$editor_data = isset( $widget['Editor_data'] ) && is_array( $widget['Editor_data'] ) ? $widget['Editor_data'] : array();
			foreach ( $editor_data as $key => $value ) {
				if ( ! in_array( $key, array( 'html', 'css', 'js' ), true ) && is_string( $value ) && '' !== trim( $value ) ) {
					return new WP_Error( 'wdkit_php_widget', __( 'This widget uses the PHP Editor, which is not supported for Gutenberg widgets. It was not saved.', 'wdesignkit' ) );
				}
			}

			$widgetdata = isset( $widget['widget_data']['widgetdata'] ) && is_array( $widget['widget_data']['widgetdata'] ) ? $widget['widget_data']['widgetdata'] : null;
			if ( null === $widgetdata || ! isset( $widget['section_data'][0] ) || ! is_array( $widget['section_data'][0] ) ) {
				return new WP_Error( 'wdkit_invalid_widget', __( 'The widget data is not valid.', 'wdesignkit' ) );
			}
			foreach ( array( 'editor', 'php_editor', 'authored' ) as $marker ) {
				if ( isset( $widgetdata[ $marker ] ) && ! empty( $widgetdata[ $marker ] ) && 'html' !== $widgetdata[ $marker ] ) {
					return new WP_Error( 'wdkit_php_widget', __( 'This widget uses the PHP Editor, which is not supported for Gutenberg widgets. It was not saved.', 'wdesignkit' ) );
				}
			}
			if ( isset( $widgetdata['key_words'] ) && self::t( $widgetdata['key_words'] ) && ! is_array( $widgetdata['key_words'] ) ) {
				// The JS generator called .forEach() on it and stopped with a TypeError.
				return new WP_Error( 'wdkit_invalid_widget', __( 'The widget keywords are not valid.', 'wdesignkit' ) );
			}

			$generator = new self();
			return $generator->run( $widget, $args );
		}

		/* ------------------------------------------------------------------ JS value semantics */

		/**
		 * The "undefined" sentinel.
		 *
		 * @return stdClass
		 */
		private static function u() {
			if ( null === self::$undef ) {
				self::$undef = new stdClass();
			}
			return self::$undef;
		}

		/**
		 * Property access: $a[ $k ] or undefined.
		 *
		 * @param mixed      $a Array.
		 * @param string|int $k Key.
		 * @return mixed
		 */
		private static function g( $a, $k ) {
			return ( is_array( $a ) && array_key_exists( $k, $a ) ) ? $a[ $k ] : self::u();
		}

		/**
		 * JS truthiness.
		 *
		 * @param mixed $v Value.
		 * @return bool
		 */
		private static function t( $v ) {
			if ( null === $v || false === $v || self::u() === $v ) {
				return false;
			}
			if ( is_string( $v ) ) {
				return '' !== $v;
			}
			if ( is_int( $v ) || is_float( $v ) ) {
				return 0 != $v && ! is_nan( $v ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual
			}
			return true;
		}

		/**
		 * Is the value a JS list (array) rather than an object.
		 *
		 * @param array $v Value.
		 * @return bool
		 */
		private static function is_list( $v ) {
			return array() === $v || array_keys( $v ) === range( 0, count( $v ) - 1 );
		}

		/**
		 * JS String( v ) as used by template literals.
		 *
		 * @param mixed $v Value.
		 * @return string
		 */
		private static function s( $v ) {
			if ( is_string( $v ) ) {
				return $v;
			}
			if ( self::u() === $v ) {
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
			if ( is_int( $v ) ) {
				return (string) $v;
			}
			if ( is_float( $v ) ) {
				if ( is_nan( $v ) ) {
					return 'NaN';
				}
				if ( is_infinite( $v ) ) {
					return $v > 0 ? 'Infinity' : '-Infinity';
				}
				if ( floor( $v ) === $v && abs( $v ) < 1e21 ) {
					return number_format( $v, 0, '.', '' );
				}
				$out = (string) wp_json_encode( $v );
				return (string) preg_replace( '/^(-?\d+)\.0e/', '$1e', $out );
			}
			if ( is_array( $v ) ) {
				if ( ! self::is_list( $v ) ) {
					return '[object Object]';
				}
				$parts = array();
				foreach ( $v as $item ) {
					$parts[] = ( null === $item || self::u() === $item ) ? '' : self::s( $item );
				}
				return implode( ',', $parts );
			}
			return '';
		}

		/**
		 * JS ToNumber().
		 *
		 * @param mixed $v Value.
		 * @return float
		 */
		private static function num( $v ) {
			if ( is_int( $v ) || is_float( $v ) ) {
				return (float) $v;
			}
			if ( true === $v ) {
				return 1.0;
			}
			if ( false === $v || null === $v ) {
				return 0.0;
			}
			if ( self::u() === $v ) {
				return NAN;
			}
			if ( is_array( $v ) ) {
				return self::num( self::s( $v ) );
			}
			$str = self::js_trim( (string) $v );
			if ( '' === $str ) {
				return 0.0;
			}
			if ( preg_match( '/^[+-]?(\d+\.?\d*(e[+-]?\d+)?|\.\d+(e[+-]?\d+)?|Infinity)$/i', $str ) && false === stripos( $str, 'infinity' ) ) {
				return (float) $str;
			}
			if ( preg_match( '/^([+-]?)Infinity$/', $str, $m ) ) {
				return '-' === $m[1] ? -INF : INF;
			}
			if ( preg_match( '/^0x[0-9a-f]+$/i', $str ) ) {
				return (float) hexdec( substr( $str, 2 ) );
			}
			return NAN;
		}

		/**
		 * JS loose equality ( a == b ) for the primitive/array values found in widget JSON.
		 *
		 * @param mixed $a A.
		 * @param mixed $b B.
		 * @return bool
		 */
		private static function leq( $a, $b ) {
			$a_nullish = ( null === $a || self::u() === $a );
			$b_nullish = ( null === $b || self::u() === $b );
			if ( $a_nullish || $b_nullish ) {
				return $a_nullish && $b_nullish;
			}
			if ( is_string( $a ) && is_string( $b ) ) {
				return $a === $b;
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
			$na = self::num( $a );
			$nb = self::num( $b );
			return ! is_nan( $na ) && ! is_nan( $nb ) && $na == $nb; // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
		}

		/**
		 * JS String.prototype.trim().
		 *
		 * @param string $s String.
		 * @return string
		 */
		private static function js_trim( $s ) {
			$ws = '[\x{0009}-\x{000D}\x{0020}\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]';
			$r  = preg_replace( '/^' . $ws . '+|' . $ws . '+$/u', '', $s );
			return null === $r ? trim( $s ) : $r;
		}

		/**
		 * GetSubstitution() for a string pattern (no capture groups).
		 *
		 * @param string $matched Matched text.
		 * @param string $str     Whole string.
		 * @param int    $pos     Match position.
		 * @param string $rep     Replacement template.
		 * @return string
		 */
		private static function substitution( $matched, $str, $pos, $rep ) {
			if ( false === strpos( $rep, '$' ) ) {
				return $rep;
			}
			$out = '';
			$len = strlen( $rep );
			for ( $i = 0; $i < $len; $i++ ) {
				$c = $rep[ $i ];
				if ( '$' === $c && $i + 1 < $len ) {
					$n = $rep[ $i + 1 ];
					if ( '$' === $n ) {
						$out .= '$';
						++$i;
						continue;
					}
					if ( '&' === $n ) {
						$out .= $matched;
						++$i;
						continue;
					}
					if ( '`' === $n ) {
						$out .= substr( $str, 0, $pos );
						++$i;
						continue;
					}
					if ( "'" === $n ) {
						$out .= (string) substr( $str, $pos + strlen( $matched ) );
						++$i;
						continue;
					}
				}
				$out .= $c;
			}
			return $out;
		}

		/**
		 * JS str.replace( string, string ) - first occurrence.
		 *
		 * @param string $str    Subject.
		 * @param string $search Search.
		 * @param string $rep    Replacement.
		 * @return string
		 */
		private static function rep_first( $str, $search, $rep ) {
			$search = self::s( $search );
			$pos    = strpos( $str, $search );
			if ( false === $pos ) {
				return $str;
			}
			return substr( $str, 0, $pos ) . self::substitution( $search, $str, $pos, $rep ) . substr( $str, $pos + strlen( $search ) );
		}

		/**
		 * JS str.replaceAll( string, string ).
		 *
		 * @param string $str    Subject.
		 * @param string $search Search.
		 * @param string $rep    Replacement.
		 * @return string
		 */
		private static function rep_all( $str, $search, $rep ) {
			$search = self::s( $search );
			if ( '' === $search ) {
				return $str;
			}
			if ( false === strpos( $rep, '$' ) ) {
				return str_replace( $search, $rep, $str );
			}
			$out  = '';
			$from = 0;
			$slen = strlen( $search );
			while ( false !== ( $pos = strpos( $str, $search, $from ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
				$out .= substr( $str, $from, $pos - $from ) . self::substitution( $search, $str, $pos, $rep );
				$from = $pos + $slen;
			}
			return $out . substr( $str, $from );
		}

		/**
		 * Fill a template literal copied from the JS generator.
		 *
		 * @param string $tpl  Template text with %%n%% placeholders.
		 * @param array  $vals Values in placeholder order.
		 * @return string
		 */
		private static function t_( $tpl, $vals = array() ) {
			$map = array();
			foreach ( array_values( $vals ) as $i => $v ) {
				$map[ '%%' . $i . '%%' ] = self::s( $v );
			}
			return strtr( $tpl, $map );
		}

		/* ------------------------------------------------------------------ Escaping */

		/**
		 * Identifier: only [A-Za-z0-9_].
		 *
		 * @param mixed $v Value.
		 * @return string
		 */
		private static function ident( $v ) {
			return preg_replace( '/[^A-Za-z0-9_]/', '_', self::s( $v ) );
		}

		/**
		 * Body of a single-quoted PHP string. Escapes ' and only the backslashes that PHP would read
		 * as an escape (before \ or ' or at the end), so the runtime value is the input and the
		 * literal can never be closed early.
		 *
		 * @param mixed $v Value.
		 * @return string
		 */
		private static function psq( $v ) {
			$s   = self::s( $v );
			$out = '';
			$len = strlen( $s );
			for ( $i = 0; $i < $len; $i++ ) {
				$c = $s[ $i ];
				if ( "'" === $c ) {
					$out .= "\\'";
				} elseif ( '\\' === $c ) {
					$next = ( $i + 1 < $len ) ? $s[ $i + 1 ] : '';
					$out .= ( '' === $next || '\\' === $next || "'" === $next ) ? '\\\\' : '\\';
				} else {
					$out .= $c;
				}
			}
			return $out;
		}

		/**
		 * Body of a double-quoted PHP string.
		 *
		 * @param mixed $v Value.
		 * @return string
		 */
		private static function pdq( $v ) {
			return addcslashes( self::s( $v ), '\\"$' );
		}

		/**
		 * PHP numeric literal when the value is numeric, otherwise a quoted string.
		 *
		 * @param mixed $v Value.
		 * @return string
		 */
		private static function pnum( $v ) {
			if ( is_int( $v ) || is_float( $v ) ) {
				return self::s( $v );
			}
			$s = self::s( $v );
			if ( preg_match( '/^[+-]?(\d+\.?\d*|\.\d+)([eE][+-]?\d+)?$/', $s ) ) {
				return $s;
			}
			return "'" . self::psq( $s ) . "'";
		}

		/**
		 * PHP literal for a JS value printed raw into PHP (booleans / numbers), otherwise a quoted string.
		 *
		 * @param mixed $v Value.
		 * @return string
		 */
		private static function plit( $v ) {
			if ( is_bool( $v ) || is_int( $v ) || is_float( $v ) ) {
				return self::s( $v );
			}
			$s = self::s( $v );
			if ( preg_match( '/^(true|false|null|[+-]?(\d+\.?\d*|\.\d+))$/i', $s ) ) {
				return $s;
			}
			return "'" . self::psq( $s ) . "'";
		}

		/**
		 * Text that ends up inside a PHP // comment: no line breaks, no "?>".
		 *
		 * @param mixed $v Value.
		 * @return string
		 */
		private static function pcomment( $v ) {
			$s = str_replace( array( "\r", "\n" ), '', self::s( $v ) );
			while ( false !== strpos( $s, '?>' ) ) {
				$s = str_replace( '?>', '', $s );
			}
			return $s;
		}

		/**
		 * Escape for a JS string literal. Existing backslash pairs are kept as they are (so normal
		 * values are unchanged); a closing quote, a line break or "${" can never end the literal.
		 *
		 * @param mixed  $v     Value.
		 * @param string $quote ' or " or ` .
		 * @return string
		 */
		private static function jesc( $v, $quote ) {
			$s   = self::s( $v );
			$out = '';
			$len = strlen( $s );
			for ( $i = 0; $i < $len; $i++ ) {
				$c = $s[ $i ];
				if ( '\\' === $c ) {
					if ( $i + 1 < $len ) {
						$out .= $c . $s[ $i + 1 ];
						++$i;
					} else {
						$out .= '\\\\';
					}
					continue;
				}
				if ( $c === $quote ) {
					$out .= '\\' . $c;
					continue;
				}
				if ( '`' === $quote ) {
					if ( '$' === $c && $i + 1 < $len && '{' === $s[ $i + 1 ] ) {
						$out .= '\\$';
						continue;
					}
				} elseif ( "\n" === $c ) {
					$out .= '\\n';
					continue;
				} elseif ( "\r" === $c ) {
					$out .= '\\r';
					continue;
				} elseif ( "\xE2" === $c && $i + 2 < $len && "\x80" === $s[ $i + 1 ] && ( "\xA8" === $s[ $i + 2 ] || "\xA9" === $s[ $i + 2 ] ) ) {
					$out .= ( "\xA8" === $s[ $i + 2 ] ) ? '\\u2028' : '\\u2029';
					$i   += 2;
					continue;
				}
				$out .= $c;
			}
			return $out;
		}

		/**
		 * JS single-quoted string body.
		 *
		 * @param mixed $v Value.
		 * @return string
		 */
		private static function jsq( $v ) {
			return self::jesc( $v, "'" );
		}

		/**
		 * JS double-quoted string body.
		 *
		 * @param mixed $v Value.
		 * @return string
		 */
		private static function jdq( $v ) {
			return self::jesc( $v, '"' );
		}

		/**
		 * JS template literal body.
		 *
		 * @param mixed $v Value.
		 * @return string
		 */
		private static function jtl( $v ) {
			return self::jesc( $v, '`' );
		}

		/**
		 * JS literal for a value the JS generator printed raw (booleans / numbers).
		 *
		 * @param mixed $v Value.
		 * @return string
		 */
		private static function jlit( $v ) {
			if ( is_bool( $v ) || is_int( $v ) || is_float( $v ) || null === $v || self::u() === $v ) {
				return self::s( $v );
			}
			if ( is_string( $v ) && preg_match( '/^[+-]?(\d+\.?\d*|\.\d+)([eE][+-]?\d+)?$/', $v ) ) {
				return $v;
			}
			return (string) wp_json_encode( is_array( $v ) ? $v : self::s( $v ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}

		/**
		 * A quoted token such as "classic" / "image" that the JS printed raw into JS.
		 *
		 * @param mixed $v Value.
		 * @return string
		 */
		private static function jtok( $v ) {
			if ( is_string( $v ) && preg_match( '/^("[A-Za-z0-9_ -]*"|[A-Za-z_][A-Za-z0-9_]*)$/', $v ) ) {
				return $v;
			}
			return self::jlit( $v );
		}

		/**
		 * JS comparison operator from the condition builder.
		 *
		 * @param mixed $v Operator.
		 * @return string
		 */
		private static function op( $v ) {
			$s = self::s( $v );
			return in_array( $s, self::JS_OPERATORS, true ) ? $s : '==';
		}

		/**
		 * Join a list like Array.prototype.toString().
		 *
		 * @param array $list List.
		 * @return string
		 */
		private static function join( $list ) {
			return self::s( array_values( $list ) );
		}

		/**
		 * Random id like keyUniqueID(): 6 base36 chars + year.
		 *
		 * @return string
		 */
		private function key_unique_id() {
			return self::rand36( 6 ) . $this->year;
		}

		/**
		 * Random id like ThreeDigitUnique(): 2 base36 chars + year.
		 *
		 * @return string
		 */
		private function three_digit_unique() {
			return self::rand36( 2 ) . $this->year;
		}

		/**
		 * Random number like UniqueNumber().
		 *
		 * @return string
		 */
		private static function unique_number() {
			return (string) wp_rand( 0, 999999 );
		}

		/**
		 * Random base36 string.
		 *
		 * @param int $n Length.
		 * @return string
		 */
		private static function rand36( $n ) {
			$chars = '0123456789abcdefghijklmnopqrstuvwxyz';
			$out   = '';
			for ( $i = 0; $i < $n; $i++ ) {
				$out .= $chars[ wp_rand( 0, 35 ) ];
			}
			return $out;
		}

		/* ------------------------------------------------------------------ Input normalisation */

		/**
		 * Restrict controller names / unique ids / condition names to identifiers, once, so every
		 * place that prints them (JS variables, PHP array keys, selectors, placeholders) agrees.
		 *
		 * @param mixed $controllers List of controllers.
		 * @return mixed
		 */
		private static function sanitize_controllers( $controllers ) {
			if ( ! is_array( $controllers ) ) {
				return $controllers;
			}
			foreach ( $controllers as $i => $controller ) {
				if ( ! is_array( $controller ) ) {
					continue;
				}
				foreach ( array( 'name', 'unique_id' ) as $key ) {
					if ( isset( $controller[ $key ] ) && ( is_string( $controller[ $key ] ) || is_int( $controller[ $key ] ) || is_float( $controller[ $key ] ) ) ) {
						$controller[ $key ] = self::ident( $controller[ $key ] );
					}
				}
				$controller = self::sanitize_conditions( $controller );
				if ( isset( $controller['fields'] ) ) {
					$controller['fields'] = self::sanitize_controllers( $controller['fields'] );
				}
				$controllers[ $i ] = $controller;
			}
			return $controllers;
		}

		/**
		 * Sanitize condition names of a controller or section.
		 *
		 * @param array $obj Controller / section.
		 * @return array
		 */
		private static function sanitize_conditions( $obj ) {
			if ( isset( $obj['condition_value']['values'] ) && is_array( $obj['condition_value']['values'] ) ) {
				foreach ( $obj['condition_value']['values'] as $j => $cnd ) {
					if ( is_array( $cnd ) && isset( $cnd['name'] ) && ( is_string( $cnd['name'] ) || is_int( $cnd['name'] ) ) ) {
						$obj['condition_value']['values'][ $j ]['name'] = self::ident( $cnd['name'] );
					}
				}
			}
			return $obj;
		}

		/**
		 * Sections of a tab ( layout / style ) with sanitized names.
		 *
		 * @param mixed $sections Sections.
		 * @return array
		 */
		private static function sanitize_sections( $sections ) {
			if ( ! is_array( $sections ) ) {
				return array();
			}
			foreach ( $sections as $i => $section ) {
				if ( ! is_array( $section ) ) {
					$sections[ $i ] = array();
					continue;
				}
				$section = self::sanitize_conditions( $section );
				if ( isset( $section['inner_sec'] ) ) {
					$section['inner_sec'] = self::sanitize_controllers( $section['inner_sec'] );
				}
				$sections[ $i ] = $section;
			}
			return array_values( $sections );
		}

		/**
		 * List value or empty array.
		 *
		 * @param mixed $v Value.
		 * @return array
		 */
		private static function arr( $v ) {
			return is_array( $v ) ? array_values( $v ) : array();
		}

		/* ------------------------------------------------------------------ DOM helpers (DOMParser) */

		/**
		 * Html_validation(): body.innerHTML of the template, made safe for a JS template literal,
		 * quotes escaped and rel="noopener" added to links.
		 *
		 * @param string $html Raw HTML.
		 * @return string
		 */
		private function html_validation( $html ) {
			$doc  = Wdkit_Generator_Gutenberg_Dom::parse( $html );
			$data = Wdkit_Generator_Gutenberg_Dom::inner_html( Wdkit_Generator_Gutenberg_Dom::body( $doc ) );
			// The template is printed inside JS template literals: user text must not close them or open ${ }.
			$data = self::jtl( $data );
			$data = str_replace( "'", "\\'", $data );
			return $this->url_condition( $data );
		}

		/**
		 * URL_condition(): add noopener to every link.
		 *
		 * @param string $data HTML.
		 * @return string
		 */
		private function url_condition( $data ) {
			$doc = Wdkit_Generator_Gutenberg_Dom::parse( $data );
			foreach ( Wdkit_Generator_Gutenberg_Dom::query_tag( $doc, 'a' ) as $a_tag ) {
				$old_html  = Wdkit_Generator_Gutenberg_Dom::outer_html( $a_tag );
				$rel_value = self::js_trim( (string) $a_tag->get_attr( 'rel' ) );
				if ( false === strpos( $rel_value, 'noopener' ) ) {
					$a_tag->set_attr( 'rel', ( '' !== $rel_value ) ? $rel_value . ' noopener' : 'noopener' );
					$data = self::rep_all( $data, $old_html, Wdkit_Generator_Gutenberg_Dom::outer_html( $a_tag ) );
				}
			}
			return $data;
		}

		/**
		 * Get_loop_html(): outerHTML of every [data-name] element; normalises $this->data when found.
		 *
		 * @param string $name Controller name.
		 * @return array|null
		 */
		private function get_loop_html( $name ) {
			$doc   = Wdkit_Generator_Gutenberg_Dom::parse( $this->data );
			$found = Wdkit_Generator_Gutenberg_Dom::query_attr( $doc, 'data-' . self::s( $name ) );
			if ( empty( $found ) ) {
				return null;
			}
			$this->data = Wdkit_Generator_Gutenberg_Dom::inner_html( Wdkit_Generator_Gutenberg_Dom::head( $doc ) ) . Wdkit_Generator_Gutenberg_Dom::inner_html( Wdkit_Generator_Gutenberg_Dom::body( $doc ) );
			$html       = array();
			foreach ( $found as $el ) {
				$html[] = Wdkit_Generator_Gutenberg_Dom::outer_html( $el );
			}
			return $html;
		}

		/**
		 * [attr] matches in an HTML string parsed as a document (or only inside its body).
		 *
		 * @param string $html      HTML.
		 * @param string $attr      Attribute.
		 * @param bool   $body_only Query from the body element.
		 * @return Wdkit_Generator_Gutenberg_Node[]
		 */
		private static function find_attr( $html, $attr, $body_only = false ) {
			$doc = Wdkit_Generator_Gutenberg_Dom::parse( $html );
			return Wdkit_Generator_Gutenberg_Dom::query_attr( $body_only ? Wdkit_Generator_Gutenberg_Dom::body( $doc ) : $doc, $attr );
		}

		/* ------------------------------------------------------------------ Conditions */

		/**
		 * Condition_value() of the section panels.
		 *
		 * @param mixed $switcher Section "conditions" flag.
		 * @param mixed $object   condition_value.
		 * @return string
		 */
		private function section_condition( $switcher, $object ) {
			$condition = '';
			if ( self::t( self::g( $object, 'relation' ) ) && true === $switcher ) {
				$rel      = $object['relation'];
				$relation = ( 'or' === $rel ) ? '||' : ( ( 'and' === $rel ) ? '&&' : '||' );
				foreach ( self::arr( self::g( $object, 'values' ) ) as $c ) {
					$name = self::g( $c, 'name' );
					if ( self::t( $name ) && self::t( self::g( $c, 'operator' ) ) ) {
						$condition .= ( '' !== $condition ) ? $relation : '(';
						if ( in_array( $name, $this->switcher_array, true ) ) {
							$condition .= self::leq( self::g( $c, 'operator' ), '!=' ) ? ' !' . self::s( $name ) . ' ' : ' ' . self::s( $name ) . ' ';
						} elseif ( self::leq( self::g( $c, 'value' ), 'true' ) || self::leq( self::g( $c, 'value' ), 'false' ) || self::leq( self::g( $c, 'value' ), 'null' ) ) {
							$condition .= ' ' . self::s( $name ) . ' ' . self::op( $c['operator'] ) . ' ' . self::s( $c['value'] ) . ' ';
						} else {
							$condition .= ' ' . self::s( $name ) . ' ' . self::op( $c['operator'] ) . ' "' . self::jdq( self::g( $c, 'value' ) ) . '" ';
						}
					}
				}
				if ( '' !== $condition ) {
					$condition .= ') &&';
				}
			}
			return $condition;
		}

		/**
		 * Condition_value() inside Temp_component().
		 *
		 * @param mixed  $switcher       "conditions" flag.
		 * @param mixed  $object         condition_value.
		 * @param string $loop           Loop name.
		 * @param array  $switcher_array Switchers (null when not passed).
		 * @return string
		 */
		private static function component_condition( $switcher, $object, $loop, $switcher_array ) {
			$condition = '';
			$values    = self::t( $loop ) ? 'value.' : '';
			if ( self::t( $object ) && self::t( self::g( $object, 'relation' ) ) && self::t( $switcher ) && true === $switcher ) {
				$rel      = self::g( $object, 'relation' );
				$relation = ( 'or' === $rel ) ? '||' : ( ( 'and' === $rel ) ? '&&' : '' );
				foreach ( self::arr( self::g( $object, 'values' ) ) as $c ) {
					$name = self::g( $c, 'name' );
					if ( self::t( $name ) && self::t( self::g( $c, 'operator' ) ) ) {
						$condition .= ( '' !== $condition ) ? $relation : '(';
						if ( is_array( $switcher_array ) && in_array( $name, $switcher_array, true ) ) {
							$condition .= self::leq( $c['operator'], '!=' ) ? ' !' . $values . self::s( $name ) . ' ' : ' ' . $values . self::s( $name ) . ' ';
						} elseif ( self::leq( self::g( $c, 'value' ), 'true' ) || self::leq( self::g( $c, 'value' ), 'false' ) || self::leq( self::g( $c, 'value' ), 'null' ) ) {
							$condition .= ' ' . $values . self::s( $name ) . ' ' . self::op( $c['operator'] ) . ' ' . self::s( $c['value'] ) . ' ';
						} else {
							$condition .= ' ' . $values . self::s( $name ) . ' ' . self::op( $c['operator'] ) . ' "' . self::jdq( self::g( $c, 'value' ) ) . '" ';
						}
					}
				}
				if ( '' !== $condition ) {
					$condition .= ') &&';
				}
			}
			return $condition;
		}

		/**
		 * Condition_controller().
		 *
		 * @param array  $controller Controller.
		 * @param string $parent     Parent object name.
		 * @return string
		 */
		private function condition_controller( $controller, $parent = '' ) {
			$cc     = '';
			$values = self::arr( self::g( self::g( $controller, 'condition_value' ), 'values' ) );
			if ( self::t( self::g( $controller, 'conditions' ) ) && count( $values ) > 0 ) {
				$relation = ( 'or' === self::g( $controller['condition_value'], 'relation' ) ) ? '||' : '&&';
				$parent   = self::t( $parent ) ? self::s( $parent ) : '';
				foreach ( $values as $index => $cnd ) {
					$name = self::g( $cnd, 'name' );
					if ( self::t( $name ) && self::t( self::g( $cnd, 'operator' ) ) ) {
						$not = self::leq( $cnd['operator'], '!=' ) ? '!' : '';
						if ( in_array( $name, $this->switcher_array, true ) ) {
							$cc .= ( '' !== $parent ) ? $not . $parent . '?.' . self::s( $name ) : $not . self::s( $name );
						} elseif ( '' !== $parent ) {
							$cc .= '(' . $parent . '?.' . self::s( $name ) . ' ' . self::op( $cnd['operator'] ) . ' "' . self::jdq( self::g( $cnd, 'value' ) ) . '")';
						} else {
							$cc .= '(' . self::s( $name ) . ' ' . self::op( $cnd['operator'] ) . ' "' . self::jdq( self::g( $cnd, 'value' ) ) . '")';
						}
						if ( $index < count( $values ) - 1 ) {
							$cc .= $relation;
						}
					}
				}
			}
			return ( '' !== $cc ) ? '&& ( ' . $cc . ' )' : '';
		}

		/* ------------------------------------------------------------------ Temp_component() */

		/**
		 * RepeaterDefault( controller, 'gutenberg' ).
		 *
		 * @param array $c Controller.
		 * @return string
		 */
		private static function repeater_default( $c ) {
			$type = self::g( $c, 'type' );
			$name = self::s( self::g( $c, 'name' ) );
			if ( 'select' === $type ) {
				return self::t_( <<<'WDKIT_TPL'
'%%0%%' => '%%1%%',

WDKIT_TPL, array( $name, self::rv( self::g( self::g( $c, 'select_defaultValue' ), 0 ) ) ) );
			} elseif ( 'choose' === $type ) {
				return self::t_( <<<'WDKIT_TPL'
'%%0%%' => '%%1%%',

WDKIT_TPL, array( $name, self::rv( self::g( $c, 'align_defaultValue' ) ) ) );
			} elseif ( 'select2' === $type ) {
				$value = '';
				$dv    = self::g( $c, 'select2_defaultValue' );
				if ( self::t( $dv ) ) {
					if ( ! self::t( self::g( $c, 'multiple' ) ) ) {
						$first = self::g( $dv, 0 );
						$value = "'" . $name . "' => ['value' => '" . self::rv( self::g( $first, 'value' ) ) . "', 'label' => '" . self::rv( self::g( $first, 'lable' ) ) . "']";
					} else {
						$value .= "'" . $name . "' => array(";
						foreach ( self::arr( $dv ) as $d ) {
							$value .= "['value' => '" . self::rv( self::g( $d, 'value' ) ) . "', 'label' => '" . self::rv( self::g( $d, 'lable' ) ) . "'],";
						}
						$value .= '),';
					}
				}
				return $value;
			} elseif ( 'dimension' === $type ) {
				return self::t_( <<<'WDKIT_TPL'
'%%0%%' => '',

WDKIT_TPL, array( $name ) );
			} elseif ( 'slider' === $type ) {
				return self::t_( <<<'WDKIT_TPL'
'%%0%%' => '',

WDKIT_TPL, array( $name ) );
			} elseif ( 'selecttemplate' === $type ) {
				return self::t_( <<<'WDKIT_TPL'
'%%0%%' => '%%1%%',

WDKIT_TPL, array( $name, self::psq( self::g( $c, 's_template_defaultValue' ) ) ) );
			} elseif ( 'switcher' === $type ) {
				$dv = self::g( $c, 'defaultValue' );
				return self::t_( <<<'WDKIT_TPL'
'%%0%%' => %%1%%,

WDKIT_TPL, array( $name, self::t( self::rv_raw( $dv ) ) ? self::plit( self::rv_raw( $dv ) ) : 'false' ) );
			} elseif ( 'media' === $type ) {
				return self::t_( <<<'WDKIT_TPL'
'%%0%%' => array(
                'url' => '%%1%%',
                'Id' => '',
            ),
WDKIT_TPL, array( $name, self::rv( self::g( $c, 'defaultValue' ) ) ) );
			} elseif ( 'gallery' === $type ) {
				$dv = self::g( $c, 'defaultValue' );
				return self::t_( <<<'WDKIT_TPL'
'%%0%%' => array(
                            (object) array('url' => '%%1%%', 'Id' => ''),
                          ),
WDKIT_TPL, array( $name, self::t( $dv ) ? self::rv( $dv ) : '' ) );
			} elseif ( 'url' === $type ) {
				return self::t_(
					<<<'WDKIT_TPL'
'%%0%%' => array(
                    'url' => '%%1%%',
                    %%2%%
                    %%3%%
                ),
WDKIT_TPL,
					array(
						$name,
						self::rv( self::g( $c, 'defaultValue' ) ),
						self::t( self::g( $c, 'is_external' ) ) ? "'target' => true," : '',
						self::t( self::g( $c, 'nofollow' ) ) ? "'nofollow' => 'no-follow'" : '',
					)
				);
			} elseif ( 'iconscontrol' === $type ) {
				return self::t_( <<<'WDKIT_TPL'
'%%0%%' => '%%1%%', 

WDKIT_TPL, array( $name, self::rv( self::g( $c, 'defaultValue' ) ) ) );
			} elseif ( 'headingtags' === $type ) {
				$d_val = self::rv( self::g( self::g( $c, 'select_defaultValue' ), 0 ) );
				return self::t_( <<<'WDKIT_TPL'
'%%0%%' => esc_html__('%%1%%', '%%2%%'), 

WDKIT_TPL, array( $name, $d_val, self::TEXTDOMAIN ) );
			}
			$d_val = self::rv( self::g( $c, 'defaultValue' ) );
			if ( in_array( $type, array( 'text', 'textarea', 'number', 'headingtags', 'heading' ), true ) ) {
				return self::t_( <<<'WDKIT_TPL'
'%%0%%' => esc_html__('%%1%%', '%%2%%'), 

WDKIT_TPL, array( $name, $d_val, self::TEXTDOMAIN ) );
			}
			return self::t_( <<<'WDKIT_TPL'
'%%0%%' => '%%1%%', 

WDKIT_TPL, array( $name, $d_val ) );
		}

		/**
		 * Replaceinpvalue() for a single-quoted PHP string body ('' for undefined/null).
		 *
		 * @param mixed $v Value.
		 * @return string
		 */
		private static function rv( $v ) {
			if ( null === $v || self::u() === $v ) {
				return '';
			}
			return self::psq( $v );
		}

		/**
		 * Replaceinpvalue() value semantics (undefined/null become '').
		 *
		 * @param mixed $v Value.
		 * @return mixed
		 */
		private static function rv_raw( $v ) {
			return ( null === $v || self::u() === $v ) ? '' : $v;
		}

		/**
		 * The selector style block used by number / color / gradient / slider / choose / dimension.
		 *
		 * @param array  $item Controller.
		 * @param string $nha  Name suffix.
		 * @param string $tpl  Template.
		 * @return string
		 */
		private static function style_selectors( $item, $nha, $tpl ) {
			if ( ! ( self::t( self::g( $item, 'selectors' ) ) || self::t( self::g( $item, 'selector_value' ) ) ) ) {
				return '';
			}
			return self::t_( $tpl, array( self::psq( self::g( $item, 'selectors' ) ), self::psq( self::g( $item, 'selector_value' ) ), self::s( $item['name'] ), $nha ) );
		}

		/**
		 * The single 'selector' style block (border, shadows, background, typography, filter).
		 *
		 * @param array  $item Controller.
		 * @param string $tpl  Template.
		 * @return string
		 */
		private static function style_selector( $item, $tpl ) {
			if ( ! self::t( self::g( $item, 'selector' ) ) ) {
				return '';
			}
			return self::t_( $tpl, array( self::psq( $item['selector'] ) ) );
		}

		/**
		 * Temp_component( item, type, loop, nha, switcher_array, cpt_loop, select_opt ).
		 *
		 * @param array      $item           Controller.
		 * @param string     $type           'js' or 'php'.
		 * @param string     $loop           Parent repeater / popover name.
		 * @param string     $nha            Name suffix.
		 * @param array|null $switcher_array Switcher names.
		 * @param string     $cpt_loop       Extra onChange call.
		 * @param string     $select_opt     Options expression override.
		 * @return string
		 */
		private function temp_component( $item, $type, $loop = '', $nha = '', $switcher_array = null, $cpt_loop = '', $select_opt = '' ) {
			$js   = '';
			$php  = '';
			$it   = self::g( $item, 'type' );
			$name = self::s( self::g( $item, 'name' ) );
			$nha  = self::t( $nha ) ? (string) $nha : '';
			$loop = self::t( $loop ) ? (string) $loop : '';

			$condition = self::component_condition( self::g( $item, 'conditions' ), self::g( $item, 'condition_value' ), $loop, $switcher_array );
			$lbl       = ( self::t( self::g( $item, 'showLable' ) ) && self::t( self::g( $item, 'lable' ) ) ) ? 'label: __(`' . self::jtl( $item['lable'] ) . '`),' : '';
			$help      = self::t( self::g( $item, 'description' ) ) ? 'help: `' . self::jtl( $item['description'] ) . '`,' : '';
			$sep_dq    = self::t( self::g( $item, 'separator' ) ) ? 'separator:"' . self::jdq( $item['separator'] ) . '",' : '';
			$sep_sq    = self::t( self::g( $item, 'separator' ) ) ? "separator:'" . self::jsq( $item['separator'] ) . "'," : '';
			$inl       = self::t( self::g( $item, 'lableBlock' ) ) ? 'inlineblock:false,' : '';
			$val       = ( '' !== $loop ) ? 'value.' . $name : $name . $nha;
			$ph        = self::t( self::g( $item, 'placeHolder' ) ) ? 'placeholder:`' . self::jtl( $item['placeHolder'] ) . '`,' : '';
			$dyn_true  = self::t( self::g( $item, 'dynamic' ) ) ? 'dynamic: true,' : '';
			$dyn_arr   = self::t( self::g( $item, 'dynamic' ) ) ? "dynamic: [true, '" . $name . "']," : '';
			$onchg     = ( '' !== $loop ) ? 'onChange: v => { value.' . $name . ' = v; onChange(value); },' : 'onChange: (value) => setAttributes({ ' . $name . $nha . ': value }),';
			$onchg_cpt = ( '' !== $loop ) ? 'onChange: v => { value.' . $name . ' = v; onChange(value); },' : 'onChange: (value) => {setAttributes({ ' . $name . $nha . ': value }) ' . ( self::t( $cpt_loop ) ? $cpt_loop : '' ) . '},';
			$responsive = self::t( self::g( $item, 'responsive' ) );

			if ( 'text' === $it ) {
				$js  .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_Text, {
                %%1%%
                type: "%%2%%",
                value: %%3%%,
                %%4%%
                %%5%%
                %%6%%
                %%7%%
                %%8%%
                %%9%%
            }),

WDKIT_TPL, array( $condition, $lbl, $it, $val, $ph, $dyn_true, $help, $sep_dq, $inl, $onchg_cpt ) );
				$php .= self::t_( <<<'WDKIT_TPL'
'%%0%%%%1%%' => array(
            'type' => 'string',
            'default' => '%%2%%'
        ),

WDKIT_TPL, array( $name, $nha, self::rv( self::g( $item, 'defaultValue' ) ) ) );
			} elseif ( 'url' === $it ) {
				$js  .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_Url, {
                %%1%%
                type: "%%2%%",
                value: %%3%%,
                %%4%%
                %%5%%
                %%6%%
                %%7%%
                %%8%%
                %%9%%
            }),

WDKIT_TPL, array( $condition, $lbl, $it, $val, $dyn_arr, $help, $ph, $sep_dq, $inl, $onchg ) );
				$php .= self::t_(
					<<<'WDKIT_TPL'
'%%0%%%%1%%' => array(
            'type' => 'object',
            'default' => array(
                'url' => '%%2%%',
                %%3%%
                %%4%%
            ),

        ),

WDKIT_TPL,
					array(
						$name,
						$nha,
						self::rv( self::g( $item, 'defaultValue' ) ),
						self::t( self::g( $item, 'is_external' ) ) ? "'target' => true," : '',
						self::t( self::g( $item, 'nofollow' ) ) ? "'nofollow' => 'no-follow'" : '',
					)
				);
			} elseif ( 'number' === $it ) {
				$js  .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_Text, {
                %%1%%
                type: "%%2%%",
                value: %%3%%,
                %%4%%
                %%5%%
                %%6%%
                %%7%%
                %%8%%
                %%9%%
            }),

WDKIT_TPL, array( $condition, $lbl, $it, $val, $dyn_true, $help, $ph, $sep_dq, $inl, $onchg_cpt ) );
				$php .= self::t_( <<<'WDKIT_TPL'
'%%0%%%%1%%' => array(
        'type' => 'string',
        'default' => '%%2%%',
        %%3%%
    ),

WDKIT_TPL, array( $name, $nha, self::rv( self::g( $item, 'defaultValue' ) ), self::style_selectors( $item, $nha, <<<'WDKIT_TPL'
'style' => array(
            (object) array(
                'selector' => '{{PLUS_WRAP}} %%0%%{%%1%%:{{%%2%%%%3%%}};}',
            ),
        ),
WDKIT_TPL ) ) );
			} elseif ( 'select' === $it ) {
				$options = '';
				$opts    = self::arr( self::g( $item, 'options' ) );
				if ( count( $opts ) > 0 ) {
					$options .= '[';
					foreach ( $opts as $opt ) {
						$options .= "['" . self::jsq( self::g( $opt, 'value' ) ) . "',__('" . self::jsq( self::g( $opt, 'lable' ) ) . "')],";
					}
					$options .= ']';
				}
				$js  .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_Select, {
                %%1%%
                options:%%2%%,
                %%3%%
                %%4%%
                %%5%%
                value: %%6%%,
                %%7%%
            }),

WDKIT_TPL, array( $condition, $lbl, self::t( $select_opt ) ? $select_opt : $options, $sep_dq, $help, $inl, $val, $onchg_cpt ) );
				$php .= self::t_( <<<'WDKIT_TPL'
'%%0%%%%1%%' => array(
            'type' => 'string',
            'default' => '%%2%%'
        ),

WDKIT_TPL, array( $name, $nha, self::rv( self::g( self::g( $item, 'select_defaultValue' ), 0 ) ) ) );
			} elseif ( 'select2' === $it ) {
				$options = '';
				$opts    = self::arr( self::g( $item, 'options' ) );
				if ( count( $opts ) > 0 ) {
					$options .= '[';
					foreach ( $opts as $opt ) {
						$options .= "{'value' : `" . self::jtl( self::g( $opt, 'value' ) ) . "`, 'label' : __(`" . self::jtl( self::g( $opt, 'lable' ) ) . '`)},';
					}
					$options .= ']';
				}
				$d_val = array();
				$dv    = self::g( $item, 'select2_defaultValue' );
				if ( is_array( $dv ) && count( $dv ) > 0 ) {
					if ( ! self::t( self::g( $item, 'multiple' ) ) ) {
						$first = self::g( $dv, 0 );
						$d_val = "'value' => '" . self::rv( self::g( $first, 'value' ) ) . "', 'label' => '" . self::rv( self::g( $first, 'lable' ) ) . "'";
					} else {
						foreach ( self::arr( $dv ) as $d ) {
							$d_val[] = "['value' => '" . self::rv( self::g( $d, 'value' ) ) . "', 'label' => '" . self::rv( self::g( $d, 'lable' ) ) . "']";
						}
					}
				}
				$multi = self::t( self::g( $item, 'multiple' ) ) ? 'isMulti: ' . self::jlit( $item['multiple'] ) . ',' : '';
				$js   .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_select2, {
                %%1%%
                options:%%2%%,
                %%3%%
                %%4%%
                %%5%%
                %%6%%
                value: %%7%%,
                %%8%%
            }),

WDKIT_TPL, array( $condition, $lbl, $options, $sep_dq, $inl, $help, $multi, $val, $onchg ) );
				$php  .= self::t_( <<<'WDKIT_TPL'
'%%0%%%%1%%' => array(
            'type' => 'string',
            'default' => array(%%2%%),
        ),

WDKIT_TPL, array( $name, $nha, is_array( $d_val ) ? self::join( $d_val ) : $d_val ) );
			} elseif ( 'textarea' === $it ) {
				$js  .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_TextArea, {
                %%1%%
                %%2%%
                %%3%%
                %%4%%
                rows:"%%5%%",
                value: %%6%%,
                %%7%%
                %%8%%
            }),

WDKIT_TPL, array( $condition, $lbl, $sep_dq, $inl, $help, self::jdq( self::g( $item, 'rows' ) ), $val, $dyn_true, $onchg ) );
				$php .= self::t_( <<<'WDKIT_TPL'
'%%0%%%%1%%' => array(
            'type' => 'string',
            'default' => '%%2%%',
        ),

WDKIT_TPL, array( $name, $nha, self::rv( self::g( $item, 'defaultValue' ) ) ) );
			} elseif ( 'dimension' === $it ) {
				$size_units = '';
				if ( self::t( self::g( $item, 'dimension_units' ) ) ) {
					foreach ( self::arr( $item['dimension_units'] ) as $unit ) {
						$size_units .= "'" . self::jsq( $unit ) . "',";
					}
				}
				$js .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_Dimension, {
            %%1%%
            value: %%2%%,
            noLock: false,
            unit: [%%3%%],
            %%4%%
            %%5%%
            %%6%%
            %%7%%
            %%8%%
        }),

WDKIT_TPL, array( $condition, $lbl, $val, $size_units, $sep_dq, $help, $inl, $onchg, $responsive ? <<<'WDKIT_TPL'
responsive: true,
            device: device,
            onDeviceChange: (value) => setDevice( value ),
WDKIT_TPL : '' ) );
				if ( $responsive ) {
					$dd      = self::g( $item, 'dimension_defaultValue' );
					$default = self::t_(
						<<<'WDKIT_TPL'
'default' => (object) array(
                'md' => array(
                    "top" => %%0%%,
                    "right" => %%1%%,
                    "bottom" => %%2%%,
                    "left" => %%3%%,
                ),
                "unit" => "%%4%%",
            ),
WDKIT_TPL,
						array(
							self::t( self::g( $dd, 'top' ) ) ? self::pnum( $dd['top'] ) : '""',
							self::t( self::g( $dd, 'right' ) ) ? self::pnum( $dd['right'] ) : '""',
							self::t( self::g( $dd, 'bottom' ) ) ? self::pnum( $dd['bottom'] ) : '""',
							self::t( self::g( $dd, 'left' ) ) ? self::pnum( $dd['left'] ) : '""',
							self::pdq( self::g( $dd, 'unit' ) ),
						)
					);
				} else {
					$default = "'default' => '',";
				}
				$php .= self::t_( <<<'WDKIT_TPL'
'%%0%%%%1%%' => array(
            'type' => 'object',
            %%2%%
            %%3%%
        ), 

WDKIT_TPL, array( $name, $nha, $default, self::style_selectors( $item, $nha, <<<'WDKIT_TPL'
'style' => array(
                (object) array(
                    'selector' => '{{PLUS_WRAP}} %%0%%{ %%1%%: {{%%2%%%%3%%}}}',
                ),
            ),
WDKIT_TPL ) ) );
			} elseif ( 'color' === $it ) {
				$class = self::t( self::g( $item, 'controlClass' ) ) ? "className:'" . self::jsq( $item['controlClass'] ) . "'," : '';
				$js   .= self::t_(
					<<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_Color, {
            %%1%%
            value: %%2%%,
            disableAlpha: %%3%%,
            disableGlobal: %%4%%,
            %%5%%
            %%6%%
            inlineblock: %%7%%,
            %%8%%
            %%9%%
            }), 

WDKIT_TPL,
					array(
						$condition,
						$lbl,
						$val,
						self::t( self::g( $item, 'alpha' ) ) ? 'false' : 'true',
						self::t( self::g( $item, 'global' ) ) ? 'false' : 'true',
						$sep_dq,
						$help,
						( true === self::g( $item, 'lableBlock' ) ) ? 'false' : 'true',
						$class,
						$onchg,
					)
				);
				$php .= self::t_( <<<'WDKIT_TPL'
'%%0%%%%1%%' => array(
            'type' => 'string',
            'default' => '%%2%%',
            %%3%%
        ), 

WDKIT_TPL, array( $name, $nha, self::rv( self::g( $item, 'defaultValue' ) ), self::style_selectors( $item, $nha, <<<'WDKIT_TPL'
'style' => array(
                (object) array(
                    'selector' => '{{PLUS_WRAP}} %%0%%{%%1%%:{{%%2%%%%3%%}};}',
                ),
            ),
WDKIT_TPL ) ) );
			} elseif ( 'gradientcolor' === $it ) {
				$js  .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_Gradient, {
            value: %%1%%,
            %%2%%
            %%3%%
            %%4%%
            %%5%%
            }), 

WDKIT_TPL, array( $condition, $val, $sep_dq, $help, $inl, $onchg ) );
				$php .= self::t_( <<<'WDKIT_TPL'
'%%0%%%%1%%' => array(
            'type' => 'string',
            'default' => '%%2%%',
            %%3%%
        ), 

WDKIT_TPL, array( $name, $nha, self::rv( self::g( $item, 'defaultValue' ) ), self::style_selectors( $item, $nha, <<<'WDKIT_TPL'
'style' => array(
                (object) array(
                    'selector' => '{{PLUS_WRAP}} %%0%%{%%1%%:{{%%2%%%%3%%}};}',
                ),
            ),
WDKIT_TPL ) ) );
			} elseif ( 'switcher' === $it ) {
				$sw_change = ( '' !== $loop ) ? 'onChange: v => { value.' . $name . " = (v == true ? '" . self::jsq( self::g( $item, 'return_value' ) ) . "' : v); onChange(value); }," : 'onChange: (value) => setAttributes({ ' . $name . ': value }),';
				$js       .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_Toggle, {
            %%1%%
            %%2%%
            value: %%3%%,
            %%4%%
            %%5%%
            }), 

WDKIT_TPL, array( $condition, $lbl, $help, $val, $responsive ? <<<'WDKIT_TPL'
responsive: true,
            device: device,
            onDeviceChange: (value) => setDevice( value ),
WDKIT_TPL : '', $sw_change ) );
				$php      .= self::t_( <<<'WDKIT_TPL'
'%%0%%%%1%%' => array(
            %%2%%
        ), 

WDKIT_TPL, array( $name, $nha, $responsive ? <<<'WDKIT_TPL'
'type' => 'object',
                'default' => [ 'md' => true,'sm' => false,'xs' => false ],
WDKIT_TPL : self::t_( <<<'WDKIT_TPL'
'type' => 'boolean',
                'default' => %%0%%,
WDKIT_TPL, array( self::leq( self::g( $item, 'defaultValue' ), true ) ? 'true' : 'false' ) ) ) );
			} elseif ( 'heading' === $it ) {
				$js  .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_Label_Heading, {
            label: __(`%%1%%`),
            value: %%2%%,
            %%3%%
            inlineblock: %%4%%,
            }), 

WDKIT_TPL, array( $condition, self::jtl( self::g( $item, 'lable' ) ), $val, $sep_dq, 'true' ) );
				$php .= self::t_( <<<'WDKIT_TPL'
'%%0%%%%1%%' => array(
            'type' => 'string',
        ), 

WDKIT_TPL, array( $name, $nha ) );
			} elseif ( 'border' === $it ) {
				$js  .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_Border, {
            %%1%%
            value: %%2%%,
            %%3%%
            %%4%%
            %%5%%
            responsive: true,
            device: device,
            onDeviceChange: (value) => setDevice( value ),
            %%6%%
            }), 

WDKIT_TPL, array( $condition, $lbl, $val, $sep_dq, $help, $inl, $onchg ) );
				$php .= self::t_( <<<'WDKIT_TPL'
'%%0%%%%1%%' => array(
            'type' => 'object',
            'default' =>(object) array(
                'openBorder' => 0,
                'type' => '',
                'color' => '',
                'width' =>(object) array(
                    'md' =>(object)array(
                        'top' => '',
                        'left' => '',
                        'bottom' => '',
                        'right' => '',
                    ),
                    'sm' =>(object)array(),
                    'xs' =>(object)array(),
                    "unit" => "",
                ),
            ),
            %%2%%

        ), 

WDKIT_TPL, array( $name, $nha, self::style_selector( $item, <<<'WDKIT_TPL'
'style' => array(
                (object) array(
                    'selector' => '{{PLUS_WRAP}} %%0%%',
                ),
            ),
WDKIT_TPL ) ) );
			} elseif ( 'boxshadow' === $it ) {
				$js  .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_BoxShadow, {
            %%1%%
            value: %%2%%,
            %%3%%
            %%4%%
            %%5%%
            %%6%%
            }), 

WDKIT_TPL, array( $condition, $lbl, $val, $sep_dq, $inl, $help, $onchg ) );
				$php .= self::t_( <<<'WDKIT_TPL'
'%%0%%%%1%%' => array(
            'type' => 'object',
            'default' =>(object) array(
                'openShadow' => 0,
                'inset' => 0,
                'horizontal' => 0,
                'vertical' => 4,
                'blur' => 8,
                'spread' => 0,
                'color' => "rgba(0,0,0,0.40)",
            ),
            %%2%%
            ), 

WDKIT_TPL, array( $name, $nha, self::style_selector( $item, <<<'WDKIT_TPL'
'style' => array(
                    (object) array(
                        'selector' => '{{PLUS_WRAP}} %%0%%',
                    ),
                ),
WDKIT_TPL ) ) );
			} elseif ( 'textshadow' === $it ) {
				$js  .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_BoxShadow, {
            %%1%%
            value: %%2%%,
            istextShadow: true,
            %%3%%
            %%4%%
            %%5%%
            %%6%%
            }), 

WDKIT_TPL, array( $condition, $lbl, $val, $sep_dq, $help, $inl, $onchg ) );
				$php .= self::t_( <<<'WDKIT_TPL'
'%%0%%%%1%%' => array(
            'type' => 'object',
            'default' =>(object) array(
                'openShadow' => 0,
                'typeShadow' => 'text-shadow', //"text-shadow" Or "drop-shadow"
                'horizontal' => 2,
                'vertical' => 3,
                'blur' => 2,
                'color' => "rgba(0,0,0,0.5)",
            ),
            %%2%%
        ), 

WDKIT_TPL, array( $name, $nha, self::style_selector( $item, <<<'WDKIT_TPL'
'style' => array(
                (object) array(
                    'selector' => '{{PLUS_WRAP}} %%0%%',
                ),
            ),
WDKIT_TPL ) ) );
			} elseif ( 'background' === $it ) {
				$bg_js  = array();
				$bg_php = array();
				foreach ( self::arr( self::g( $item, 'types' ) ) as $src ) {
					if ( '"classic"' === $src ) {
						$bg_js[]  = '"color"';
						$bg_js[]  = '"image"';
						$bg_php[] = '"color"';
						$bg_php[] = '"image"';
					} else {
						$bg_js[]  = self::jtok( $src );
						$bg_php[] = ( is_string( $src ) && preg_match( '/^"[A-Za-z0-9_ -]*"$/', $src ) ) ? $src : "'" . self::psq( $src ) . "'";
					}
				}
				$js  .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_Background, {
            %%1%%
            value: %%2%%,
            sources: [%%3%%],
            %%4%%
            %%5%%
            %%6%%
            }), 

WDKIT_TPL, array( $condition, $lbl, $val, implode( ',', $bg_js ), $sep_sq, $help, $onchg ) );
				$php .= self::t_( <<<'WDKIT_TPL'
'%%0%%%%1%%' => array(
            'type' => 'object',
            'default' =>(object) array(
            'openBg'=> 0,
            'bgType' => %%2%%,
            'videoSource' => 'local',
            'bgDefaultColor' => '',
            'bgGradient' =>(object) array('color1' => '#16d03e', 'color2' => '#1f91f3', 'type' => 'linear', 'direction' => '90', 'start' => 5, 'stop' => 80, 'radial' => 'center', 'clip' => false),
            ),
            %%3%%
        ), 

WDKIT_TPL, array( $name, $nha, count( $bg_php ) > 0 ? $bg_php[0] : '""', self::style_selector( $item, <<<'WDKIT_TPL'
'style' => array(
                (object) array(
                    'selector' => '{{PLUS_WRAP}} %%0%%',
                ),
            ),
WDKIT_TPL ) ) );
			} elseif ( 'typography' === $it ) {
				$js  .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_Typography, {
            %%1%%
            value: %%2%%,
            %%3%%
            %%4%%
            %%5%%
            device: device,
            onDeviceChange: (value) => setDevice( value ),
            }), 

WDKIT_TPL, array( $condition, $lbl, $val, $onchg, $sep_sq, $help ) );
				$php .= self::t_( <<<'WDKIT_TPL'
'%%0%%%%1%%' => array(
            'type' => 'object',
            'default'=>(object) array(
                'openTypography' => 0,
                'size' => array('md' => 20, 'unit' => 'px'),
                'height' => array('md' => 22, 'unit' => 'px'),
                'spacing' => array('md' => 0.1, 'unit' => 'px'),
                'fontFamily' => array(
                    'family' => '',
                    'fontWeight' => 400,
                ),
                'fontStyle' => 'Default',
                'textTransform' => 'None',
                'textDecoration' => 'Default',
            ),
            %%2%%
        ), 

WDKIT_TPL, array( $name, $nha, self::style_selector( $item, <<<'WDKIT_TPL'
'style' => array(
                (object) array(
                    'selector' => '{{PLUS_WRAP}} %%0%%',
                ),
            ),
WDKIT_TPL ) ) );
			} elseif ( 'cssfilter' === $it ) {
				$js  .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_CssFilter, {
            %%1%%
            %%2%%
            value: %%3%%,
            %%4%%
            %%5%%
            }), 

WDKIT_TPL, array( $condition, $lbl, $help, $val, $onchg, $sep_sq ) );
				$php .= self::t_( <<<'WDKIT_TPL'
'%%0%%%%1%%' => array(
            'type' => 'object',
            'default' => array(
                'openFilter' => false,
                'blur' => 0,
                'brightness' => 100,
                'contrast' => 100,
                'saturate' => 100,
                'hue' => 0,
            ),
            %%2%%
        ), 

WDKIT_TPL, array( $name, $nha, self::style_selector( $item, <<<'WDKIT_TPL'
'style' => array(
                (object) array(
                    'selector' => '{{PLUS_WRAP}} %%0%%',
                ),
            ),
WDKIT_TPL ) ) );
			} elseif ( 'media' === $it ) {
				$types = self::g( $item, 'media_types' );
				$mt    = 'type: [],';
				if ( is_array( $types ) && count( $types ) > 0 ) {
					$tok = array();
					foreach ( self::arr( $types ) as $t ) {
						$tok[] = self::jtok( $t );
					}
					$mt = 'type: [' . implode( ',', $tok ) . '],';
				} elseif ( is_string( $types ) && '' !== $types ) {
					$mt = 'type: [' . self::jtok( $types ) . '],';
				}
				$js  .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_Media, {
                %%1%%
                multiple: false,
                %%2%%
                value: %%3%%,
                %%4%%
                %%5%%
                %%6%%
                panel: true,
                %%7%%
                %%8%%
            }), 

WDKIT_TPL, array( $condition, $lbl, $sep_sq, $val, $dyn_arr, $help, $mt, $inl, $onchg ) );
				$php .= self::t_( <<<'WDKIT_TPL'
'%%0%%%%1%%' => array(
            'type' => 'object',
            'default' => array(
                'url' => '%%2%%',
                'Id' => '',
            ),
        ), 

WDKIT_TPL, array( $name, $nha, self::rv( self::g( $item, 'defaultValue' ) ) ) );
			} elseif ( 'gallery' === $it ) {
				$js  .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_Media, {
            %%1%%
            %%2%%
            %%3%%
            multiple: true,
            type: ['image'],
            %%4%%
            value: %%5%%,
            panel: true,
            %%6%%
            %%7%%
            }), 

WDKIT_TPL, array( $condition, $lbl, $help, $dyn_arr, $sep_sq, $val, $inl, $onchg ) );
				$php .= self::t_( <<<'WDKIT_TPL'
'%%0%%%%1%%' => array(
            'type' => 'array',
            'default' => array(
                (object) array('url' => '%%2%%', 'Id' => ''),
            ),
        ), 

WDKIT_TPL, array( $name, $nha, self::t( self::g( $item, 'defaultValue' ) ) ? self::rv( $item['defaultValue'] ) : '' ) );
			} elseif ( 'iconscontrol' === $it ) {
				$js  .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_IconList, {
            %%1%%
            %%2%%
            value: %%3%%,
            %%4%%
            %%5%%
            }), 

WDKIT_TPL, array( $condition, $lbl, $help, $val, $sep_sq, $onchg ) );
				$php .= self::t_( <<<'WDKIT_TPL'
'%%0%%%%1%%' => array(
            'type' => 'string',
            'default'=> '%%2%%',
        ), 

WDKIT_TPL, array( $name, $nha, self::rv( self::g( $item, 'defaultValue' ) ) ) );
			} elseif ( 'slider' === $it ) {
				$range_units = '';
				foreach ( self::arr( self::g( $item, 'size_units' ) ) as $units ) {
					if ( self::leq( self::g( $units, 'checked' ), true ) ) {
						$range_units .= "'" . self::jsq( self::g( $units, 'type' ) ) . "', ";
					}
				}
				$lv   = ( '' !== $loop ) ? 'value.' : '';
				$vars = array( $condition, $lbl, $sep_sq, $val, $help );
				for ( $line = 0; $line < 3; $line++ ) {
					// "<min|max|step>: v && v.unit ? nameFunction(v.unit, '...') : n," with v = value.name+nha.
					array_push( $vars, $lv, $name, $nha, $lv, $name, $nha, $name, $lv, $name, $nha );
				}
				$show   = $responsive && self::t( self::g( $item, 'show_unit' ) );
				$vars[] = $show ? self::t_( <<<'WDKIT_TPL'

                unit: [%%0%%],
                responsive: true,
                device: device,
                onDeviceChange: (value) => this.setState({ device: value }),
WDKIT_TPL, array( $range_units ) ) : '';
				$vars[] = $onchg;
				$js    .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_Range, {
            %%1%%
            %%2%%
            value: %%3%%,
            %%4%%
            min: %%5%%%%6%%%%7%% && %%8%%%%9%%%%10%%.unit ? %%11%%Function(%%12%%%%13%%%%14%%.unit, 'min') : 0,
            max: %%15%%%%16%%%%17%% && %%18%%%%19%%%%20%%.unit ? %%21%%Function(%%22%%%%23%%%%24%%.unit, 'max') : 100,
            step: %%25%%%%26%%%%27%% && %%28%%%%29%%%%30%%.unit ? %%31%%Function(%%32%%%%33%%%%34%%.unit, 'step') : 1,
            %%35%%
            %%36%%
            }), 

WDKIT_TPL, $vars );
				$sd     = self::g( $item, 'slider_defaultValue' );
				$php   .= self::t_(
					<<<'WDKIT_TPL'
'%%0%%%%1%%' => array(
           %%2%%
            %%3%%
        ), 

WDKIT_TPL,
					array(
						$name,
						$nha,
						$show ? self::t_( <<<'WDKIT_TPL'
'type' => 'object',
            'default' => [ 
                // 'md' => %%0%%,
                "unit" => '%%1%%',
            ],
WDKIT_TPL, array( self::t( self::g( $sd, 1 ) ) ? self::pcomment( $sd[1] ) : '', self::psq( self::g( $sd, 0 ) ) ) ) : <<<'WDKIT_TPL'
'type' => 'string',
                'default' => '',
WDKIT_TPL,
						self::style_selectors( $item, $nha, <<<'WDKIT_TPL'
'style' => array(
                (object) array(
                    'selector' => '{{PLUS_WRAP}} %%0%%{%%1%%:{{%%2%%%%3%%}};}',
                ),
            ),
WDKIT_TPL ),
					)
				);
			} elseif ( 'choose' === $it ) {
				$options = '';
				$aopts   = self::arr( self::g( $item, 'align_option' ) );
				if ( count( $aopts ) > 0 ) {
					$options = '[';
					foreach ( $aopts as $d ) {
						$align_icon = self::g( $d, 'align_icon' );
						$icon       = ( self::leq( $align_icon, 'align_svg' ) || self::leq( $align_icon, 'align_title' ) ) ? '' : $align_icon;
						$options   .= self::t_(
							<<<'WDKIT_TPL'
{ label: __('%%0%%'), value: '%%1%%', title: __('%%2%%'), icon: '%%3%%', svg: '%%4%%' }, 

WDKIT_TPL,
							array(
								self::jsq( self::g( $d, 'align_lable' ) ),
								self::jsq( self::g( $d, 'align_value' ) ),
								self::jsq( self::t( self::g( $d, 'align_title' ) ) ? $d['align_title'] : self::g( $d, 'align_lable' ) ),
								self::jsq( $icon ),
								self::jsq( self::t( self::g( $d, 'align_svg' ) ) ? $d['align_svg'] : '' ),
							)
						);
					}
					$options .= ']';
				}
				$js  .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_RadioAdvanced, {
            %%1%%
            %%2%%
            %%3%%
            options : %%4%%,
            value: %%5%%,
            %%6%%
            %%7%%
            %%8%%
            }), 

WDKIT_TPL, array( $condition, $lbl, $sep_sq, $help, $options, $val, $inl, $responsive ? <<<'WDKIT_TPL'
responsive: true,
            device: device,
            onDeviceChange: (value) => setDevice( value ),
WDKIT_TPL : '', $onchg ) );
				$php .= self::t_( <<<'WDKIT_TPL'
'%%0%%%%1%%' => array(
            %%2%%
            %%3%%
        ), 

WDKIT_TPL, array( $name, $nha, $responsive ? <<<'WDKIT_TPL'
'type' => 'object',
                'default' => [ 'md' => '', 'sm' =>  '', 'xs' =>  'column' ],
WDKIT_TPL : <<<'WDKIT_TPL'
'type' => 'string',
                'default' => '',
WDKIT_TPL, self::style_selectors( $item, $nha, <<<'WDKIT_TPL'
'style' => array(
                (object) array(
                    'selector' => '{{PLUS_WRAP}} %%0%%{ %%1%%: {{%%2%%%%3%%}}; }',
                ),
            ),
WDKIT_TPL ) ) );
			} elseif ( 'popover' === $it ) {
				$fields_data = '';
				$fields_php  = '';
				$default     = '';
				$fields      = self::g( $item, 'fields' );
				foreach ( self::arr( $fields ) as $controller ) {
					$fields_data .= $this->temp_component( $controller, 'js', $name, '', $switcher_array );
				}
				foreach ( self::arr( $fields ) as $controller ) {
					$fields_php .= $this->temp_component( $controller, 'php' );
				}
				if ( self::t( $fields ) && count( self::arr( $fields ) ) > 0 ) {
					$default .= '[';
					foreach ( self::arr( $fields ) as $controller ) {
						$default .= self::repeater_default( $controller );
					}
					$default .= "]\n";
				}
				$js  .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_GroupPopover, {
            %%1%%
            value: %%2%%,
            %%3%%
            onChange: value => setAttributes({ %%4%%%%5%%: value }),
            },
            (value, onChange) => {
                return [
                    React.createElement(Fragment, null,
                        %%6%%
                    )]
            }), 

WDKIT_TPL, array( $condition, $lbl, $name . $nha, $help, $name, $nha, $fields_data ) );
				$php .= self::t_( <<<'WDKIT_TPL'
'%%0%%%%1%%' => array(
            'type' => 'object',
            'groupField' => array(
                (object) array(
                    %%2%%
                )
            ),
            'default' => %%3%%,
        ), 

WDKIT_TPL, array( $name, $nha, $fields_php, '' !== $default ? $default : '[]' ) );
			} elseif ( 'normalhover' === $it ) {
				$fields_php_normal = '';
				$js               .= $condition . ' React.createElement(Pmgc_Tabs, null, ';
				$labels            = self::g( $item, 'nha_array_lable' );
				foreach ( self::arr( self::g( $item, 'nha_array' ) ) as $index => $tab ) {
					if ( null === $tab ) {
						continue;
					}
					$lab = self::g( $labels, $index );
					if ( self::t( $lab ) ) {
						$lab        = self::s( $lab );
						$type_label = self::js_ucfirst( $lab );
					} elseif ( 0 === $index ) {
						$type_label = 'Normal';
					} elseif ( 1 === $index ) {
						$type_label = 'Hover';
					} elseif ( 2 === $index ) {
						$type_label = 'Active';
					} else {
						$type_label = 'Tab - ' . $index;
					}
					$js .= self::t_( <<<'WDKIT_TPL'
React.createElement(Pmgc_Tab, {
                                tabTitle: __('%%0%%')
                            }, 
WDKIT_TPL, array( self::jsq( $type_label ) ) );
					foreach ( self::arr( self::g( $item, 'fields' ) ) as $controller ) {
						if ( self::leq( self::g( $controller, 'key' ), $tab ) ) {
							$js                .= $this->temp_component( $controller, 'js', '', '', $switcher_array );
							$fields_php_normal .= $this->temp_component( $controller, 'php', '' );
						}
					}
					$js .= <<<'WDKIT_TPL'
), 

WDKIT_TPL;
				}
				$js  .= <<<'WDKIT_TPL'
), 

WDKIT_TPL;
				$php .= self::t_( <<<'WDKIT_TPL'
%%0%%

WDKIT_TPL, array( $fields_php_normal ) );
			} elseif ( 'repeater' === $it ) {
				$fields_data = '';
				$fields_php  = '';
				$default     = '';
				$fields      = self::arr( self::g( $item, 'fields' ) );
				foreach ( $fields as $controller ) {
					$fields_data .= $this->temp_component( $controller, 'js', $name, '', $switcher_array );
				}
				foreach ( $fields as $controller ) {
					$fields_php .= $this->temp_component( $controller, 'php' );
				}
				if ( count( $fields ) > 0 ) {
					$default .= <<<'WDKIT_TPL'
array(
 '_key' => '0', 

WDKIT_TPL;
					foreach ( $fields as $controller ) {
						$default .= self::repeater_default( $controller );
					}
					$default .= '),';
				}
				$label_text = ( self::t( self::g( $item, 'showLable' ) ) && self::t( self::g( $item, 'lable' ) ) ) ? 'labelText:__(`' . self::jtl( $item['lable'] ) . '`),' : '';
				$title      = self::t( self::g( $item, 'title_field' ) ) ? 'titleField: `{' . self::jtl( $item['title_field'] ) . '}`,' : '';
				$js        .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_Repeater, {
            // max: 10,
            %%1%%
            value: %%2%%,
            attributeName: '%%3%%',
            addText: 'Add Item',
            %%4%%
            %%5%%
            onChange: value => setAttributes({ %%6%%%%7%%: value }),
            },
            (value, onChange) => {
                return [
                    React.createElement(Fragment, null,
                        %%8%%
                    )]
            }), 

WDKIT_TPL, array( $condition, $label_text, $name . $nha, $name . $nha, $title, $help, $name, $nha, $fields_data ) );
				$php       .= self::t_( <<<'WDKIT_TPL'
'%%0%%%%1%%' => array(
            'type' => 'array',
            'repeaterField' => array(
                (object) array(
                    %%2%%
                )
            ),
            'default' => array(%%3%%),
        ), 

WDKIT_TPL, array( $name, $nha, $fields_php, $default ) );
			} elseif ( 'rawhtml' === $it ) {
				$desc = self::t( self::g( $item, 'defaultValue' ) ) ? 'description: `' . self::jtl( $item['defaultValue'] ) . '`,' : '';
				$js  .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_Note, {
            %%1%%
            value: %%2%%,
            %%3%%
            %%4%%
            %%5%%
            %%6%%
            %%7%%
            }), 

WDKIT_TPL, array( $condition, $lbl, $val, $desc, $sep_dq, $help, $inl, $onchg ) );
			} elseif ( 'headingtags' === $it ) {
				$js  .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_Heading, {
            %%1%%
            value: %%2%%,
            %%3%%
            %%4%%
            %%5%%
            %%6%%
            }), 

WDKIT_TPL, array( $condition, $lbl, $val, $help, $sep_dq, $inl, $onchg ) );
				$php .= self::t_( <<<'WDKIT_TPL'
'%%0%%%%1%%' => array(
            'type' => 'string',
            'default' => '%%2%%'
        ), 

WDKIT_TPL, array( $name, $nha, self::psq( self::g( self::g( $item, 'select_defaultValue' ), 0 ) ) ) );
			} elseif ( 'styleimage' === $it ) {
				$options = '';
				$opts    = self::arr( self::g( $item, 'options' ) );
				if ( count( $opts ) > 0 ) {
					$options .= 'array(';
					foreach ( $opts as $opt ) {
						$options .= "{ 'value': '" . self::jsq( self::g( $opt, 'value' ) ) . "', 'lable': __('" . self::jsq( self::g( $opt, 'lable' ) ) . "'), 'svg': __('" . self::jsq( self::g( $opt, 'svg' ) ) . "'), }, ";
					}
					$options .= ')';
				}
				$slabel = ( self::t( self::g( $item, 'showLable' ) ) && self::t( self::g( $item, 'lable' ) ) ) ? 'label: __("' . self::jdq( $item['lable'] ) . '"),' : '';
				$shelp  = self::t( self::g( $item, 'description' ) ) ? "help: '" . self::jsq( $item['description'] ) . "'," : '';
				$js    .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_Styles, {
            %%1%%
            columns: '%%2%%',
            %%3%%
            %%4%%
            value: %%5%%,
            options: %%6%%,
            onChange: (value) => setAttributes({ %%7%%: value }),
            }), 

WDKIT_TPL, array( $condition, $slabel, self::jsq( self::g( $item, 'columns' ) ), $shelp, $sep_sq, $name, $options, $name ) );
				$php   .= self::t_( <<<'WDKIT_TPL'
'%%0%%' => array(
            'type' => 'string',
            'default' => '%%1%%',
        ),

WDKIT_TPL, array( $name, self::rv( self::g( self::g( $item, 'select_defaultValue' ), 0 ) ) ) );
			} elseif ( 'datetime' === $it ) {
				$js  .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(DateTimePicker, {
            %%1%%
            %%2%%
            currentDate: %%3%%,
            %%4%%
            %%5%%
            is12Hour: true,
            %%6%%
            }),

WDKIT_TPL, array( $condition, $lbl, $help, $val, $sep_dq, $inl, $onchg ) );
				$php .= self::t_( <<<'WDKIT_TPL'
'%%0%%%%1%%' => array(),

WDKIT_TPL, array( $name, $nha ) );
			} elseif ( 'cpt' === $it || 'product_listing' === $it || 'taxonomy' === $it ) {
				$feilds_js  = '';
				$feilds_php = '';
				$uid        = self::g( $item, 'unique_id' );
				$ftype      = self::u();
				foreach ( self::arr( self::g( $item, 'fields' ) ) as $cpt_con ) {
					$cname = self::s( self::g( $cpt_con, 'name' ) );
					if ( 'taxonomy' !== $it && $cname === 'post_type_' . self::s( $uid ) ) {
						continue;
					}
					if ( self::t( $uid ) && false !== strpos( $cname, self::s( $uid ) ) ) {
						$ftype = self::rep_first( $cname, '_' . self::s( $uid ), '' );
					}
					$call = ', ' . $name . "_fun(value, '" . self::jsq( $ftype ) . "')";
					if ( 'taxonomy' !== $it && $cname === 'order_by_' . self::s( $uid ) ) {
						$feilds_js .= $this->temp_component( $cpt_con, 'js', '', '', $switcher_array, $call, 'wdkit_post_type?.order_by ? wdkit_post_type.order_by : []' );
					} elseif ( 'taxonomy' === $it && $cname === 'post_type_' . self::s( $uid ) ) {
						$feilds_js .= $this->temp_component( $cpt_con, 'js', '', '', $switcher_array, $call, 'wdkit_post_type?.post_list ? wdkit_post_type.post_list : []' );
					} else {
						$feilds_js .= $this->temp_component( $cpt_con, 'js', '', '', $switcher_array, $call );
					}
					$feilds_php .= $this->temp_component( $cpt_con, 'php', '', '', $switcher_array, ', ' . $name . '_fun()' );
				}
				if ( 'cpt' === $it ) {
					$js  .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_Select, {
                %%1%%
                options: wdkit_post_type?.post_list ? wdkit_post_type.post_list : [],
                %%2%%
                %%3%%
                %%4%%
                value: %%5%%,
                onChange: (value) => {setAttributes({ %%6%%%%7%%: value }), %%8%%_fun(value, 'type')},
            }),

            
            %%9%%

WDKIT_TPL, array( $condition, $lbl, $sep_dq, $help, $inl, $val, $name, $nha, $name, $feilds_js ) );
					$php .= self::t_( <<<'WDKIT_TPL'
'%%0%%%%1%%' => array(
            'type' => 'string',
            'default' => 'post'
        ),

        
        %%2%%

WDKIT_TPL, array( $name, $nha, $feilds_php ) );
				} elseif ( 'product_listing' === $it ) {
					$js  .= self::t_( <<<'WDKIT_TPL'
%%0%%

WDKIT_TPL, array( $feilds_js ) );
					$php .= self::t_( <<<'WDKIT_TPL'
%%0%%

WDKIT_TPL, array( $feilds_php ) );
				} else {
					$js  .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(Pmgc_Select, {
                %%1%%
                options: Object.entries(wdkit_taxonomy),
                %%2%%
                %%3%%
                %%4%%
                value: %%5%%,
                onChange: (value) => {setAttributes({ %%6%%%%7%%: value }), %%8%%_fun(value, 'type')},
            }),

            
            %%9%%

WDKIT_TPL, array( $condition, $lbl, $sep_dq, $help, $inl, $val, $name, $nha, $name, $feilds_js ) );
					$php .= self::t_( <<<'WDKIT_TPL'
'%%0%%%%1%%' => array(
            'type' => 'string',
            'default' => 'category'
        ),

        
        %%2%%

WDKIT_TPL, array( $name, $nha, $feilds_php ) );
				}
			}

			if ( 'php' === $type ) {
				$php = str_replace( '{{CURRENT_ITEM}}', '{{TP_REPEAT_ID}}', $php );
				return str_replace( '{{WRAPPER}}', '{{PLUS_WRAP}}', $php );
			}
			return ( 'js' === $type ) ? $js : '';
		}

		/**
		 * First character upper-cased, like s.charAt(0).toUpperCase() + s.slice(1).
		 *
		 * @param string $s String.
		 * @return string
		 */
		private static function js_ucfirst( $s ) {
			if ( '' === $s ) {
				return '';
			}
			if ( function_exists( 'mb_substr' ) ) {
				return mb_strtoupper( mb_substr( $s, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $s, 1, null, 'UTF-8' );
			}
			return ucfirst( $s );
		}

		/* ------------------------------------------------------------------ Controller_validation() */

		/**
		 * Append a snippet to the variables of a repeater.
		 *
		 * @param string $loop_name Repeater name.
		 * @param string $r_html    Snippet.
		 */
		private function add_repeater_variable( $loop_name, $r_html ) {
			if ( isset( $this->repeater_variable[ $loop_name ] ) && self::t( $this->repeater_variable[ $loop_name ] ) ) {
				$r_html = $this->repeater_variable[ $loop_name ] . $r_html;
			}
			$this->repeater_variable[ $loop_name ] = $r_html;
		}

		/**
		 * JS data.search( str ) used as a condition: truthy unless the match is at index 0.
		 *
		 * @param string $needle Needle.
		 * @return bool
		 */
		private function search_truthy( $needle ) {
			return 0 !== strpos( $this->data, $needle );
		}

		/**
		 * Controller_validation( controller, loop_name, popover ).
		 *
		 * @param array  $controller Controller.
		 * @param string $loop_name  Repeater name.
		 * @param string $popover    Popover name.
		 * @return string
		 */
		private function controller_validation( $controller, $loop_name = '', $popover = '' ) {
			$validation = '';
			$type       = self::g( $controller, 'type' );
			$cn         = self::s( self::g( $controller, 'name' ) );
			$loop_name  = self::t( $loop_name ) ? (string) $loop_name : '';
			$popover    = self::t( $popover ) ? (string) $popover : '';

			if ( 'iconscontrol' === $type ) {
				$pc         = self::g( $controller, 'parent_class' );
				$with_span  = self::t( $pc ) || null === $pc || self::u() === $pc;
				if ( '' !== $loop_name ) {
					$icon_inner = self::t_( $with_span ? <<<'WDKIT_TPL'
<span class="tp-title-icon"><i class="'+r_item?.%%0%%+'"></i></span>
WDKIT_TPL : <<<'WDKIT_TPL'
<i class="'+r_item?.%%0%%+'"></i>
WDKIT_TPL, array( $cn ) );
					$this->data = self::rep_all( $this->data, '{{' . $cn . '}}', '${grnp_' . $cn . ' }' );
					$r_html     = self::t_( <<<'WDKIT_TPL'

let grnp_%%0%% = r_item?.%%1%% != undefined %%2%% ? '%%3%%' : '';

WDKIT_TPL, array( $cn, $cn, $this->condition_controller( $controller, 'r_item' ), $icon_inner ) );
					$this->add_repeater_variable( $loop_name, $r_html );
				} elseif ( '' !== $popover ) {
					$icon_inner  = self::t_( $with_span ? <<<'WDKIT_TPL'
<span class="tp-title-icon"><i class="'+%%0%%.%%1%%+'"></i></span>
WDKIT_TPL : <<<'WDKIT_TPL'
<i class="'+%%0%%.%%1%%+'"></i>
WDKIT_TPL, array( $popover, $cn ) );
					$this->data  = self::rep_all( $this->data, '{{' . $cn . '}}', '${pop_' . $cn . '}' );
					$validation .= self::t_( <<<'WDKIT_TPL'

let pop_%%0%% = %%1%%?.%%2%% != undefined %%3%% ? '%%4%%' : '';

WDKIT_TPL, array( $cn, $popover, $cn, $this->condition_controller( $controller, $popover ), $icon_inner ) );
				} else {
					$icon_inner  = self::t_( $with_span ? <<<'WDKIT_TPL'
<span class="tp-title-icon"><i class="'+%%0%%+'"></i></span>
WDKIT_TPL : <<<'WDKIT_TPL'
<i class="'+%%0%%+'"></i>
WDKIT_TPL, array( $cn ) );
					$this->data  = self::rep_all( $this->data, '{{' . $cn . '}}', '${g_' . $cn . '}' );
					$validation .= self::t_( <<<'WDKIT_TPL'

let g_%%0%% = %%1%% != undefined %%2%% ? '%%3%%' : '';

WDKIT_TPL, array( $cn, $cn, $this->condition_controller( $controller ), $icon_inner ) );
				}
			} elseif ( 'url' === $type ) {
				if ( $this->search_truthy( '{{' . $cn . '-url}}' ) ) {
					if ( '' !== $loop_name ) {
						$r_html     = self::t_( <<<'WDKIT_TPL'

let grnp_%%0%%_url = r_item?.%%1%%?.url && r_item?.%%2%%?.url != undefined ?  r_item?.%%3%%.url : "";
WDKIT_TPL, array_fill( 0, 4, $cn ) );
						$this->data = self::rep_all( $this->data, '{{' . $cn . '-url}}', '${grnp_' . $cn . '_url}' );
						$this->add_repeater_variable( $loop_name, $r_html );
					} elseif ( '' !== $popover ) {
						$validation .= self::t_( <<<'WDKIT_TPL'

let pop_%%0%%_url =  %%1%%?.%%2%%?.url && %%3%%?.%%4%%?.url != undefined ? %%5%%?.%%6%%.url : "";
WDKIT_TPL, array( $cn, $popover, $cn, $popover, $cn, $popover, $cn ) );
						$this->data  = self::rep_all( $this->data, '{{' . $cn . '-url}}', '${pop_' . $cn . '_url}' );
					} else {
						$validation .= self::t_( <<<'WDKIT_TPL'

let g_%%0%%_url = %%1%%?.url && %%2%%?.url != undefined ? %%3%%.url : "";
WDKIT_TPL, array_fill( 0, 4, $cn ) );
						$this->data  = self::rep_all( $this->data, '{{' . $cn . '-url}}', '${g_' . $cn . '_url}' );
					}
				}
				if ( $this->search_truthy( '{{' . $cn . '-is_external}}' ) ) {
					if ( '' !== $loop_name ) {
						$this->data = self::rep_all( $this->data, '{{' . $cn . '-is_external}}', '${grnp_' . $cn . '_target}' );
						$this->add_repeater_variable( $loop_name, self::t_( <<<'WDKIT_TPL'

let grnp_%%0%%_target = r_item?.%%1%%?.target && r_item?.%%2%%?.target != undefined ?  r_item?.%%3%%.target : "";
WDKIT_TPL, array_fill( 0, 4, $cn ) ) );
					} elseif ( '' !== $popover ) {
						$this->data  = self::rep_all( $this->data, '{{' . $cn . '-is_external}}', '${pop_' . $cn . '_target}' );
						$validation .= self::t_( <<<'WDKIT_TPL'

let pop_%%0%%_target = %%1%%?.%%2%%?.target && %%3%%?.%%4%%?.target != undefined ? %%5%%?.%%6%%?.target : "";
WDKIT_TPL, array( $cn, $popover, $cn, $popover, $cn, $popover, $cn ) );
					} else {
						$this->data  = self::rep_all( $this->data, '{{' . $cn . '-is_external}}', '${g_' . $cn . '_target}' );
						$validation .= self::t_( <<<'WDKIT_TPL'

let g_%%0%%_target = %%1%%?.target && %%2%%?.target != undefined ? %%3%%.target : "";
WDKIT_TPL, array_fill( 0, 4, $cn ) );
					}
				}
				if ( $this->search_truthy( '{{' . $cn . '-nofollow}}' ) ) {
					if ( '' !== $loop_name ) {
						$this->data = self::rep_all( $this->data, '{{' . $cn . '-nofollow}}', '${grnp_' . $cn . '_nofollow}' );
						$this->add_repeater_variable( $loop_name, self::t_( <<<'WDKIT_TPL'

let grnp_%%0%%_nofollow = r_item?.%%1%%?.nofollow && r_item?.%%2%%?.nofollow != undefined ?  r_item?.%%3%%.nofollow : "";
WDKIT_TPL, array_fill( 0, 4, $cn ) ) );
					} elseif ( '' !== $popover ) {
						$this->data  = self::rep_all( $this->data, '{{' . $cn . '-nofollow}}', '${pop_' . $cn . '_nofollow}' );
						$validation .= self::t_( <<<'WDKIT_TPL'

let pop_%%0%%_nofollow = %%1%%?.%%2%%?.nofollow && %%3%%?.%%4%%?.nofollow != undefined ? %%5%%?.%%6%%?.nofollow : "";
WDKIT_TPL, array( $cn, $popover, $cn, $popover, $cn, $popover, $cn ) );
					} else {
						$this->data  = self::rep_all( $this->data, '{{' . $cn . '-nofollow}}', '${g_' . $cn . '_nofollow}' );
						$validation .= self::t_( <<<'WDKIT_TPL'

let g_%%0%%_nofollow = %%1%%?.nofollow && %%2%%?.nofollow != undefined ? %%3%%.nofollow : "";
WDKIT_TPL, array_fill( 0, 4, $cn ) );
					}
				}
				if ( $this->search_truthy( '{{' . $cn . '-custom_atr}}=""' ) ) {
					if ( '' !== $loop_name ) {
						$this->data = self::rep_all( $this->data, '{{' . $cn . '-custom_atr}}=""', '${grnp_' . $cn . '_attr}' );
						$this->add_repeater_variable( $loop_name, self::t_( <<<'WDKIT_TPL'

let grnp_%%0%%_ctmArt = r_item?.%%1%%?.attr && r_item?.%%2%%?.attr != undefined ?  r_item?.%%3%%.attr : "";
                    let grnp_%%4%%_attr = ''

                    if (grnp_%%5%%_ctmArt) {
                        let main_array = grnp_%%6%%_ctmArt.split(',');
                        main_array?.length > 0 && main_array.map((atr) => {
                            if(atr){
                                let sub_array = atr.split("|");
                                // Only plain attribute names; event handlers and URL/style attributes are dropped, values escaped.
                                // wdkitAttrLegacy (deprecated save only) prints them raw, as earlier builds did.
                                const wdkitK = (sub_array[0] || '').trim();
                                if (wdkitAttrLegacy) {
                                    grnp_%%7%%_attr += (sub_array[0]?.trim() ? sub_array[0]?.trim() : '') + "='" + (sub_array[1]?.trim() ? sub_array[1]?.trim() : '') + "' ";
                                } else if (/^[a-z_:][-a-z0-9_:.]*$/i.test(wdkitK) && !/^(on[a-z]*$|style$|href$|src$|srcset$|srcdoc$|action$|formaction$|xlink:href$|xmlns|ping$|data$|poster$|background$)/i.test(wdkitK)) {
                                    grnp_%%8%%_attr += wdkitK + "='" + (sub_array[1] || '').trim().replace(/&/g, '&amp;').replace(/'/g, '&#39;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;') + "' ";
                                }
                            }
                        })
                    }
WDKIT_TPL, array_fill( 0, 9, $cn ) ) );
					} elseif ( '' !== $popover ) {
						$this->data  = self::rep_all( $this->data, '{{' . $cn . '-custom_atr}}=""', '${pop_' . $cn . '_attr}' );
						$validation .= self::t_( <<<'WDKIT_TPL'

let pop_%%0%%_ctmArt = %%1%%?.%%2%%?.attr && %%3%%?.%%4%%?.attr != undefined ? %%5%%?.%%6%%?.attr : "";
                    let pop_%%7%%_attr = ''

                    if (pop_%%8%%_ctmArt) {
                        let main_array = pop_%%9%%_ctmArt.split(',');
                        main_array?.length > 0 && main_array.map((atr) => {
                            if(atr){
                                let sub_array = atr.split("|");
                                // Only plain attribute names; event handlers and URL/style attributes are dropped, values escaped.
                                // wdkitAttrLegacy (deprecated save only) prints them raw, as earlier builds did.
                                const wdkitK = (sub_array[0] || '').trim();
                                if (wdkitAttrLegacy) {
                                    pop_%%10%%_attr += (sub_array[0]?.trim() ? sub_array[0]?.trim() : '') + "='" + (sub_array[1]?.trim() ? sub_array[1]?.trim() : '') + "' ";
                                } else if (/^[a-z_:][-a-z0-9_:.]*$/i.test(wdkitK) && !/^(on[a-z]*$|style$|href$|src$|srcset$|srcdoc$|action$|formaction$|xlink:href$|xmlns|ping$|data$|poster$|background$)/i.test(wdkitK)) {
                                    pop_%%11%%_attr += wdkitK + "='" + (sub_array[1] || '').trim().replace(/&/g, '&amp;').replace(/'/g, '&#39;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;') + "' ";
                                }
                            }
                        })
                    }
WDKIT_TPL, array( $cn, $popover, $cn, $popover, $cn, $popover, $cn, $cn, $cn, $cn, $cn, $cn ) );
					} else {
						$this->data  = self::rep_all( $this->data, '{{' . $cn . '-custom_atr}}=""', '${g_' . $cn . '_attr}' );
						$validation .= self::t_( <<<'WDKIT_TPL'

let g_%%0%%_ctmArt = %%1%%?.attr != undefined ? %%2%%.attr : "";
                    let g_%%3%%_attr = ''

                    if (g_%%4%%_ctmArt) {
                        let main_array = g_%%5%%_ctmArt.split(',');
                        main_array?.length > 0 && main_array.map((atr) => {
                            if(atr){
                                let sub_array = atr.split("|");
                                // Only plain attribute names; event handlers and URL/style attributes are dropped, values escaped.
                                // wdkitAttrLegacy (deprecated save only) prints them raw, as earlier builds did.
                                const wdkitK = (sub_array[0] || '').trim();
                                if (wdkitAttrLegacy) {
                                    g_%%6%%_attr += (sub_array[0]?.trim() ? sub_array[0]?.trim() : '') + "='" + (sub_array[1]?.trim() ? sub_array[1]?.trim() : '') + "' ";
                                } else if (/^[a-z_:][-a-z0-9_:.]*$/i.test(wdkitK) && !/^(on[a-z]*$|style$|href$|src$|srcset$|srcdoc$|action$|formaction$|xlink:href$|xmlns|ping$|data$|poster$|background$)/i.test(wdkitK)) {
                                    g_%%7%%_attr += wdkitK + "='" + (sub_array[1] || '').trim().replace(/&/g, '&amp;').replace(/'/g, '&#39;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;') + "' ";
                                }
                            }
                        })
                    }
WDKIT_TPL, array_fill( 0, 8, $cn ) );
					}
				}
			} elseif ( 'media' === $type ) {
				if ( '' !== $loop_name ) {
					$this->data = self::rep_all( $this->data, '{{' . $cn . '}}', '${grnp_' . $cn . '}' );
					$this->add_repeater_variable( $loop_name, self::t_( <<<'WDKIT_TPL'

let grnp_%%0%% = r_item?.%%1%%?.url != undefined %%2%% ? r_item?.%%3%%.url : "";
WDKIT_TPL, array( $cn, $cn, $this->condition_controller( $controller, 'r_item' ), $cn ) ) );
				} elseif ( '' !== $popover ) {
					$this->data  = self::rep_all( $this->data, '{{' . $cn . '}}', '${pop_' . $cn . '}' );
					$validation .= self::t_( <<<'WDKIT_TPL'

let pop_%%0%% = %%1%%?.%%2%%?.url != undefined %%3%% ? %%4%%.%%5%%.url : "";
WDKIT_TPL, array( $cn, $popover, $cn, $this->condition_controller( $controller, $popover ), $popover, $cn ) );
				} else {
					$this->data  = self::rep_all( $this->data, '{{' . $cn . '}}', '${g_' . $cn . '}' );
					$validation .= self::t_( <<<'WDKIT_TPL'

let g_%%0%% = %%1%% && %%2%%.url && %%3%%.url != undefined %%4%% ? %%5%%.url : "";
WDKIT_TPL, array( $cn, $cn, $cn, $cn, $this->condition_controller( $controller ), $cn ) );
				}
			} elseif ( 'popover' === $type ) {
				foreach ( self::arr( self::g( $controller, 'fields' ) ) as $inner ) {
					$validation .= $this->controller_validation( $inner, '', $cn );
				}
			} elseif ( 'normalhover' === $type ) {
				foreach ( self::arr( self::g( $controller, 'fields' ) ) as $inner ) {
					$validation .= $this->controller_validation( $inner );
				}
			} elseif ( 'repeater' === $type ) {
				$this->loopvar[] = array(
					'type'      => $type,
					'name'      => $cn,
					'repeater'  => $loop_name,
					'condition' => $this->condition_controller( $controller, $loop_name ),
				);
				$html   = $this->get_loop_html( $cn );
				$fields = self::arr( self::g( $controller, 'fields' ) );
				if ( null !== $html ) {
					foreach ( $html as $index => $html_data ) {
						$this->repeater_variable[ $cn ] = '';
						$repeater_html                  = $html_data;
						foreach ( $fields as $field ) {
							$validation .= $this->controller_validation( $field, $cn );
							if ( '' !== $repeater_html ) {
								$fname = self::s( self::g( $field, 'name' ) );
								$ftype = self::g( $field, 'type' );
								if ( false !== strpos( $html_data, self::t_( <<<'WDKIT_TPL'
data-%%0%%="{%%1%%}"
WDKIT_TPL, array( $fname, $fname ) ) ) ) {
									$found = self::find_attr( $repeater_html, 'data-' . $fname, true );
									if ( ! empty( $found ) ) {
										$r_html     = Wdkit_Generator_Gutenberg_Dom::outer_html( $found[0] );
										$this->data = self::rep_all( $this->data, $r_html, "'+" . $fname . $index . "+'" );
									}
								} elseif ( 'media' === $ftype || 'iconscontrol' === $ftype ) {
									$this->data = self::rep_all( $this->data, '{{' . $fname . '}}', "'+" . $fname . "+'" );
								} else {
									$this->data = self::rep_all( $this->data, '{{' . $fname . '}}', '${r_item.' . $fname . '}' );
								}
								$this->data = self::rep_all( $this->data, '{loop-class-repeater}', 'tp-repeater-item-${r_item._key}' );
								$this->data = self::rep_all( $this->data, '{{' . $cn . '_index}}', '${index}' );
								$this->data = self::rep_all( $this->data, '{{' . $cn . '_uid}}', '${r_item._key}' );
							}
						}
					}
				} else {
					foreach ( $fields as $field ) {
						$validation .= $this->controller_validation( $field, $cn );
					}
				}
			} elseif ( 'gallery' === $type || 'select2' === $type || 'headingtags' === $type ) {
				$entry = array(
					'type' => $type,
					'name' => $cn,
				);
				if ( '' !== $popover ) {
					$entry['popover'] = $popover;
				} else {
					$entry['repeater'] = $loop_name;
				}
				if ( 'select2' === $type ) {
					$entry['multiple'] = self::g( $controller, 'multiple' );
				}
				$entry['condition'] = $this->condition_controller( $controller, $loop_name );
				$this->loopvar[]    = $entry;
				if ( 'headingtags' !== $type ) {
					$html = $this->get_loop_html( $cn );
					if ( null !== $html ) {
						foreach ( $html as $html_data ) {
							if ( '' === $html_data ) {
								continue;
							}
							if ( 'gallery' === $type ) {
								$this->data = self::rep_all( $this->data, '{{' . $cn . '}}', '${g_image.url}' );
							} elseif ( ! self::t( self::g( $controller, 'multiple' ) ) ) {
								$this->data = self::rep_all( $this->data, '{{' . $cn . '}}', '${' . $cn . '.value}' );
							} else {
								$this->data = self::rep_all( $this->data, '{{' . $cn . '}}', '${s2_item?.value}' );
							}
						}
					}
				}
			} elseif ( 'slider' === $type ) {
				$slider_data = '';
				if ( self::t( self::g( $controller, 'size_units' ) ) ) {
					foreach ( self::arr( $controller['size_units'] ) as $unit ) {
						$slider_data .= self::t_(
							<<<'WDKIT_TPL'
g_%%0%%_list['%%1%%'] = { "type": "%%2%%", "min": %%3%%, "max": %%4%%, "step": %%5%% };

WDKIT_TPL,
							array(
								$cn,
								self::jsq( self::g( $unit, 'type' ) ),
								self::jdq( self::g( $unit, 'type' ) ),
								self::jlit( self::g( $unit, 'min' ) ),
								self::jlit( self::g( $unit, 'max' ) ),
								self::jlit( self::g( $unit, 'step' ) ),
							)
						);
					}
				}
				$this->extra_functions .= self::t_( <<<'WDKIT_TPL'
const %%0%%Function = (unit, type) => {
                var g_%%1%%_list = [];
                %%2%%
                return g_%%3%%_list[unit][type];
            };

WDKIT_TPL, array( $cn, $cn, $slider_data, $cn ) );
			} elseif ( 'switcher' === $type ) {
				$rv = self::jsq( self::g( $controller, 'return_value' ) );
				if ( '' !== $loop_name ) {
					$this->data = self::rep_all( $this->data, '{{' . $cn . '}}', '${grnp_' . $cn . '}' );
					$this->add_repeater_variable( $loop_name, self::t_( <<<'WDKIT_TPL'

let grnp_%%0%% = r_item.%%1%% %%2%% ? '%%3%%' : "";
WDKIT_TPL, array( $cn, $cn, $this->condition_controller( $controller, 'r_item' ), $rv ) ) );
				} elseif ( '' !== $popover ) {
					$this->data  = self::rep_all( $this->data, '{{' . $cn . '}}', '${pop_' . $cn . '}' );
					$validation .= self::t_( <<<'WDKIT_TPL'

let pop_%%0%% = %%1%%?.%%2%% != undefined %%3%% ? '%%4%%' : "";
WDKIT_TPL, array( $cn, $popover, $cn, $this->condition_controller( $controller, $popover ), $rv ) );
				} else {
					$this->data  = self::rep_all( $this->data, '{{' . $cn . '}}', '${g_' . $cn . '}' );
					$validation .= self::t_( <<<'WDKIT_TPL'

let g_%%0%% = %%1%% && %%2%% != undefined %%3%% ? '%%4%%' : "";
WDKIT_TPL, array( $cn, $cn, $cn, $this->condition_controller( $controller ), $rv ) );
				}
			} elseif ( 'cpt' === $type || 'product_listing' === $type || 'taxonomy' === $type ) {
				$uid             = self::s( self::g( $controller, 'unique_id' ) );
				$this->loopvar[] = array(
					'type'      => $type,
					'name'      => $cn,
					'popover'   => $popover,
					'unique_id' => $uid,
				);
				$this->extra_states .= self::t_( <<<'WDKIT_TPL'
const [%%0%%_st, set%%1%%_st] = useState([]);
WDKIT_TPL, array( $cn, $cn ) );
				if ( 'cpt' === $type ) {
					$this->extra_functions   .= self::t_( <<<'WDKIT_TPL'
const %%0%%_fun = async (value, type) => {

                    let filters = {
                        type: %%1%%,
                        include: include_%%2%%,
                        exclude: exclude_%%3%%,
                        max_post: max_post_%%4%%,
                        order: order_%%5%%,
                        order_by: order_by_%%6%%,
                        max_cat: max_cat_%%7%%,
                        max_tag: max_tag_%%8%%,
                    }

                    if (value != undefined && type != undefined) {
                        filters = Object.assign({}, filters, { [type]: value })
                    }

                    let data = await CPT_array(filters);

                    await set%%9%%_st(data);
                }

WDKIT_TPL, array( $cn, $cn, $uid, $uid, $uid, $uid, $uid, $uid, $uid, $cn ) );
					$this->onload_call       .= self::t_( <<<'WDKIT_TPL'
%%0%%_fun(%%1%%);
WDKIT_TPL, array( $cn, $cn ) );
					$this->frontend_function .= self::t_( <<<'WDKIT_TPL'

                const cpt_%%0%%_flt = {
                    type: %%1%%,
                    include: include_%%2%%,
                    exclude: exclude_%%3%%,
                    max_post: max_post_%%4%%,
                    order: order_%%5%%,
                    order_by: order_by_%%6%%,
                    max_cat: max_cat_%%7%%,
                    max_tag: max_tag_%%8%%,
                };
            
            const %%9%%_st = CPT_array(cpt_%%10%%_flt);
WDKIT_TPL, array( $uid, $cn, $uid, $uid, $uid, $uid, $uid, $uid, $uid, $cn, $uid ) );
				} elseif ( 'product_listing' === $type ) {
					$this->extra_functions   .= self::t_( <<<'WDKIT_TPL'
const %%0%%_fun = async (value, type) => {

                    let filters = {
                        type: 'product',
                        include: include_%%1%%,
                        exclude: exclude_%%2%%,
                        max_post: max_post_%%3%%,
                        order: order_%%4%%,
                        order_by: order_by_%%5%%,
                        max_cat: max_cat_%%6%%,
                        max_tag: max_tag_%%7%%,
                    }

                    if (value != undefined && type != undefined) {
                        filters = Object.assign({}, filters, { [type]: value })
                    }

                    let data = await CPT_array(filters);

                    await set%%8%%_st(data);
                }

WDKIT_TPL, array( $cn, $uid, $uid, $uid, $uid, $uid, $uid, $uid, $cn ) );
					$this->onload_call       .= self::t_( <<<'WDKIT_TPL'
%%0%%_fun(%%1%%);
WDKIT_TPL, array( $cn, $cn ) );
					$this->frontend_function .= self::t_( <<<'WDKIT_TPL'

                const cpt_%%0%%_flt = {
                    type: 'product',
                    include: include_%%1%%,
                    exclude: exclude_%%2%%,
                    max_post: max_post_%%3%%,
                    order: order_%%4%%,
                    order_by: order_by_%%5%%,
                    max_cat: max_cat_%%6%%,
                    max_tag: max_tag_%%7%%,
                };
            
            const %%8%%_st = CPT_array(cpt_%%9%%_flt);
WDKIT_TPL, array( $uid, $uid, $uid, $uid, $uid, $uid, $uid, $uid, $cn, $uid ) );
				} else {
					$this->extra_functions   .= self::t_( <<<'WDKIT_TPL'
const %%0%%_fun = async (value, type) => {

                let filters = {
                    type: %%1%%,
                    max_post: max_post_%%2%%,
                    post_type: post_type_%%3%% ? post_type_%%4%% : '',
                }

                if (value != undefined && type != undefined) {
                    filters = Object.assign({}, filters, { [type]: value })
                }

                let data = await Get_taxo_list(filters);

                await set%%5%%_st(data);
            }

WDKIT_TPL, array( $cn, $cn, $uid, $uid, $uid, $cn ) );
					$this->onload_call       .= self::t_( <<<'WDKIT_TPL'
%%0%%_fun(%%1%%);
WDKIT_TPL, array( $cn, $cn ) );
					$this->frontend_function .= self::t_( <<<'WDKIT_TPL'

                const taxo_%%0%%_flt = {
                    type: %%1%%,
                    max_post: max_post_%%2%%,
                    post_type: post_type_%%3%% ? post_type_%%4%% : '',
                };
            
            const %%5%%_st = Get_taxo_list(taxo_%%6%%_flt);
WDKIT_TPL, array( $uid, $cn, $uid, $uid, $uid, $cn, $uid ) );
				}
				$html = $this->get_loop_html( $cn );
				if ( null !== $html ) {
					foreach ( $html as $html_data ) {
						if ( '' === $html_data ) {
							continue;
						}
						if ( 'taxonomy' === $type ) {
							$map = array(
								'title_'      => '${t_item.name}',
								'description_' => '${t_item.description}',
								'taxo_image_' => '${t_item.thumbnail}',
								'taxo_link_'  => '${t_item.link}',
								'taxo_slug_'  => '${t_item.slug}',
							);
						} else {
							$map = array(
								'title_'        => '${cpt_val?.title}',
								'description_'  => '${cpt_val?.description}',
								'cat_name_'     => '${cat_val?.name}',
								'cat_url_'      => '${cat_val.url}',
								'tag_name_'     => '${tag_val.name}',
								'tag_url_'      => '${tag_val.url}',
								'thumbnail_'    => '${cpt_val?.thumbnail}',
								'post_link_'    => '${cpt_val?.post_link}',
								'post_date_'    => '${cpt_val?.post_date}',
								'auth_name_'    => '${cpt_val?.auth_name}',
								'auth_id_'      => '${cpt_val?.auth_id}',
								'auth_email_'   => '',
								'auth_profile_' => '${cpt_val?.auth_profile}',
								'auth_url_'     => '${cpt_val?.auth_url}',
							);
						}
						foreach ( $map as $prefix => $replacement ) {
							$this->data = self::rep_all( $this->data, '{{' . $prefix . $cn . '}}', $replacement );
						}
					}
				}
			} elseif ( '' !== $loop_name ) {
				$this->data = self::rep_all( $this->data, '{{' . $cn . '}}', '${grnp_' . $cn . '}' );
				$this->add_repeater_variable( $loop_name, self::t_( <<<'WDKIT_TPL'

let grnp_%%0%% = r_item.%%1%% %%2%% ? r_item.%%3%% : "";
WDKIT_TPL, array( $cn, $cn, $this->condition_controller( $controller, 'r_item' ), $cn ) ) );
			} elseif ( '' !== $popover ) {
				$this->data  = self::rep_all( $this->data, '{{' . $cn . '}}', '${pop_' . $cn . '}' );
				$validation .= self::t_( <<<'WDKIT_TPL'

let pop_%%0%% = %%1%%?.%%2%% != undefined %%3%% ? %%4%%.%%5%% : "";
WDKIT_TPL, array( $cn, $popover, $cn, $this->condition_controller( $controller, $popover ), $popover, $cn ) );
			} else {
				$this->data  = self::rep_all( $this->data, '{{' . $cn . '}}', '${g_' . $cn . '}' );
				$validation .= self::t_( <<<'WDKIT_TPL'

let g_%%0%% = %%1%% && %%2%% != undefined %%3%% ? %%4%% : "";
WDKIT_TPL, array( $cn, $cn, $cn, $this->condition_controller( $controller ), $cn ) );
			}

			return $validation;
		}

		/* ------------------------------------------------------------------ CheckLoop() */

		/**
		 * Collect outerHTML of [data-name] inside an HTML fragment.
		 *
		 * @param string $html HTML.
		 * @param string $attr Attribute.
		 * @return array
		 */
		private static function fragments( $html, $attr ) {
			$out = array();
			foreach ( self::find_attr( $html, $attr ) as $el ) {
				$out[] = Wdkit_Generator_Gutenberg_Dom::outer_html( $el );
			}
			return $out;
		}

		/**
		 * Category / tag loops of a post listing.
		 *
		 * @param string $cpt_html  Item HTML (updated).
		 * @param array  $items     outerHTML of the [data-name_cat] / [data-name_tag] elements.
		 * @param string $uid       Listing unique id.
		 * @param bool   $is_cat    Categories (true) or tags.
		 * @return string
		 */
		private function term_loop( &$cpt_html, $items, $uid, $is_cat ) {
			if ( empty( $items ) ) {
				return '';
			}
			$inside_html = '';
			$inside_var  = '';
			foreach ( $items as $item_html ) {
				$unique_cpt   = $this->three_digit_unique();
				$var          = ( $is_cat ? 'catList_' : 'tagList_' ) . $unique_cpt;
				$inside_var  .= self::t_( $is_cat ? <<<'WDKIT_TPL'
let %%0%% = '';

WDKIT_TPL : <<<'WDKIT_TPL'
let %%0%% = '';

WDKIT_TPL, array( $var ) );
				$cpt_html     = self::rep_first( $cpt_html, $item_html, '${' . $var . '}' );
				$inside_html .= self::t_( $is_cat ? <<<'WDKIT_TPL'
catList_%%0%% += `%%1%%`;

WDKIT_TPL : <<<'WDKIT_TPL'
tagList_%%0%% += `%%1%%`;

WDKIT_TPL, array( $unique_cpt, $item_html ) );
			}
			return self::t_( $is_cat ? <<<'WDKIT_TPL'

                                    %%0%%
                                    cpt_val?.catrgory_list?.length > 0 && cpt_val.catrgory_list.slice(0, max_cat_%%1%%).map((cat_val) => {
                                        %%2%%
                                    })
WDKIT_TPL : <<<'WDKIT_TPL'

                                    %%0%%
                                    cpt_val?.tag_list?.length > 0 && cpt_val.tag_list.slice(0, max_tag_%%1%%).map((tag_val) => {
                                        %%2%%
                                    })
WDKIT_TPL, array( $inside_var, $uid, $inside_html ) );
		}

		/**
		 * CheckLoop( loop_name ).
		 *
		 * @param string $loop_name Loop controller name.
		 */
		private function check_loop( $loop_name ) {
			if ( '' === $loop_name || $this->loop_depth > 64 ) {
				return;
			}
			$loop_html = $this->get_loop_html( $loop_name );
			if ( empty( $loop_html ) ) {
				return;
			}
			++$this->loop_depth;
			foreach ( $loop_html as $sl_html ) {
				if ( '' === $sl_html ) {
					continue;
				}
				$doc = Wdkit_Generator_Gutenberg_Dom::parse( $sl_html );
				foreach ( $this->loopvar as $loop ) {
					if ( $loop['name'] !== $loop_name && count( Wdkit_Generator_Gutenberg_Dom::query_attr( $doc, 'data-' . $loop['name'] ) ) > 0 ) {
						$this->check_loop( $loop['name'] );
					}
				}
				$new_html = $this->get_loop_html( $loop_name );
				if ( null === $new_html ) {
					// The JS read new_html.length of undefined here and the async CheckLoop() stopped.
					break;
				}
				$loop_data = null;
				foreach ( $this->loopvar as $entry ) {
					if ( $entry['name'] === $loop_name ) {
						$loop_data = $entry;
						break;
					}
				}
				if ( null === $loop_data ) {
					break;
				}
				$this->apply_loop( $loop_data, $new_html[0] );
			}
			--$this->loop_depth;
		}

		/**
		 * Body of CheckLoop() for one loop element.
		 *
		 * @param array  $ld       Loop entry.
		 * @param string $new_html Element HTML.
		 */
		private function apply_loop( $ld, $new_html ) {
			$name = $ld['name'];
			$cond = isset( $ld['condition'] ) && self::t( $ld['condition'] ) ? $ld['condition'] : '';
			$rep  = isset( $ld['repeater'] ) && '' !== $ld['repeater'] ? $ld['repeater'] : null;
			$pop  = isset( $ld['popover'] ) && '' !== $ld['popover'] ? $ld['popover'] : null;
			$type = $ld['type'];

			if ( 'repeater' === $type ) {
				$nu                  = $name . '_' . $this->three_digit_unique();
				$fields              = self::t_( <<<'WDKIT_TPL'
%%0%% += `%%1%%`;
WDKIT_TPL, array( $nu, $new_html ) );
				$rv                  = isset( $this->repeater_variable[ $name ] ) && self::t( $this->repeater_variable[ $name ] ) ? $this->repeater_variable[ $name ] : '';
				$this->php_variable .= self::t_( <<<'WDKIT_TPL'

let %%0%% = "";
                            
%%1%% %%2%% && %%3%%.map((r_item, index) => {
                                %%4%%
                                %%5%%
                            })
WDKIT_TPL, array( $nu, $name, $cond, $name, $rv, $fields ) );
				$this->data          = self::rep_first( $this->data, $new_html, '${' . $nu . '}' );
			} elseif ( 'gallery' === $type ) {
				$nu = $name . '_' . $this->three_digit_unique();
				if ( null !== $rep ) {
					$this->add_repeater_variable( $rep, self::t_( <<<'WDKIT_TPL'

let %%0%% = '';
                                r_item?.%%1%% %%2%% && r_item.%%3%%.map((g_image, index) => {
                                    %%4%% += `%%5%%`;
                                })
WDKIT_TPL, array( $nu, $name, $cond, $name, $nu, $new_html ) ) );
				} elseif ( null !== $pop ) {
					$this->controller_html .= self::t_( <<<'WDKIT_TPL'

let %%0%% = '';
                                %%1%%?.%%2%% %%3%% && %%4%%.%%5%%.map((g_image, index) => {
                                    %%6%% += `%%7%%`;
                                })
WDKIT_TPL, array( $nu, $pop, $name, $cond, $pop, $name, $nu, $new_html ) );
				} else {
					$this->controller_html .= self::t_( <<<'WDKIT_TPL'

let %%0%% = '';
                                %%1%% %%2%% && %%3%%.map((g_image, index) => {
                                    %%4%% += `%%5%%`;
                                })
WDKIT_TPL, array( $nu, $name, $cond, $name, $nu, $new_html ) );
				}
				$this->data = self::rep_first( $this->data, $new_html, '${' . $nu . '}' );
			} elseif ( 'select2' === $type ) {
				$nu       = $name . '_' . $this->three_digit_unique();
				$multiple = isset( $ld['multiple'] ) && self::t( $ld['multiple'] );
				if ( null !== $rep ) {
					if ( ! $multiple ) {
						$r_html = self::t_( <<<'WDKIT_TPL'

let %%0%% = '';
                                        %%1%% %%2%% += `%%3%%`;
WDKIT_TPL, array( $nu, $nu, $cond, $new_html ) );
					} else {
						$r_html = self::t_( <<<'WDKIT_TPL'

let %%0%% = '';
                                    r_item?.%%1%%?.length > 0 && r_item.%%2%%.map((s2_item, index) => {
                                        %%3%% %%4%% += `%%5%%`;
                                    })
WDKIT_TPL, array( $nu, $name, $name, $nu, $cond, $new_html ) );
					}
					$this->add_repeater_variable( $rep, $r_html );
				} elseif ( null !== $pop ) {
					if ( ! $multiple ) {
						$this->controller_html .= self::t_( <<<'WDKIT_TPL'

let %%0%% = '';
                                        %%1%% %%2%% += `%%3%%`;
WDKIT_TPL, array( $nu, $nu, $cond, $new_html ) );
					} else {
						$this->controller_html .= self::t_( <<<'WDKIT_TPL'

let %%0%% = '';
                                    %%1%%?.%%2%%?.length > 0 && %%3%%.%%4%%.map((s2_item, index) => {
                                        %%5%% %%6%% += `%%7%%`;
                                    })
WDKIT_TPL, array( $nu, $pop, $name, $pop, $name, $nu, $cond, $new_html ) );
					}
				} elseif ( ! $multiple ) {
					$this->controller_html .= self::t_( <<<'WDKIT_TPL'

let %%0%% = '';
                                        %%1%% %%2%% += `%%3%%`;
WDKIT_TPL, array( $nu, $nu, $cond, $new_html ) );
				} else {
					$this->controller_html .= self::t_( <<<'WDKIT_TPL'

let %%0%% = '';
                                    %%1%%?.length > 0 && %%2%%.map((s2_item, index) => {
                                        %%3%% %%4%% += `%%5%%`;
                                    })
WDKIT_TPL, array( $nu, $name, $name, $nu, $cond, $new_html ) );
				}
				$this->data = self::rep_first( $this->data, $new_html, '${' . $nu . '}' );
			} elseif ( 'headingtags' === $type ) {
				$nu     = $name . '_' . $this->three_digit_unique();
				$marker = $this->key_unique_id();
				$h_tag  = self::rep_all( $new_html, 'data-' . $name, $marker );
				if ( null !== $rep ) {
					$h_tag = self::rep_all( $h_tag, $name, '${r_item?.' . $name . '}' );
					$h_tag = self::rep_all( $h_tag, $marker, 'data-' . $name );
					$this->add_repeater_variable( $rep, self::t_( <<<'WDKIT_TPL'
let %%0%% = '';
                                if(r_item?.%%1%% %%2%%){
                                    %%3%% = `%%4%%`;
                                }
WDKIT_TPL, array( $nu, $name, $cond, $nu, $h_tag ) ) );
				} elseif ( null !== $pop ) {
					$h_tag                  = self::rep_all( $h_tag, $name, '${' . $pop . '?.' . $name . '}' );
					$h_tag                  = self::rep_all( $h_tag, $marker, 'data-' . $name );
					$this->controller_html .= self::t_( <<<'WDKIT_TPL'
let %%0%% = '';
                                if(%%1%%?.%%2%% %%3%%){
                                    %%4%% = `%%5%%`;
                                }
WDKIT_TPL, array( $nu, $pop, $name, $cond, $nu, $h_tag ) );
				} else {
					$h_tag                  = self::rep_all( $h_tag, $name, '${' . $name . '}' );
					$h_tag                  = self::rep_all( $h_tag, $marker, 'data-' . $name );
					$this->controller_html .= self::t_( <<<'WDKIT_TPL'
let %%0%% = '';
                                if(%%1%% %%2%%){
                                    %%3%% = `%%4%%`;
                                }
WDKIT_TPL, array( $nu, $name, $cond, $nu, $h_tag ) );
				}
				$this->data = self::rep_first( $this->data, $new_html, '${' . $nu . '}' );
			} elseif ( 'cpt' === $type || 'product_listing' === $type ) {
				$nu       = $name . '_' . $this->three_digit_unique();
				$cpt_html = $new_html;
				$cats     = self::fragments( $cpt_html, 'data-' . $name . '_cat' );
				$tags     = self::fragments( $cpt_html, 'data-' . $name . '_tag' );
				$cat_loop = $this->term_loop( $cpt_html, $cats, $ld['unique_id'], true );
				$tag_loop = $this->term_loop( $cpt_html, $tags, $ld['unique_id'], false );
				if ( 'cpt' === $type ) {
					$this->php_variable .= self::t_( <<<'WDKIT_TPL'
let %%0%% = '';
                                if(%%1%%){

                                    %%2%%_st?.length > 0 && %%3%%_st.map((cpt_item, index) => {
                                        let cpt_val = GetCPT(cpt_item);
                                        %%4%%
                                        %%5%%
                                        %%6%% += `%%7%%`;
                                    });
                                }
WDKIT_TPL, array( $nu, $name, $name, $name, $cat_loop, $tag_loop, $nu, $cpt_html ) );
				} else {
					$this->php_variable .= self::t_( <<<'WDKIT_TPL'
let %%0%% = '';

                                    %%1%%_st?.length > 0 && %%2%%_st.map((cpt_item, index) => {
                                        let cpt_val = GetCPT(cpt_item);
                                        %%3%%
                                        %%4%%
                                        %%5%% += `%%6%%`;
                                    });
WDKIT_TPL, array( $nu, $name, $name, $cat_loop, $tag_loop, $nu, $cpt_html ) );
				}
				$this->data = self::rep_first( $this->data, $new_html, '${' . $nu . '}' );
			} elseif ( 'taxonomy' === $type ) {
				$nu                  = $name . '_' . $this->three_digit_unique();
				$uid                 = $ld['unique_id'];
				$this->php_variable .= self::t_( <<<'WDKIT_TPL'
let %%0%% = '';
                                if(taxonomy_%%1%%){

                                    let post_type = post_type_%%2%% ? post_type_%%3%% : 'post';
                                    let per_page = max_post_%%4%% ? max_post_%%5%% : '10';

                                    if ( %%6%%_st?.length > 0 ) {
                                        %%7%%_st.map( (t_item, index) => {
                                            %%8%% += `%%9%%`;
                                    })
                                    } else {
                                        %%10%% += '<h6 style="color: red;text-align: center;display: block;">No Result Found</h6>';
                                    }
                                }
WDKIT_TPL, array( $nu, $uid, $uid, $uid, $uid, $uid, $name, $name, $nu, $new_html, $nu ) );
				$this->data          = self::rep_first( $this->data, $new_html, '${' . $nu . '}' );
			}
		}

		/* ------------------------------------------------------------------ CSS */

		/**
		 * Css_validation(): scope the widget CSS to the widget wrapper.
		 *
		 * @param string $css_data CSS.
		 * @return string
		 */
		private function css_validation( $css_data ) {
			$parent_class = self::s( self::g( $this->wd, 'widget_id' ) );
			$wrapper      = '.wkit-wb-Widget_' . $parent_class;
			$css_data     = self::rep_all( $css_data, '{{parent-class}}', $wrapper );
			if ( ! self::leq( self::g( $this->wd, 'css_parent_node' ), true ) ) {
				return $css_data;
			}
			$final_css = '';
			foreach ( explode( '}', $css_data ) as $css ) {
				$data = self::js_trim( $css );
				if ( false !== strpos( $data, '{' ) ) {
					$first = substr( $data, 0, 1 );
					if ( false !== strpos( $data, '@import' ) ) {
						$final_css .= $data . '}';
					} elseif ( '.' === $first ) {
						$final_css .= $wrapper . ' .' . substr( $data, 1 ) . '}';
					} elseif ( preg_match( '/^[A-Za-z]/', $first ) && 0 !== strpos( $data, 'body' ) ) {
						$final_css .= $wrapper . ' ' . $data . '}';
					} elseif ( '*' === $first ) {
						$final_css .= $wrapper . ' ' . substr( $data, 1 ) . '}';
					} elseif ( 0 === strpos( $data, 'body' ) ) {
						$final_css .= $wrapper . ' ' . substr( $data, 4 ) . '}';
					} elseif ( false !== strpos( $data, '@media' ) ) {
						$media_brace  = strpos( $data, '{' );
						$media_inner  = self::js_trim( (string) substr( $data, $media_brace + 1 ) );
						$media_scoped = ( 0 === strpos( $media_inner, $wrapper ) ) && ! preg_match( '/^[A-Za-z0-9_-]/', (string) substr( $media_inner, strlen( $wrapper ) ) );
						$media_joiner = preg_match( '/^[:[]/', $media_inner ) ? '' : ' ';
						$data         = substr( $data, 0, $media_brace ) . ' {  ' . ( $media_scoped ? $media_inner : $wrapper . $media_joiner . $media_inner );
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

		/* ------------------------------------------------------------------ Main */

		/**
		 * Block component used for a controller type ( tags.pmgc ).
		 *
		 * @param mixed $type Controller type.
		 * @return string|stdClass Component name or undefined.
		 */
		private static function pmgc_tag( $type ) {
			$tags = array(
				'text'                => 'Pmgc_Text',
				'number'              => 'Pmgc_Text',
				'media'               => 'Pmgc_Media',
				'gallery'             => 'Pmgc_Media',
				'choose'              => 'Pmgc_RadioAdvanced',
				'background'          => 'Pmgc_Background',
				'border'              => 'Pmgc_Border',
				'boxshadow'           => 'Pmgc_BoxShadow',
				'color'               => 'Pmgc_Color',
				'cssfilter'           => 'Pmgc_CssFilter',
				'dimension'           => 'Pmgc_Dimension',
				'typography'          => 'Pmgc_Typography',
				'gradientcolor'       => 'Pmgc_Gradient',
				'heading'             => 'Pmgc_Label_Heading',
				'textshadow'          => 'Pmgc_BoxShadow',
				'fontawesomeiconlist' => 'Pmgc_IconList',
				'linksearch'          => 'Pmgc_LinkSearch',
				'multirange'          => 'Pmgc_MultiRange',
				'rawhtml'             => 'Pmgc_Note',
				'radioadvanced'       => 'Pmgc_RadioAdvanced',
				'slider'              => 'Pmgc_Range',
				'select'              => 'Pmgc_Select',
				'cpt'                 => 'Pmgc_Select',
				'taxonomy'            => 'Pmgc_Select',
				'select2'             => 'Pmgc_select2',
				'styleimage'          => 'Pmgc_Styles',
				'sortable'            => 'Pmgc_Sortable',
				'imagestyles'         => 'Pmgc_ImageStyles',
				'tab'                 => 'Pmgc_Tab',
				'textarea'            => 'Pmgc_TextArea',
				'switcher'            => 'Pmgc_Toggle',
				'url'                 => 'Pmgc_Url',
				'iconscontrol'        => 'Pmgc_IconList',
				'popover'             => 'Pmgc_GroupPopover',
				'normalhover'         => 'Pmgc_Tabs',
				'repeater'            => 'Pmgc_Repeater',
				'headingtags'         => 'Pmgc_Heading',
			);
			return ( is_string( $type ) && isset( $tags[ $type ] ) ) ? $tags[ $type ] : self::u();
		}

		/**
		 * Build all files.
		 *
		 * @param array $widget Widget JSON.
		 * @param array $args   Arguments.
		 * @return array
		 */
		private function run( $widget, $args ) {
			$this->w    = $widget;
			$this->wd   = $widget['widget_data']['widgetdata'];
			$this->year = gmdate( 'y' );
			if ( isset( $this->wd['widget_id'] ) && ( is_string( $this->wd['widget_id'] ) || is_int( $this->wd['widget_id'] ) ) ) {
				$this->wd['widget_id'] = self::ident( $this->wd['widget_id'] );
			}
			$this->version = defined( 'WDKIT_VERSION' ) ? (string) WDKIT_VERSION : '';
			$placeholder   = ( defined( 'WDKIT_URL' ) ? WDKIT_URL : '' ) . 'assets/images/jpg/placeholder.png';

			$card         = $widget['section_data'][0];
			$layout_secs  = self::sanitize_sections( self::g( $card, 'layout' ) );
			$style_secs   = self::sanitize_sections( self::g( $card, 'style' ) );
			$this->card   = array(
				'layout' => $layout_secs,
				'style'  => $style_secs,
			);
			$editor       = isset( $widget['Editor_data'] ) && is_array( $widget['Editor_data'] ) ? $widget['Editor_data'] : array();
			$html_raw     = isset( $editor['html'] ) && is_string( $editor['html'] ) ? $editor['html'] : '';
			$css_raw      = isset( $editor['css'] ) && is_string( $editor['css'] ) ? $editor['css'] : '';
			$js_raw       = isset( $editor['js'] ) && is_string( $editor['js'] ) ? $editor['js'] : '';
			$links0       = self::g( self::g( self::g( $widget, 'Editor_Link' ), 'links' ), 0 );
			$external_cdn = is_array( self::g( $links0, 'external_cdn' ) ) ? array_values( $links0['external_cdn'] ) : array();
			$has_jquery   = in_array( 'jQuery', $external_cdn, true );
			$wid          = self::s( self::g( $this->wd, 'widget_id' ) );
			$uniqe_class  = $this->key_unique_id();

			$js_link = '';
			foreach ( self::arr( self::g( $links0, 'js' ) ) as $link ) {
				if ( self::t( $link ) ) {
					$js_link .= self::t_( <<<'WDKIT_TPL'
wp_enqueue_script( 'wdkit_ex_script_%%0%%', '%%1%%', [], '%%2%%.%%3%%', true );

WDKIT_TPL, array( $this->key_unique_id(), self::psq( $link ), self::psq( $this->version ), self::unique_number() ) );
				}
			}
			$css_link = '';
			foreach ( self::arr( self::g( $links0, 'css' ) ) as $link ) {
				if ( self::t( $link ) ) {
					$css_link .= self::t_( <<<'WDKIT_TPL'
wp_enqueue_style( 'wd_css_ex_1_%%0%%', '%%1%%', false, '%%2%%.%%3%%', 'all' );

WDKIT_TPL, array( $this->key_unique_id(), self::psq( $link ), self::psq( $this->version ), self::unique_number() ) );
				}
			}

			// Name_validation().
			$name_trim   = self::js_trim( self::s( self::g( $this->wd, 'name' ) ) );
			$file_name   = str_replace( ' ', '_', $name_trim ) . '_' . $wid;
			$folder_name = str_replace( ' ', '-', $name_trim ) . '_' . $wid;
			if ( ! empty( $args['file_name'] ) && is_string( $args['file_name'] ) ) {
				$file_name = $args['file_name'];
			}
			if ( ! empty( $args['folder_name'] ) && is_string( $args['folder_name'] ) ) {
				$folder_name = $args['folder_name'];
			}
			$file_cls = self::ident( str_replace( '-', '_', $file_name ) );

			$this->data = $this->html_validation( $html_raw );

			// Switchers, CPT names and dynamic controller types.
			foreach ( array( 'layout', 'style' ) as $tab ) {
				foreach ( $this->card[ $tab ] as $section ) {
					foreach ( self::arr( self::g( $section, 'inner_sec' ) ) as $controller ) {
						$ctype = self::g( $controller, 'type' );
						$cname = self::g( $controller, 'name' );
						if ( in_array( $ctype, array( 'cpt', 'product_listing', 'taxonomy' ), true ) ) {
							if ( ! in_array( $cname, $this->cpt_check, true ) && ( 'cpt' === $ctype || 'product_listing' === $ctype ) ) {
								$this->cpt_check[] = $cname;
							}
							if ( ! in_array( $ctype, $this->dynamic_controller, true ) ) {
								$this->dynamic_controller[] = $ctype;
							}
						}
						if ( 'switcher' === $ctype ) {
							$this->switcher_array[] = $cname;
						}
						if ( in_array( $ctype, array( 'repeater', 'normalhover', 'popover' ), true ) ) {
							foreach ( self::arr( self::g( $controller, 'fields' ) ) as $field ) {
								if ( 'switcher' === self::g( $field, 'type' ) ) {
									$this->switcher_array[] = self::g( $field, 'name' );
								}
							}
						}
					}
				}
			}

			// Emit each controller name once.
			$emitted = array();
			foreach ( array( 'layout', 'style' ) as $tab ) {
				foreach ( $this->card[ $tab ] as $section ) {
					foreach ( self::arr( self::g( $section, 'inner_sec' ) ) as $controller ) {
						$cname = self::g( $controller, 'name' );
						$key   = is_string( $cname ) ? 's:' . $cname : 'v:' . self::s( $cname );
						if ( isset( $emitted[ $key ] ) ) {
							continue;
						}
						$emitted[ $key ]        = true;
						$this->controller_html .= $this->controller_validation( $controller );
					}
				}
			}

			foreach ( $this->loopvar as $loop ) {
				$this->check_loop( $loop['name'] );
			}

			// Panels.
			$layout             = '';
			$style              = '';
			$php_layout         = '';
			$pmgc               = array();
			$attributes         = array();
			$dynamic_components = array();
			foreach ( $this->card['layout'] as $l_index => $section ) {
				$condition = $this->section_condition( self::g( $section, 'conditions' ), self::g( $section, 'condition_value' ) );
				$title     = self::s( self::g( $section, 'section' ) );
				$lower     = function_exists( 'mb_strtolower' ) ? mb_strtolower( $title, 'UTF-8' ) : strtolower( $title );
				$slug      = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', $lower ), '-' );
				$layout   .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(PanelBody, { title: __("%%1%%"), initialOpen: %%2%%, className: "wdkit-panel-%%3%%" },

WDKIT_TPL, array( $condition, self::jdq( $title ), 0 === $l_index ? 'true' : 'false', $slug ) );
				foreach ( self::arr( self::g( $section, 'inner_sec' ) ) as $component ) {
					$ctype = self::g( $component, 'type' );
					if ( in_array( $ctype, array( 'repeater', 'popover', 'normalhover', 'cpt', 'product_listing', 'taxonomy' ), true ) ) {
						foreach ( self::arr( self::g( $component, 'fields' ) ) as $inner ) {
							$tag = self::pmgc_tag( self::g( $inner, 'type' ) );
							if ( ! in_array( $tag, $pmgc, true ) && self::t( $tag ) ) {
								$pmgc[] = $tag;
							}
							if ( 'datetime' === self::g( $inner, 'type' ) && ! in_array( 'DateTimePicker', $dynamic_components, true ) ) {
								$dynamic_components[] = 'DateTimePicker';
							}
							if ( in_array( $ctype, array( 'normalhover', 'cpt', 'product_listing', 'taxonomy' ), true ) ) {
								$attributes[] = self::g( $inner, 'name' );
							}
						}
					}
					$tag = self::pmgc_tag( $ctype );
					if ( ! in_array( $tag, $pmgc, true ) ) {
						if ( 'datetime' === $ctype && ! in_array( 'DateTimePicker', $dynamic_components, true ) ) {
							$dynamic_components[] = 'DateTimePicker';
						}
						if ( self::t( $tag ) ) {
							$pmgc[] = $tag;
						}
					}
					if ( ! in_array( self::g( $component, 'name' ), $attributes, true ) ) {
						$attributes[] = self::g( $component, 'name' );
					}
					$layout     .= $this->temp_component( $component, 'js', '', '', $this->switcher_array );
					$php_layout .= $this->temp_component( $component, 'php' );
				}
				$layout .= '),';
			}
			foreach ( $this->card['style'] as $s_index => $section ) {
				$condition = $this->section_condition( self::g( $section, 'conditions' ), self::g( $section, 'condition_value' ) );
				$style    .= self::t_( <<<'WDKIT_TPL'
%%0%% React.createElement(PanelBody, { title: __("%%1%%"), initialOpen: %%2%% },

WDKIT_TPL, array( $condition, self::jdq( self::s( self::g( $section, 'section' ) ) ), 0 === $s_index ? 'true' : 'false' ) );
				foreach ( self::arr( self::g( $section, 'inner_sec' ) ) as $component ) {
					$ctype = self::g( $component, 'type' );
					if ( in_array( $ctype, array( 'repeater', 'popover', 'normalhover' ), true ) ) {
						foreach ( self::arr( self::g( $component, 'fields' ) ) as $inner ) {
							$tag = self::pmgc_tag( self::g( $inner, 'type' ) );
							if ( ! in_array( $tag, $pmgc, true ) ) {
								$pmgc[] = $tag;
							}
							if ( 'normalhover' === $ctype ) {
								$attributes[] = self::g( $inner, 'name' );
							}
						}
					}
					$tag = self::pmgc_tag( $ctype );
					if ( ! in_array( $tag, $pmgc, true ) ) {
						$pmgc[] = $tag;
					}
					if ( ! in_array( self::g( $component, 'name' ), $attributes, true ) ) {
						$attributes[] = self::g( $component, 'name' );
					}
					$style      .= $this->temp_component( $component, 'js', '', '', $this->switcher_array );
					$php_layout .= $this->temp_component( $component, 'php' );
				}
				$style .= '),';
			}

			$layout_attributes = '';
			foreach ( $attributes as $attribute ) {
				$layout_attributes .= self::s( $attribute ) . ",\n";
			}

			$key_words = '';
			if ( self::t( self::g( $this->wd, 'key_words' ) ) ) {
				foreach ( self::arr( $this->wd['key_words'] ) as $element ) {
					$key_words .= "__('" . self::jsq( $element ) . "'),";
				}
			}

			$js_function  = $this->key_unique_id();
			$has_dynamic  = count( $this->dynamic_controller ) > 0;
			$has_taxonomy = in_array( 'taxonomy', $this->dynamic_controller, true );
			$has_cpt      = count( $this->cpt_check ) > 0;
			$category     = self::g( $this->wd, 'category' );

			$js_file = self::t_(
				<<<'WDKIT_TPL'

    class %%0%%%%1%% {
        constructor() {
            this.%%2%%_%%3%%();
        }
    
        %%4%%_%%5%%() {
    const { useState, useEffect } = wp.element;
    const { __ } = wp.i18n;
    const { registerBlockType } = wp.blocks;
   
    const {
        PanelBody,
        %%6%%
    } = wp.components;

    %%7%%
   
    // Check if Nexter Blocks plugin is active before using its components
    const Pmgc_Components = wp.Pmgc_Components || {};
    const {
       Pmgc_PanelTabs,
       Pmgc_Tab,
       %%8%%
       Pmgc_EditReusable,
       Pmgc_Global,
       Pmgc_HelperFunction,
       Pmgc_CssGenerator,
    } = Pmgc_Components;
   
    const {
       Component,
       Fragment
    } = wp.element;
   
    const {
       InspectorControls,
       InnerBlocks,
       RichText,
    } = wp.blockEditor;
   
    // Attribute inheritance for deprecations (shared with the Gutenberg Core widgets, which register
    // the same filter under the same flag; a second copy merges the same attributes again, harmlessly).
    if (!window.__wdkitTpgbInheritAttrsFilter && wp.hooks) {
        window.__wdkitTpgbInheritAttrsFilter = {};
        wp.hooks.addFilter('blocks.registerBlockType', 'wdkit/tpgb-inherit-attributes', (settings, name, deprecation) => {
            const store = window.__wdkitTpgbInheritAttrsFilter;
            if (!deprecation) {
                store[name] = settings.attributes;
            } else if (deprecation.wdkitInheritAttributes && store[name]) {
                settings = { ...settings, attributes: { ...store[name], ...(settings.attributes || {}) } };
            }
            return settings;
        }, 9999);
    }

    // save() factory: wdkitTpgbSave(false) is the current save, wdkitTpgbSave(true) the deprecated one
    // (raw custom attributes, as every build before this one printed them).
    const wdkitTpgbSave = (wdkitAttrLegacy) => (props) => {

        const {
            isSelected,
            attributes,
            setAttributes,
        } = props;

        const {
            %%9%%
            block_id,
        } = attributes;

        %%10%%

        %%11%%

        %%12%%

        %%13%%
        %%14%%

        let styleCss = Pmgc_CssGenerator ? Pmgc_CssGenerator(attributes, 'wdkit', "wb-%%15%%", block_id, true) : '';

        return (
            React.createElement(Fragment, null,
                wp.element.createElement("div", {
                    className: "wkit-wb-Widget_%%16%% wdkit-block-" + block_id + "",
                    dangerouslySetInnerHTML: {
                        __html: `%%17%%`
                    }

                }),
                /*#__PURE__*/React.createElement("style", null, styleCss)
            )
        );
    };

    registerBlockType('wdkit/wb-%%18%%', {
        apiVersion: 3,
        title: __('%%19%%'), // Block title.
        description: __('%%20%%'),
        icon: React.createElement("i", {
                className: "%%21%% tpae-wdkit-logo",
                style: { fontSize: "20px" }
        }),
        category: '%%22%%',
        keywords: [%%23%%],
   
        edit: (props) => {
        const [device, setDevice] = useState('');
        const wdkitAttrLegacy = false;
        
        %%24%%

        %%25%%

        %%26%%

        %%27%%

        %%28%%
   
            const {
               isSelected,
               attributes,
               setAttributes,
            } = props;
   
            const {
               %%29%%
               block_id,
            } = attributes;

                // Keep the saved block_id: replacing it on every load dirtied the post and changed the
                // block's CSS class on each save. Assign one only when it is missing or another block
                // already uses it (duplicated or pasted block).
                useEffect(() => {
                    const blockEditor = wp.data.select('core/block-editor');
                    const wdkitIdTaken = !!block_id && blockEditor.getClientIdsWithDescendants().some((id) => id !== props.clientId && blockEditor.getBlockAttributes(id)?.block_id === block_id);
                    if (!block_id || wdkitIdTaken) {
                        const editorDispatch = wp.data.dispatch('core/block-editor');
                        if (editorDispatch.__unstableMarkNextChangeAsNotPersistent) {
                            editorDispatch.__unstableMarkNextChangeAsNotPersistent();
                        }
                        // Only this block: setAttributes would also write to every other multi-selected block.
                        editorDispatch.updateBlockAttributes(props.clientId, { block_id: props.clientId.substr(0, 6) });
                    }
                }, []);

                %%30%%
            
            useEffect(() => {
                setTimeout(() => {
                    // Handle iframe for responsive preview
                    var tabView = document.getElementsByClassName("is-tablet-preview"),
                        mobView = document.getElementsByClassName("is-mobile-preview"),
                        siteeditor = document.getElementsByClassName("edit-site-visual-editor");
                    
                    if(siteeditor.length === 0){
                        siteeditor = document.getElementsByClassName("edit-post-layout");
                    }

                    var content;
                    if (0 !== mobView.length || 0 !== tabView.length || 0 !== siteeditor.length) {
                        var iframeTag = document.querySelector('iframe[name="editor-canvas"]') || (tabView[0] || mobView[0] || siteeditor[0]).getElementsByTagName("iframe")[0];
                        if(iframeTag){
                            var iframeContent = iframeTag.contentWindow.document || iframeTag.contentDocument;
                            content = iframeContent.querySelector('.wdkit-block-' + block_id);
                        }
                    }
                    
                    if(!content){
                        content = document.querySelector('.wdkit-block-' + block_id);
                    }

                    if(content && jQuery(content).length > 0){
                        main_function_%%31%%(jQuery(content))
                    }
                }, 1500);
            }, [attributes])

            const main_function_%%32%% = ($scope) => {
                let is_editable = (typeof wp !== 'undefined' && wp?.blocks) ? true : false;
                %%33%%
            }
   
            const inspectorControls = (isSelected && Pmgc_PanelTabs && Pmgc_Tab && (React.createElement(InspectorControls, null,
                React.createElement(Fragment, null,
                    React.createElement(Pmgc_PanelTabs, null,
                        React.createElement(Pmgc_Tab, { tabTitle: __("Layout") },
                           %%34%%
                        ),
                        React.createElement(Pmgc_Tab, { tabTitle: __("Style") },
                           %%35%%
                        ),
                    )
                )
            )));

            if (props.attributes.block_id && Pmgc_CssGenerator) {
                var element = document.getElementsByClassName("tpgb-block-" + block_id)
                if (null != element && "undefined" != typeof element) {
                    Pmgc_CssGenerator(props.attributes, 'wdkit', "wb-%%36%%", block_id, false, props.clientId);
                }
            }

            %%37%%
            %%38%%

            // apiVersion 3: the widget's own div takes the editor's block props (selection, toolbar,
            // iframe editor) instead of sitting inside a wrapper the editor adds for apiVersion 1.
            // save() is unchanged: its root is a Fragment, so it never carried the wrapper classes.
            const wdkitBlockProps = wp.blockEditor.useBlockProps({
                className: "wkit-wb-Widget_%%39%% wdkit-block-" + block_id,
            });
   
            return (
                React.createElement(Fragment, null, inspectorControls,
                    wp.element.createElement("div", {
                        ...wdkitBlockProps,
                        dangerouslySetInnerHTML: {
                            __html: `%%40%%`
                        }
                    })
                )
            );
        },
   
       save: wdkitTpgbSave(false),

       // Blocks saved before the custom-attribute filter printed attribute names and values raw.
       // wdkitTpgbSave(true) reproduces that markup so those blocks still validate, then re-save cleanly.
       // wdkitInheritAttributes: the attributes come from the PHP registration; the filter above copies
       // them into this entry (a deprecation without its own attributes would have none).
       deprecated: [
           { wdkitInheritAttributes: true, save: wdkitTpgbSave(true) },
       ],
   });
}
}
    new %%41%%%%42%%();
WDKIT_TPL,
				array(
					'',
					$file_cls,
					$file_cls,
					$js_function,
					$file_cls,
					$js_function,
					self::join( $dynamic_components ),
					$has_dynamic ? <<<'WDKIT_TPL'

        const {
            select,
            resolveSelect,
        } = wp.data;
WDKIT_TPL : '',
					count( $pmgc ) > 0 ? self::join( $pmgc ) . ',' : '',
					$layout_attributes,
					$has_taxonomy ? <<<'WDKIT_TPL'


            const Get_taxo_list = (t_data) => {

                if (t_data?.post_type != 'select type') {
                    const taxonomies = select('core').getTaxonomies({ type: t_data.post_type }) || [];
                    const taxonomy = taxonomies.find(tax => tax.slug === t_data.type);

                    if (!taxonomy) {
                        return [];
                    }
                }

                var query = {
                    per_page: t_data.max_post,
                    offset: 0,
                    _embed: true,
                };

                const newdata = select('core').getEntityRecords('taxonomy', t_data.type, query) || [];

                return newdata;
            }
WDKIT_TPL : '',
					$has_cpt ? self::t_( <<<'WDKIT_TPL'
const CPT_array = (f_data) => {

                let query = {
                    per_page: f_data.max_post,
                    order: f_data.order,
                    offset: 0,
                    status: 'publish',
                    _embed: true,
                };

                if (f_data?.order_by && f_data?.order_by != 'none') {
                    query = Object.assign({}, query, { 'orderby': f_data.order_by })
                }

                if (f_data.include) {
                    let in_array = f_data.include.split(',');
                    query = Object.assign({}, query, { 'include': in_array })
                }

                if (f_data.exclude) {
                    let in_array = f_data.exclude.split(',');
                    query = Object.assign({}, query, { 'exclude': in_array })
                }

                let data = select('core').getEntityRecords('postType', f_data.type, query) || [];

                return data;
            }
                
            const GetCPT = (data) => {
                let cpt_obj = {
                    'title': data?.title?.rendered ? data.title.rendered : '',
                    'description': data?.excerpt?.rendered ? data.excerpt.rendered : '',
                    'thumbnail': data._embedded?.['wp:featuredmedia']?.[0]?.source_url ? data._embedded['wp:featuredmedia'][0].source_url : '%%0%%',
                    'post_link': data?.link ? data.link : '',
                    'post_date': data?.date ? data.date : '',
                    'auth_name': data?._embedded?.author?.[0]?.name ? data._embedded.author[0].name : '',
                    'auth_id': data?._embedded?.author?.[0]?.id ? data._embedded.author[0].id : '',
                    'auth_profile': data?._embedded?.author?.[0]?.avatar_urls?.['48'] ? data._embedded.author[0].avatar_urls['48'] : '%%1%%',
                    'auth_url': data?._embedded?.author?.[0]?.link ? data?._embedded.author[0].link : '',
                    'catrgory_list': data?._embedded?.['wp:term']?.[0] ? data._embedded['wp:term'][0] : [],
                    'tag_list': data?._embedded?.['wp:term']?.[1] ? data._embedded['wp:term'][1] : [],
                };

                return cpt_obj;
            }
WDKIT_TPL, array( self::jsq( $placeholder ), self::jsq( $placeholder ) ) ) : '',
					$this->frontend_function,
					$this->controller_html,
					$this->php_variable,
					$wid,
					$wid,
					$this->data,
					$wid,
					self::jsq( $name_trim ),
					self::jsq( self::g( $this->wd, 'description' ) ),
					self::jdq( self::g( $this->wd, 'w_icon' ) ),
					self::jsq( self::t( $category ) ? $category : 'common' ),
					$key_words,
					$this->extra_states,
					$has_dynamic ? self::t_( <<<'WDKIT_TPL'

            useEffect(() => {
                %%0%%
            }, [])
WDKIT_TPL, array( $this->onload_call ) ) : '',
					$has_taxonomy ? <<<'WDKIT_TPL'


            const Get_taxo_list = async (t_data) => {

                if (t_data?.post_type != 'select type') {

                    const taxonomies = await resolveSelect('core').getTaxonomies({ type: t_data.post_type }) || [];
                    const taxonomy = await taxonomies.find(tax => tax.slug === t_data.type);

                    if (!taxonomy) {
                        return [];
                    }
                }

                var query = {
                    per_page: t_data.max_post,
                    offset: 0,
                    _embed: true,
                };

                const newdata = await resolveSelect('core').getEntityRecords('taxonomy', t_data.type, query) || [];

                return await newdata;
            }
WDKIT_TPL : '',
					$has_cpt ? self::t_( <<<'WDKIT_TPL'
const CPT_array = async (f_data) => {

                var query = {
                    per_page: f_data.max_post,
                    order: f_data.order,
                    offset: 0,
                    status: 'publish',
                    _embed: true,
                };

                if (f_data?.order_by && f_data?.order_by != 'none') {
                    query = Object.assign({}, query, { 'orderby': f_data.order_by })
                }

                if (f_data.include) {
                    let in_array = f_data.include.split(',');
                    query = Object.assign({}, query, { 'include': in_array })
                }

                if (f_data.exclude) {
                    let in_array = f_data.exclude.split(',');
                    query = Object.assign({}, query, { 'exclude': in_array })
                }

                const newdata = await resolveSelect('core').getEntityRecords('postType', f_data.type, query) || [];

                return await newdata;
            }
                
            const GetCPT = (data) => {
                let cpt_obj = {
                    'title' : data?.title?.rendered ? data.title.rendered : '',
                    'description' : data?.excerpt?.rendered ? data.excerpt.rendered : '',
                    'thumbnail' : data._embedded?.['wp:featuredmedia']?.[0]?.source_url ? data._embedded['wp:featuredmedia'][0].source_url : '%%0%%',
                    'post_link' : data?.link ? data.link : '',
                    'post_date' : data?.date ? data.date : '',
                    'auth_name' : data?._embedded?.author?.[0]?.name ? data._embedded.author[0].name : '',
                    'auth_id' : data?._embedded?.author?.[0]?.id ? data._embedded.author[0].id : '',
                    'auth_profile' : data?._embedded?.author?.[0]?.avatar_urls?.['48'] ? data._embedded.author[0].avatar_urls['48'] : '%%1%%',
                    'auth_url' : data?._embedded?.author?.[0]?.link ? data?._embedded.author[0].link : '',
                    'catrgory_list' : data?._embedded?.['wp:term']?.[0] ? data._embedded['wp:term'][0] : [],
                    'tag_list' : data?._embedded?.['wp:term']?.[1] ? data._embedded['wp:term'][1] : [],
                };

                return cpt_obj;
            }
WDKIT_TPL, array( self::jsq( $placeholder ), self::jsq( $placeholder ) ) ) : '',
					$this->extra_functions,
					$layout_attributes,
					<<<'WDKIT_TPL'

            useEffect(() => {
                const {
                    __experimentalGetPreviewDeviceType: getPreviewDeviceType,
                } = wp.data.select('core/edit-site') || wp.data.select('core/edit-post') || wp.data.select("core/edit-widgets");
                var selectDevices = '';
                if (getPreviewDeviceType() == 'Desktop') {
                    selectDevices = 'md'
                } else if (getPreviewDeviceType() == 'Tablet') {
                    selectDevices = 'sm'
                } else if (getPreviewDeviceType() == 'Mobile') {
                    selectDevices = 'xs'
                }
                setDevice(selectDevices)
            }, [])
WDKIT_TPL,
					$wid,
					$wid,
					$js_raw,
					$layout,
					$style,
					$wid,
					$this->controller_html,
					$this->php_variable,
					$wid,
					$this->data,
					'',
					$file_cls,
				)
			);

			$js_code          = self::t_( $has_jquery ? <<<'WDKIT_TPL'
var $this = this;
        setTimeout(() => {
            // Handle iframe for responsive preview
            var tabView = document.getElementsByClassName("is-tablet-preview"),
                mobView = document.getElementsByClassName("is-mobile-preview"),
                siteeditor = document.getElementsByClassName("edit-site-visual-editor");
            
            if(siteeditor.length === 0){
                siteeditor = document.getElementsByClassName("edit-post-layout");
            }

            var targetDoc = document;
            if (0 !== mobView.length || 0 !== tabView.length || 0 !== siteeditor.length) {
                var iframeTag = document.querySelector('iframe[name="editor-canvas"]') || (tabView[0] || mobView[0] || siteeditor[0]).getElementsByTagName("iframe")[0];
                if(iframeTag){
                    targetDoc = iframeTag.contentWindow.document || iframeTag.contentDocument;
                }
            }

            let main_html = jQuery(targetDoc).find('.wkit-wb-Widget_%%0%%');

            jQuery.each(main_html, function (idx, scope) {
                $this.main_function_%%1%%(jQuery(scope));
            });
        }, 800);
WDKIT_TPL : <<<'WDKIT_TPL'
setTimeout(() => {
            // Handle iframe for responsive preview
            var tabView = document.getElementsByClassName("is-tablet-preview"),
                mobView = document.getElementsByClassName("is-mobile-preview"),
                siteeditor = document.getElementsByClassName("edit-site-visual-editor");
            
            if(siteeditor.length === 0){
                siteeditor = document.getElementsByClassName("edit-post-layout");
            }

            var targetDoc = document;
            if (0 !== mobView.length || 0 !== tabView.length || 0 !== siteeditor.length) {
                var iframeTag = document.querySelector('iframe[name="editor-canvas"]') || (tabView[0] || mobView[0] || siteeditor[0]).getElementsByTagName("iframe")[0];
                if(iframeTag){
                    targetDoc = iframeTag.contentWindow.document || iframeTag.contentDocument;
                }
            }

            let main_html = targetDoc.querySelectorAll(".wkit-wb-Widget_%%0%%")    
            main_html.forEach(element => {
                this.main_function_%%1%%([element])
            });
        }, 800);
WDKIT_TPL, array( $wid, $uniqe_class ) );
			$external_js_file = ( '' !== $js_raw ) ? self::t_( <<<'WDKIT_TPL'
class MyClass_%%0%% {

        constructor() {
            window.addEventListener('DOMContentLoaded', (event) => {
                %%1%%
            });
        }

        main_function_%%2%%($scope) {
        let is_editable = (typeof wp !== 'undefined' && wp?.blocks) ? true : false;
            %%3%% 
        }
    }

    new MyClass_%%4%%();
WDKIT_TPL, array( $uniqe_class, $js_code, $uniqe_class, $js_raw, $uniqe_class ) ) : '';
			$css_file         = $this->css_validation( $css_raw );

			$unique_js_id    = $this->key_unique_id();
			$unique_css_id   = $this->key_unique_id();
			$unique_function = $this->key_unique_id();
			$jquery_load     = $has_jquery ? "array('jquery')" : '[]';
			$folder_q        = self::psq( $folder_name );
			$file_q          = self::psq( $file_name );
			$version_q       = self::psq( $this->version );
			$fn_name         = self::ident( str_replace( '-', '_', $file_name ) );

			$enqueue = self::t_(
				<<<'WDKIT_TPL'
if ( ( !empty( $_GET['action'] ) && 'edit' === $_GET['action'] ) || empty( $_GET['action'] ) && strpos( $_SERVER['REQUEST_URI'], '/wp-admin/post-new.php' ) !== false || ! is_admin() ){
            %%0%%
            

            %%1%%

            %%2%%
        }
WDKIT_TPL,
				array(
					$js_link,
					( '' !== $external_js_file ) ? self::t_( <<<'WDKIT_TPL'
if ( ! is_admin() ) { wp_enqueue_script("wbuilder-cgb-block_external%%0%%-js", WDKIT_SERVER_PATH . '/gutenberg/%%1%%/index.js', %%2%%,'%%3%%.%%4%%', true);}
WDKIT_TPL, array( $unique_js_id, $folder_q, $jquery_load, $version_q, self::unique_number() ) ) : '',
					$css_link,
				)
			);

			$php_file = self::t_(
				<<<'WDKIT_TPL'
<?php

    /**
     * Exit if accessed directly.
     */
    if ( ! defined( 'ABSPATH' ) ) {
        exit;
    }

    function %%0%%wb_%%1%%() {

        %%2%%

        // 'wkit-editor-block-pmgc' is only ever registered by WDesignKit's own PHP (editor_assets()
        // in class-wdkit-gutenberg-files-load.php). If this widget is downloaded as a standalone
        // plugin and installed on a site where WDesignKit is NOT active, that handle never gets
        // registered — and WordPress silently drops this ENTIRE script (including its
        // registerBlockType() call) when a declared dependency is missing (see
        // WP_Dependencies::all_deps()), so the block vanishes from the inserter with no error.
        // Whether WDesignKit is present can only be known at runtime on whatever site this plugin
        // ends up installed on — not at generation time — so check it here with defined('WDKIT_VERSION')
        // rather than baking the decision into the build. When WDesignKit IS active (including every
        // local/non-download build, since it's the one generating this code), keep the dependency so
        // WordPress guarantees wkit_g_pmgc.js loads before this script — otherwise the widget's own
        // 'wp.Pmgc_Components || {}' fallback would silently break its Settings/Style panel controls.
        $wbuilder_script_deps = array( 'wp-blocks', 'wp-i18n', 'wp-element', 'wp-editor' );
        if ( defined( 'WDKIT_VERSION' ) ) {
            $wbuilder_script_deps[] = 'wkit-editor-block-pmgc';
        }

        wp_register_script('wbuilder-cgb-block_%%3%%-js', WDKIT_SERVER_PATH .'/gutenberg/%%4%%/%%5%%.js',
            $wbuilder_script_deps, '%%6%%.%%7%%', true
        );

        %%8%%

        %%9%%
    
        %%10%%
    
        register_block_type(
            'wdkit/wb-%%11%%', array(
                'api_version' => 3,
                'attributes' => [
                    'block_id' => [
                        'type' => 'string',
                        'default' => '',
                    ],
                    %%12%%
    
                ],
                %%13%%
                'editor_script' => 'wbuilder-cgb-block_%%14%%-js',
                'render_callback' => 'wkit_render_callback_%%15%%'
            )
        );
    
    }
    add_action( 'init', '%%16%%wb_%%17%%' );
    
    function wkit_render_callback_%%18%%($atr, $cnt) { 
        $output = $cnt;
    
        return $output;
    }
WDKIT_TPL,
				array(
					'',
					$fn_name,
					$enqueue,
					$unique_js_id,
					$folder_q,
					$file_q,
					$version_q,
					self::unique_number(),
					$has_dynamic ? self::t_( <<<'WDKIT_TPL'
/**
            * Get post type list.
            *
            * @since 1.0.34
            */
            function set_options_%%0%%()
            {
                $ctp = array();
                $order_list = array();
                $cpt_array = array();
                $order_array = array();

                if(class_exists('Wdkit_Dynamic_Listing_Files')){
                    $wdkit_widget = new Wdkit_Dynamic_Listing_Files();
        
                    if(method_exists($wdkit_widget, 'Get_post_list')){
                        $ctp = $wdkit_widget->Get_post_list();
                    }
        
                    if(method_exists($wdkit_widget, 'Get_orderBy_List')){
                        $order_list = $wdkit_widget->Get_orderBy_List();
                    }
                }

                foreach ($ctp as $key => $value) {
                    array_push($cpt_array, array( $value['name'],  $value['label'] ));
                }
                
                foreach ($order_list as $key => $value) {
                    array_push($order_array, array( $value['name'],  $value['label'] ));
                }

                return array(
                    'post_list' => $cpt_array,
                    'order_by' => $order_array,
                );
            }
    
            wp_localize_script(
                'wbuilder-cgb-block_%%1%%-js',
                'wdkit_post_type', // The object name that will be available in JavaScript
                set_options_%%2%%()
            );
WDKIT_TPL, array( $wid, $unique_js_id, $wid ) ) : '',
					$has_taxonomy ? self::t_( <<<'WDKIT_TPL'
/**
            * Get post type list.
            *
            * @since 1.0.38
            */   
            wp_localize_script(
                'wbuilder-cgb-block_%%0%%-js',
                'wdkit_taxonomy', // The object name that will be available in JavaScript
                get_taxonomies(),
            );
WDKIT_TPL, array( $unique_js_id ) ) : '',
					( '' !== $css_file ) ? self::t_( <<<'WDKIT_TPL'
wp_register_style('wbuilder-cgb-style_%%0%%-css', WDKIT_SERVER_PATH .'/gutenberg/%%1%%/%%2%%.css', is_admin() ? array( 'wp-editor' ) : null, '%%3%%.%%4%%', false );
WDKIT_TPL, array( $unique_css_id, $folder_q, $file_q, $version_q, self::unique_number() ) ) : '',
					$wid,
					$php_layout,
					( '' !== $css_file ) ? self::t_( <<<'WDKIT_TPL'
'style'         => 'wbuilder-cgb-style_%%0%%-css',
WDKIT_TPL, array( $unique_css_id ) ) : '',
					$unique_js_id,
					$unique_function,
					'',
					$fn_name,
					$unique_function,
				)
			);

			return array(
				'file_name'          => $file_name,
				'folder_name'        => $folder_name,
				'description'        => self::s( self::g( $this->wd, 'description' ) ),
				'gutenberg_js'       => $js_file,
				'gutenberg_php_file' => $php_file,
				'gutenberg_css'      => $css_file,
				'external_js_file'   => $external_js_file,
				'plugin'             => 'gutenberg',
			);
		}
	}
}
