<?php
/**
 * Server-side generator for Gutenberg (core) widgets.
 *
 * Builds the block files (PHP registration file, block-editor JS, frontend JS and CSS) of a
 * "gutenberg_core" widget from its widget definition JSON, so the server never writes code it
 * received from the browser. This is a port of src/widget-builder/file-creation/gutenberg_core_file.js
 * (and the Gutenberg_component helper of src/widget-builder/components-data/component_custom.js).
 *
 * Output is byte-identical to the browser generator for normal input. Every value taken from the
 * widget JSON is emitted through a context escaper (identifier, PHP single-quoted string, JS string,
 * JS template literal, number), which is a no-op for ordinary values but stops a crafted value from
 * leaving its literal.
 *
 * @package    Wdesignkit
 * @since      2.8.6
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Wdkit_Generator_Gutenberg_Core' ) ) {

	/**
	 * Gutenberg (core) widget generator.
	 *
	 * @since 2.8.6
	 */
	class Wdkit_Generator_Gutenberg_Core {

		/**
		 * When true, template placeholders are verified (used by the parity harness).
		 *
		 * @var bool
		 */
		public static $strict = false;

		/**
		 * Characters JavaScript's \s and String.prototype.trim() treat as white space.
		 */
		const WS = '\t\n\x{0B}\f\r \x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}';

		/**
		 * Field types a Core repeater item can hold (CORE_REPEATER_FIELD_TYPES).
		 *
		 * @var string[]
		 */
		private static $repeater_field_types = array( 'text', 'textarea', 'number', 'switcher', 'select', 'choose', 'color', 'url', 'media', 'iconscontrol', 'datetime' );

		/**
		 * Comparison operators accepted in control conditions.
		 *
		 * @var string[]
		 */
		private static $operators = array( '==', '!=', '===', '!==', '<', '>', '<=', '>=' );

		/* ----------------------------------------------------------------------------------------
		 * Per-run state (mirrors the closure variables of CreateGutenbergCoreFile).
		 * ------------------------------------------------------------------------------------- */

		/** @var array Widget data (widget_data.widgetdata). */
		private $wd = array();
		/** @var array cardData[0]. */
		private $card = array();
		/** @var string Static markup being built. */
		private $data = '';
		/** @var string[] Core wp.components used. */
		private $core = array();
		/** @var bool */
		private $use_repeater_core = false;
		/** @var array */
		private $repeater_loops = array();
		/** @var string[] Attribute names. */
		private $attributes = array();
		/** @var string[] Raw names of switcher controls. */
		private $switchers = array();
		/** @var array<string,bool> */
		private $url_vars = array();
		/** @var array<string,bool> */
		private $text_vars = array();
		/** @var array<string,bool> */
		private $attr_vars = array();
		/** @var array<string,bool> */
		private $num_vars = array();

		/**
		 * Generate the widget files.
		 *
		 * @since 2.8.6
		 *
		 * @param array $widget Decoded json_file: section_data, widget_data, Editor_Link, Editor_data{html,css,js}.
		 * @param array $args   'call' => 'import'|'add'|'update'|'sync' (default 'import'), 'old_folder' => string.
		 * @return array|WP_Error gutenberg_php_file, gutenberg_js, gutenberg_css, external_js_file, file_name, folder_name.
		 */
		public static function generate( array $widget, array $args = array() ) {
			$generator = new self();
			return $generator->run( $widget, $args );
		}

		/**
		 * Run the generator.
		 *
		 * @param array $widget Widget definition.
		 * @param array $args   Arguments.
		 * @return array|WP_Error
		 */
		private function run( array $widget, array $args ) {
			$widget_data = self::g( $widget, 'widget_data' );
			$this->wd    = is_array( $widget_data ) && is_array( self::g( $widget_data, 'widgetdata' ) ) ? $widget_data['widgetdata'] : null;
			$sections    = self::g( $widget, 'section_data' );

			if ( ! is_array( $this->wd ) || ! is_array( $sections ) || ! isset( $sections[0] ) || ! is_array( $sections[0] ) ) {
				return new WP_Error( 'wdkit_invalid_widget', 'Invalid widget definition.' );
			}

			$editor_data = self::g( $widget, 'Editor_data' );
			$editor_data = is_array( $editor_data ) ? $editor_data : array();

			// Authored (PHP editor) widgets need the Pro add-on; the free generator never emits authored PHP.
			$editor = self::g( $this->wd, 'editor' );
			$php    = self::g( $editor_data, 'php' );
			if ( ( null !== $editor && '' !== $editor && 'html' !== $editor ) || ( is_string( $php ) && '' !== trim( $php ) ) ) {
				return new WP_Error( 'wdkit_php_widget', 'This widget uses the PHP Editor, which needs the WDesignKit Pro add-on.' );
			}

			$name = self::g( $this->wd, 'name' );
			$id   = self::g( $this->wd, 'widget_id' );
			if ( ! is_string( $name ) || '' === self::js_trim( $name ) || ( ! is_string( $id ) && ! is_int( $id ) ) || '' === (string) $id ) {
				return new WP_Error( 'wdkit_invalid_widget', 'Invalid widget name or id.' );
			}

			$this->card = $sections[0];
			$layout_arr = self::arr( self::g( $this->card, 'layout' ) );
			$style_arr  = self::arr( self::g( $this->card, 'style' ) );

			$html = self::text_value( $editor_data, 'html' );
			$css  = self::text_value( $editor_data, 'css' );
			$js   = array_key_exists( 'js', $editor_data ) ? $editor_data['js'] : '';

			$links        = self::g( $widget, 'Editor_Link' );
			$links        = is_array( $links ) ? self::g( $links, 'links' ) : null;
			$link0        = ( is_array( $links ) && isset( $links[0] ) && is_array( $links[0] ) ) ? $links[0] : array();
			$external_cdn = is_array( self::g( $link0, 'external_cdn' ) ) ? array_values( $link0['external_cdn'] ) : array();
			$use_jquery   = in_array( 'jQuery', $external_cdn, true );

			$js_link  = '';
			$css_link = '';
			foreach ( self::arr( self::g( $link0, 'js' ) ) as $link ) {
				if ( self::truthy( $link ) ) {
					$js_link .= "wp_enqueue_script( 'wdkit-ext-js-" . self::ext_link_hash( self::js_str( $link ) ) . "', '" . self::php_sq( self::js_str( $link ) ) . "', [], null, true );\n";
				}
			}
			foreach ( self::arr( self::g( $link0, 'css' ) ) as $link ) {
				if ( self::truthy( $link ) ) {
					$css_link .= "wp_enqueue_style( 'wdkit-ext-css-" . self::ext_link_hash( self::js_str( $link ) ) . "', '" . self::php_sq( self::js_str( $link ) ) . "', array(), null, 'all' );\n";
				}
			}

			$this->data = $this->html_validation( $html );

			$widget_id   = self::ident( (string) $id );
			$title       = self::js_trim( $name );
			$file_name   = self::safe_file( str_replace( ' ', '_', $title ) . '_' . $id );
			$folder_name = self::safe_file( str_replace( ' ', '-', $title ) . '_' . $id );
			$class_name  = self::ident( str_replace( '-', '_', $file_name ) );
			$uniqe_class = self::key_unique_id();

			// Switcher controls (conditions on them compare truthiness, not a value).
			foreach ( array( $layout_arr, $style_arr ) as $panel ) {
				foreach ( $panel as $section ) {
					foreach ( self::arr( self::g( $section, 'inner_sec' ) ) as $controller ) {
						if ( 'switcher' === self::g( $controller, 'type' ) ) {
							$this->switchers[] = self::js_str( self::g( $controller, 'name' ) );
						}
						if ( 'repeater' === self::g( $controller, 'type' ) ) {
							foreach ( self::arr( self::g( $controller, 'fields' ) ) as $f ) {
								if ( 'switcher' === self::g( $f, 'type' ) ) {
									$this->switchers[] = self::js_str( self::g( $f, 'name' ) );
								}
							}
						}
					}
				}
			}

			// A control name used twice would emit `let g_<name>` twice; emit each name once.
			$controller_html = '';
			$emitted         = array();
			foreach ( array( $layout_arr, $style_arr ) as $panel ) {
				foreach ( $panel as $section ) {
					foreach ( self::arr( self::g( $section, 'inner_sec' ) ) as $controller ) {
						$list = array( $controller );
						if ( 'normalhover' === self::g( $controller, 'type' ) && count( self::arr( self::g( $controller, 'fields' ) ) ) ) {
							$list = array();
							foreach ( self::arr( $controller['fields'] ) as $f ) {
								$key       = self::g( $f, 'key' );
								$f['name'] = self::js_str( self::g( $f, 'name' ) ) . '_' . ( self::truthy( $key ) ? self::js_str( $key ) : 'normal' );
								$list[]    = $f;
							}
						}
						foreach ( $list as $c ) {
							$c_name = self::js_str( self::g( $c, 'name' ) );
							if ( isset( $emitted[ $c_name ] ) ) {
								continue;
							}
							$emitted[ $c_name ] = true;
							$controller_html   .= $this->controller_validation( $c );
						}
					}
				}
			}

			$controller_html = $this->escape_dynamic_values() . $controller_html;
			if ( count( $this->repeater_loops ) > 0 ) {
				$controller_html .= $this->repeater_loops_code();
			}

			// Inspector panels.
			$layout     = '';
			$style      = '';
			$php_layout = '';
			foreach ( $layout_arr as $l_index => $section ) {
				$layout .= $this->panel( $section, $l_index, true, $php_layout );
			}
			foreach ( $style_arr as $s_index => $section ) {
				$style .= $this->panel( $section, $s_index, false, $php_layout );
			}

			$layout_attributes = '';
			foreach ( $this->attributes as $attribute ) {
				$layout_attributes .= $attribute . ",\n";
			}

			$selector_data = $this->selector_data( $layout_arr, $style_arr );
			$js_function   = self::key_unique_id();

			$main_fn_body = ( is_string( $js ) && '' !== self::js_trim( $js ) ) ? $js : '// No frontend JS required for this widget';

			$styles_tab = '' !== self::js_trim( $style ) ? '{
                            name: \'styles\',
                            title: React.createElement("span", { className: "wdkit-tab-content" },
                                React.createElement("svg", {
                                    width: "16",
                                    height: "16",
                                    viewBox: "0 0 24 24",
                                    fill: "currentColor",
                                    className: "wdkit-tab-icon"
                                },
                                    React.createElement("path", { d: "M7 14c-1.66 0-3 1.34-3 3 0 1.31-1.16 2-2 2 .92 1.22 2.49 2 4 2 2.21 0 4-1.79 4-4 0-1.66-1.34-3-3-3zm13.71-9.37l-1.34-1.34c-.39-.39-1.02-.39-1.41 0L9 12.25 11.75 15l8.96-8.96c.39-.39.39-1.02 0-1.41z" })
                                ),
                                React.createElement("span", { className: "wdkit-tab-label" }, __(\'Styles\'))
                            ),
                            className: \'tab-styles\',
                        },' : '';

			$save = self::t(
				'(wdkitLegacy, wdkitCssLegacy = false, wdkitLinkLegacyArg = false, wdkitNoIdFallback = false) => (props) => {

        const {
            isSelected,
            attributes,
            setAttributes,
        } = props;

        const {
            {{@0@}}
        } = attributes;

        const block_id = attributes.block_id || (wdkitNoIdFallback ? \'w\' + (() => { const t = JSON.stringify(attributes); let h = 5381; for (let i = 0; i < t.length; i++) { h = ((h * 33) ^ t.charCodeAt(i)) >>> 0; } return h.toString(36); })().slice(0, 5) : \'\');
        if (!block_id) {
            return null;
        }

        {{@1@}}

        const wdkitLinkLegacy = wdkitLegacy || wdkitCssLegacy || wdkitLinkLegacyArg;
        {{@2@}}
        {{@3@}}

        // Generate CSS using our custom Selector_Data function
        let styleCss = `{{@4@}}`;
        
        // Process CSS variables - replace template literals with actual values
        if (styleCss && block_id) {
            // Replace block_id variable
            styleCss = styleCss.replace(/\\$\\{block_id\\}/g, block_id);
            
            // Replace other attribute variables
            Object.keys(attributes).forEach(key => {
                if (key !== \'block_id\') {
                    const value = attributes[key];
                    if (typeof value === \'string\') {
                        const regex = new RegExp(\'\\\\$\\\\{\' + key + \'\\\\}\', \'g\');
                        styleCss = styleCss.replace(regex, value);
                    } else if (typeof value === \'object\' && value !== null) {
                        // Handle object properties like border.width, border.color, etc.
                        Object.keys(value).forEach(prop => {
                            if (typeof value[prop] === \'string\' || typeof value[prop] === \'number\') {
                                const regex = new RegExp(\'\\\\$\\\\{\' + key + \'\\\\.\' + prop + \'\\\\}\', \'g\');
                                const replacement = value[prop] !== undefined && value[prop] !== null ? value[prop] : \'\';
                                styleCss = styleCss.replace(regex, replacement);
                            } else if (typeof value[prop] === \'object\' && value[prop] !== null) {
                                // Handle nested objects like border.width.md.top
                                Object.keys(value[prop]).forEach(subProp => {
                                    if (typeof value[prop][subProp] === \'string\' || typeof value[prop][subProp] === \'number\') {
                                        const regex = new RegExp(\'\\\\$\\\\{\' + key + \'\\\\.\' + prop + \'\\\\.\' + subProp + \'\\\\}\', \'g\');
                                        const replacement = value[prop][subProp] !== undefined && value[prop][subProp] !== null ? value[prop][subProp] : \'\';
                                        styleCss = styleCss.replace(regex, replacement);
                                    }
                                });
                            }
                        });
                    }
                }
            });
            
            // Clean up empty CSS rules and properties to avoid errors
            // Remove properties with empty values - must be preceded by { or ; to ensure we\'re matching property names
            styleCss = styleCss.replace(/([{;]\\s*)([a-zA-Z-]+:\\s*)(;)/g, \'$1\');
            // Remove empty rule blocks (e.g., ".class { }")
            styleCss = styleCss.replace(/[^{}]+{\\s*}/g, \'\');
            // Remove multiple spaces
            styleCss = styleCss.replace(/\\s{2,}/g, \' \');
            // Remove space before closing braces
            styleCss = styleCss.replace(/\\s+}/g, \'}\');
            // Remove space after opening braces
            styleCss = styleCss.replace(/{\\s+/g, \'{\');
            // Remove leading semicolons
            styleCss = styleCss.replace(/{;/g, \'{\');
            // Clean up any remaining empty blocks after cleanup
            styleCss = styleCss.replace(/[^{}]+{}/g, \'\');
            styleCss = styleCss.trim();
        } else {
            styleCss = \'\';
        }

        return (
            React.createElement(Fragment, null,
                wp.element.createElement("div", {
                    className: "wkit-wb-Widget_{{@5@}} wdkit-block-" + block_id + (attributes.align ? " align" + attributes.align : ""),
                    dangerouslySetInnerHTML: {
                        __html: wdkitLinks(`{{@6@}}`)
                    }

                }),
                /*#__PURE__*/React.createElement("style", null, styleCss)
            )
        );
       }',
				array( $layout_attributes, '', $controller_html, '', $selector_data, $widget_id, $this->data )
			);

			$keywords = '';
			$key_words = self::g( $this->wd, 'key_words' );
			if ( is_array( $key_words ) ) {
				foreach ( $key_words as $element ) {
					$keywords .= "__('" . self::esc_sq( self::js_str( $element ) ) . "'),";
				}
			}

			$category = self::g( $this->wd, 'category' );
			$core     = array_filter(
				$this->core,
				function ( $c ) {
					return '' !== $c;
				}
			);

			$js_file = self::t(
				'
    class {{@0@}}{{@1@}} {
        constructor() {
            this.{{@1@}}_{{@2@}}();
        }
    
        {{@1@}}_{{@2@}}() {
    const { useState, useEffect, useRef } = wp.element;
    const { __ } = wp.i18n;
    const { registerBlockType } = wp.blocks;
   
    const {
        Panel,
        PanelBody,
        TabPanel,
        // SelectControl,
        // TextControl,
        {{@3@}}
    } = wp.components;
   
    const {
       Component,
       Fragment
    } = wp.element;
   
    const {
       InspectorControls,
       InnerBlocks,
       RichText,
       MediaUpload,
       MediaUploadCheck,
    } = wp.blockEditor;

    // Gutenberg never copies a block\'s attributes onto its deprecations, and these attributes are
    // registered in PHP only. One shared filter remembers each block\'s final attributes and hands
    // them to deprecations flagged with wdkitInheritAttributes or wdkitLegacyTypography.
    // The first copy of this filter loaded on a page wins, so a behaviour change needs a new
    // name (v3), never an edit to v2. wdkitLegacyTypography: typography defaults used to be fontWeight \'400\',
    // fontStyle \'normal\', textDecoration \'none\', textTransform \'none\' (now \'\'). Gutenberg leaves
    // default-valued attributes out of the block comment, so a block saved with untouched typography
    // only validates against those old defaults. A widget built before v2 may already have added
    // the v1 filter; v1 ignores the new flag, so v2 is added alongside it, not instead of it.
    if (!window.__wdkitDeprecatedAttrsFilter_v2 && wp.hooks) {
        window.__wdkitDeprecatedAttrsFilter_v2 = {};
        const wdkitLegacyTypo = { fontWeight: \'400\', fontStyle: \'normal\', textDecoration: \'none\', textTransform: \'none\' };
        const wdkitIsTypo = (d) => d && typeof d === \'object\' && [\'fontFamily\', \'fontWeight\', \'fontStyle\', \'textDecoration\', \'textTransform\', \'dropCap\'].every((k) => k in d);
        // Typography objects can also sit inside repeater defaults (arrays of item objects), so walk the whole default.
        const wdkitTypoFix = (d) => {
            if (Array.isArray(d)) { return d.map(wdkitTypoFix); }
            if (!d || typeof d !== \'object\') { return d; }
            const out = {};
            Object.keys(d).forEach((k) => { out[k] = wdkitIsTypo(d) ? (d[k] === \'\' && k in wdkitLegacyTypo ? wdkitLegacyTypo[k] : d[k]) : wdkitTypoFix(d[k]); });
            return out;
        };
        wp.hooks.addFilter(\'blocks.registerBlockType\', \'wdkit/deprecated-attributes-v2\', (settings, name, deprecation) => {
            const store = window.__wdkitDeprecatedAttrsFilter_v2;
            if (!deprecation) {
                store[name] = settings.attributes;
            } else if ((deprecation.wdkitInheritAttributes || deprecation.wdkitLegacyTypography) && store[name]) {
                let inherited = store[name];
                if (deprecation.wdkitLegacyTypography) {
                    inherited = {};
                    Object.keys(store[name]).forEach((key) => {
                        const attr = store[name][key];
                        inherited[key] = attr && attr.default && typeof attr.default === \'object\' ? { ...attr, default: wdkitTypoFix(attr.default) } : attr;
                    });
                }
                settings = { ...settings, attributes: { ...inherited, ...(settings.attributes || {}) } };
            }
            return settings;
        }, 9999);
    }
    // wdkitLegacyShadow: box shadow controls used to default to colour rgba(0,0,0,0.40) (now \'\'), so a
    // block saved with an untouched shadow only validates against that old default. This runs after
    // v2 (priority 10000) on the attributes v2 handed down. New name per behaviour, like v2.
    if (!window.__wdkitDeprecatedAttrsFilter_v3 && wp.hooks) {
        window.__wdkitDeprecatedAttrsFilter_v3 = true;
        const wdkitIsShadow = (d) => d && typeof d === \'object\' && !Array.isArray(d) && [\'openShadow\', \'inset\', \'horizontal\', \'vertical\', \'blur\', \'spread\', \'color\'].every((k) => k in d);
        const wdkitShadowFix = (d) => {
            if (Array.isArray(d)) { return d.map(wdkitShadowFix); }
            if (!d || typeof d !== \'object\') { return d; }
            if (wdkitIsShadow(d)) { return d.color === \'\' ? { ...d, color: \'rgba(0,0,0,0.40)\' } : d; }
            const out = {};
            Object.keys(d).forEach((k) => { out[k] = wdkitShadowFix(d[k]); });
            return out;
        };
        wp.hooks.addFilter(\'blocks.registerBlockType\', \'wdkit/deprecated-attributes-v3\', (settings, name, deprecation) => {
            if (!deprecation || !deprecation.wdkitLegacyShadow || !settings.attributes) {
                return settings;
            }
            const attrs = {};
            Object.keys(settings.attributes).forEach((key) => {
                const attr = settings.attributes[key];
                attrs[key] = attr && attr.default && typeof attr.default === \'object\' ? { ...attr, default: wdkitShadowFix(attr.default) } : attr;
            });
            return { ...settings, attributes: attrs };
        }, 10000);
    }

    const wdkitSave = {{@4@}};
{{@5@}}
    registerBlockType(\'wdkit/wb-{{@6@}}\', {
        apiVersion: 3,
        title: __(\'{{@7@}}\'), // Block title.
        description: __(\'{{@8@}}\'),
        // The widget icon is a Font Awesome class, but core Gutenberg ships no Font Awesome.
        // When no stylesheet for it is on the editor page, show a dashicon instead of a blank tile.
        icon: React.createElement("i", {
                className: (document.querySelector(\'link[href*="font-awesome"], link[href*="fontawesome"], link[id*="font-awesome"], style[id*="font-awesome"]\') ? "{{@9@}}" : "dashicons dashicons-{{@10@}}") + " tpae-wdkit-logo",
                style: { fontSize: "20px" }
        }),
        category: \'{{@11@}}\',
        keywords: [{{@12@}}],
        // Wide / full width. Blocks without an alignment save exactly as before.
        supports: { align: [\'wide\', \'full\'] },
   
        edit: (props) => {
        const [device, setDevice] = useState(\'\');
        const wdkitBlockRef = useRef(null);
        // Live style preview: only this block\'s own elements, not every instance of the widget on the page.
        const wdkitScopeAll = (sel) => { const r = wdkitBlockRef.current; if (!r) { return []; } return [...(r.matches(sel) ? [r] : []), ...r.querySelectorAll(sel)]; };
        
        {{@13@}}

        {{@14@}}
   
            const {
               isSelected,
               attributes,
               setAttributes,
            } = props;
   
            const {
               {{@15@}}
               block_id,
            } = attributes;

            // Assign block_id once (new block, or a duplicate/copy that carried another block\'s id).
            // Calling setAttributes on every render dirtied the post on load and filled the undo history.
            useEffect(() => {
                const blockEditor = wp.data.select(\'core/block-editor\');
                const isDuplicate = !!block_id && blockEditor.getClientIdsWithDescendants().some((id) => id !== props.clientId && blockEditor.getBlockAttributes(id)?.block_id === block_id);
                if (!block_id || isDuplicate) {
                    const editorDispatch = wp.data.dispatch(\'core/block-editor\');
                    if (editorDispatch.__unstableMarkNextChangeAsNotPersistent) {
                        editorDispatch.__unstableMarkNextChangeAsNotPersistent();
                    }
                    // Only this block: setAttributes would also write to every other multi-selected block
                    // (e.g. several blocks duplicated together), giving them all the same id.
                    editorDispatch.updateBlockAttributes(props.clientId, { block_id: props.clientId.substr(0, 6) });
                }
            }, []);

                {{@16@}}

            useEffect(() => {
                {{@17@}}
            } , [{{@18@}}])
            
            useEffect(() => {
                setTimeout(() => {
                    // Handle iframe for responsive preview
                    var tabView = document.getElementsByClassName("is-tablet-preview"),
                        mobView = document.getElementsByClassName("is-mobile-preview"),
                        siteeditor = document.getElementsByClassName("edit-site-visual-editor");
                    
                    if(siteeditor.length === 0){
                        siteeditor = document.getElementsByClassName("edit-post-layout");
                    }

                    // The block\'s own root div (block props ref) is the most reliable target, iframe or not.
                    var content = (wdkitBlockRef.current && wdkitBlockRef.current.isConnected) ? wdkitBlockRef.current : null;
                    if (!content && (0 !== mobView.length || 0 !== tabView.length || 0 !== siteeditor.length)) {
                        var iframeTag = document.querySelector(\'iframe[name="editor-canvas"]\') || (tabView[0] || mobView[0] || siteeditor[0]).getElementsByTagName("iframe")[0];
                        if(iframeTag){
                            var iframeContent = iframeTag.contentWindow.document || iframeTag.contentDocument;
                            content = iframeContent.querySelector(\'.wdkit-block-\' + block_id);
                        }
                    }
                    
                    if(!content){
                        content = document.querySelector(\'.wdkit-block-\' + block_id);
                    }

                    if(content && jQuery(content).length > 0){
                        main_function_{{@6@}}(jQuery(content))
                    }
                }, 1500);
            }, [attributes])

            const main_function_{{@6@}} = ($scope) => {
                let is_editable = (typeof wp !== \'undefined\' && wp?.blocks) ? true : false;
                {{@19@}}
            }
            
            // Generate and apply CSS for real-time preview
            useEffect(() => {
                if (block_id) {
                    const styleCss = `{{@20@}}`;
                    if (styleCss) {
                        // Process CSS variables
                        let processedCss = styleCss.replace(/\\$\\{block_id\\}/g, block_id);
                        
                        Object.keys(attributes).forEach(key => {
                            if (key !== \'block_id\') {
                                const value = attributes[key];
                                if (typeof value === \'string\') {
                                    const regex = new RegExp(\'\\\\$\\\\{\' + key + \'\\\\}\', \'g\');
                                    processedCss = processedCss.replace(regex, value);
                                } else if (typeof value === \'object\' && value !== null) {
                                    Object.keys(value).forEach(prop => {
                                        if (typeof value[prop] === \'string\' || typeof value[prop] === \'number\') {
                                            const regex = new RegExp(\'\\\\$\\\\{\' + key + \'\\\\.\' + prop + \'\\\\}\', \'g\');
                                            const replacement = value[prop] !== undefined && value[prop] !== null ? value[prop] : \'\';
                                            processedCss = processedCss.replace(regex, replacement);
                                        } else if (typeof value[prop] === \'object\' && value[prop] !== null) {
                                            Object.keys(value[prop]).forEach(subProp => {
                                                if (typeof value[prop][subProp] === \'string\' || typeof value[prop][subProp] === \'number\') {
                                                    const regex = new RegExp(\'\\\\$\\\\{\' + key + \'\\\\.\' + prop + \'\\\\.\' + subProp + \'\\\\}\', \'g\');
                                                    const replacement = value[prop][subProp] !== undefined && value[prop][subProp] !== null ? value[prop][subProp] : \'\';
                                                    processedCss = processedCss.replace(regex, replacement);
                                                }
                                            });
                                        }
                                    });
                                }
                            }
                        });
                        
                        // Clean up empty CSS rules and properties to avoid errors
                        // Remove properties with empty values - must be preceded by { or ; to ensure we\'re matching property names
                        processedCss = processedCss.replace(/([{;]\\s*)([a-zA-Z-]+:\\s*)(;)/g, \'$1\');
                        // Remove empty rule blocks (e.g., ".class { }")
                        processedCss = processedCss.replace(/[^{}]+{\\s*}/g, \'\');
                        // Remove multiple spaces
                        processedCss = processedCss.replace(/\\s{2,}/g, \' \');
                        // Remove space before closing braces
                        processedCss = processedCss.replace(/\\s+}/g, \'}\');
                        // Remove space after opening braces
                        processedCss = processedCss.replace(/{\\s+/g, \'{\');
                        // Remove leading semicolons
                        processedCss = processedCss.replace(/{;/g, \'{\');
                        // Clean up any remaining empty blocks after cleanup
                        processedCss = processedCss.replace(/[^{}]+{}/g, \'\');
                        processedCss = processedCss.trim();
                        
                        // Apply CSS to the block, in the document the block renders in (editor canvas iframe or main page)
                        const targetDoc = (wdkitBlockRef.current && wdkitBlockRef.current.ownerDocument) || document;
                        const styleId = \'wdkit-block-style-\' + block_id;
                        let styleElement = targetDoc.getElementById(styleId);
                        if (!styleElement) {
                            styleElement = targetDoc.createElement(\'style\');
                            styleElement.id = styleId;
                            targetDoc.head.appendChild(styleElement);
                        }
                        styleElement.textContent = processedCss;
                    }
                }
            }, [attributes, block_id]);
   

            const inspectorControls = (isSelected && (React.createElement(InspectorControls, null,
                React.createElement(TabPanel, {
                    className: "wdkit-inspector-tabs",
                    activeClass: "is-active",
                    onSelect: () => {},
                    tabs: [
                        {
                            name: \'settings\',
                            title: React.createElement("span", { className: "wdkit-tab-content" },
                                React.createElement("svg", { 
                                    width: "16", 
                                    height: "16", 
                                    viewBox: "0 0 24 24", 
                                    fill: "currentColor",
                                    className: "wdkit-tab-icon"
                                },
                                    React.createElement("path", { d: "M19.14,12.94c0.04-0.3,0.06-0.61,0.06-0.94c0-0.32-0.02-0.64-0.07-0.94l2.03-1.58c0.18-0.14,0.23-0.41,0.12-0.61 l-1.92-3.32c-0.12-0.22-0.37-0.29-0.59-0.22l-2.39,0.96c-0.5-0.38-1.03-0.7-1.62-0.94L14.4,2.81c-0.04-0.24-0.24-0.41-0.48-0.41 h-3.84c-0.24,0-0.43,0.17-0.47,0.41L9.25,5.35C8.66,5.59,8.12,5.92,7.63,6.29L5.24,5.33c-0.22-0.08-0.47,0-0.59,0.22L2.74,8.87 C2.62,9.08,2.66,9.34,2.86,9.48l2.03,1.58C4.84,11.36,4.82,11.69,4.82,12s0.02,0.64,0.07,0.94l-2.03,1.58 c-0.18,0.14-0.23,0.41-0.12,0.61l1.92,3.32c0.12,0.22,0.37,0.29,0.59,0.22l2.39-0.96c0.5,0.38,1.03,0.7,1.62,0.94l0.36,2.54 c0.05,0.24,0.24,0.41,0.48,0.41h3.84c0.24,0,0.44-0.17,0.47-0.41l0.36-2.54c0.59-0.24,1.13-0.56,1.62-0.94l2.39,0.96 c0.22,0.08,0.47,0,0.59-0.22l1.92-3.32c0.12-0.22,0.07-0.47-0.12-0.61L19.14,12.94z M12,15.6c-1.98,0-3.6-1.62-3.6-3.6 s1.62-3.6,3.6-3.6s3.6,1.62,3.6,3.6S13.98,15.6,12,15.6z" })
                                ),
                                React.createElement("span", { className: "wdkit-tab-label" }, __(\'Settings\'))
                            ),
                            className: \'tab-settings\',
                        },
                        {{@21@}}
                    ]
                }, (tab) => {
                    if (tab.name === \'settings\') {
                        return React.createElement(Fragment, null, {{@22@}});
                    } else if (tab.name === \'styles\') {
                        return React.createElement(Fragment, null, {{@23@}});
                    }
                    return null;
                })
            )));

            const wdkitLegacy = false;
            const wdkitCssLegacy = false;
            const wdkitLinkLegacy = false;
            {{@24@}}
            {{@25@}}

            // apiVersion 3: the widget\'s own div takes the editor\'s block props (selection, toolbar,
            // iframe editor) instead of sitting inside a wrapper the editor adds for apiVersion 1.
            // save() is unchanged: its root is a Fragment, so it never carried the wrapper classes.
            const wdkitBlockProps = wp.blockEditor.useBlockProps({
                className: "wkit-wb-Widget_{{@6@}} wdkit-block-" + block_id + (attributes.align ? " align" + attributes.align : ""),
                ref: wdkitBlockRef,
            });
   
            return (
                React.createElement(Fragment, null, inspectorControls,
                    wp.element.createElement("div", {
                        ...wdkitBlockProps,
                        dangerouslySetInnerHTML: {
                            __html: wdkitLinks(`{{@26@}}`)
                        }
                    })
                )
            );
        },
   
       save: wdkitSave(false, false, false, true),
       // Blocks saved before output escaping / the rel="nofollow" fix: validate them, then migrate to the current save.
       // The wdkitLegacyTypography entries cover blocks saved while typography defaulted to
       // 400/normal/none/none: with the current save, with the 2.8.5 pre-release save (style
       // values escaped without the CSS helpers) and with the pre-escaping save.
       // wdkitSave(false, false, true) is the current save with the old link markup (target="",
       // rel=" noopener"), which every block saved before the link fix carries.
       // wdkitLegacyShadow: every block saved before the box shadow default lost its colour also has
       // that old default, so the older entries carry the flag too; the first entry is the current save.
       // The deprecated saves keep rendering nothing for a block without block_id (the current save
       // falls back to an id made from the attributes), so such blocks still validate and migrate.
       deprecated: [
           { wdkitInheritAttributes: true, wdkitLegacyShadow: true, save: wdkitSave(false) },
           { wdkitInheritAttributes: true, wdkitLegacyShadow: true, save: wdkitSave(false, false, true) },
           { wdkitLegacyTypography: true, wdkitLegacyShadow: true, save: wdkitSave(false, false, true) },
           { wdkitLegacyTypography: true, wdkitLegacyShadow: true, save: wdkitSave(false, true) },
           { wdkitLegacyTypography: true, wdkitLegacyShadow: true, save: wdkitSave(true) },
           { wdkitInheritAttributes: true, wdkitLegacyShadow: true, save: wdkitSave(true) },
       ],
   });
}
}
    new {{@0@}}{{@1@}}();',
				array(
					'',
					$class_name,
					$js_function,
					count( $this->core ) > 0 ? implode( ', ', $core ) . ',' : '',
					$save,
					$this->use_repeater_core ? '
    const wdkitCoreRepeater = (props) => {
        const { label, help, value, onChange, titleField, newItem, preventEmpty, renderItem } = props;
        const items = Array.isArray(value) ? value : [];
        const [open, setOpen] = useState(-1);
        const newKey = () => Math.random().toString(36).slice(2, 8);
        // Two changes in the same tick must both land, so every change reads the latest list, not this render\'s.
        const latest = useRef(items);
        latest.current = items;
        const commit = (next) => { latest.current = next; onChange(next); };
        const update = (i, patch) => { commit(latest.current.map((it, j) => (j === i ? { ...it, ...patch } : it))); };
        const add = () => { const cur = latest.current; commit([...cur, { ...JSON.parse(JSON.stringify(newItem || {})), _key: newKey() }]); setOpen(cur.length); };
        const remove = (i) => { const cur = latest.current; if (preventEmpty && cur.length <= 1) { return; } commit(cur.filter((it, j) => j !== i)); setOpen(-1); };
        const duplicate = (i) => { const next = latest.current.slice(); next.splice(i + 1, 0, { ...JSON.parse(JSON.stringify(next[i] || {})), _key: newKey() }); commit(next); setOpen(i + 1); };
        const move = (i, d) => { const cur = latest.current; const j = i + d; if (j < 0 || j >= cur.length) { return; } const next = cur.slice(); const t = next[i]; next[i] = next[j]; next[j] = t; commit(next); setOpen(j); };
        // With Prevent Empty on, the last item can\'t be removed: its Remove button stays focusable
        // (so the tooltip explains why) and a note under the list says so.
        const keepOne = !!preventEmpty && items.length <= 1;
        const field = String(titleField || \'\').replace(/[{}]/g, \'\').trim();
        const title = (it, i) => {
            it = (it && typeof it === \'object\') ? it : null;
            const t = field && it && (typeof it[field] === \'string\' || typeof it[field] === \'number\') ? String(it[field]).replace(/<[^>]*>/g, \'\').trim() : \'\';
            return t || ((field && !(it && field in it) ? field : __(\'Item\')) + \' \' + (i + 1));
        };
        return React.createElement(\'div\', { className: \'wdkit-core-repeater\', style: { marginBottom: \'16px\' } },
            label ? React.createElement(\'div\', { className: \'components-base-control__label\', style: { marginBottom: \'8px\', fontWeight: 500 } }, label) : null,
            items.map((it, i) => React.createElement(\'div\', { key: (it && it._key) ? it._key : \'i\' + i, className: \'wdkit-core-repeater-item\' + (open === i ? \' is-open\' : \'\'), style: { border: \'1px solid #ddd\', borderRadius: \'4px\', marginBottom: \'8px\', background: \'#fff\' } },
                React.createElement(\'div\', { style: { display: \'flex\', alignItems: \'center\', gap: \'2px\', padding: \'2px 4px\' } },
                    React.createElement(Button, { onClick: () => setOpen(open === i ? -1 : i), \'aria-expanded\': open === i, icon: open === i ? \'arrow-up-alt2\' : \'arrow-down-alt2\', style: { flex: 1, minWidth: 0, justifyContent: \'flex-start\', overflow: \'hidden\', whiteSpace: \'nowrap\' } }, title(it, i)),
                    React.createElement(Button, { icon: \'arrow-up\', label: __(\'Move up\'), size: \'small\', disabled: i === 0, onClick: () => move(i, -1) }),
                    React.createElement(Button, { icon: \'arrow-down\', label: __(\'Move down\'), size: \'small\', disabled: i === items.length - 1, onClick: () => move(i, 1) }),
                    React.createElement(Button, { icon: \'admin-page\', label: __(\'Duplicate\'), size: \'small\', onClick: () => duplicate(i) }),
                    React.createElement(Button, { icon: \'trash\', label: keepOne ? __(\'At least one item is required\') : __(\'Remove\'), showTooltip: true, size: \'small\', isDestructive: true, disabled: keepOne, accessibleWhenDisabled: true, onClick: () => remove(i) })
                ),
                open === i ? React.createElement(\'div\', { className: \'wdkit-core-repeater-fields\', style: { padding: \'12px\', borderTop: \'1px solid #ddd\' } }, renderItem((it && typeof it === \'object\') ? it : {}, (patch) => update(i, patch))) : null
            )),
            keepOne && items.length === 1 ? React.createElement(\'p\', { className: \'components-base-control__help wdkit-core-repeater-keep-one\', style: { margin: \'0 0 8px\' } }, __("At least one item is required, so the last item can\'t be removed.")) : null,
            React.createElement(Button, { variant: \'secondary\', icon: \'plus-alt2\', onClick: add }, __(\'Add Item\')),
            help ? React.createElement(\'p\', { className: \'components-base-control__help\', style: { marginTop: \'8px\' } }, help) : null
        );
    };
' : '',
					$widget_id,
					self::esc_sq( $title ),
					self::esc_sq( self::ts( $this->wd, 'description' ) ),
					self::esc_dq( self::ts( $this->wd, 'w_icon' ) ),
					self::dashicon_for( self::g( $this->wd, 'w_icon' ) ),
					self::esc_sq( self::truthy( $category ) ? self::js_str( $category ) : 'common' ),
					$keywords,
					'',
					'',
					$layout_attributes,
					'
            useEffect(() => {
                // core/editor getDeviceType (WP 6.5+) replaced the deprecated __experimentalGetPreviewDeviceType.
                const wdkitEditor = wp.data.select(\'core/editor\');
                const wdkitLegacyStore = wp.data.select(\'core/edit-site\') || wp.data.select(\'core/edit-post\') || wp.data.select("core/edit-widgets");
                const getPreviewDeviceType = () => (wdkitEditor && wdkitEditor.getDeviceType) ? wdkitEditor.getDeviceType() : (wdkitLegacyStore && wdkitLegacyStore.__experimentalGetPreviewDeviceType ? wdkitLegacyStore.__experimentalGetPreviewDeviceType() : \'Desktop\');
                var selectDevices = \'\';
                if (getPreviewDeviceType() == \'Desktop\') {
                    selectDevices = \'md\'
                } else if (getPreviewDeviceType() == \'Tablet\') {
                    selectDevices = \'sm\'
                } else if (getPreviewDeviceType() == \'Mobile\') {
                    selectDevices = \'xs\'
                }
                setDevice(selectDevices)
            }, [])',
					$this->controller_data( $layout_arr, $style_arr ),
					implode( ',', $this->attributes ),
					$main_fn_body,
					$selector_data,
					$styles_tab,
					$layout,
					$style,
					$controller_html,
					'',
					$this->data,
				)
			);

			$js_code = self::t( $use_jquery ? 'var $this = this;
        {
            // Handle iframe for responsive preview
            var tabView = document.getElementsByClassName("is-tablet-preview"),
                mobView = document.getElementsByClassName("is-mobile-preview"),
                siteeditor = document.getElementsByClassName("edit-site-visual-editor");
            
            if(siteeditor.length === 0){
                siteeditor = document.getElementsByClassName("edit-post-layout");
            }

            var targetDoc = document;
            if (0 !== mobView.length || 0 !== tabView.length || 0 !== siteeditor.length) {
                var iframeTag = document.querySelector(\'iframe[name="editor-canvas"]\') || (tabView[0] || mobView[0] || siteeditor[0]).getElementsByTagName("iframe")[0];
                if(iframeTag){
                    targetDoc = iframeTag.contentWindow.document || iframeTag.contentDocument;
                }
            }

            let main_html = jQuery(targetDoc).find(\'.wkit-wb-Widget_{{@0@}}\');

            jQuery.each(main_html, function (idx, scope) {
                if (scope.__wdkitInit_{{@1@}}) { return; }
                scope.__wdkitInit_{{@1@}} = true;
                $this.main_function_{{@1@}}(jQuery(scope));
            });
        }' : '{
            // Handle iframe for responsive preview
            var tabView = document.getElementsByClassName("is-tablet-preview"),
                mobView = document.getElementsByClassName("is-mobile-preview"),
                siteeditor = document.getElementsByClassName("edit-site-visual-editor");
            
            if(siteeditor.length === 0){
                siteeditor = document.getElementsByClassName("edit-post-layout");
            }

            var targetDoc = document;
            if (0 !== mobView.length || 0 !== tabView.length || 0 !== siteeditor.length) {
                var iframeTag = document.querySelector(\'iframe[name="editor-canvas"]\') || (tabView[0] || mobView[0] || siteeditor[0]).getElementsByTagName("iframe")[0];
                if(iframeTag){
                    targetDoc = iframeTag.contentWindow.document || iframeTag.contentDocument;
                }
            }

            let main_html = targetDoc.querySelectorAll(".wkit-wb-Widget_{{@0@}}")    
            main_html.forEach(element => {
                if (element.__wdkitInit_{{@1@}}) { return; }
                element.__wdkitInit_{{@1@}} = true;
                this.main_function_{{@1@}}([element])
            });
        }', array( $widget_id, $uniqe_class ) );

			$external_js_file = ( '' !== $js ) ? self::t( 'class MyClass_{{@0@}} {

    constructor() {
        var isAdmin = document.documentElement.classList.contains(\'wp-toolbar\') || !!(document.body && document.body.classList.contains(\'wp-admin\'));
        if (isAdmin) {
            // Block editor: the preview iframe is built after DOM ready, so keep the delay here.
            window.addEventListener(\'DOMContentLoaded\', () => {
                setTimeout(() => { this.wdkitInit_{{@0@}}(); }, 800);
            });
            return;
        }
        // Frontend: start as soon as the saved markup exists. Waiting (DOM ready + 800ms)
        // showed placeholder values first - a countdown at 00 and a counter at its end value.
        if (document.body) {
            this.wdkitInit_{{@0@}}();
        }
        if (document.readyState === \'loading\') {
            window.addEventListener(\'DOMContentLoaded\', () => { this.wdkitInit_{{@0@}}(); });
        }
    }

    wdkitInit_{{@0@}}() {
        {{@1@}}
    }

    main_function_{{@0@}}($scope) {
        let is_editable = (typeof wp !== \'undefined\' && wp?.blocks) ? true : false;
            {{@2@}} 
        }
    }
    new MyClass_{{@0@}}();', array( $uniqe_class, $js_code, self::js_str( $js ) ) ) : '';

			$css_file = $this->css_validation( $css, $widget_id );

			$unique_js_id    = self::key_unique_id();
			$unique_css_id   = self::key_unique_id();
			$unique_function = self::key_unique_id();
			$version         = defined( 'WDKIT_VERSION' ) ? WDKIT_VERSION : '2.8.6';

			$jquery_load  = $use_jquery ? "array('jquery')" : '[]';
			$has_front_js = ( '' !== self::js_trim( $js_link ) || '' !== $external_js_file );
			$ext_js_ver   = $version . '.' . self::unique_number();
			$folder_sq    = self::php_sq( $folder_name );
			$file_sq      = self::php_sq( $file_name );

			$enqueue_external = '' !== $external_js_file ? self::t( 'wp_enqueue_script("wbuilder-cgb-block_external{{@0@}}-js", WDKIT_SERVER_PATH .\'/gutenberg_core/{{@1@}}/index.js\', {{@2@}}, \'{{@3@}}\', true);', array( $unique_js_id, $folder_sq, $jquery_load, $ext_js_ver ) ) : '';

			$php_file = self::t(
				'<?php

    /**
     * Exit if accessed directly.
     */
    if ( ! defined( \'ABSPATH\' ) ) {
        exit;
    }

    {{@0@}}    function {{@1@}}wb_{{@2@}}() {

        {{@3@}}

        wp_register_script(\'wbuilder-cgb-block_{{@4@}}-js\', WDKIT_SERVER_PATH .\'/gutenberg_core/{{@5@}}/{{@6@}}.js\',
            array( \'wp-blocks\', \'wp-i18n\', \'wp-element\', \'wp-editor\', \'wp-hooks\' ), \'{{@7@}}.{{@8@}}\', true
        );

    
        {{@9@}}
    
        register_block_type(
            \'wdkit/wb-{{@10@}}\', array(
                \'api_version\' => 3,
                \'attributes\' => [
                    \'block_id\' => [
                        \'type\' => \'string\',
                        \'default\' => \'\',
                    ],
                    {{@11@}}
    
                ],
                {{@12@}}
                \'supports\'      => array( \'align\' => array( \'wide\', \'full\' ) ),
                \'editor_script\' => \'wbuilder-cgb-block_{{@4@}}-js\',
                \'render_callback\' => \'wkit_render_callback_{{@13@}}\'
            )
        );
    
    }
    add_action( \'init\', \'{{@1@}}wb_{{@2@}}\' );
    {{@14@}}    
    function wkit_render_callback_{{@13@}}($atr, $cnt) { 
        $output = $cnt;
        if ( ! is_admin() ) {
            {{@15@}}
        }
    
        return $output;
    }',
				array(
					$has_front_js ? '/*
     * Frontend scripts are enqueued inline (no helper function: the generated-PHP guard allows only
     * known calls). On the site the render callback enqueues them, so only pages that show this block
     * load them; in the post editor (action=edit) they load on init as before.
     */
    ' : '',
					'',
					$class_name,
					$has_front_js ? self::t( 'if ( ! empty( $_GET[\'action\'] ) && \'edit\' === $_GET[\'action\'] ) {
            {{@0@}}
            {{@1@}}
        }', array( $js_link, $enqueue_external ) ) : '',
					$unique_js_id,
					$folder_sq,
					$file_sq,
					$version,
					self::unique_number(),
					'' !== $css_file ? self::t( '// Registered only: as the block\'s \'style\' handle WordPress loads it in the editor, and on the
        // site for pages that show the block (or every page, where the theme loads all block styles).
        wp_register_style(\'wbuilder-cgb-style_{{@0@}}-css\', WDKIT_SERVER_PATH .\'/gutenberg_core/{{@1@}}/{{@2@}}.css\', is_admin() ? array( \'wp-editor\' ) : null, \'{{@3@}}.{{@4@}}\', false );', array( $unique_css_id, $folder_sq, $file_sq, $version, self::unique_number() ) ) : '',
					$widget_id,
					$php_layout,
					'' !== $css_file ? self::t( '\'style\'         => \'wbuilder-cgb-style_{{@0@}}-css\',', array( $unique_css_id ) ) : '',
					$unique_function,
					'' !== self::js_trim( $css_link ) ? self::t( '
    /**
     * External stylesheets (e.g. Font Awesome). enqueue_block_assets reaches the frontend head,
     * the editor page and the editor\'s preview iframe; enqueueing on init only reached the
     * outer editor page, so icons were missing inside the iframe and in the site editor.
     * Not moved to the render callback: classic themes would print them in the footer (icons flash in).
     */
    function {{@0@}}wb_{{@1@}}_block_assets() {
        {{@2@}}
    }
    add_action( \'enqueue_block_assets\', \'{{@0@}}wb_{{@1@}}_block_assets\' );
    ', array( '', $class_name, $css_link ) ) : '',
					$has_front_js ? self::t( '{{@0@}}
            {{@1@}}', array( $js_link, $enqueue_external ) ) : '',
				)
			);

			return array(
				'file_name'          => $file_name,
				'folder_name'        => $folder_name,
				'gutenberg_js'       => $js_file,
				'gutenberg_php_file' => $php_file,
				'gutenberg_css'      => $css_file,
				'external_js_file'   => $external_js_file,
			);
		}

		/* ----------------------------------------------------------------------------------------
		 * Inspector panels
		 * ------------------------------------------------------------------------------------- */

		/**
		 * Add core components needed by a control type.
		 *
		 * @param array $component Control.
		 * @param bool  $is_layout Layout panel (checks run in the layout panel order).
		 * @param bool  $is_nh     Field of a Normal/Hover control.
		 */
		private function core_needs( $component, $is_layout, $is_nh ) {
			$type = self::g( $component, 'type' );
			$map  = array(
				'text'         => 'TextControl',
				'number'       => '__experimentalNumberControl',
				'select'       => 'SelectControl',
				'choose'       => 'ButtonGroup',
				'datetime'     => 'DateTimePicker',
				'color'        => 'ColorPalette',
				'switcher'     => 'ToggleControl',
				'border'       => 'BorderBoxControl',
				'boxshadow'    => 'BaseControl',
				'heading'      => '__experimentalHeading',
				'divider'      => '__experimentalDivider',
				'slider'       => 'RangeControl',
				'iconscontrol' => 'TextControl',
				'media'        => 'Button',
			);
			if ( is_string( $type ) && isset( $map[ $type ] ) ) {
				$this->core_add( $map[ $type ] );
			}

			$slider_units = $is_nh ? self::truthy( self::g( $component, 'show_unit' ) ) : ( self::truthy( self::g( $component, 'show_unit' ) ) && self::js_len( self::g( $component, 'size_units' ) ) > 0 );

			if ( $is_nh ) {
				if ( 'color' === $type ) {
					$this->core_add( 'BaseControl', 'Dropdown', 'Button' );
				}
				if ( 'slider' === $type && $slider_units ) {
					$this->core_add( 'BaseControl', '__experimentalUnitControl' );
				}
				if ( 'border' === $type ) {
					$this->core_add( 'BaseControl' );
				}
				$this->core_common( $type, true );
				return;
			}

			if ( 'color' === $type && self::truthy( self::g( $component, 'showLable' ) ) && self::truthy( self::g( $component, 'lable' ) ) ) {
				$this->core_add( 'BaseControl' );
			}
			if ( 'color' === $type ) {
				$this->core_add( 'Dropdown', 'Button' );
			}
			if ( ! $is_layout && 'typography' === $type ) {
				$this->core_add_typography();
			}
			if ( 'slider' === $type && $slider_units ) {
				$this->core_add( 'BaseControl', '__experimentalUnitControl' );
			}
			if ( 'border' === $type ) {
				$this->core_add( 'BaseControl' );
			}
			$this->core_common( $type, $is_layout );
		}

		/**
		 * Box shadow, choose, url, dimension, typography (layout order) and background needs.
		 *
		 * @param string $type          Control type.
		 * @param bool   $do_typography Whether typography is handled here.
		 */
		private function core_common( $type, $do_typography ) {
			if ( 'boxshadow' === $type ) {
				$this->core_add( 'BaseControl', 'ToggleControl', 'RangeControl', 'ColorPalette', 'Dropdown', 'Button' );
			}
			if ( 'choose' === $type ) {
				$this->core_add( 'BaseControl', 'ButtonGroup', 'Button' );
			}
			if ( 'url' === $type ) {
				$this->core_add( 'TextControl', 'ToggleControl', 'Dropdown', 'Button' );
			}
			if ( 'dimension' === $type ) {
				$this->core_add( 'BaseControl', 'TextControl', 'SelectControl', 'Button', 'RangeControl', 'Dropdown' );
			}
			if ( $do_typography && 'typography' === $type ) {
				$this->core_add_typography();
			}
			if ( 'background' === $type ) {
				$this->core_add( 'BaseControl', 'SelectControl', 'ColorPalette', 'Dropdown', 'Button', 'GradientPicker', '__experimentalGradientPicker' );
			}
		}

		/**
		 * Typography needs.
		 */
		private function core_add_typography() {
			$this->use_typography_core = true;
			$this->core_add( 'FontSizePicker', 'Dropdown', 'Button', 'CheckboxControl', 'BaseControl' );
		}

		/** @var bool Kept for parity with the JS (unused in output). */
		private $use_typography_core = false;

		/**
		 * Push components not yet listed.
		 *
		 * @param string ...$names Component names.
		 */
		private function core_add( ...$names ) {
			foreach ( $names as $n ) {
				if ( ! in_array( $n, $this->core, true ) ) {
					$this->core[] = $n;
				}
			}
		}

		/**
		 * Components a Core repeater needs.
		 *
		 * @param array $component Control.
		 */
		private function repeater_core_needs( $component ) {
			if ( 'repeater' !== self::g( $component, 'type' ) ) {
				return;
			}
			$this->use_repeater_core = true;
			$needs                   = array(
				'text'         => array( 'TextControl' ),
				'textarea'     => array( 'TextControl' ),
				'number'       => array( '__experimentalNumberControl' ),
				'datetime'     => array( 'DateTimePicker' ),
				'switcher'     => array( 'ToggleControl' ),
				'select'       => array( 'SelectControl' ),
				'color'        => array( 'ColorPalette', 'Dropdown', 'Button', 'BaseControl' ),
				'choose'       => array( 'BaseControl', 'ButtonGroup', 'Button' ),
				'url'          => array( 'TextControl', 'ToggleControl', 'Dropdown', 'Button' ),
				'media'        => array( 'Button' ),
				'iconscontrol' => array( 'TextControl' ),
			);
			$this->core_add( 'Button' );
			foreach ( self::arr( self::g( $component, 'fields' ) ) as $f ) {
				$t = self::g( $f, 'type' );
				if ( is_string( $t ) && isset( $needs[ $t ] ) ) {
					$this->core_add( ...$needs[ $t ] );
				}
			}
		}

		/**
		 * Register an attribute name once.
		 *
		 * @param string $name Raw name.
		 */
		private function add_attribute( $name ) {
			$name = self::ident( $name );
			if ( ! in_array( $name, $this->attributes, true ) ) {
				$this->attributes[] = $name;
			}
		}

		/**
		 * One PanelBody (layout or style tab).
		 *
		 * @param array  $section    Section.
		 * @param int    $index      Section index.
		 * @param bool   $is_layout  Layout tab.
		 * @param string $php_layout PHP attribute code (appended).
		 * @return string
		 */
		private function panel( $section, $index, $is_layout, &$php_layout ) {
			$condition = $this->section_condition( self::g( $section, 'conditions' ), self::g( $section, 'condition_value' ) );
			$title     = self::js_str( self::g( $section, 'section' ) );
			if ( $is_layout ) {
				$slug = trim( preg_replace( '/[^a-z0-9]+/', '-', self::lower( $title ) ), '-' );
				$out  = $condition . ' React.createElement(PanelBody, { title: __("' . self::esc_dq( $title ) . '"), initialOpen: ' . ( 0 === $index ? 'true' : 'false' ) . ', className: "wdkit-panel-' . $slug . "\" },\n";
			} else {
				$out = $condition . ' React.createElement(PanelBody, { title: __("' . self::esc_dq( $title ) . '"), initialOpen: ' . ( 0 === $index ? 'true' : 'false' ) . " },\n";
			}

			foreach ( self::arr( self::g( $section, 'inner_sec' ) ) as $component ) {
				if ( 'normalhover' === self::g( $component, 'type' ) ) {
					$nha_array = self::g( $component, 'nha_array' );
					$tabs      = array();
					foreach ( ( self::truthy( $nha_array ) && is_array( $nha_array ) ) ? $nha_array : array( 'normal', 'hover' ) as $t ) {
						if ( null !== $t ) {
							$tabs[] = $t;
						}
					}
					$fields = self::arr( self::g( $component, 'fields' ) );
					foreach ( $tabs as $tab_name ) {
						foreach ( $fields as $f ) {
							if ( self::g( $f, 'key' ) === $tab_name ) {
								$this->core_needs( $f, $is_layout, true );
								$this->add_attribute( self::js_str( self::g( $f, 'name' ) ) . '_' . self::js_str( $tab_name ) );
							}
						}
					}
					$labels      = self::g( $component, 'nha_array_lable' );
					$tabs_config = array();
					foreach ( $tabs as $i => $tab_name ) {
						$label = ( self::truthy( $labels ) && is_array( $labels ) && isset( $labels[ $i ] ) && self::truthy( $labels[ $i ] ) ) ? $labels[ $i ] : ( 0 === $i ? 'Normal' : ( 1 === $i ? 'Hover' : 'Tab-' . $i ) );
						$tab_sq        = self::esc_sq( self::js_str( $tab_name ) );
						$tabs_config[] = "{ name: '" . $tab_sq . "', title: __('" . self::esc_sq( self::js_str( $label ) ) . "'), className: 'wdkit-tab-" . $tab_sq . "' }";
					}
					$tab_contents = '';
					foreach ( $tabs as $tab_name ) {
						$parts = array();
						foreach ( $fields as $f ) {
							if ( self::g( $f, 'key' ) === $tab_name ) {
								$f['name'] = self::js_str( self::g( $f, 'name' ) ) . '_' . self::js_str( $tab_name );
								$parts[]   = $this->component( $f, 'js' );
							}
						}
						$content       = preg_replace( '/,[' . self::WS . ']*\n?\z/u', '', implode( "\n", $parts ) );
						$tab_contents .= "if (tab.name === '" . self::esc_sq( self::js_str( $tab_name ) ) . "') return React.createElement(Fragment, null, " . ( '' !== $content ? $content : 'React.createElement(\'p\', { style: { color: \'#888\', fontSize: \'12px\', padding: \'8px 0\' } }, __(\'No controls for this state\'))' ) . ");\n";
					}
					$out .= 'React.createElement(TabPanel, { className: "wdkit-normalhover-tabs", activeClass: "is-active", onSelect: () => {}, tabs: [' . implode( ', ', $tabs_config ) . '] }, (tab) => { ' . $tab_contents . " return null; }),\n";
					foreach ( $fields as $f ) {
						$key        = self::g( $f, 'key' );
						$f['name']  = self::js_str( self::g( $f, 'name' ) ) . '_' . ( self::truthy( $key ) ? self::js_str( $key ) : 'normal' );
						$php_layout .= $this->component( $f, 'php' );
					}
					$nh_default = ( is_array( $nha_array ) && isset( $nha_array[0] ) && self::truthy( $nha_array[0] ) ) ? self::js_str( $nha_array[0] ) : 'normal';
					$this->add_attribute( self::js_str( self::g( $component, 'name' ) ) );
					$php_layout .= "'" . self::ident( self::js_str( self::g( $component, 'name' ) ) ) . "' => array(\n    'type' => 'string',\n    'default' => '" . self::php_sq( $nh_default ) . "',\n),\n";
					continue;
				}

				$this->core_needs( $component, $is_layout, false );
				$this->repeater_core_needs( $component );
				$this->add_attribute( self::js_str( self::g( $component, 'name' ) ) );

				$out        .= $this->component( $component, 'js' );
				$php_layout .= $this->component( $component, 'php' );
			}

			return $out . '),';
		}

		/**
		 * Section display condition (Condition_value of the file generator).
		 *
		 * @param mixed $switcher Conditions enabled.
		 * @param mixed $object   Condition object.
		 * @return string
		 */
		private function section_condition( $switcher, $object ) {
			return $this->condition_value( $switcher, $object, '||', true );
		}

		/**
		 * Condition_value (file generator and component helper versions).
		 *
		 * @param mixed  $switcher      Conditions enabled.
		 * @param mixed  $object        Condition object.
		 * @param string $default_rel   Relation used for an unknown relation.
		 * @param bool   $use_switchers Treat switcher controls as booleans.
		 * @return string
		 */
		private function condition_value( $switcher, $object, $default_rel, $use_switchers ) {
			$condition = '';
			if ( is_array( $object ) && self::truthy( self::g( $object, 'relation' ) ) && true === $switcher ) {
				$rel      = self::g( $object, 'relation' );
				$relation = 'or' === $rel ? '||' : ( 'and' === $rel ? '&&' : $default_rel );
				foreach ( self::arr( self::g( $object, 'values' ) ) as $c ) {
					if ( ! is_array( $c ) || ! self::truthy( self::g( $c, 'name' ) ) || ! self::truthy( self::g( $c, 'operator' ) ) ) {
						continue;
					}
					$condition .= '' !== $condition ? $relation : '(';
					$raw        = self::js_str( $c['name'] );
					$name       = self::ident( $raw );
					$op         = self::operator( $c['operator'] );
					$value      = self::ts( $c, 'value' );
					if ( $use_switchers && in_array( $raw, $this->switchers, true ) ) {
						$condition .= '!=' === $c['operator'] ? ' !' . $name . ' ' : ' ' . $name . ' ';
					} elseif ( in_array( self::g( $c, 'value' ), array( 'true', 'false', 'null' ), true ) ) {
						$condition .= ' ' . $name . ' ' . $op . ' ' . $value . ' ';
					} else {
						$condition .= ' ' . $name . ' ' . $op . ' "' . self::esc_dq( $value ) . '" ';
					}
				}
				if ( '' !== $condition ) {
					$condition .= ') &&';
				}
			}
			return $condition;
		}

		/**
		 * Condition_controller: condition guarding a control's value in the markup code.
		 *
		 * @param array $controller Control.
		 * @return string
		 */
		private function condition_controller( $controller ) {
			$cc     = '';
			$cv     = self::g( $controller, 'condition_value' );
			$values = is_array( $cv ) ? self::arr( self::g( $cv, 'values' ) ) : array();
			if ( self::truthy( self::g( $controller, 'conditions' ) ) && count( $values ) > 0 ) {
				$len = count( $values );
				foreach ( array_values( $values ) as $index => $cnd ) {
					if ( ! is_array( $cnd ) || ! self::truthy( self::g( $cnd, 'name' ) ) || ! self::truthy( self::g( $cnd, 'operator' ) ) ) {
						continue;
					}
					$raw  = self::js_str( $cnd['name'] );
					$name = self::ident( $raw );
					if ( in_array( $raw, $this->switchers, true ) ) {
						$cc .= '!=' === $cnd['operator'] ? '!' . $name : $name;
					} else {
						$cc .= '(' . $name . ' ' . self::operator( $cnd['operator'] ) . ' "' . self::esc_dq( self::ts( $cnd, 'value' ) ) . '")';
					}
					if ( $index < $len - 1 ) {
						$cc .= 'or' === self::g( $cv, 'relation' ) ? '||' : '&&';
					}
				}
			}
			return '' !== $cc ? '&& ( ' . $cc . ' )' : '';
		}

		/* ----------------------------------------------------------------------------------------
		 * Static markup
		 * ------------------------------------------------------------------------------------- */

		/**
		 * Html_validation: normalise the template like the browser's DOMParser and escape it for a
		 * JS template literal.
		 *
		 * @param string $html Template HTML.
		 * @return string
		 */
		private function html_validation( $html ) {
			$doc = self::dom_parse( $html );
			$out = null === $doc ? $html : self::dom_serialize( $doc );
			// The markup is printed inside a JS template literal: keep \ ` and ${ literal.
			$out = strtr(
				$out,
				array(
					'\\' => '\\\\',
					'`'  => '\\`',
					'${' => '\\${',
					"'"  => "\\'",
				)
			);
			return $this->url_condition( $out );
		}

		/**
		 * URL_condition: add rel="noopener" to every link.
		 *
		 * @param string $data Markup.
		 * @return string
		 */
		private function url_condition( $data ) {
			$doc = self::dom_parse( $data );
			if ( null === $doc ) {
				return $data;
			}
			foreach ( self::dom_elements( $doc ) as $a ) {
				if ( 'a' !== $a->tag ) {
					continue;
				}
				$old = self::dom_outer( $a );
				$rel = self::dom_attr( $a, 'rel' );
				$rel = self::js_trim( null === $rel ? '' : $rel );
				if ( false === strpos( $rel, 'noopener' ) ) {
					self::dom_set_attr( $a, 'rel', '' !== $rel ? $rel . ' noopener' : 'noopener' );
					$data = self::js_replace_all( $data, $old, self::dom_outer( $a ) );
				}
			}
			return $data;
		}

		/**
		 * Controller_validation: replace a control's placeholders and emit its value code.
		 *
		 * @param array $controller Control.
		 * @return string
		 */
		private function controller_validation( $controller ) {
			$type = self::g( $controller, 'type' );
			$raw  = self::js_str( self::g( $controller, 'name' ) );
			$n    = self::ident( $raw );
			$cond = $this->condition_controller( $controller );
			$ph   = '{{' . $raw . '}}';
			$g    = '${g_' . $n . '}';

			if ( 'switcher' === $type ) {
				$this->data = self::js_replace_all( $this->data, $ph, $g );
				return "\nlet g_" . $n . ' = ' . $n . ' && ' . $n . ' != undefined ' . $cond . " ? '" . self::esc_sq( self::ts( $controller, 'return_value' ) ) . "' : \"\";";
			}
			if ( 'media' === $type ) {
				$this->url_vars[ 'g_' . $n ] = true;
				$this->data                  = self::js_replace_all( $this->data, $ph, $g );
				return self::t( '
let g_{{@0@}} = {{@0@}} && {{@0@}}.url && {{@0@}}.url != undefined {{@1@}} ? {{@0@}}.url : "";', array( $n, $cond ) );
			}
			if ( 'url' === $type ) {
				$this->url_vars[ 'g_' . $n . '_url' ]                = true;
				$this->attr_vars[ 'g_' . $n . '_custom_attributes' ] = true;
				foreach ( array( 'url', 'is_external', 'nofollow', 'custom_attributes' ) as $part ) {
					$this->data = self::js_replace_all( $this->data, '{{' . $raw . '-' . $part . '}}', '${g_' . $n . '_' . $part . '}' );
				}
				return self::t( '
let g_{{@0@}}_url = {{@0@}} && {{@0@}}.url && {{@0@}}.url != undefined {{@1@}} ? {{@0@}}.url : "";
            let g_{{@0@}}_is_external = {{@0@}} && {{@0@}}.is_external && {{@0@}}.is_external != undefined {{@1@}} ? "_blank" : "";
            let g_{{@0@}}_nofollow = {{@0@}} && {{@0@}}.nofollow && {{@0@}}.nofollow != undefined {{@1@}} ? (wdkitLegacy ? "no-follow" : "nofollow") : "";
            let g_{{@0@}}_custom_attributes = {{@0@}} && {{@0@}}.custom_attributes && {{@0@}}.custom_attributes != undefined {{@1@}} ? {{@0@}}.custom_attributes : "";
            ', array( $n, $cond ) );
			}
			if ( 'dimension' === $type ) {
				$this->data = self::js_replace_all( $this->data, $ph, $g );
				return self::t( '
let g_{{@0@}} = (() => { const d = {{@0@}}; if (!(d != undefined && d != null {{@1@}})) return ""; const u = d.unit || "px"; const t = String(d.top ?? "").trim(); const rVal = String(d.right ?? "").trim(); const b = d.isLinked ? t : String(d.bottom ?? "").trim(); const l = d.isLinked ? rVal : String(d.left ?? "").trim(); const r = rVal; const parts = [t, r, b, l].map(v => (v === "" || v === undefined) ? "" : v + u); if (parts.every(p => p === "")) return ""; return parts.join(" "); })();', array( $n, $cond ) );
			}
			if ( 'boxshadow' === $type ) {
				$this->data = self::js_replace_all( $this->data, $ph, $g );
				return self::t( '
let g_{{@0@}} = (() => { const b = {{@0@}}; if (!b {{@1@}}) return ""; if (!b.color) return "none"; const ins = b.inset ? "inset " : ""; return ins + (b.horizontal ?? 0) + "px " + (b.vertical ?? 0) + "px " + (b.blur ?? 0) + "px " + (b.spread ?? 0) + "px " + (b.color || "rgba(0,0,0,0)"); })();', array( $n, $cond ) );
			}
			if ( 'repeater' === $type ) {
				return $this->repeater_validation( $controller );
			}
			if ( 'iconscontrol' === $type ) {
				$this->data = self::js_replace_all( $this->data, $ph, '<span class="tp-title-icon"><i class="${g_' . $n . '}"></i></span>' );
				return self::t( '
let g_{{@0@}} = ({{@0@}} != null && {{@0@}} !== undefined {{@1@}}) ? String({{@0@}}).trim() : "";', array( $n, $cond ) );
			}
			if ( 'text' === $type ) {
				$this->text_vars[ 'g_' . $n ] = true;
			} elseif ( 'number' === $type ) {
				$this->num_vars[ 'g_' . $n ] = true;
			}
			$this->data = self::js_replace_all( $this->data, $ph, $g );
			return self::t( '
let g_{{@0@}} = {{@0@}} && {{@0@}} != undefined {{@1@}} ? {{@0@}} : "";', array( $n, $cond ) );
		}

		/**
		 * Repeater_validation: mark each loop of a repeater and build its per-item template.
		 *
		 * @param array $controller Repeater control.
		 * @return string Always '' (the loop code is emitted by repeater_loops_code()).
		 */
		private function repeater_validation( $controller ) {
			$raw        = self::js_str( self::g( $controller, 'name' ) );
			$name       = self::ident( $raw );
			$all_fields = array();
			foreach ( self::arr( self::g( $controller, 'fields' ) ) as $f ) {
				if ( is_array( $f ) && self::truthy( self::g( $f, 'name' ) ) ) {
					$all_fields[] = $f;
				}
			}
			$fields = array();
			foreach ( $all_fields as $f ) {
				if ( in_array( self::g( $f, 'type' ), self::$repeater_field_types, true ) ) {
					$fields[] = $f;
				}
			}

			$attr = 'data-' . self::lower( $raw );
			$doc  = self::dom_parse( $this->data );
			if ( null === $doc ) {
				return '';
			}
			$in_loop = function ( $el ) use ( $attr ) {
				$p = $el->parent;
				while ( null !== $p && 'el' === $p->type ) {
					$cls = self::dom_attr( $p, 'class' );
					if ( null !== self::dom_attr( $p, $attr ) || ( null !== $cls && ( false !== strpos( $cls, '{loop-class-repeater}' ) || in_array( 'wdkit-repeater-item', preg_split( '/[\t\n\f\r ]+/', strtolower( $cls ) ), true ) ) ) ) {
						return true;
					}
					$p = $p->parent;
				}
				return false;
			};
			$all_loops = array();
			foreach ( self::dom_elements( $doc ) as $el ) {
				if ( null !== self::dom_attr( $el, $attr ) ) {
					$all_loops[] = $el;
				}
			}
			$nested = array();
			$loops  = array();
			foreach ( $all_loops as $el ) {
				if ( $in_loop( $el ) ) {
					$nested[] = $el;
				} else {
					$loops[] = $el;
				}
			}
			foreach ( $nested as $el ) {
				self::dom_remove_attr( $el, $attr );
				$cls = self::dom_attr( $el, 'class' );
				if ( null !== $cls ) {
					self::dom_set_attr( $el, 'class', self::js_trim( self::replace_first( $cls, '{loop-class-repeater}', '' ) ) );
				}
			}
			if ( 0 === count( $loops ) ) {
				if ( count( $nested ) > 0 ) {
					$this->data = self::dom_serialize( $doc );
				}
				return '';
			}

			foreach ( $loops as $i => $el ) {
				self::dom_remove_attr( $el, $attr );
				$cls = self::dom_attr( $el, 'class' );
				if ( null !== $cls ) {
					self::dom_set_attr( $el, 'class', self::replace_first( $cls, '{loop-class-repeater}', 'wdkit-repeater-item wdkit-repeater-item-${g_' . $name . '_key}' ) );
				}
				self::dom_insert( $el, self::dom_comment( 'wdkit-rep-start:' . $name . ':' . $i ), true );
				self::dom_insert( $el, self::dom_comment( 'wdkit-rep-end:' . $name . ':' . $i ), false );
			}
			$this->data = self::dom_serialize( $doc );

			$this->num_vars[ 'g_' . $name . '_index' ] = true;
			$this->text_vars[ 'g_' . $name . '_key' ]  = true;

			$item_code  = '';
			$outer_data = $this->data;
			$inners     = array();
			foreach ( $loops as $i => $el ) {
				$start      = '<!--wdkit-rep-start:' . $name . ':' . $i . '-->';
				$end        = '<!--wdkit-rep-end:' . $name . ':' . $i . '-->';
				$from       = strpos( $outer_data, $start ) + strlen( $start );
				$to         = strpos( $outer_data, $end );
				$this->data = (string) substr( $outer_data, $from, max( 0, $to - $from ) );
				$code       = '';
				foreach ( $fields as $f ) {
					$code .= $this->controller_validation( $f );
				}
				$this->data = self::js_replace_all( $this->data, '{{' . $raw . '_index}}', '${g_' . $name . '_index}' );
				$this->data = self::js_replace_all( $this->data, '{{' . $raw . '_UID}}', '${g_' . $name . '_key}' );
				$this->data = self::js_replace_all( $this->data, '{{' . $raw . '_uid}}', '${g_' . $name . '_key}' );
				if ( 0 === $i ) {
					$item_code = $code;
				}
				$inners[ $i ] = $this->data;
			}
			$this->data = $outer_data;
			foreach ( $inners as $i => $inner ) {
				$start      = '<!--wdkit-rep-start:' . $name . ':' . $i . '-->';
				$end        = '<!--wdkit-rep-end:' . $name . ':' . $i . '-->';
				$this->data = substr( $this->data, 0, strpos( $this->data, $start ) + strlen( $start ) ) . $inner . substr( $this->data, strpos( $this->data, $end ) );
			}

			$field_names = array();
			foreach ( $fields as $f ) {
				$field_names[] = self::ident( self::js_str( $f['name'] ) );
			}
			$this->repeater_loops[] = array(
				'name'      => $name,
				'fields'    => $field_names,
				'code'      => $item_code,
				'condition' => $this->condition_controller( $controller ),
			);
			return '';
		}

		/**
		 * Repeater_loops: turn every marked loop into a per-item template.
		 *
		 * @return string
		 */
		private function repeater_loops_code() {
			$out = '';
			foreach ( $this->repeater_loops as $loop ) {
				$esc        = preg_quote( $loop['name'], '/' );
				$this->data = preg_replace_callback(
					'/<!--wdkit-rep-start:' . $esc . ':(\d+)-->([\s\S]*?)<!--wdkit-rep-end:' . $esc . ':\1-->/',
					function ( $m ) use ( $loop, &$out ) {
						$out .= self::t( '
        const wdkitRepeat_{{@0@}}_{{@1@}} = ((Array.isArray({{@0@}}) {{@2@}}) ? {{@0@}} : []).map(function (wdkitItem, wdkitIndex) {
            const { {{@3@}} } = (wdkitItem && typeof wdkitItem === \'object\') ? wdkitItem : {};
            const g_{{@0@}}_index = wdkitIndex;
            const g_{{@0@}}_key = (wdkitItem && wdkitItem._key !== undefined && wdkitItem._key !== \'\') ? String(wdkitItem._key) : String(wdkitIndex);
            {{@4@}}
            // An item whose Media field is empty prints no <img> at all, rather than a broken <img src="">.
            return `{{@5@}}`.replace(/<img\\b[^>]*\\ssrc=(?:""|\'\')[^>]*>/gi, \'\');
        }).join(\'\');', array( $loop['name'], $m[1], $loop['condition'], implode( ', ', $loop['fields'] ), $loop['code'], $m[2] ) );
						return '${wdkitRepeat_' . $loop['name'] . '_' . $m[1] . '}';
					},
					$this->data
				);
			}
			return $out;
		}

		/**
		 * Escape_dynamic_values: wrap every value printed into the markup in its output helper.
		 *
		 * @return string Helper code.
		 */
		private function escape_dynamic_values() {
			$ws = '[' . self::WS . ']';

			$this->data = preg_replace_callback(
				'/<[^<>]*>/u',
				function ( $tag ) use ( $ws ) {
					return preg_replace_callback(
						'/(' . $ws . 'style' . $ws . '*=' . $ws . '*)("[^"]*"|\'[^\']*\')/iu',
						function ( $m ) {
							$val = $m[2];
							return $m[1] . preg_replace_callback(
								'/\$\{(g_[A-Za-z0-9_]+)\}/',
								function ( $mm ) use ( $val ) {
									$name = $mm[1][0];
									if ( isset( $this->attr_vars[ $name ] ) ) {
										return '${wdkitAttrs(' . $name . ')}';
									}
									$before = (string) substr( $val, 1, $mm[0][1] - 1 );
									$before = preg_replace( '/"[^"]*"|\'[^\']*\'/', '', $before );
									$before = preg_replace( '/&(#\d+|#x[0-9a-f]+|[a-z]+);/i', '', $before );
									$pos    = strrpos( $before, ';' );
									$tail   = false === $pos ? $before : substr( $before, $pos + 1 );
									return $this->css_wrap( $name, false !== strpos( $tail, ':' ) );
								},
								$val,
								-1,
								$count,
								PREG_OFFSET_CAPTURE
							);
						},
						$tag[0]
					);
				},
				$this->data
			);

			$this->data = preg_replace_callback(
				'/<[^<>]*>/u',
				function ( $tag ) {
					return preg_replace_callback(
						'/\$\{(g_[A-Za-z0-9_]+)\}/',
						function ( $m ) {
							if ( isset( $this->attr_vars[ $m[1] ] ) ) {
								return '${wdkitAttrs(' . $m[1] . ')}';
							}
							return isset( $this->url_vars[ $m[1] ] ) ? '${wdkitUrl(' . $m[1] . ')}' : '${wdkitEsc(' . $m[1] . ')}';
						},
						$tag[0]
					);
				},
				$this->data
			);

			$this->data = preg_replace_callback(
				'/\$\{(g_[A-Za-z0-9_]+)\}/',
				function ( $m ) {
					if ( isset( $this->text_vars[ $m[1] ] ) ) {
						return '${wdkitText(' . $m[1] . ')}';
					}
					return isset( $this->attr_vars[ $m[1] ] ) ? '${wdkitAttrs(' . $m[1] . ')}' : $m[0];
				},
				$this->data
			);

			return '
const wdkitEsc = (v) => wdkitLegacy ? String(v) : String(v ?? \'\').replace(/&/g, \'&amp;\').replace(/"/g, \'&quot;\').replace(/\'/g, \'&#39;\').replace(/</g, \'&lt;\').replace(/>/g, \'&gt;\');
const wdkitText = (v) => wdkitLegacy ? String(v) : wdkitEsc(v).replace(/&lt;br\\s*\\/?&gt;/gi, \'<br>\');
const wdkitUrl = (v) => { if (wdkitLegacy) { return String(v); } const s = String(v ?? \'\'); const p = s.replace(/[\\u0000-\\u0020\\u007f]+/g, \'\').toLowerCase(); return (/^(javascript|vbscript):/.test(p) || (/^data:/.test(p) && !/^data:image\\//.test(p))) ? \'\' : wdkitEsc(s); };
const wdkitCssUrl = (v) => wdkitLegacy ? String(v) : wdkitCssLegacy ? wdkitUrl(v) : wdkitUrl(String(v ?? \'\').replace(/[\'"()\\\\\\s]/g, (c) => \'%\' + c.charCodeAt(0).toString(16).toUpperCase().padStart(2, \'0\')));
const wdkitCssQ = (s) => { let o = \'\'; for (const c of s) { if (o) { if (c === o) { o = \'\'; } } else if (c === \'"\' || c === "\'") { o = c; } } return o ? s.replace(/["\']/g, \'\') : s; };
const wdkitCssClean = (s) => { const t = wdkitCssQ(s.replace(/[{}<>\\\\\\r\\n\\f]/g, \'\')); return /(url|image-set|image|src|expression)\\s*\\(|@import|javascript:/i.test(t) ? \'\' : t; };
const wdkitCss = (v) => wdkitLegacy ? String(v) : wdkitCssLegacy ? wdkitEsc(v) : wdkitEsc(wdkitCssClean(String(v ?? \'\').replace(/;/g, \'\')));
const wdkitCssSplit = (s) => { const out = []; let o = \'\', cur = \'\'; for (const c of s) { if (o) { if (c === o) { o = \'\'; } } else if (c === \'"\' || c === "\'") { o = c; } else if (c === \';\') { out.push(cur); cur = \'\'; continue; } cur += c; } return o ? s.split(\';\') : out.concat(cur); };
const wdkitCssDecl = (v) => wdkitLegacy ? String(v) : wdkitCssLegacy ? wdkitEsc(v) : wdkitEsc(wdkitCssSplit(String(v ?? \'\')).map(wdkitCssClean).join(\';\'));
const wdkitAttrs = (v) => (wdkitLegacy || wdkitCssLegacy) ? String(v) : String(v ?? \'\').split(\',\').map((p) => { const i = p.indexOf(\'|\'); const k = (i < 0 ? p : p.slice(0, i)).trim(); return /^[a-z_:][-a-z0-9_:.]*$/i.test(k) && !/^(on[a-z]*$|style$|href$|src$|srcset$|srcdoc$|action$|formaction$|xlink:href$|xmlns|ping$|data$|poster$|background$)/i.test(k) ? k + \'="\' + wdkitEsc(i < 0 ? \'\' : p.slice(i + 1).trim()) + \'"\' : \'\'; }).filter(Boolean).join(\' \');
const wdkitNum = (v) => { if (wdkitLegacy) { return String(v); } if (wdkitCssLegacy) { return wdkitEsc(v); } const s = String(v ?? \'\').trim(); return /^[+-]?(\\d+\\.?\\d*|\\.\\d+)(e[+-]?\\d+)?$/i.test(s) ? s : \'\'; };
const wdkitLinks = (h) => wdkitLinkLegacy ? h : h.replace(/<a\\s[^>]*>/gi, (tag) => tag.replace(/\\starget="\\s*"/gi, \'\').replace(/(\\srel=")([^"]*)"/gi, (m, pre, val) => { const t = val.trim().replace(/\\s+/g, \' \'); return t ? pre + t + \'"\' : \'\'; }));';
		}

		/**
		 * CSS context helper for a value inside style="...".
		 *
		 * @param string $name     Variable.
		 * @param bool   $is_value After "prop:".
		 * @return string
		 */
		private function css_wrap( $name, $is_value ) {
			if ( isset( $this->url_vars[ $name ] ) ) {
				return '${wdkitCssUrl(' . $name . ')}';
			}
			if ( isset( $this->num_vars[ $name ] ) ) {
				return '${wdkitNum(' . $name . ')}';
			}
			return $is_value ? '${wdkitCss(' . $name . ')}' : '${wdkitCssDecl(' . $name . ')}';
		}

		/* ----------------------------------------------------------------------------------------
		 * Styles
		 * ------------------------------------------------------------------------------------- */

		/**
		 * Controller_Data: live style preview for selector controls.
		 *
		 * @param array $layout_arr Layout sections.
		 * @param array $style_arr  Style sections.
		 * @return string
		 */
		private function controller_data( $layout_arr, $style_arr ) {
			$out = '';
			foreach ( array_merge( $layout_arr, $style_arr ) as $section ) {
				foreach ( self::arr( self::g( $section, 'inner_sec' ) ) as $c ) {
					if ( ! is_array( $c ) ) {
						continue;
					}
					$has = ( null !== self::g( $c, 'selectors' ) && null !== self::g( $c, 'selector_value' ) ) || null !== self::g( $c, 'selector' );
					if ( ! $has ) {
						continue;
					}
					$n = self::ident( self::js_str( self::g( $c, 'name' ) ) );
					if ( self::truthy( self::g( $c, 'selectors' ) ) && self::truthy( self::g( $c, 'selector_value' ) ) ) {
						$prop = self::ident(
							preg_replace_callback(
								'/-([a-z])/',
								function ( $m ) {
									return strtoupper( $m[1] );
								},
								self::js_str( $c['selector_value'] )
							)
						);
						$out .= self::t( '
                    let {{@0@}}_html = wdkitScopeAll(\'{{@1@}}\');
                    {{@0@}}_html.forEach(element => {
                        if (element) {
                            element.style.{{@2@}} = {{@0@}};
                        }
                    });
                ', array( $n, self::esc_sq( self::js_str( $c['selectors'] ) ), $prop ) );
						continue;
					}
					if ( self::js_len( self::g( $c, 'selector' ) ) > 0 && 'border' === self::g( $c, 'type' ) ) {
						$out .= self::t( '
                    let {{@0@}}_html = wdkitScopeAll(\'{{@1@}}\');
                    {{@0@}}_html.forEach(element => {
                        if(element){
                        const border = {{@0@}} || {};
                        
                        // Check if border is linked (flat structure: {color, style, width}) or unlinked (nested: {top: {...}, right: {...}, etc})
                        // If border has \'top\' property with \'width\', it\'s unlinked; otherwise it\'s linked
                        if (border?.top && border?.top?.width !== undefined) {
                            // Unlinked: nested structure with individual sides
                            const topBorder = border?.top || {};
                            const rightBorder = border?.right || {};
                            const bottomBorder = border?.bottom || {};
                            const leftBorder = border?.left || {};
                            
                            const topValues = `${topBorder.width || \'\'} ${topBorder.style || \'\'} ${topBorder.color || \'\'}`.trim();
                            const rightValues = `${rightBorder.width || \'\'} ${rightBorder.style || \'\'} ${rightBorder.color || \'\'}`.trim();
                            const bottomValues = `${bottomBorder.width || \'\'} ${bottomBorder.style || \'\'} ${bottomBorder.color || \'\'}`.trim();
                            const leftValues = `${leftBorder.width || \'\'} ${leftBorder.style || \'\'} ${leftBorder.color || \'\'}`.trim();
                            
                            // Use individual border sides when they differ
                            if (topValues) element.style.borderTop = topValues;
                            if (rightValues) element.style.borderRight = rightValues;
                            if (bottomValues) element.style.borderBottom = bottomValues;
                            if (leftValues) element.style.borderLeft = leftValues;
                        } else {
                            // Linked: flat structure, apply to all sides using shorthand
                            const borderValue = `${border?.width || \'\'} ${border?.style || \'\'} ${border?.color || \'\'}`.trim();
                            if (borderValue) {
                                element.style.{{@2@}} = borderValue;
                            }
                        }
                        }
                    });
                ', array( $n, self::esc_sq( self::js_str( $c['selector'] ) ), 'border' ) );
					}
				}
			}
			return $out;
		}

		/**
		 * Scope_selector: prefix each selector with the block class.
		 *
		 * @param mixed $selector Selector list.
		 * @return string
		 */
		private static function scope_selector( $selector ) {
			$list = array();
			foreach ( explode( ',', self::truthy( $selector ) ? self::js_str( $selector ) : '' ) as $item ) {
				$item = self::js_trim( $item );
				if ( '' !== $item ) {
					$list[] = $item;
				}
			}
			if ( ! count( $list ) ) {
				$list = array( '' );
			}
			$out = array();
			foreach ( $list as $item ) {
				$out[] = '' !== $item ? '.wdkit-block-${block_id} ' . self::esc_bt( $item ) : '.wdkit-block-${block_id}';
			}
			return implode( ', ', $out );
		}

		/**
		 * Hover variant of a selector list.
		 *
		 * @param string $s Selector list.
		 * @return string
		 */
		private static function hover_selector( $s ) {
			$out = array();
			foreach ( explode( ',', $s ) as $part ) {
				$out[] = self::js_trim( $part ) . ':hover';
			}
			return implode( ', ', $out );
		}

		/**
		 * Selector_Data: the block's style rules (CSS text with ${...} value code).
		 *
		 * @param array $layout_arr Layout sections.
		 * @param array $style_arr  Style sections.
		 * @return string
		 */
		private function selector_data( $layout_arr, $style_arr ) {
			$matches = function ( $c ) {
				$type = self::g( $c, 'type' );
				return ( self::truthy( self::g( $c, 'selectors' ) ) && self::truthy( self::g( $c, 'selector_value' ) ) ) || self::truthy( self::g( $c, 'selector' ) ) || ( 'choose' === $type && ( self::truthy( self::g( $c, 'selectors' ) ) || self::truthy( self::g( $c, 'selector_value' ) ) ) ) || 'background' === $type || 'boxshadow' === $type;
			};

			$items = array();
			foreach ( array_merge( $layout_arr, $style_arr ) as $section ) {
				foreach ( self::arr( self::g( $section, 'inner_sec' ) ) as $c ) {
					if ( ! is_array( $c ) ) {
						continue;
					}
					if ( 'normalhover' === self::g( $c, 'type' ) && count( self::arr( self::g( $c, 'fields' ) ) ) ) {
						foreach ( self::arr( $c['fields'] ) as $f ) {
							if ( ! is_array( $f ) || ! $matches( $f ) ) {
								continue;
							}
							$key      = self::g( $f, 'key' );
							$suffix   = self::truthy( $key ) ? self::js_str( $key ) : 'normal';
							$is_hover = 'hover' === $suffix;
							$r        = array( 'name' => self::js_str( self::g( $f, 'name' ) ) . '_' . $suffix );
							if ( self::truthy( self::g( $f, 'type' ) ) ) {
								$r['type'] = $f['type'];
							}
							if ( null !== self::g( $f, 'selectors' ) ) {
								$r['selectors'] = $is_hover ? self::hover_selector( self::js_str( $f['selectors'] ) ) : $f['selectors'];
							}
							if ( null !== self::g( $f, 'selector_value' ) ) {
								$r['selector_value'] = $f['selector_value'];
							}
							if ( null !== self::g( $f, 'selector' ) ) {
								$r['selector'] = '' !== $f['selector'] ? ( $is_hover ? self::hover_selector( self::js_str( $f['selector'] ) ) : $f['selector'] ) : ' ';
							}
							if ( array_key_exists( 'show_unit', $f ) ) {
								$r['show_unit'] = $f['show_unit'];
							}
							$items[] = $r;
						}
						continue;
					}
					if ( $matches( $c ) ) {
						$r = array();
						if ( self::truthy( self::g( $c, 'name' ) ) ) {
							$r['name'] = $c['name'];
						}
						if ( self::truthy( self::g( $c, 'type' ) ) ) {
							$r['type'] = $c['type'];
						}
						if ( null !== self::g( $c, 'selectors' ) ) {
							$r['selectors'] = $c['selectors'];
						}
						if ( null !== self::g( $c, 'selector_value' ) ) {
							$r['selector_value'] = $c['selector_value'];
						}
						if ( null !== self::g( $c, 'selector' ) ) {
							$r['selector'] = '' !== $c['selector'] ? $c['selector'] : ' ';
						}
						if ( array_key_exists( 'show_unit', $c ) ) {
							$r['show_unit'] = $c['show_unit'];
						}
						$items[] = $r;
					}
				}
			}

			$style = '';
			foreach ( $items as $s ) {
				$type = self::g( $s, 'type' );
				if ( ! self::truthy( $type ) ) {
					continue;
				}
				$n = self::ident( self::ts( $s, 'name' ) );
				if ( self::truthy( self::g( $s, 'selector' ) ) && 'border' === $type ) {
					$style .= self::t( '{{@0@}} { ${(() => { const b = {{@1@}} || {}; const side = (s) => ((s && (s.width || s.style || s.color)) ? ((s.width || \'\') + \' \' + (s.style || \'\') + \' \' + (s.color || \'\')).trim() : \'\'); if (b.top && b.top.width !== undefined) { const parts = []; const t = side(b.top); if (t) parts.push(\'border-top: \' + t); const r = side(b.right); if (r) parts.push(\'border-right: \' + r); const bt = side(b.bottom); if (bt) parts.push(\'border-bottom: \' + bt); const l = side(b.left); if (l) parts.push(\'border-left: \' + l); return parts.length ? parts.join(\'; \') + \';\' : \'\'; } const shorthand = ((b.width || \'\') + \' \' + (b.style || \'\') + \' \' + (b.color || \'\')).trim(); return shorthand ? \'border: \' + shorthand + \';\' : \'\'; })()} } ', array( self::scope_selector( $s['selector'] ), $n ) );
				}
				if ( 'typography' === $type && self::truthy( self::g( $s, 'selector' ) ) ) {
					$style .= self::t( '{{@0@}} { ${{{@1@}}?.fontFamily ? "font-family: \'" + {{@1@}}.fontFamily.replace(/\'/g, "\\\\\'") + "\'; ": \'\'}${{{@1@}}?.fontSize ? \'font-size: \' + (typeof {{@1@}}.fontSize === \'number\' ? {{@1@}}.fontSize + \'px\' : {{@1@}}.fontSize) + \'; \' : \'\'}${{{@1@}}?.lineHeight ? \'line-height: \' + {{@1@}}.lineHeight + \'; \' : \'\'}${(() => { const ls = {{@1@}}?.letterSpacing; if (!ls) return \'\'; if (typeof ls === \'object\') { if (ls.value !== undefined && ls.value !== null && ls.value !== \'\') return \'letter-spacing: \' + ls.value + (ls.unit || \'px\') + \'; \'; return \'\'; } return ls !== \'\' ? \'letter-spacing: \' + ls + \'; \' : \'\'; })()}${{{@1@}}?.fontWeight ? \'font-weight: \' + {{@1@}}.fontWeight + \'; \' : \'\'}${{{@1@}}?.fontStyle ? \'font-style: \' + {{@1@}}.fontStyle + \'; \' : \'\'}${{{@1@}}?.textDecoration ? \'text-decoration: \' + {{@1@}}.textDecoration + \'; \' : \'\'}${{{@1@}}?.textTransform ? \'text-transform: \' + {{@1@}}.textTransform + \'; \' : \'\'} } ', array( self::scope_selector( $s['selector'] ), $n ) );
				}
				if ( 'background' === $type ) {
					$style .= self::t( '{{@0@}} { ${(() => { const b = {{@1@}}; if (!b || b.type === \'none\') return \'\'; if (b.type === \'color\' && b.color) return \'background-color: \' + b.color + \';\'; if (b.type === \'gradient\' && b.gradient) return \'background-image: \' + b.gradient + \';\'; if (b.type === \'image\' && b.image && b.image.url) { return \'background-image: url(\' + b.image.url + \'); background-size: \' + (b.imageSize || \'cover\') + \'; background-repeat: \' + (b.imageRepeat || \'no-repeat\') + \'; background-position: \' + (b.imagePosition || \'center center\') + \'; background-attachment: \' + (b.imageAttachment || \'scroll\') + \';\'; } return \'\'; })()} } ', array( self::scope_selector( self::truthy( self::g( $s, 'selector' ) ) ? $s['selector'] : ' ' ), $n ) );
				}
				if ( 'boxshadow' === $type ) {
					$bs = self::truthy( self::g( $s, 'selector' ) ) ? $s['selector'] : ( self::truthy( self::g( $s, 'selectors' ) ) ? $s['selectors'] : ' ' );
					$style .= self::t( '{{@0@}} { box-shadow: ${(() => { const b = {{@1@}}; if (!b || !b.color) return \'none\'; const ins = b.inset ? \'inset \' : \'\'; return ins + (b.horizontal ?? 0) + \'px \' + (b.vertical ?? 0) + \'px \' + (b.blur ?? 0) + \'px \' + (b.spread ?? 0) + \'px \' + (b.color || \'rgba(0,0,0,0)\'); })()}; } ', array( self::scope_selector( $bs ), $n ) );
				}
				$has_sel = self::truthy( self::g( $s, 'selectors' ) ) && self::truthy( self::g( $s, 'selector_value' ) );
				if ( 'choose' === $type && $has_sel ) {
					$style .= self::t( '.wdkit-block-${block_id} {{@0@}} { {{@1@}}: ${{{@2@}} || \'\'}; } ', array( self::esc_bt( self::js_str( $s['selectors'] ) ), self::esc_bt( self::js_str( $s['selector_value'] ) ), $n ) );
				}
				if ( $has_sel && 'choose' !== $type && 'boxshadow' !== $type ) {
					$scoped = self::scope_selector( $s['selectors'] );
					$prop   = self::esc_sq( self::js_str( $s['selector_value'] ) );
					if ( 'slider' === $type && self::truthy( self::g( $s, 'show_unit' ) ) ) {
						$style .= self::t( '{{@0@}} { ${(() => { const s = {{@1@}}; const v = s?.value; if (v === undefined || v === null || v === \'\') return \'\'; return \'{{@2@}}: \' + v + (s.unit || \'px\') + \';\'; })()} } ', array( $scoped, $n, $prop ) );
					} elseif ( 'dimension' === $type ) {
						$style .= self::t( '{{@0@}} { ${(() => { const d = {{@1@}}; if (!d) return ""; const u = d.unit || "px"; const base = \'{{@2@}}\'; const t = String(d.top ?? "").trim(); const rVal = String(d.right ?? "").trim(); const b = d.isLinked ? t : String(d.bottom ?? "").trim(); const l = d.isLinked ? rVal : String(d.left ?? "").trim(); const sides = [["top", t], ["right", rVal], ["bottom", b], ["left", l]]; const isRadius = base === \'border-radius\' || base === \'borderRadius\'; return sides.map(([name, v]) => { if (v === "") return ""; const prop = isRadius ? (name === \'top\' ? \'border-top-left-radius\' : name === \'right\' ? \'border-top-right-radius\' : name === \'bottom\' ? \'border-bottom-right-radius\' : \'border-bottom-left-radius\') : (base + "-" + name); return prop + ": " + v + u + ";"; }).filter(Boolean).join(" "); })()} } ', array( $scoped, $n, $prop ) );
					} else {
						$style .= self::t( '{{@0@}} { ${(() => { const v = {{@1@}}; if (v === undefined || v === null || v === \'\') return \'\'; return \'{{@2@}}: \' + v + \';\'; })()} } ', array( $scoped, $n, $prop ) );
					}
				}
			}
			return $style;
		}

		/**
		 * Css_validation: scope the widget CSS under its wrapper class.
		 *
		 * @param string $css       Widget CSS.
		 * @param string $widget_id Widget id.
		 * @return string
		 */
		private function css_validation( $css, $widget_id ) {
			$parent = '.wkit-wb-Widget_' . $widget_id;
			$css    = str_replace( '{{parent-class}}', $parent, $css );
			$node   = self::g( $this->wd, 'css_parent_node' );
			if ( ! self::loose_true( $node ) ) {
				return $css;
			}
			$final = '';
			foreach ( explode( '}', $css ) as $part ) {
				$d = self::js_trim( $part );
				if ( false !== strpos( $d, '{' ) ) {
					$first = '' === $d ? '' : $d[0];
					if ( false !== strpos( $d, '@import' ) ) {
						$final .= $d . '}';
					} elseif ( '.' === $first ) {
						$final .= self::replace_first( $d, '.', $parent . ' .' ) . '}';
					} elseif ( preg_match( '/^[a-zA-Z]/', $d ) && 0 !== strpos( $d, 'body' ) ) {
						$final .= self::replace_first( $d, $first, $parent . ' ' . $first ) . '}';
					} elseif ( '*' === $first ) {
						$final .= self::replace_first( $d, '*', $parent . ' ' ) . '}';
					} elseif ( 0 === strpos( $d, 'body' ) ) {
						$final .= self::replace_first( $d, 'body', $parent . ' ' ) . '}';
					} elseif ( false !== strpos( $d, '@media' ) ) {
						$brace  = strpos( $d, '{' );
						$inner  = self::js_trim( (string) substr( $d, $brace + 1 ) );
						$scoped = 0 === strpos( $inner, $parent ) && ! preg_match( '/^[\w-]/', (string) substr( $inner, strlen( $parent ) ) );
						$joiner = preg_match( '/^[:[]/', $inner ) ? '' : ' ';
						$final .= substr( $d, 0, $brace ) . ' {  ' . ( $scoped ? $inner : $parent . $joiner . $inner ) . '}';
					} else {
						$final .= $d . '}';
					}
				} else {
					$final .= '}';
				}
			}
			return (string) substr( $final, 0, -1 );
		}

		/* ----------------------------------------------------------------------------------------
		 * Gutenberg_component
		 * ------------------------------------------------------------------------------------- */

		/**
		 * Gutenberg_component: inspector control (js) or attribute registration (php) of a control.
		 *
		 * @param array  $item Control.
		 * @param string $type 'js' or 'php'.
		 * @return string
		 */
		private function component( $item, $type ) {
			$js   = '';
			$php  = '';
			$kind = self::g( $item, 'type' );
			$n    = self::ident( self::js_str( self::g( $item, 'name' ) ) );
			$cond = $this->condition_value( self::g( $item, 'conditions' ), self::g( $item, 'condition_value' ), '', true );

			$lable       = self::g( $item, 'lable' );
			$has_label   = self::truthy( self::g( $item, 'showLable' ) ) && self::truthy( $lable );
			$label_bt    = self::esc_bt( self::ts( $item, 'lable' ) );
			$desc_bt     = self::esc_bt( self::ts( $item, 'description' ) );
			$has_desc    = self::truthy( self::g( $item, 'description' ) );
			$label_tpl   = $has_label ? 'label: __(`' . $label_bt . '`),' : '';
			$help_tpl    = $has_desc ? 'help: `' . $desc_bt . '`,' : '';
			$help_i18n   = $has_desc ? 'help: __(`' . $desc_bt . '`),' : '';
			$inline      = self::truthy( self::g( $item, 'lableBlock' ) ) ? 'inlineblock:false,' : '';
			$default_php = self::php_sq( self::rv( self::g( $item, 'defaultValue' ) ) );
			$has_sel     = self::truthy( self::g( $item, 'selectors' ) ) || self::truthy( self::g( $item, 'selector_value' ) );
			$sel_php     = self::php_sq( self::ts( $item, 'selectors' ) );
			$selv_php    = self::php_sq( self::ts( $item, 'selector_value' ) );

			if ( 'text' === $kind || 'textarea' === $kind ) {
				$placeholder = self::truthy( self::g( $item, 'placeHolder' ) ) ? 'placeholder:`' . self::esc_bt( self::js_str( $item['placeHolder'] ) ) . '`,' : '';
				$js          = self::t( '{{@0@}} React.createElement(TextControl, {
                {{@1@}}
                value: {{@2@}},
                {{@3@}}
                {{@4@}}
                {{@5@}}
                onChange: (value) => {setAttributes({ {{@2@}} : value }) },
            }),
', array( $cond, $label_tpl, $n, $placeholder, $help_tpl, $inline ) );
				$php         = self::t( '\'{{@0@}}\' => array(
            \'type\' => \'string\',
            \'default\' => \'{{@1@}}\'
        ),
', array( $n, $default_php ) );
			} elseif ( 'number' === $kind ) {
				$ns   = self::g( $item, 'number_setting' );
				$ns   = is_array( $ns ) ? $ns : array();
				$min  = self::truthy( self::g( $ns, 'min' ) ) ? $ns['min'] : 0;
				$max  = self::truthy( self::g( $ns, 'max' ) ) ? $ns['max'] : 100;
				$step = self::truthy( self::g( $ns, 'step' ) ) ? $ns['step'] : 1;
				$pmin = self::js_parse_float( $min );
				$pmax = self::js_parse_float( $max );
				$js   = self::t(
					'{{@0@}} React.createElement(__experimentalNumberControl, {
            {{@1@}}
            value: {{@2@}},
            {{@3@}}
            {{@4@}}
            {{@5@}}
            \'min\':{{@6@}},
            \'max\':{{@7@}},
            {{@8@}}
            {{@9@}}
            onChange: (value) => {setAttributes({ {{@10@}}: value })},
            // A typed value is not limited by min/max, so bring it back into range when the field loses focus.
            onBlur: () => { const n = parseFloat({{@10@}}); const lo = {{@11@}}; const hi = {{@12@}}; if (isNaN(n)) { return; } const c = Math.min(isNaN(hi) ? n : hi, Math.max(isNaN(lo) ? n : lo, n)); if (c !== n) { setAttributes({ {{@10@}}: String(c) }); } },
        }),
',
					array(
						$cond,
						$label_tpl,
						$n,
						self::truthy( self::g( $item, 'defaultValue' ) ) ? 'defaultValue: "' . self::esc_dq( self::js_str( $item['defaultValue'] ) ) . '",' : '',
						$help_tpl,
						$inline,
						self::number_bound( $min ),
						self::number_bound( $max ),
						self::truthy( self::g( $item, 'shiftStepCount' ) ) ? 'shiftStep: "' . self::esc_dq( self::js_str( $item['shiftStepCount'] ) ) . '",' : '',
						self::truthy( self::g( $ns, 'step' ) ) ? 'step: "' . self::esc_dq( self::js_str( $step ) ) . '",' : '',
						$n,
						null === $pmin ? 'NaN' : self::js_num( $pmin ),
						null === $pmax ? 'NaN' : self::js_num( $pmax ),
					)
				);
				$php  = self::t( '\'{{@0@}}\' => array(
            \'type\' => \'string\',
            \'default\' => \'{{@1@}}\'
        ),
', array( $n, $default_php ) );
			} elseif ( 'datetime' === $kind ) {
				$js  = self::t(
					'{{@0@}} React.createElement(DateTimePicker, {
                {{@1@}}
                {{@2@}}
                {{@3@}}
                {{@4@}}
                currentDate: {{@5@}},
                {{@6@}}
                onChange: (value) => {setAttributes({ {{@7@}}: value })},
            
            }),
',
					array(
						$cond,
						$label_tpl,
						$help_tpl,
						$inline,
						self::truthy( self::g( $item, 'defaultValue' ) ) ? 'defaultValue: new Date("' . self::esc_dq( self::js_str( $item['defaultValue'] ) ) . '"),' : '',
						$n,
						self::truthy( self::g( $item, 'is12Hour' ) ) ? 'is12Hour: ' . self::js_literal( $item['is12Hour'] ) . ',' : '',
						$n,
					)
				);
				$php = self::t( '\'{{@0@}}\' => array(
            \'type\' => \'string\',
            \'default\' => \'{{@1@}}\'
        ),
', array( $n, $default_php ) );
			} elseif ( 'color' === $kind ) {
				$control_class = self::g( $item, 'controlClass' );
				$popover       = self::t(
					'React.createElement(\'div\', { style: { padding: \'12px\', minWidth: \'240px\' } },
            React.createElement(ColorPalette, {
                colors: wp.data.select(\'core/block-editor\').getSettings().colors || [],
                value: {{@0@}},
                {{@1@}}
                {{@2@}}
                {{@3@}}
                {{@4@}}
                onChange: (value) => setAttributes({ {{@5@}}: value })
            })
        )',
					array(
						'' !== $n ? $n : 'undefined',
						$inline,
						self::truthy( self::g( $item, 'defaultValue' ) ) ? 'defaultValue:"' . self::esc_dq( self::js_str( $item['defaultValue'] ) ) . '",' : '',
						self::truthy( self::g( $item, 'alpha' ) ) ? 'enableAlpha:' . self::js_literal( $item['alpha'] ) . ',' : '',
						self::truthy( $control_class ) ? "className:'" . self::esc_sq( self::js_str( $control_class ) ) . "'," : '',
						$n,
					)
				);
				$color_ctrl    = self::t( 'React.createElement(Dropdown, {
            contentClassName: \'wdkit-color-popover\',
            position: \'bottom left\',
            renderToggle: ({ isOpen, onToggle }) => 
                React.createElement(Button, {
                    onClick: onToggle,
                    \'aria-expanded\': isOpen,
                    style: {
                        background: {{@0@}} || \'transparent\',
                        border: \'1px solid #ddd\',
                        borderRadius: \'4px\',
                        width: \'32px\',
                        height: \'32px\',
                        padding: \'0\',
                        minWidth: \'32px\'
                    },
                    className: \'wdkit-color-swatch\'
                }),
            renderContent: () => {{@1@}}
        })', array( '' !== $n ? $n : 'undefined', $popover ) );
				if ( $has_label ) {
					$cls = 'wdkit-color-control-inline' . ( self::truthy( $control_class ) ? ' ' . self::js_str( $control_class ) : '' );
					$js  = self::t( '{{@0@}} React.createElement(BaseControl, {
                {{@1@}}
                {{@2@}}
                className: \'{{@3@}}\',
            }, {{@4@}}), 
', array( $cond, 'label: __(`' . $label_bt . '`),', $help_i18n, self::esc_sq( $cls ), $color_ctrl ) );
				} else {
					$js = self::t( '{{@0@}} {{@1@}}, 
', array( $cond, $color_ctrl ) );
				}
				$php = self::t( '\'{{@0@}}\' => array(
            \'type\' => \'string\',
            \'default\' => \'{{@1@}}\',
            {{@2@}}
        ), 
', array( $n, $default_php, $has_sel ? self::t( '\'style\' => array(
                (object) array(
                    \'selector\' => \'{{@0@}}{{{@1@}}:{{{{@2@}}}};}\',
                ),
            ),', array( $sel_php, $selv_php, $n ) ) : '' ) );
			} elseif ( 'switcher' === $kind ) {
				$dv  = self::g( $item, 'defaultValue' );
				$on  = ( true === $dv || 'true' === $dv || 'yes' === $dv || '1' === $dv || 1 === $dv || 1.0 === $dv ) ? 'true' : 'false';
				$js  = self::t( '{{@0@}} React.createElement(ToggleControl, {
            {{@1@}}
            {{@2@}}
            checked: !!{{@3@}},
            onChange: (value) => {setAttributes({ {{@4@}}: value })},
        }), 
', array( $cond, $label_tpl, $help_tpl, $n, $n ) );
				$php = self::t( '\'{{@0@}}\' => array(
        \'type\' => \'boolean\',
        \'default\' => {{@1@}},
        {{@2@}}
        ), 
', array( $n, $on, $has_sel ? self::t( '\'style\' => array(
                (object) array(
                    \'selector\' => \'{{@0@}}{{{@1@}}:{{{{@2@}}}};}\',
                ),
            ),', array( $sel_php, $selv_php, $n ) ) : '' ) );
			} elseif ( 'select' === $kind ) {
				$options = '';
				$opts    = self::g( $item, 'options' );
				if ( self::js_len( $opts ) > 0 && is_array( $opts ) ) {
					$options = '[';
					foreach ( $opts as $opt ) {
						$options .= "{ label: __('" . self::esc_sq( self::ts( $opt, 'lable' ) ) . "'), value: '" . self::esc_sq( self::ts( $opt, 'value' ) ) . "' },";
					}
					$options .= ']';
				}
				$sdv = self::g( $item, 'select_defaultValue' );
				$js  = self::t( '{{@0@}} React.createElement(SelectControl, {
                {{@1@}}
                options:{{@2@}},
                {{@3@}}
                {{@4@}}
                value: {{@5@}},
                onChange: (value) => {setAttributes({ {{@5@}}: value })},
            }),
', array( $cond, $label_tpl, $options, $help_tpl, $inline, $n ) );
				$php = self::t( '\'{{@0@}}\' => array(
            \'type\' => \'string\',
            \'default\' => \'{{@1@}}\'
        ),
', array( $n, self::php_sq( self::rv( is_array( $sdv ) && isset( $sdv[0] ) ? $sdv[0] : null ) ) ) );
			} elseif ( 'choose' === $kind ) {
				$options = '[]';
				$opts    = self::g( $item, 'align_option' );
				if ( is_array( $opts ) && count( $opts ) > 0 ) {
					$options = '[';
					foreach ( $opts as $opt ) {
						$options .= "{ label: __('" . self::esc_sq( self::or_empty( $opt, 'align_lable' ) ) . "'), value: '" . self::esc_sq( self::or_empty( $opt, 'align_value' ) ) . "', icon: '" . self::esc_sq( self::or_empty( $opt, 'align_icon' ) ) . "' },";
					}
					$options .= ']';
				}
				$js  = self::t( '{{@0@}} React.createElement(BaseControl, {
            {{@1@}}
            {{@2@}}
            className: \'wdkit-choose-tabs\'
            }, React.createElement(ButtonGroup, { style: { flexWrap: \'wrap\', gap: \'4px\' } },
            ({{@3@}}).map(function(opt) {
                var iconMap = { \'eicon-text-align-left\': \'editor-alignleft\', \'eicon-text-align-right\': \'editor-alignright\', \'eicon-text-align-center\': \'editor-aligncenter\', \'eicon-text-align-justify\': \'editor-alignjustify\', \'eicon-arrow-up\': \'arrow-up-alt\', \'eicon-arrow-down\': \'arrow-down-alt\', \'eicon-arrow-right\': \'arrow-right-alt\', \'eicon-arrow-left\': \'arrow-left-alt\' };
                var dashicon = iconMap[opt.icon] || (opt.icon && opt.icon.indexOf(\'eicon-\') === 0 ? opt.icon.replace(\'eicon-\', \'\') : \'\');
                var content = dashicon ? React.createElement(\'span\', { className: \'dashicons dashicons-\' + dashicon, style: { width: \'20px\', height: \'20px\', fontSize: \'20px\' }, \'aria-hidden\': \'true\' }) : opt.label;
                return React.createElement(Button, {
                    key: opt.value,
                    isPrimary: {{@4@}} === opt.value,
                    isSecondary: {{@4@}} !== opt.value,
                    onClick: function() { setAttributes({ {{@4@}}: opt.value }); },
                    title: opt.label,
                    \'aria-label\': opt.label
                }, content);
            })
            )),
', array( $cond, $label_tpl, $help_i18n, $options, $n ) );
				$php = self::t(
					'\'{{@0@}}\' => array(
            \'type\' => \'string\',
            \'default\' => \'{{@1@}}\',
            {{@2@}}
        ),
',
					array(
						$n,
						self::php_sq( self::or_empty( $item, 'align_defaultValue' ) ),
						$has_sel ? self::t( '\'style\' => array(
                (object) array(
                    \'selector\' => \'{{PLUS_WRAP}} {{@0@}}{ {{@1@}}: {{{{@2@}}}}; }\',
                ),
            ),', array( self::php_sq( self::or_empty( $item, 'selectors' ) ), self::php_sq( self::or_empty( $item, 'selector_value' ) ), $n ) ) : '',
					)
				);
			} elseif ( 'border' === $kind ) {
				$colors = self::g( $item, 'colors' );
				$js     = self::t(
					'{{@0@}} React.createElement(BaseControl, {
            {{@1@}}
            className: \'components-base-control\'
            }, React.createElement(BorderBoxControl, {
            value: {{@2@}} || {
                top: { color: \'\', style: \'\', width: \'\' },
                right: { color: \'\', style: \'\', width: \'\' },
                bottom: { color: \'\', style: \'\', width: \'\' },
                left: { color: \'\', style: \'\', width: \'\' }
            },
            {{@3@}}
            
            onChange: (newBorders) => {
                // A width/colour with no style draws nothing (border-style defaults to none), so fall back to solid.
                const withStyle = (b) => (b && (b.width || b.color) && !b.style) ? { ...b, style: \'solid\' } : b;
                const isSplit = newBorders && typeof newBorders === \'object\' && (\'top\' in newBorders || \'right\' in newBorders || \'bottom\' in newBorders || \'left\' in newBorders);
                setAttributes({ 
                    {{@4@}}: isSplit ? { ...newBorders, top: withStyle(newBorders.top), right: withStyle(newBorders.right), bottom: withStyle(newBorders.bottom), left: withStyle(newBorders.left) } : withStyle(newBorders)
                });
            },
        
            })), 
',
					array(
						$cond,
						self::truthy( $lable ) ? 'label: __(`' . $label_bt . '`),' : '',
						$n,
						self::truthy( $colors ) ? 'colors:' . self::js_json( $colors ) . ',' : '',
						$n,
					)
				);
				$php    = self::t( '\'{{@0@}}\' => array(
            \'type\' => \'object\',
            \'default\' =>(object) array(
                \'top\' =>(object) array(
                    \'color\' => \'\',
                    \'style\' => \'\',
                    \'width\' => \'\',
                ),
                \'right\' =>(object) array(
                    \'color\' => \'\',
                    \'style\' => \'\',
                    \'width\' => \'\',
                ),
                \'bottom\' =>(object) array(
                    \'color\' => \'\',
                    \'style\' => \'\',
                    \'width\' => \'\',
                ),
                \'left\' =>(object) array(
                    \'color\' => \'\',
                    \'style\' => \'\',
                    \'width\' => \'\',
                ),
            ),
            {{@1@}}

        ), 
', array( $n, self::truthy( self::g( $item, 'selector' ) ) ? self::t( '\'style\' => array(
                (object) array(
                    \'selector\' => \'{{@0@}}\',
                ),
            ),', array( self::php_sq( self::js_str( $item['selector'] ) ) ) ) : '' ) );
			} elseif ( 'boxshadow' === $kind ) {
				$js  = self::t( '{{@0@}} React.createElement(BaseControl, {
            {{@1@}}
            help: __(\'Pick a shadow color to show the shadow.\'),
            className: \'wdkit-boxshadow-control\'
            }, React.createElement(Fragment, null,
                React.createElement(ToggleControl, {
                    label: __(\'Inset\'),
                    checked: {{@2@}}?.inset ?? false,
                    onChange: (value) => setAttributes({ {{@2@}}: { ...{{@2@}}, inset: !!value } })
                }),
                React.createElement(RangeControl, {
                    label: __(\'Horizontal\'),
                    value: {{@2@}}?.horizontal ?? 0,
                    onChange: (value) => setAttributes({ {{@2@}}: { ...{{@2@}}, horizontal: value ?? 0 } }),
                    min: -100,
                    max: 100
                }),
                React.createElement(RangeControl, {
                    label: __(\'Vertical\'),
                    value: {{@2@}}?.vertical ?? 0,
                    onChange: (value) => setAttributes({ {{@2@}}: { ...{{@2@}}, vertical: value ?? 0 } }),
                    min: -100,
                    max: 100
                }),
                React.createElement(RangeControl, {
                    label: __(\'Blur\'),
                    value: {{@2@}}?.blur ?? 0,
                    onChange: (value) => setAttributes({ {{@2@}}: { ...{{@2@}}, blur: value ?? 0 } }),
                    min: 0,
                    max: 100
                }),
                React.createElement(RangeControl, {
                    label: __(\'Spread\'),
                    value: {{@2@}}?.spread ?? 0,
                    onChange: (value) => setAttributes({ {{@2@}}: { ...{{@2@}}, spread: value ?? 0 } }),
                    min: -100,
                    max: 100
                }),
                React.createElement(\'div\', { style: { marginTop: \'8px\' } },
                    React.createElement(Dropdown, {
                        contentClassName: \'wdkit-color-popover\',
                        position: \'bottom left\',
                        renderToggle: ({ isOpen, onToggle }) => React.createElement(Button, { onClick: onToggle, isSmall: true, style: { marginTop: \'8px\' } }, __(\'Shadow color\')),
                        renderContent: () => React.createElement(\'div\', { style: { padding: \'12px\', minWidth: \'200px\' } }, React.createElement(ColorPalette, { enableAlpha: true, value: {{@2@}}?.color ?? \'\', onChange: (value) => setAttributes({ {{@2@}}: { ...{{@2@}}, color: value || \'\' } }) }))
                    })
                )
            )), 
', array( $cond, self::truthy( $lable ) ? 'label: __(`' . $label_bt . '`),' : '', $n ) );
				$sel = self::truthy( self::g( $item, 'selector' ) ) ? $item['selector'] : ( self::truthy( self::g( $item, 'selectors' ) ) ? $item['selectors'] : ' ' );
				$php = self::t(
					'\'{{@0@}}\' => array(
            \'type\' => \'object\',
            \'default\' => (object) array(
                \'openShadow\' => 0,
                \'inset\' => false,
                \'horizontal\' => 0,
                \'vertical\' => 4,
                \'blur\' => 8,
                \'spread\' => 0,
                \'color\' => \'\',
            ),
            {{@1@}}
        ), 
',
					array(
						$n,
						( self::truthy( self::g( $item, 'selectors' ) ) || self::truthy( self::g( $item, 'selector' ) ) ) ? self::t( '\'style\' => array(
                (object) array(
                    \'selector\' => \'{{@0@}}\',
                ),
            ),', array( self::php_sq( self::js_str( $sel ) ) ) ) : '',
					)
				);
			} elseif ( 'background' === $kind ) {
				$js  = self::t( '{{@0@}} React.createElement(Fragment, null,
                React.createElement(BaseControl, { label: {{@1@}}, className: \'wdkit-background-control\' },
                    React.createElement(SelectControl, {
                        label: __(\'Background type\'),
                        value: {{@2@}}?.type ?? \'color\',
                        options: [
                            { label: __(\'Color\'), value: \'color\' },
                            { label: __(\'Gradient\'), value: \'gradient\' },
                            { label: __(\'Image\'), value: \'image\' }
                        ],
                        onChange: (value) => setAttributes({ {{@2@}}: { ...{{@2@}}, type: value || \'color\' } })
                    }),
                    {{@2@}}?.type === \'color\' && React.createElement(Fragment, null,
                        React.createElement(\'div\', { style: { marginTop: \'8px\' } },
                            React.createElement(ColorPalette, {
                                colors: wp.data.select(\'core/block-editor\').getSettings().colors || [],
                                value: {{@2@}}?.color ?? \'\',
                                onChange: (value) => setAttributes({ {{@2@}}: { ...{{@2@}}, color: value || \'\' } })
                            }),
                            React.createElement(Dropdown, {
                                contentClassName: \'wdkit-color-popover\',
                                position: \'bottom left\',
                                renderToggle: ({ isOpen, onToggle }) => React.createElement(Button, { onClick: onToggle, isSmall: true, style: { marginTop: \'8px\' } }, __(\'Custom color\')),
                                renderContent: () => React.createElement(\'div\', { style: { padding: \'12px\', minWidth: \'200px\' } }, React.createElement(ColorPalette, { enableAlpha: true, value: {{@2@}}?.color ?? \'\', onChange: (value) => setAttributes({ {{@2@}}: { ...{{@2@}}, color: value || \'\' } }) }))
                            })
                        )
                    ),
                    {{@2@}}?.type === \'gradient\' && React.createElement(\'div\', { style: { marginTop: \'8px\' } },
                        (typeof GradientPicker !== \'undefined\' ? React.createElement(GradientPicker, {
                            key: ({{@2@}}?.gradient && {{@2@}}.gradient !== \'\') ? \'g-has\' : \'g-empty\',
                            value: (() => { const g = {{@2@}}?.gradient; if (!g || typeof g !== \'string\' || g.trim() === \'\') return null; if (!/^(linear|radial)-gradient\\s*\\(/.test(g)) return null; return g; })(),
                            onChange: (value) => setAttributes({ {{@2@}}: { ...{{@2@}}, gradient: value != null && value !== \'\' ? value : \'\' } }),
                            gradients: wp.data.select(\'core/block-editor\')?.getSettings()?.gradients || [],
                            disableCustomGradients: false,
                            clearable: true,
                            __experimentalIsRenderedInSidebar: true
                        }) : typeof __experimentalGradientPicker !== \'undefined\' ? React.createElement(__experimentalGradientPicker, {
                            key: ({{@2@}}?.gradient && {{@2@}}.gradient !== \'\') ? \'g-has\' : \'g-empty\',
                            __nextHasNoMargin: true,
                            value: (() => { const g = {{@2@}}?.gradient; if (!g || typeof g !== \'string\' || g.trim() === \'\') return null; if (!/^(linear|radial)-gradient\\s*\\(/.test(g)) return null; return g; })(),
                            onChange: (value) => setAttributes({ {{@2@}}: { ...{{@2@}}, gradient: value != null && value !== \'\' ? value : \'\' } }),
                            gradients: wp.data.select(\'core/block-editor\').getSettings().gradients || [],
                            disableCustomGradients: false,
                            clearable: true
                        }) : React.createElement(SelectControl, {
                            label: __(\'Gradient\'),
                            value: {{@2@}}?.gradient ?? \'\',
                            options: (() => { const g = wp.data.select(\'core/block-editor\')?.getSettings()?.gradients || []; return [{ label: __(\'None\'), value: \'\' }].concat((Array.isArray(g) ? g : (g.default || []).concat(g.theme || [])).map(x => ({ label: x.name || x.slug || \'\', value: x.gradient || x.slug || \'\' })).filter(o => o.value)); })(),
                            onChange: (value) => setAttributes({ {{@2@}}: { ...{{@2@}}, gradient: value || \'\' } })
                        }))
                    ),
                    {{@2@}}?.type === \'image\' && React.createElement(Fragment, null,
                        React.createElement(MediaUploadCheck, null,
                            React.createElement(MediaUpload, {
                                onSelect: (media) => setAttributes({ {{@2@}}: { ...{{@2@}}, image: { id: media.id, url: media.url || media.sizes?.full?.url || \'\' } } }),
                                allowedTypes: [\'image\'],
                                value: {{@2@}}?.image?.id,
                                render: ({ open }) => React.createElement(Button, { onClick: open, isSecondary: true, style: { marginTop: \'8px\' } }, {{@2@}}?.image?.url ? __(\'Replace image\') : __(\'Select image\'))
                            })
                        ),
                        {{@2@}}?.image?.url && React.createElement(\'div\', { style: { marginTop: \'8px\', marginBottom: \'8px\' } },
                            React.createElement(\'img\', {
                                src: {{@2@}}.image.url,
                                alt: __(\'Background preview\'),
                                style: { width: \'100%\', maxHeight: \'120px\', objectFit: \'contain\', borderRadius: \'4px\', border: \'1px solid #ddd\', display: \'block\' }
                            })
                        ),
                        {{@2@}}?.image?.url && React.createElement(\'div\', { style: { marginTop: \'8px\' } },
                            React.createElement(SelectControl, { label: __(\'Background size\'), value: {{@2@}}?.imageSize ?? \'cover\', options: [{ label: __(\'Cover\'), value: \'cover\' }, { label: __(\'Contain\'), value: \'contain\' }, { label: __(\'Auto\'), value: \'auto\' }, { label: __(\'Custom\'), value: \'custom\' }], onChange: (value) => setAttributes({ {{@2@}}: { ...{{@2@}}, imageSize: value || \'cover\' } }) }),
                            React.createElement(SelectControl, { label: __(\'Background repeat\'), value: {{@2@}}?.imageRepeat ?? \'no-repeat\', options: [{ label: __(\'No repeat\'), value: \'no-repeat\' }, { label: __(\'Repeat\'), value: \'repeat\' }, { label: __(\'Repeat X\'), value: \'repeat-x\' }, { label: __(\'Repeat Y\'), value: \'repeat-y\' }], onChange: (value) => setAttributes({ {{@2@}}: { ...{{@2@}}, imageRepeat: value || \'no-repeat\' } }) }),
                            React.createElement(SelectControl, { label: __(\'Background position\'), value: {{@2@}}?.imagePosition ?? \'center center\', options: [{ label: __(\'Center center\'), value: \'center center\' }, { label: __(\'Center left\'), value: \'center left\' }, { label: __(\'Center right\'), value: \'center right\' }, { label: __(\'Top center\'), value: \'top center\' }, { label: __(\'Top left\'), value: \'top left\' }, { label: __(\'Top right\'), value: \'top right\' }, { label: __(\'Bottom center\'), value: \'bottom center\' }, { label: __(\'Bottom left\'), value: \'bottom left\' }, { label: __(\'Bottom right\'), value: \'bottom right\' }], onChange: (value) => setAttributes({ {{@2@}}: { ...{{@2@}}, imagePosition: value || \'center center\' } }) }),
                            React.createElement(SelectControl, { label: __(\'Background attachment\'), value: {{@2@}}?.imageAttachment ?? \'scroll\', options: [{ label: __(\'Scroll\'), value: \'scroll\' }, { label: __(\'Fixed\'), value: \'fixed\' }], onChange: (value) => setAttributes({ {{@2@}}: { ...{{@2@}}, imageAttachment: value || \'scroll\' } }) })
                        )
                    )
                )
            ), 
', array( $cond, self::truthy( $lable ) ? '__(`' . $label_bt . '`)' : '__("Background")', $n ) );
				$php = self::t( '\'{{@0@}}\' => array(
            \'type\' => \'object\',
            \'default\' => array(
                \'type\' => \'color\',
                \'color\' => \'\',
                \'gradient\' => \'\',
                \'image\' => array( \'id\' => 0, \'url\' => \'\' ),
                \'imageSize\' => \'cover\',
                \'imageRepeat\' => \'no-repeat\',
                \'imagePosition\' => \'center center\',
                \'imageAttachment\' => \'scroll\',
            ),
            {{@1@}}
        ), 
', array( $n, self::truthy( self::g( $item, 'selector' ) ) ? self::t( '\'style\' => array(
                (object) array(
                    \'selector\' => \'{{@0@}}\',
                ),
            ),', array( self::php_sq( self::js_str( $item['selector'] ) ) ) ) : '' ) );
			} elseif ( 'heading' === $kind ) {
				$js  = self::t( '{{@0@}} React.createElement(__experimentalHeading, {
            {{@1@}}
            value: {{@2@}},
             {{@3@}}
            {{@4@}}
            onChange: (value) => setAttributes({ {{@5@}}: value }),
            }), 
', array( $cond, $label_tpl, $n, self::truthy( $lable ) ? 'children:__(`' . $label_bt . '`),' : '', $inline, $n ) );
				$php = self::t( '\'{{@0@}}\' => array(
            \'type\' => \'string\',
            \'default\' => \'{{@1@}}\',
        ), 
', array( $n, $default_php ) );
			} elseif ( 'divider' === $kind ) {
				$js  = self::t( '{{@0@}} React.createElement(__experimentalDivider, {
            {{@1@}}
            value: {{@2@}},
            }), 
', array( $cond, $label_tpl, $n ) );
				$php = self::t( '\'{{@0@}}\' => array(
            \'type\' => \'string\',
            \'default\' => \'{{@1@}}\',
            {{@2@}}
        ), 
', array( $n, $default_php, $has_sel ? self::t( '\'style\' => array(
                (object) array(
                    \'selector\' => \'{{@0@}}{{{@1@}}:{{{{@2@}}}};}\',
                ),
            ),', array( $sel_php, $selv_php, $n ) ) : '' ) );
			} elseif ( 'slider' === $kind ) {
				list( $js, $php ) = $this->component_slider( $item, $n, $cond, $has_label, $label_bt, $has_desc, $desc_bt, $has_sel );
			} elseif ( 'typography' === $kind ) {
				$v   = function ( $key ) use ( $n ) {
					return $n . '?._visible?.' . $key . ' !== false';
				};
				$js  = self::t(
					'{{@0@}} React.createElement(Fragment, null,
                React.createElement(\'div\', { key: \'typo-section\', className: \'wdkit-typography-section\', style: { marginBottom: \'16px\' } },
                    React.createElement(\'div\', { style: { display: \'flex\', justifyContent: \'space-between\', alignItems: \'center\', marginBottom: \'12px\' } },
                        React.createElement(\'strong\', { style: { fontSize: \'12px\' } }, {{@1@}}),
                        React.createElement(Dropdown, {
                            position: \'bottom left\',
                            renderToggle: ({ isOpen, onToggle }) => React.createElement(Button, { \'aria-label\': __(\'Typography options\'), \'aria-expanded\': isOpen, onClick: onToggle, isSmall: true }, React.createElement(\'svg\', { width: \'24\', height: \'24\', viewBox: \'0 0 24 24\', fill: \'currentColor\' }, React.createElement(\'path\', { d: \'M12 8c1.1 0 2-.9 2-2s-.9-2-2-2-2 .9-2 2 .9 2 2 2zm0 2c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2zm0 6c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2z\' }))),
                            renderContent: () => React.createElement(\'div\', { className: \'wdkit-typography-options\', style: { padding: \'12px 16px\', minWidth: \'220px\' } },
                                React.createElement(\'div\', { style: { fontWeight: 600, marginBottom: \'8px\', textTransform: \'uppercase\', fontSize: \'11px\' } }, __(\'Typography\')),
                                React.createElement(CheckboxControl, { label: __(\'Size\'), checked: {{@2@}}, onChange: (checked) => setAttributes({ {{@3@}}: { ...{{@3@}}, _visible: { ...({{@3@}}?._visible || {}), size: checked !== false } } }) }),
                                React.createElement(CheckboxControl, { label: __(\'Appearance\'), checked: {{@4@}}, onChange: (checked) => setAttributes({ {{@3@}}: { ...{{@3@}}, _visible: { ...({{@3@}}?._visible || {}), appearance: checked !== false } } }) }),
                                React.createElement(CheckboxControl, { label: __(\'Line height\'), checked: {{@5@}}, onChange: (checked) => setAttributes({ {{@3@}}: { ...{{@3@}}, _visible: { ...({{@3@}}?._visible || {}), lineHeight: checked !== false } } }) }),
                                React.createElement(CheckboxControl, { label: __(\'Letter spacing\'), checked: {{@6@}}, onChange: (checked) => setAttributes({ {{@3@}}: { ...{{@3@}}, _visible: { ...({{@3@}}?._visible || {}), letterSpacing: checked !== false } } }) }),
                                React.createElement(CheckboxControl, { label: __(\'Decoration\'), checked: {{@7@}}, onChange: (checked) => setAttributes({ {{@3@}}: { ...{{@3@}}, _visible: { ...({{@3@}}?._visible || {}), decoration: checked !== false } } }) }),
                                React.createElement(CheckboxControl, { label: __(\'Letter case\'), checked: {{@8@}}, onChange: (checked) => setAttributes({ {{@3@}}: { ...{{@3@}}, _visible: { ...({{@3@}}?._visible || {}), letterCase: checked !== false } } }) }),
                                React.createElement(CheckboxControl, { label: __(\'Drop cap\'), checked: {{@9@}}, onChange: (checked) => setAttributes({ {{@3@}}: { ...{{@3@}}, _visible: { ...({{@3@}}?._visible || {}), dropCap: checked === true } } }) }),
                                React.createElement(\'button\', { type: \'button\', className: \'components-button is-link\', style: { marginTop: \'8px\', padding: 0 }, onClick: () => setAttributes({ {{@3@}}: { ...{{@3@}}, _visible: { size: true, appearance: true, lineHeight: true, letterSpacing: true, decoration: true, letterCase: true, dropCap: false } } }) }, __(\'Reset all\'))
                            )
                        })
                    ),
                    {{@2@}} && (typeof FontSizePicker !== \'undefined\' ? React.createElement(FontSizePicker, {
                    fontSizes: wp.data.select(\'core/block-editor\')?.getSettings()?.fontSizes || [],
                    value: ({{@3@}} && (typeof {{@3@}}.fontSize === \'string\' || typeof {{@3@}}.fontSize === \'number\' ? {{@3@}}.fontSize : {{@3@}}.fontSize?.slug)) ?? undefined,
                    onChange: (value) => setAttributes({ {{@3@}}: { ...{{@3@}}, fontSize: value } }),
                    withSlider: true,
                }) : React.createElement(SelectControl, { label: __(\'Font Size\'), value: ({{@3@}} && ({{@3@}}.fontSize !== undefined ? {{@3@}}.fontSize : {{@3@}}.fontSize?.slug)) || \'\', options: (() => { const s = wp.data.select(\'core/block-editor\')?.getSettings()?.fontSizes || []; return [{ label: __(\'Default\'), value: \'\' }].concat(s.map(x => ({ label: x.name || x.slug, value: x.slug || String(x.size) }))); })(), onChange: (value) => setAttributes({ {{@3@}}: { ...{{@3@}}, fontSize: value } }) })),
                {{@4@}} && React.createElement(SelectControl, { label: __(\'Appearance\'), value: {{@3@}}?.fontStyle || \'\', options: [{ label: __(\'Default\'), value: \'\' }, { label: __(\'Normal\'), value: \'normal\' }, { label: __(\'Italic\'), value: \'italic\' }, { label: __(\'Oblique\'), value: \'oblique\' }], onChange: (value) => setAttributes({ {{@3@}}: { ...{{@3@}}, fontStyle: value } }) }),
                {{@4@}} && React.createElement(SelectControl, { label: __(\'Font weight\'), value: {{@3@}}?.fontWeight ?? \'\', options: [{ label: __(\'Default\'), value: \'\' }, { label: __(\'Thin (100)\'), value: \'100\' }, { label: __(\'Extra Light (200)\'), value: \'200\' }, { label: __(\'Light (300)\'), value: \'300\' }, { label: __(\'Regular (400)\'), value: \'400\' }, { label: __(\'Medium (500)\'), value: \'500\' }, { label: __(\'Semi Bold (600)\'), value: \'600\' }, { label: __(\'Bold (700)\'), value: \'700\' }, { label: __(\'Extra Bold (800)\'), value: \'800\' }, { label: __(\'Black (900)\'), value: \'900\' }], onChange: (value) => setAttributes({ {{@3@}}: { ...{{@3@}}, fontWeight: value } }) }),
                {{@5@}} && React.createElement(TextControl, { type: \'number\', label: __(\'Line Height\'), value: {{@3@}}?.lineHeight ?? \'\', placeholder: \'1.5\', step: \'0.1\', help: __(\'Unitless (e.g. 1.5) or with unit (e.g. 24px)\'), onChange: (value) => setAttributes({ {{@3@}}: { ...{{@3@}}, lineHeight: value || undefined } }) }),
                {{@6@}} && React.createElement(BaseControl, { label: __(\'Letter Spacing\'), id: \'wdkit-letter-spacing-\' + \'{{@3@}}\', className: \'wdkit-letter-spacing-control\' }, React.createElement(\'div\', { style: { display: \'flex\', gap: \'8px\', alignItems: \'center\' }, className: \'wdkit-letter-spacing-field\' }, React.createElement(TextControl, { type: \'number\', value: typeof {{@3@}}?.letterSpacing === \'object\' ? ({{@3@}}.letterSpacing?.value ?? \'\') : ({{@3@}}?.letterSpacing ? String({{@3@}}.letterSpacing).replace(/[a-zA-Z%]+/g, \'\') : \'\'), placeholder: \'0\', min: 0, style: { flex: 1 }, onChange: (val) => { const u = typeof {{@3@}}?.letterSpacing === \'object\' ? ({{@3@}}.letterSpacing?.unit || \'px\') : \'px\'; setAttributes({ {{@3@}}: { ...{{@3@}}, letterSpacing: { value: val, unit: u } } }); } }), React.createElement(SelectControl, { value: typeof {{@3@}}?.letterSpacing === \'object\' ? ({{@3@}}.letterSpacing?.unit || \'px\') : \'px\', options: [{ label: \'px\', value: \'px\' }, { label: \'em\', value: \'em\' }], style: { minWidth: \'70px\' }, onChange: (u) => { const v = typeof {{@3@}}?.letterSpacing === \'object\' ? ({{@3@}}.letterSpacing?.value ?? \'\') : ({{@3@}}?.letterSpacing ? String({{@3@}}.letterSpacing).replace(/[a-zA-Z%]+/g, \'\') : \'\'); setAttributes({ {{@3@}}: { ...{{@3@}}, letterSpacing: { value: v, unit: u } } }); } }))),
                {{@7@}} && React.createElement(SelectControl, { label: __(\'Decoration\'), value: {{@3@}}?.textDecoration || \'\', options: [{ label: __(\'Default\'), value: \'\' }, { label: __(\'None\'), value: \'none\' }, { label: __(\'Underline\'), value: \'underline\' }, { label: __(\'Line Through\'), value: \'line-through\' }, { label: __(\'Overline\'), value: \'overline\' }], onChange: (value) => setAttributes({ {{@3@}}: { ...{{@3@}}, textDecoration: value } }) }),
                {{@8@}} && React.createElement(SelectControl, { label: __(\'Letter case\'), value: {{@3@}}?.textTransform || \'\', options: [{ label: __(\'Default\'), value: \'\' }, { label: __(\'None\'), value: \'none\' }, { label: __(\'Uppercase\'), value: \'uppercase\' }, { label: __(\'Lowercase\'), value: \'lowercase\' }, { label: __(\'Capitalize\'), value: \'capitalize\' }], onChange: (value) => setAttributes({ {{@3@}}: { ...{{@3@}}, textTransform: value } }) }),
                {{@9@}} && React.createElement(SelectControl, { label: __(\'Drop cap\'), value: {{@3@}}?.dropCap ? \'yes\' : \'no\', options: [{ label: __(\'Off\'), value: \'no\' }, { label: __(\'On\'), value: \'yes\' }], onChange: (value) => setAttributes({ {{@3@}}: { ...{{@3@}}, dropCap: value === \'yes\' } }) })
                )
            ), 
',
					array(
						$cond,
						self::truthy( $lable ) ? '__(`' . $label_bt . '`)' : '__("Typography")',
						$v( 'size' ),
						$n,
						$v( 'appearance' ),
						$v( 'lineHeight' ),
						$v( 'letterSpacing' ),
						$v( 'decoration' ),
						$v( 'letterCase' ),
						$v( 'dropCap' ),
					)
				);
				$php = self::t( '\'{{@0@}}\' => array(
            \'type\' => \'object\',
            \'default\' => (object) array(
                \'fontFamily\' => \'\',
                \'fontSize\' => \'\',
                \'lineHeight\' => \'\',
                \'letterSpacing\' => (object) array( \'value\' => \'\', \'unit\' => \'px\' ),
                \'fontWeight\' => \'\',
                \'fontStyle\' => \'\',
                \'textDecoration\' => \'\',
                \'textTransform\' => \'\',
                \'dropCap\' => false,
                \'_visible\' => (object) array( \'size\' => true, \'appearance\' => true, \'lineHeight\' => true, \'letterSpacing\' => true, \'decoration\' => true, \'letterCase\' => true, \'dropCap\' => false ),
            ),
            {{@1@}}
        ), 
', array( $n, self::truthy( self::g( $item, 'selector' ) ) ? self::t( '\'style\' => array(
                (object) array(
                    \'selector\' => \'{{@0@}}\',
                ),
            ),', array( self::php_sq( self::js_str( $item['selector'] ) ) ) ) : '' ) );
			} elseif ( 'dimension' === $kind ) {
				$units = self::g( $item, 'dimension_units' );
				$units = ( is_array( $units ) && count( $units ) ) ? $units : array( 'px', '%', 'em', 'rem' );
				$uopts = array();
				foreach ( $units as $u ) {
					$u       = self::esc_sq( self::js_str( $u ) );
					$uopts[] = "{ label: '" . $u . "', value: '" . $u . "' }";
				}
				$def = self::g( $item, 'dimension_defaultValue' );
				if ( ! self::truthy( $def ) || ! is_array( $def ) ) {
					$def = array(
						'top'      => '',
						'right'    => '',
						'bottom'   => '',
						'left'     => '',
						'unit'     => 'px',
						'isLinked' => true,
					);
				}
				$linked = self::truthy( self::g( $def, 'isLinked' ) );
				$top    = self::nn( $def, 'top' );
				$js     = self::t( '
            React.createElement("div", { key: "dimension-{{@0@}}", className: "wdkit-dimension-section", style: { marginBottom: "16px" } },
                React.createElement("div", { style: { display: "flex", justifyContent: "space-between", alignItems: "center", marginBottom: "10px", gap: "8px" } },
                    React.createElement("strong", { style: { fontSize: "12px" } }, {{@1@}}),
                    React.createElement("div", { style: { display: "flex", alignItems: "center", gap: "6px", flexShrink: 0 } },
                        React.createElement(SelectControl, { value: {{@0@}}?.unit ?? "px", options: [{{@2@}}], style: { minWidth: "56px", marginBottom: 0 }, onChange: (v) => setAttributes({ {{@0@}}: { ...{{@0@}}, unit: v } }) }),
                        React.createElement(Button, { icon: {{@0@}}?.isLinked ? "admin-links" : "editor-unlink", label: {{@0@}}?.isLinked ? __(\'Unlink sides\', \'wdesignkit\') : __(\'Link sides\', \'wdesignkit\'), onClick: () => setAttributes({ {{@0@}}: {{@0@}}?.isLinked ? { ...{{@0@}}, isLinked: false } : { ...{{@0@}}, isLinked: true, right: {{@0@}}?.top, bottom: {{@0@}}?.top, left: {{@0@}}?.top } }) })
                    )
                ),
                {{@0@}}?.isLinked
                    ? React.createElement(Fragment, null,
                        React.createElement("div", { className: "wdkit-dimension-row", style: { display: "flex", alignItems: "center", gap: "8px", marginBottom: "8px" } },
                            React.createElement("span", { className: "wdkit-dimension-icon", style: { width: "24px", height: "24px", flexShrink: 0 }, "aria-label": __(\'All sides\', \'wdesignkit\') }, React.createElement("svg", { width: "24", height: "24", viewBox: "0 0 24 24", fill: "none", stroke: "currentColor", strokeWidth: "2" }, React.createElement("rect", { x: "4", y: "4", width: "16", height: "16" }))),
                            React.createElement("div", { style: { flex: 1, minWidth: 0 } },
                                React.createElement(RangeControl, { value: ({{@0@}}?.top !== undefined && {{@0@}}?.top !== \'\') ? Number({{@0@}}?.top) : undefined, min: {{@3@}}, max: {{@4@}}, step: {{@5@}}, allowReset: true, resetFallbackValue: undefined, onChange: (v) => setAttributes({ {{@0@}}: { ...{{@0@}}, top: v, right: v, bottom: v, left: v } }), __nextHasNoMarginBottom: true })
                            )
                        )
                    )
                    : React.createElement(Fragment, null,
                        React.createElement("div", { className: "wdkit-dimension-row", style: { display: "flex", alignItems: "center", gap: "8px", marginBottom: "8px" } },
                            React.createElement("span", { className: "wdkit-dimension-icon", style: { width: "24px", height: "24px", flexShrink: 0 }, "aria-label": __(\'Top\', \'wdesignkit\') }, React.createElement("svg", { width: "24", height: "24", viewBox: "0 0 24 24", fill: "none", stroke: "currentColor", strokeWidth: "2" }, React.createElement("rect", { x: "4", y: "4", width: "16", height: "16", strokeDasharray: "2 2" }), React.createElement("path", { d: "M4 6h16", stroke: "currentColor", strokeWidth: "2.5" }))),
                            React.createElement("div", { style: { flex: 1, minWidth: 0 } },
                                React.createElement(RangeControl, { value: ({{@0@}}?.top !== undefined && {{@0@}}?.top !== \'\') ? Number({{@0@}}?.top) : undefined, min: {{@3@}}, max: {{@4@}}, step: {{@5@}}, allowReset: true, resetFallbackValue: undefined, onChange: (v) => setAttributes({ {{@0@}}: { ...{{@0@}}, top: v } }), __nextHasNoMarginBottom: true })
                            )
                        ),
                        React.createElement("div", { className: "wdkit-dimension-row", style: { display: "flex", alignItems: "center", gap: "8px", marginBottom: "8px" } },
                            React.createElement("span", { className: "wdkit-dimension-icon", style: { width: "24px", height: "24px", flexShrink: 0 }, "aria-label": __(\'Right\', \'wdesignkit\') }, React.createElement("svg", { width: "24", height: "24", viewBox: "0 0 24 24", fill: "none", stroke: "currentColor", strokeWidth: "2" }, React.createElement("rect", { x: "4", y: "4", width: "16", height: "16", strokeDasharray: "2 2" }), React.createElement("path", { d: "M18 4v16", stroke: "currentColor", strokeWidth: "2.5" }))),
                            React.createElement("div", { style: { flex: 1, minWidth: 0 } },
                                React.createElement(RangeControl, { value: ({{@0@}}?.right !== undefined && {{@0@}}?.right !== \'\') ? Number({{@0@}}?.right) : undefined, min: {{@3@}}, max: {{@4@}}, step: {{@5@}}, allowReset: true, resetFallbackValue: undefined, onChange: (v) => setAttributes({ {{@0@}}: { ...{{@0@}}, right: v } }), __nextHasNoMarginBottom: true })
                            )
                        ),
                        React.createElement("div", { className: "wdkit-dimension-row", style: { display: "flex", alignItems: "center", gap: "8px", marginBottom: "8px" } },
                            React.createElement("span", { className: "wdkit-dimension-icon", style: { width: "24px", height: "24px", flexShrink: 0 }, "aria-label": __(\'Bottom\', \'wdesignkit\') }, React.createElement("svg", { width: "24", height: "24", viewBox: "0 0 24 24", fill: "none", stroke: "currentColor", strokeWidth: "2" }, React.createElement("rect", { x: "4", y: "4", width: "16", height: "16", strokeDasharray: "2 2" }), React.createElement("path", { d: "M4 18h16", stroke: "currentColor", strokeWidth: "2.5" }))),
                            React.createElement("div", { style: { flex: 1, minWidth: 0 } },
                                React.createElement(RangeControl, { value: ({{@0@}}?.bottom !== undefined && {{@0@}}?.bottom !== \'\') ? Number({{@0@}}?.bottom) : undefined, min: {{@3@}}, max: {{@4@}}, step: {{@5@}}, allowReset: true, resetFallbackValue: undefined, onChange: (v) => setAttributes({ {{@0@}}: { ...{{@0@}}, bottom: v } }), __nextHasNoMarginBottom: true })
                            )
                        ),
                        React.createElement("div", { className: "wdkit-dimension-row", style: { display: "flex", alignItems: "center", gap: "8px", marginBottom: "8px" } },
                            React.createElement("span", { className: "wdkit-dimension-icon", style: { width: "24px", height: "24px", flexShrink: 0 }, "aria-label": __(\'Left\', \'wdesignkit\') }, React.createElement("svg", { width: "24", height: "24", viewBox: "0 0 24 24", fill: "none", stroke: "currentColor", strokeWidth: "2" }, React.createElement("rect", { x: "4", y: "4", width: "16", height: "16", strokeDasharray: "2 2" }), React.createElement("path", { d: "M6 4v16", stroke: "currentColor", strokeWidth: "2.5" }))),
                            React.createElement("div", { style: { flex: 1, minWidth: 0 } },
                                React.createElement(RangeControl, { value: ({{@0@}}?.left !== undefined && {{@0@}}?.left !== \'\') ? Number({{@0@}}?.left) : undefined, min: {{@3@}}, max: {{@4@}}, step: {{@5@}}, allowReset: true, resetFallbackValue: undefined, onChange: (v) => setAttributes({ {{@0@}}: { ...{{@0@}}, left: v } }), __nextHasNoMarginBottom: true })
                            )
                        )
                    )
            ),
        
', array( $n, self::truthy( $lable ) ? '__(`' . $label_bt . '`)' : '__("Dimension")', implode( ', ', $uopts ), 0, 500, 1 ) );
				$php    = self::t(
					'\'{{@0@}}\' => array(
            \'type\' => \'object\',
            \'default\' => array(
                \'top\' => \'{{@1@}}\',
                \'right\' => \'{{@2@}}\',
                \'bottom\' => \'{{@3@}}\',
                \'left\' => \'{{@4@}}\',
                \'unit\' => \'{{@5@}}\',
                \'isLinked\' => {{@6@}},
            ),
            {{@7@}}
        ),
',
					array(
						$n,
						self::php_sq( $top ),
						self::php_sq( $linked ? $top : self::nn( $def, 'right' ) ),
						self::php_sq( $linked ? $top : self::nn( $def, 'bottom' ) ),
						self::php_sq( $linked ? $top : self::nn( $def, 'left' ) ),
						self::php_sq( self::truthy( self::g( $def, 'unit' ) ) ? self::js_str( $def['unit'] ) : 'px' ),
						true === self::g( $def, 'isLinked' ) ? 'true' : 'false',
						$has_sel ? self::t( '\'style\' => array(
                (object) array(
                    \'selector\' => \'{{@0@}}\',
                ),
            ),', array( self::php_sq( self::truthy( self::g( $item, 'selectors' ) ) ? self::js_str( $item['selectors'] ) : '' ) ) ) : '',
					)
				);
			} elseif ( 'media' === $kind ) {
				$js  = self::t(
					'
          {{@0@}} React.createElement("div", { className: "wdkit-media-control" },
            {{@1@}}
            React.createElement(MediaUploadCheck, null,
              React.createElement(MediaUpload, {
                onSelect: (media) => {
                  {{@2@}}
                },
                allowedTypes: ["image"],
                value: {{@3@}}?.id,
                render: ({ open }) =>
                  React.createElement(Button, {
                    onClick: open,
                    isSecondary: true
                  }, {{@3@}}?.url ? "Replace Image" : "Select Image")
              })
            ),
            {{@3@}}?.url &&
              React.createElement("img", {
                src: {{@3@}}.url,
                style: { maxWidth: "100%", marginTop: "10px" }
              })
          ),
        
',
					array(
						$cond,
						self::truthy( $lable ) ? 'React.createElement("label", null, "' . self::esc_dq( self::js_str( $lable ) ) . "\")\n            ," : '',
						self::t( 'setAttributes({
                        {{@0@}}{{@1@}}: {
                          id: media.id,
                          url: media.url,
                          alt: media.alt
                        }
                      });', array( $n, '' ) ),
						$n,
					)
				);
				$php = self::t( '\'{{@0@}}\' => array(
            \'type\' => \'object\',
            \'default\' => array(
                \'url\' => \'\',
                \'id\' => 0,
            ),
        ),
', array( $n ) );
			} elseif ( 'url' === $kind ) {
				$js  = self::t( '
            {{@0@}}React.createElement("div", { key: "url-section-{{@1@}}", className: "wdkit-url-section", style: { marginBottom: "16px" } },
                React.createElement("div", { style: { display: "flex", justifyContent: "space-between", alignItems: "center", marginBottom: "12px" } },
                    React.createElement("strong", { style: { fontSize: "12px" } }, {{@2@}}),
                    React.createElement(Dropdown, {
                        position: "bottom left",
                        renderToggle: ({ isOpen, onToggle }) => React.createElement(Button, { "aria-label": __(\'Link options\', \'wdesignkit\'), "aria-expanded": isOpen, onClick: onToggle, isSmall: true }, React.createElement("svg", { width: "24", height: "24", viewBox: "0 0 24 24", fill: "currentColor" }, React.createElement("path", { d: "M12 8c1.1 0 2-.9 2-2s-.9-2-2-2-2 .9-2 2 .9 2 2 2zm0 2c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2zm0 6c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2z" }))),
                        renderContent: () => React.createElement("div", { className: "wdkit-url-options", style: { padding: "12px 16px", minWidth: "220px" } },
                            React.createElement("div", { style: { fontWeight: 600, marginBottom: "8px", textTransform: "uppercase", fontSize: "11px" } }, __(\'Link options\', \'wdesignkit\')),
                            React.createElement("div", { style: { display: "flex", flexDirection: "column", gap: "10px" } },
                                React.createElement(ToggleControl, { label: __(\'Open in New Tab\', \'wdesignkit\'), checked: {{@1@}}?.is_external ?? false, onChange: (value) => setAttributes({ {{@1@}}: { ...{{@1@}}, is_external: value } }) }),
                                React.createElement(ToggleControl, { label: __(\'No Follow\', \'wdesignkit\'), checked: {{@1@}}?.nofollow ?? false, onChange: (value) => setAttributes({ {{@1@}}: { ...{{@1@}}, nofollow: value } }) })
                            )
                        )
                    })
                ),
                React.createElement(TextControl, { type: "url", value: {{@1@}}?.url ?? \'\', onChange: (value) => setAttributes({ {{@1@}}: { ...{{@1@}}, url: value || undefined } }) })
            ),
        
', array( '' !== $cond ? $cond . ' ' : '', $n, self::truthy( $lable ) ? '__(`' . $label_bt . '`)' : '__("URL")' ) );
				$php = self::t(
					'\'{{@0@}}\' => array(
            \'type\' => \'object\',
            \'default\' => array(
                \'url\' => \'{{@1@}}\',
                \'is_external\' => {{@2@}},
                \'nofollow\' => {{@3@}},
                \'custom_attributes\' => \'{{@4@}}\',
            ),
        ),
',
					array(
						$n,
						self::php_sq( self::rv( self::g( $item, 'defaultValue' ) ) ),
						true === self::g( $item, 'is_external' ) ? 'true' : 'false',
						true === self::g( $item, 'nofollow' ) ? 'true' : 'false',
						self::php_sq( self::rv( self::g( $item, 'custom_attributes' ) ) ),
					)
				);
			} elseif ( 'iconscontrol' === $kind ) {
				$js  = self::t(
					'{{@0@}} React.createElement(\'div\', { className: \'wdkit-iconscontrol-control\', style: { marginBottom: \'16px\' } },
                {{@1@}}
                React.createElement(\'div\', { style: { display: \'flex\', alignItems: \'center\', gap: \'10px\' } },
                    React.createElement(\'span\', {
                        className: \'wdkit-icon-preview\',
                        style: { display: \'inline-flex\', alignItems: \'center\', justifyContent: \'center\', width: \'36px\', height: \'36px\', minWidth: \'36px\', border: \'1px solid #ddd\', borderRadius: \'4px\', flexShrink: 0, color: \'#1e1e1e\' }
                    }, ({{@2@}} && String({{@2@}}).trim())
                        ? React.createElement(\'i\', { className: {{@2@}}, style: { fontSize: \'20px\' } })
                        : React.createElement(\'span\', { style: { fontSize: \'10px\', color: \'#999\' } }, __(\'Icon\'))
                    ),
                    React.createElement(\'div\', { style: { flex: 1 } },
                        React.createElement(TextControl, {
                            value: {{@2@}} || \'\',
                            placeholder: \'e.g. fas fa-star\',
                            {{@3@}}
                            onChange: (value) => setAttributes({ {{@2@}}: value || \'\' }),
                            __nextHasNoMarginBottom: true
                        })
                    )
                )
            ),
',
					array(
						$cond,
						$has_label ? "React.createElement('span', { className: 'components-base-control__label', style: { display: 'block', marginBottom: '8px' } }, __(`" . $label_bt . '`)),' : '',
						$n,
						$help_tpl,
					)
				);
				$php = self::t( '\'{{@0@}}\' => array(
            \'type\' => \'string\',
            \'default\' => \'{{@1@}}\',
        ),
', array( $n, $default_php ) );
			} elseif ( 'repeater' === $kind ) {
				list( $js, $php ) = $this->component_repeater( $item, $n, $cond, $has_label, $has_desc );
			} elseif ( 'rawhtml' === $kind ) {
				$dv            = self::g( $item, 'defaultValue' );
				$raw_content   = ( null !== $dv && '' !== $dv ) ? $dv : ( self::truthy( $lable ) ? $lable : '' );
				$control_class = self::g( $item, 'controlClass' );
				$js            = self::t(
					'{{@0@}} React.createElement(\'div\', {
                className: \'wdkit-rawhtml-control{{@1@}}\',
                style: { marginBottom: \'24px\' },
            },
                {{@2@}}
                React.createElement(\'div\', {
                    className: \'wdkit-rawhtml-content\',
                    dangerouslySetInnerHTML: { __html: {{@3@}} },
                }){{@4@}}
            ),
',
					array(
						$cond,
						self::truthy( $control_class ) ? ' ' . self::esc_sq( self::js_str( $control_class ) ) : '',
						$has_label ? "React.createElement('span', { className: 'wdkit-rawhtml-label components-base-control__label', style: { display: 'block', marginBottom: '8px' } }, __(`" . $label_bt . '`)),' : '',
						self::js_json( $raw_content ),
						$has_desc ? self::t( ',
                React.createElement(\'p\', { className: \'components-base-control__help\', style: { marginTop: \'8px\' } }, __(`{{@0@}}`))', array( $desc_bt ) ) : '',
					)
				);
				$php           = self::t( '\'{{@0@}}\' => array(
            \'type\' => \'string\',
            \'default\' => \'{{@1@}}\',
        ),
', array( $n, $default_php ) );
			}

			return 'php' === $type ? $php : ( 'js' === $type ? $js : '' );
		}

		/**
		 * Slider control.
		 *
		 * @param array  $item      Control.
		 * @param string $n         Identifier.
		 * @param string $cond      Condition prefix.
		 * @param bool   $has_label Label shown.
		 * @param string $label_bt  Escaped label.
		 * @param bool   $has_desc  Has description.
		 * @param string $desc_bt   Escaped description.
		 * @param bool   $has_sel   Has selectors.
		 * @return string[] js, php.
		 */
		private function component_slider( $item, $n, $cond, $has_label, $label_bt, $has_desc, $desc_bt, $has_sel ) {
			$sdv           = self::g( $item, 'slider_defaultValue' );
			$sdv           = is_array( $sdv ) ? $sdv : array();
			$default_value = ( array_key_exists( 1, $sdv ) && '' !== $sdv[1] ) ? $sdv[1] : '';
			$default_unit  = ( isset( $sdv[0] ) && self::truthy( $sdv[0] ) ) ? self::js_str( $sdv[0] ) : '';

			$min_val   = 0;
			$max_val   = 100;
			$step_val  = 1;
			$available = array();
			$units     = self::g( $item, 'size_units' );
			$checked   = array();
			if ( is_array( $units ) && count( $units ) > 0 ) {
				foreach ( $units as $u ) {
					if ( is_array( $u ) && self::truthy( self::g( $u, 'checked' ) ) ) {
						$available[] = self::g( $u, 'type' );
						$checked[]   = $u;
					}
				}
				$matched = null;
				foreach ( $units as $u ) {
					if ( is_array( $u ) && self::g( $u, 'type' ) === $default_unit && self::truthy( self::g( $u, 'checked' ) ) ) {
						$matched = $u;
						break;
					}
				}
				if ( null === $matched && count( $checked ) ) {
					$matched = $checked[0];
					if ( '' === $default_unit && count( $available ) > 0 ) {
						$default_unit = self::js_str( $matched['type'] );
					}
				}
				if ( null !== $matched ) {
					$min_val  = array_key_exists( 'min', $matched ) ? $matched['min'] : 0;
					$max_val  = array_key_exists( 'max', $matched ) ? $matched['max'] : 100;
					$step_val = array_key_exists( 'step', $matched ) ? $matched['step'] : 1;
				}
			}

			$label_text = $has_label ? '__(`' . $label_bt . '`)' : '';
			$desc_help  = $has_desc ? '__(`' . $desc_bt . '`)' : '';
			$unit_sq    = self::esc_sq( $default_unit );
			$dv_str     = self::js_str( $default_value );
			$fallback   = ( null === $default_value || '' === $default_value ) ? 'undefined' : ( ( is_int( $default_value ) || is_float( $default_value ) ) ? $dv_str : "'" . self::esc_sq( $dv_str ) . "'" );
			$show_unit  = self::truthy( self::g( $item, 'show_unit' ) );
			$with_unit  = $show_unit && '' !== $default_unit;

			$value_accessor = $with_unit ? $n . '?.value !== undefined ? ' . $n . '.value : ' . $fallback : $n . ' !== undefined ? ' . $n . ' : ' . $fallback;
			$unit_accessor  = $with_unit ? $n . '?.unit !== undefined ? ' . $n . ".unit : '" . $unit_sq . "'" : "'" . $unit_sq . "'";

			if ( $show_unit && count( $available ) > 0 ) {
				$settings  = array();
				$formatted = array();
				foreach ( $checked as $u ) {
					$t           = self::esc_sq( self::ts( $u, 'type' ) );
					$settings[]  = "'" . $t . "': { min: " . self::js_num_lit( $u, 'min', 0 ) . ', max: ' . self::js_num_lit( $u, 'max', 100 ) . ', step: ' . self::js_num_lit( $u, 'step', 1 ) . ' }';
					$formatted[] = "{ value: '" . $t . "', label: '" . self::esc_sq( function_exists( 'mb_strtoupper' ) ? mb_strtoupper( self::ts( $u, 'type' ), 'UTF-8' ) : strtoupper( self::ts( $u, 'type' ) ) ) . "' }";
				}
				$js = self::t(
					'{{@0@}} (() => {
                    const {{@1@}}UnitSettings = {
                        {{@2@}}
                    };
                    const {{@1@}}GetUnitValue = (unit, type) => {
                        const settings = {{@1@}}UnitSettings[unit] || { min: 0, max: 100, step: 1 };
                        return settings[type] || (type === \'min\' ? 0 : type === \'max\' ? 100 : 1);
                    };
                    const currentUnit = {{@3@}};
                    const currentValue = {{@4@}};
                    const combinedValue = currentValue !== undefined && currentValue !== null && currentUnit ? currentValue + currentUnit : \'\';
                    return React.createElement(Fragment, null,
                        React.createElement(\'style\', null, \'.wdkit-range-control-{{@1@}} .components-range-control__number, .wdkit-range-control-{{@1@}} .components-range-control__reset { display: none !important; }\'),
                        React.createElement(BaseControl, {
                            {{@5@}}
                            {{@6@}}
                        }, React.createElement(\'div\', { style: { display: \'flex\', gap: \'8px\', alignItems: \'flex-end\' } },
                            React.createElement(__experimentalUnitControl, {
                                value: combinedValue,
                                units: [
                                    {{@7@}}
                                ],
                                onChange: (newValue) => {
                                    if (newValue !== null && newValue !== undefined) {
                                        const parsed = String(newValue).match(/([\\d.]+)([a-zA-Z%]+)?/);
                                        if (parsed) {
                                            const val = parsed[1] ? parseFloat(parsed[1]) : {{@8@}};
                                            const unit = parsed[2] || currentUnit || \'{{@9@}}\';
                                            setAttributes({ {{@1@}}: { value: val, unit: unit } });
                                        } else {
                                            setAttributes({ {{@1@}}: { value: {{@8@}}, unit: currentUnit || \'{{@9@}}\' } });
                                        }
                                    }
                                },
                                min: {{@1@}}GetUnitValue(currentUnit, \'min\'),
                                max: {{@1@}}GetUnitValue(currentUnit, \'max\'),
                                step: {{@1@}}GetUnitValue(currentUnit, \'step\'),
                                size: \'default\',
                            }),
                            React.createElement(\'div\', { 
                                style: { flex: 1, marginTop: \'4px\' },
                                className: \'wdkit-range-control-{{@1@}}\'
                            },
                                React.createElement(RangeControl, {
                                    value: currentValue,
                                    min: {{@1@}}GetUnitValue(currentUnit, \'min\'),
                                    max: {{@1@}}GetUnitValue(currentUnit, \'max\'),
                                    step: {{@1@}}GetUnitValue(currentUnit, \'step\'),
                                    onChange: (value) => {
                                        setAttributes({ {{@1@}}: { 
                                            value: value !== undefined ? value : {{@8@}}, 
                                            unit: currentUnit || \'{{@9@}}\' 
                                        } });
                                    },
                                })
                            )
                        ))
                    );
                })(), 
',
					array(
						$cond,
						$n,
						implode( ",\n                            ", $settings ),
						$unit_accessor,
						$value_accessor,
						'' !== $label_text ? 'label: ' . $label_text . ',' : '',
						'' !== $desc_help ? 'help: ' . $desc_help . ',' : '',
						implode( ",\n                                ", $formatted ),
						$fallback,
						$unit_sq,
					)
				);
			} else {
				$on_change = $with_unit
					? self::t( 'setAttributes({ {{@0@}}: { value: value !== undefined ? value : {{@1@}}, unit: {{@0@}}?.unit || \'{{@2@}}\' } })', array( $n, $fallback, $unit_sq ) )
					: self::t( 'setAttributes({ {{@0@}}: value !== undefined && value !== null ? String(value) : {{@1@}} })', array( $n, 'undefined' === $fallback ? 'undefined' : "'" . self::esc_sq( $dv_str ) . "'" ) );
				$js        = self::t(
					'{{@0@}} React.createElement(RangeControl, {
                    {{@1@}}
                    value: {{@2@}},
                    min: {{@3@}},
                    max: {{@4@}},
                    step: {{@5@}},
                    {{@6@}}
                    allowReset: true,
                    onChange: (value) => {
                        {{@7@}}
                    },
                }),
',
					array(
						$cond,
						'' !== $label_text ? 'label: ' . $label_text . ',' : '',
						$value_accessor,
						self::js_num_val( $min_val ),
						self::js_num_val( $max_val ),
						self::js_num_val( $step_val ),
						'' !== $desc_help ? 'help: ' . $desc_help . ',' : '',
						$on_change,
					)
				);
			}

			$sel_php  = self::php_sq( self::ts( $item, 'selectors' ) );
			$selv_php = self::php_sq( self::ts( $item, 'selector_value' ) );
			if ( $with_unit ) {
				$php = self::t( '\'{{@0@}}\' => array(
                \'type\' => \'object\',
                \'default\' => array(
                    \'value\' => \'{{@1@}}\',
                    \'unit\' => \'{{@2@}}\',
                ),
                {{@3@}}
            ), 
', array( $n, self::php_sq( $dv_str ), self::php_sq( $default_unit ), $has_sel ? self::t( '\'style\' => array(
                    (object) array(
                        \'selector\' => \'{{@0@}}{{{@1@}}:{{{{@2@}}.value}}{{{{@2@}}.unit}};}\',
                    ),
                ),', array( $sel_php, $selv_php, $n ) ) : '' ) );
			} else {
				$php = self::t( '\'{{@0@}}\' => array(
                \'type\' => \'string\',
                \'default\' => \'{{@1@}}\',
                {{@2@}}
            ), 
', array( $n, self::php_sq( $dv_str ), $has_sel ? self::t( '\'style\' => array(
                    (object) array(
                        \'selector\' => \'{{@0@}}{{{@1@}}:{{{{@2@}}}};}\',
                    ),
                ),', array( $sel_php, $selv_php, $n ) ) : '' ) );
			}
			return array( $js, $php );
		}

		/**
		 * Core repeater control.
		 *
		 * @param array  $item      Control.
		 * @param string $n         Identifier.
		 * @param string $cond      Condition prefix.
		 * @param bool   $has_label Label shown.
		 * @param bool   $has_desc  Has description.
		 * @return string[] js, php.
		 */
		private function component_repeater( $item, $n, $cond, $has_label, $has_desc ) {
			$fields = array();
			foreach ( self::arr( self::g( $item, 'fields' ) ) as $f ) {
				if ( is_array( $f ) && self::truthy( self::g( $f, 'name' ) ) && in_array( self::g( $f, 'type' ), self::$repeater_field_types, true ) ) {
					$fields[] = $f;
				}
			}
			$parts = array();
			foreach ( $fields as $f ) {
				$parts[] = $this->component( $f, 'js' );
			}
			$item_fields = preg_replace( '/,[' . self::WS . ']*\z/u', '', implode( "\n", $parts ) );

			$new_item = array();
			foreach ( $fields as $f ) {
				$new_item[ self::ident( self::js_str( $f['name'] ) ) ] = self::repeater_field_default( $f );
			}

			$pe            = self::g( $item, 'prevent_empty' );
			$prevent_empty = ( true === $pe || 'true' === $pe || 'yes' === $pe );
			$count_raw     = self::js_parse_int( self::g( $item, 'defaultCount' ) );
			$count         = min( max( null === $count_raw ? 1 : $count_raw, $prevent_empty ? 1 : 0 ), 20 );

			$php_parts    = array();
			$field_idents = array();
			foreach ( $fields as $f ) {
				$key            = self::ident( self::js_str( $f['name'] ) );
				$field_idents[] = $key;
				$php_parts[]    = "'" . $key . "' => " . self::repeater_php_value( $new_item[ $key ] );
			}
			$php_item  = implode( ",\n                    ", $php_parts );
			$php_items = '';
			for ( $i = 0; $i < $count; $i++ ) {
				$php_items .= self::t( '
                array(
                    \'_key\' => \'r{{@0@}}\'{{@1@}}
                ),', array( $i, '' !== $php_item ? self::t( ',
                    {{@0@}}', array( $php_item ) ) : '' ) );
			}

			$js  = self::t(
				'{{@0@}} React.createElement(wdkitCoreRepeater, {
                {{@1@}}
                {{@2@}}
                value: {{@3@}},
                titleField: {{@4@}},
                preventEmpty: {{@5@}},
                newItem: {{@6@}},
                onChange: (value) => {setAttributes({ {{@3@}}: value })},
                renderItem: (wdkitItem, setAttributes) => {
                    const { {{@7@}} } = wdkitItem;
                    return React.createElement(Fragment, null, {{@8@}});
                },
            }),
',
				array(
					$cond,
					$has_label ? 'label: __(' . self::js_json( self::js_str( $item['lable'] ) ) . '),' : '',
					$has_desc ? 'help: ' . self::js_json( self::js_str( $item['description'] ) ) . ',' : '',
					$n,
					self::js_json( self::truthy( self::g( $item, 'title_field' ) ) ? self::js_str( $item['title_field'] ) : '' ),
					$prevent_empty ? 'true' : 'false',
					self::js_json( (object) $new_item ),
					implode( ', ', $field_idents ),
					'' !== $item_fields ? $item_fields : 'null',
				)
			);
			$php = self::t( '\'{{@0@}}\' => array(
            \'type\' => \'array\',
            \'default\' => array({{@1@}}
            ),
        ),
', array( $n, $php_items ) );
			return array( $js, $php );
		}

		/**
		 * Core_repeater_field_default.
		 *
		 * @param array $field Field.
		 * @return mixed
		 */
		private static function repeater_field_default( $field ) {
			$str  = function ( $v ) {
				return null === $v ? '' : self::js_str( $v );
			};
			$type = self::g( $field, 'type' );
			$dv   = self::g( $field, 'defaultValue' );
			if ( 'switcher' === $type ) {
				return ( true === $dv || 'true' === $dv || 'yes' === $dv || '1' === $dv || 1 === $dv || 1.0 === $dv );
			} elseif ( 'select' === $type ) {
				$sdv = self::g( $field, 'select_defaultValue' );
				return $str( is_array( $sdv ) && isset( $sdv[0] ) ? $sdv[0] : null );
			} elseif ( 'choose' === $type ) {
				return $str( self::g( $field, 'align_defaultValue' ) );
			} elseif ( 'media' === $type ) {
				return (object) array(
					'url' => '',
					'id'  => 0,
				);
			} elseif ( 'url' === $type ) {
				return (object) array(
					'url'               => $str( $dv ),
					'is_external'       => true === self::g( $field, 'is_external' ),
					'nofollow'          => true === self::g( $field, 'nofollow' ),
					'custom_attributes' => $str( self::g( $field, 'custom_attributes' ) ),
				);
			}
			return $str( $dv );
		}

		/**
		 * Core_repeater_php_value: PHP literal of a repeater default.
		 *
		 * @param mixed $value Value.
		 * @return string
		 */
		private static function repeater_php_value( $value ) {
			if ( is_bool( $value ) ) {
				return $value ? 'true' : 'false';
			} elseif ( is_int( $value ) || is_float( $value ) ) {
				return (string) (int) $value;
			} elseif ( is_object( $value ) || is_array( $value ) ) {
				$out = array();
				foreach ( (array) $value as $k => $v ) {
					$out[] = "'" . self::php_sq( (string) $k ) . "' => " . self::repeater_php_value( $v );
				}
				return 'array(' . implode( ', ', $out ) . ')';
			}
			return "'" . self::php_sq( null === $value ? '' : (string) $value ) . "'";
		}

		/* ----------------------------------------------------------------------------------------
		 * HTML (browser DOMParser + innerHTML emulation on top of WP_HTML_Processor)
		 * ------------------------------------------------------------------------------------- */

		/**
		 * Parse an HTML string as a document and return its body.
		 *
		 * @param string $html HTML.
		 * @return object|null Body node, or null when the HTML API cannot parse it.
		 */
		private static function dom_parse( $html ) {
			if ( ! class_exists( 'WP_HTML_Processor' ) || ! method_exists( 'WP_HTML_Processor', 'create_full_parser' ) ) {
				return null;
			}
			$p = WP_HTML_Processor::create_full_parser( $html );
			if ( null === $p ) {
				return null;
			}
			$root           = self::dom_node( 'root' );
			$root->tag      = 'body';
			$root->ns       = 'html';
			$stack          = array( 2 => $root );
			$atomic_closers = array();
			while ( $p->next_token() ) {
				$crumbs = $p->get_breadcrumbs();
				if ( ! isset( $crumbs[1] ) || 'BODY' !== $crumbs[1] || count( $crumbs ) < 3 ) {
					continue;
				}
				$depth = $p->get_current_depth();
				$type  = $p->get_token_type();
				if ( ! isset( $stack[ $depth - 1 ] ) ) {
					continue;
				}
				$parent = $stack[ $depth - 1 ];
				if ( '#text' === $type ) {
					$node    = self::dom_node( 'text' );
					$node->v = $p->get_modifiable_text();
					self::dom_append( $parent, $node );
				} elseif ( '#comment' === $type || '#funky-comment' === $type ) {
					$node    = self::dom_node( 'comment' );
					$node->v = $p->get_full_comment_text();
					self::dom_append( $parent, $node );
				} elseif ( '#tag' === $type ) {
					if ( $p->is_tag_closer() ) {
						continue;
					}
					$node      = self::dom_node( 'el' );
					$in_html   = 'html' === $p->get_namespace();
					$node->ns  = $p->get_namespace();
					$node->tag = $in_html ? strtolower( $p->get_tag() ) : $p->get_qualified_tag_name();
					$names     = $p->get_attribute_names_with_prefix( '' );
					foreach ( is_array( $names ) ? $names : array() as $attr ) {
						$q = str_replace( ' ', ':', $p->get_qualified_attribute_name( $attr ) );
						if ( null !== self::dom_attr( $node, $q ) ) {
							continue;
						}
						$value         = $p->get_attribute( $attr );
						$node->attrs[] = array( $q, true === $value ? '' : (string) $value );
					}
					self::dom_append( $parent, $node );
					if ( $p->expects_closer() ) {
						$stack[ $depth ] = $node;
					} else {
						$text = $p->get_modifiable_text();
						if ( '' !== $text ) {
							$t    = self::dom_node( 'text' );
							$t->v = $text;
							self::dom_append( $node, $t );
						}
					}
				}
			}
			if ( null !== $p->get_last_error() ) {
				return null;
			}
			return $root;
		}

		/**
		 * New node.
		 *
		 * @param string $type root|el|text|comment.
		 * @return object
		 */
		private static function dom_node( $type ) {
			$n           = new stdClass();
			$n->type     = $type;
			$n->tag      = '';
			$n->ns       = 'html';
			$n->attrs    = array();
			$n->children = array();
			$n->parent   = null;
			$n->v        = '';
			return $n;
		}

		/**
		 * Comment node.
		 *
		 * @param string $text Comment text.
		 * @return object
		 */
		private static function dom_comment( $text ) {
			$n    = self::dom_node( 'comment' );
			$n->v = $text;
			return $n;
		}

		/**
		 * Append a child.
		 *
		 * @param object $parent Parent.
		 * @param object $child  Child.
		 */
		private static function dom_append( $parent, $child ) {
			$child->parent      = $parent;
			$parent->children[] = $child;
		}

		/**
		 * Insert a node before or after an element.
		 *
		 * @param object $el     Reference element.
		 * @param object $node   Node to insert.
		 * @param bool   $before Before (true) or after.
		 */
		private static function dom_insert( $el, $node, $before ) {
			$parent = $el->parent;
			foreach ( $parent->children as $i => $child ) {
				if ( $child === $el ) {
					$node->parent = $parent;
					array_splice( $parent->children, $before ? $i : $i + 1, 0, array( $node ) );
					return;
				}
			}
		}

		/**
		 * Elements in document order.
		 *
		 * @param object $node Root.
		 * @return object[]
		 */
		private static function dom_elements( $node ) {
			$out = array();
			foreach ( $node->children as $child ) {
				if ( 'el' === $child->type ) {
					$out[] = $child;
					foreach ( self::dom_elements( $child ) as $d ) {
						$out[] = $d;
					}
				}
			}
			return $out;
		}

		/**
		 * Attribute value or null.
		 *
		 * @param object $el   Element.
		 * @param string $name Name.
		 * @return string|null
		 */
		private static function dom_attr( $el, $name ) {
			foreach ( $el->attrs as $a ) {
				if ( $a[0] === $name ) {
					return $a[1];
				}
			}
			return null;
		}

		/**
		 * Set an attribute (in place, or appended).
		 *
		 * @param object $el    Element.
		 * @param string $name  Name.
		 * @param string $value Value.
		 */
		private static function dom_set_attr( $el, $name, $value ) {
			foreach ( $el->attrs as $i => $a ) {
				if ( $a[0] === $name ) {
					$el->attrs[ $i ][1] = $value;
					return;
				}
			}
			$el->attrs[] = array( $name, $value );
		}

		/**
		 * Remove an attribute.
		 *
		 * @param object $el   Element.
		 * @param string $name Name.
		 */
		private static function dom_remove_attr( $el, $name ) {
			foreach ( $el->attrs as $i => $a ) {
				if ( $a[0] === $name ) {
					array_splice( $el->attrs, $i, 1 );
					return;
				}
			}
		}

		/**
		 * innerHTML of a node.
		 *
		 * @param object $node Node.
		 * @return string
		 */
		private static function dom_serialize( $node ) {
			$out = '';
			$raw = 'html' === $node->ns && in_array( $node->tag, array( 'style', 'script', 'xmp', 'iframe', 'noembed', 'noframes', 'plaintext' ), true );
			foreach ( $node->children as $child ) {
				if ( 'text' === $child->type ) {
					$out .= $raw ? $child->v : strtr(
						$child->v,
						array(
							'&'      => '&amp;',
							"\xC2\xA0" => '&nbsp;',
							'<'      => '&lt;',
							'>'      => '&gt;',
						)
					);
				} elseif ( 'comment' === $child->type ) {
					$out .= '<!--' . $child->v . '-->';
				} else {
					$out .= self::dom_outer( $child );
				}
			}
			return $out;
		}

		/**
		 * outerHTML of an element.
		 *
		 * @param object $el Element.
		 * @return string
		 */
		private static function dom_outer( $el ) {
			$out = '<' . $el->tag;
			foreach ( $el->attrs as $a ) {
				$out .= ' ' . $a[0] . '="' . strtr(
					$a[1],
					array(
						'&'      => '&amp;',
						"\xC2\xA0" => '&nbsp;',
						'"'      => '&quot;',
						'<'      => '&lt;',
						'>'      => '&gt;',
					)
				) . '"';
			}
			$out .= '>';
			$void = array( 'area', 'base', 'basefont', 'bgsound', 'br', 'col', 'embed', 'frame', 'hr', 'img', 'input', 'keygen', 'link', 'meta', 'param', 'source', 'track', 'wbr' );
			if ( 'html' === $el->ns && in_array( $el->tag, $void, true ) ) {
				return $out;
			}
			return $out . self::dom_serialize( $el ) . '</' . $el->tag . '>';
		}

		/* ----------------------------------------------------------------------------------------
		 * JS semantics helpers
		 * ------------------------------------------------------------------------------------- */

		/**
		 * Fill a template's {{@n@}} placeholders.
		 *
		 * @param string $tpl  Template (static text of a JS template literal).
		 * @param array  $vals Values by index.
		 * @return string
		 */
		private static function t( $tpl, array $vals ) {
			if ( self::$strict ) {
				preg_match_all( '/\{\{@(\d+)@\}\}/', $tpl, $m );
				$need = array_values( array_unique( array_map( 'intval', $m[1] ) ) );
				sort( $need );
				$have = array_keys( $vals );
				if ( $need !== $have ) {
					trigger_error( esc_html( 'Template placeholder mismatch: need ' . implode( ',', $need ) . ' have ' . implode( ',', $have ) . ' in ' . substr( $tpl, 0, 80 ) ), E_USER_WARNING ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_trigger_error
				}
			}
			$map = array();
			foreach ( $vals as $i => $v ) {
				$map[ '{{@' . $i . '@}}' ] = (string) $v;
			}
			return strtr( $tpl, $map );
		}

		/**
		 * Array value or null.
		 *
		 * @param mixed      $a Array.
		 * @param string|int $k Key.
		 * @return mixed
		 */
		private static function g( $a, $k ) {
			return ( is_array( $a ) && array_key_exists( $k, $a ) ) ? $a[ $k ] : null;
		}

		/**
		 * Value as a list (non-arrays become empty).
		 *
		 * @param mixed $v Value.
		 * @return array
		 */
		private static function arr( $v ) {
			return is_array( $v ) ? array_values( $v ) : array();
		}

		/**
		 * Editor text value (missing or null => '').
		 *
		 * @param array  $a Array.
		 * @param string $k Key.
		 * @return string
		 */
		private static function text_value( $a, $k ) {
			$v = self::g( $a, $k );
			return null === $v ? '' : self::js_str( $v );
		}

		/**
		 * JS truthiness.
		 *
		 * @param mixed $v Value.
		 * @return bool
		 */
		private static function truthy( $v ) {
			if ( is_array( $v ) || is_object( $v ) ) {
				return true;
			}
			if ( is_float( $v ) && is_nan( $v ) ) {
				return false;
			}
			return null !== $v && false !== $v && '' !== $v && 0 !== $v && 0.0 !== $v;
		}

		/**
		 * JS `v == true`.
		 *
		 * @param mixed $v Value.
		 * @return bool
		 */
		private static function loose_true( $v ) {
			if ( true === $v ) {
				return true;
			}
			if ( is_int( $v ) || is_float( $v ) ) {
				return 1 == $v; // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
			}
			if ( is_string( $v ) ) {
				$t = self::js_trim( $v );
				return is_numeric( $t ) && 1.0 === (float) $t;
			}
			return false;
		}

		/**
		 * JS String(v).
		 *
		 * @param mixed $v Value.
		 * @return string
		 */
		private static function js_str( $v ) {
			if ( is_string( $v ) ) {
				return $v;
			}
			if ( null === $v ) {
				return 'null';
			}
			if ( is_bool( $v ) ) {
				return $v ? 'true' : 'false';
			}
			if ( is_int( $v ) || is_float( $v ) ) {
				return self::js_num( $v );
			}
			if ( is_array( $v ) ) {
				if ( self::is_list( $v ) ) {
					$parts = array();
					foreach ( $v as $x ) {
						$parts[] = null === $x ? '' : self::js_str( $x );
					}
					return implode( ',', $parts );
				}
				return '[object Object]';
			}
			return '[object Object]';
		}

		/**
		 * Template-literal string of a property (missing => 'undefined').
		 *
		 * @param mixed  $a Array.
		 * @param string $k Key.
		 * @return string
		 */
		private static function ts( $a, $k ) {
			return ( is_array( $a ) && array_key_exists( $k, $a ) ) ? self::js_str( $a[ $k ] ) : 'undefined';
		}

		/**
		 * Replaceinpvalue (value before escaping): undefined/null => ''.
		 *
		 * @param mixed $v Value.
		 * @return string
		 */
		private static function rv( $v ) {
			return null === $v ? '' : self::js_str( $v );
		}

		/**
		 * `obj.key || ''` as a string.
		 *
		 * @param mixed  $a Array.
		 * @param string $k Key.
		 * @return string
		 */
		private static function or_empty( $a, $k ) {
			$v = self::g( $a, $k );
			return self::truthy( $v ) ? self::js_str( $v ) : '';
		}

		/**
		 * `obj.key ?? ""` as a string.
		 *
		 * @param mixed  $a Array.
		 * @param string $k Key.
		 * @return string
		 */
		private static function nn( $a, $k ) {
			$v = self::g( $a, $k );
			return null === $v ? '' : self::js_str( $v );
		}

		/**
		 * JS Number#toString.
		 *
		 * @param int|float $v Number.
		 * @return string
		 */
		private static function js_num( $v ) {
			if ( is_int( $v ) ) {
				return (string) $v;
			}
			if ( is_nan( $v ) ) {
				return 'NaN';
			}
			if ( is_infinite( $v ) ) {
				return $v > 0 ? 'Infinity' : '-Infinity';
			}
			if ( floor( $v ) === $v && abs( $v ) < 1e21 ) {
				return 0.0 === $v ? '0' : sprintf( '%.0f', $v );
			}
			$s = (string) wp_json_encode( $v );
			$s = str_replace( array( 'E', '.0e' ), array( 'e', 'e' ), $s );
			return preg_replace( '/e(\d)/', 'e+$1', $s );
		}

		/**
		 * JSON.stringify.
		 *
		 * @param mixed $v Value.
		 * @return string
		 */
		private static function js_json( $v ) {
			if ( is_string( $v ) ) {
				$out = '"';
				$len = strlen( $v );
				for ( $i = 0; $i < $len; $i++ ) {
					$c = $v[ $i ];
					$o = ord( $c );
					if ( '"' === $c ) {
						$out .= '\\"';
					} elseif ( '\\' === $c ) {
						$out .= '\\\\';
					} elseif ( $o < 0x20 ) {
						$map  = array(
							8  => '\\b',
							9  => '\\t',
							10 => '\\n',
							12 => '\\f',
							13 => '\\r',
						);
						$out .= isset( $map[ $o ] ) ? $map[ $o ] : sprintf( '\\u%04x', $o );
					} else {
						$out .= $c;
					}
				}
				return $out . '"';
			}
			if ( null === $v ) {
				return 'null';
			}
			if ( is_bool( $v ) ) {
				return $v ? 'true' : 'false';
			}
			if ( is_int( $v ) || is_float( $v ) ) {
				return ( is_float( $v ) && ( is_nan( $v ) || is_infinite( $v ) ) ) ? 'null' : self::js_num( $v );
			}
			if ( is_object( $v ) ) {
				$parts = array();
				foreach ( (array) $v as $k => $x ) {
					$parts[] = self::js_json( (string) $k ) . ':' . self::js_json( $x );
				}
				return '{' . implode( ',', $parts ) . '}';
			}
			if ( is_array( $v ) ) {
				if ( self::is_list( $v ) ) {
					$parts = array();
					foreach ( $v as $x ) {
						$parts[] = self::js_json( $x );
					}
					return '[' . implode( ',', $parts ) . ']';
				}
				return self::js_json( (object) $v );
			}
			return 'null';
		}

		/**
		 * Whether an array is a list.
		 *
		 * @param array $a Array.
		 * @return bool
		 */
		private static function is_list( array $a ) {
			$i = 0;
			foreach ( $a as $k => $unused ) {
				if ( $k !== $i++ ) {
					return false;
				}
			}
			return true;
		}

		/**
		 * String length as JS sees it for `.length > 0` checks (strings and arrays).
		 *
		 * @param mixed $v Value.
		 * @return int
		 */
		private static function js_len( $v ) {
			if ( is_string( $v ) ) {
				return strlen( $v );
			}
			return is_array( $v ) && self::is_list( $v ) ? count( $v ) : 0;
		}

		/**
		 * String.prototype.trim().
		 *
		 * @param string $s String.
		 * @return string
		 */
		private static function js_trim( $s ) {
			$r = preg_replace( '/^[' . self::WS . ']+|[' . self::WS . ']+$/u', '', (string) $s );
			return null === $r ? trim( (string) $s ) : $r;
		}

		/**
		 * toLowerCase().
		 *
		 * @param string $s String.
		 * @return string
		 */
		private static function lower( $s ) {
			return function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
		}

		/**
		 * String.prototype.replace with a string pattern (first occurrence).
		 *
		 * @param string $s       Subject.
		 * @param string $search  Search.
		 * @param string $replace Replacement.
		 * @return string
		 */
		private static function replace_first( $s, $search, $replace ) {
			$pos = strpos( $s, $search );
			if ( false === $pos ) {
				return $s;
			}
			return substr( $s, 0, $pos ) . self::js_expand( $replace, $search, substr( $s, 0, $pos ), substr( $s, $pos + strlen( $search ) ) ) . substr( $s, $pos + strlen( $search ) );
		}

		/**
		 * String.prototype.replaceAll with a string pattern and string replacement.
		 *
		 * @param string $s       Subject.
		 * @param string $search  Search.
		 * @param string $replace Replacement ($$, $&, $` and $' are expanded like JS).
		 * @return string
		 */
		private static function js_replace_all( $s, $search, $replace ) {
			if ( '' === $search ) {
				return $s;
			}
			if ( false === strpos( $replace, '$' ) ) {
				return str_replace( $search, $replace, $s );
			}
			$out    = '';
			$offset = 0;
			$len    = strlen( $search );
			while ( false !== ( $pos = strpos( $s, $search, $offset ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
				$out   .= substr( $s, $offset, $pos - $offset ) . self::js_expand( $replace, $search, substr( $s, 0, $pos ), substr( $s, $pos + $len ) );
				$offset = $pos + $len;
			}
			return $out . substr( $s, $offset );
		}

		/**
		 * Expand JS replacement patterns.
		 *
		 * @param string $replace Replacement.
		 * @param string $match   Matched text.
		 * @param string $before  Text before the match.
		 * @param string $after   Text after the match.
		 * @return string
		 */
		private static function js_expand( $replace, $match, $before, $after ) {
			if ( false === strpos( $replace, '$' ) ) {
				return $replace;
			}
			return preg_replace_callback(
				'/\$([$&`\'])/',
				function ( $m ) use ( $match, $before, $after ) {
					switch ( $m[1] ) {
						case '$':
							return '$';
						case '&':
							return $match;
						case '`':
							return $before;
						default:
							return $after;
					}
				},
				$replace
			);
		}

		/**
		 * parseFloat().
		 *
		 * @param mixed $v Value.
		 * @return float|null Null for NaN.
		 */
		private static function js_parse_float( $v ) {
			if ( is_int( $v ) || is_float( $v ) ) {
				return (float) $v;
			}
			$s = preg_replace( '/^[' . self::WS . ']+/u', '', self::js_str( $v ) );
			if ( preg_match( '/^[+-]?Infinity/', $s ) ) {
				return '-' === $s[0] ? -INF : INF;
			}
			if ( preg_match( '/^[+-]?(\d+\.?\d*|\.\d+)([eE][+-]?\d+)?/', $s, $m ) ) {
				return (float) $m[0];
			}
			return null;
		}

		/**
		 * parseInt( v, 10 ).
		 *
		 * @param mixed $v Value.
		 * @return int|null Null for NaN.
		 */
		private static function js_parse_int( $v ) {
			if ( null === $v ) {
				return null;
			}
			$s = preg_replace( '/^[' . self::WS . ']+/u', '', self::js_str( $v ) );
			if ( preg_match( '/^[+-]?\d+/', $s, $m ) ) {
				return (int) $m[0];
			}
			return null;
		}

		/**
		 * Number control bound: `(v != undefined && v != '') ? v : '""'`, numbers only.
		 *
		 * @param mixed $v Value.
		 * @return string
		 */
		private static function number_bound( $v ) {
			if ( is_int( $v ) || is_float( $v ) ) {
				return 0 == $v ? '""' : self::js_num( $v ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
			}
			if ( is_string( $v ) && preg_match( '/^[' . self::WS . ']*[+-]?(\d+\.?\d*|\.\d+)([eE][+-]?\d+)?[' . self::WS . ']*$/u', $v ) ) {
				return $v;
			}
			return '""';
		}

		/**
		 * A number printed into JS code (raw value when numeric, else the default).
		 *
		 * @param mixed $v Value.
		 * @return string
		 */
		private static function js_num_val( $v ) {
			if ( is_int( $v ) || is_float( $v ) ) {
				return self::js_num( $v );
			}
			if ( is_string( $v ) && preg_match( '/^[' . self::WS . ']*[+-]?(\d+\.?\d*|\.\d+)([eE][+-]?\d+)?[' . self::WS . ']*$/u', $v ) ) {
				return $v;
			}
			return 'null' === self::js_str( $v ) ? 'null' : '0';
		}

		/**
		 * `obj.key !== undefined ? obj.key : default` printed as a JS number.
		 *
		 * @param array  $a       Array.
		 * @param string $k       Key.
		 * @param int    $default Default.
		 * @return string
		 */
		private static function js_num_lit( $a, $k, $default ) {
			return array_key_exists( $k, $a ) ? self::js_num_val( $a[ $k ] ) : (string) $default;
		}

		/**
		 * A boolean-ish option printed as a JS literal.
		 *
		 * @param mixed $v Value.
		 * @return string
		 */
		private static function js_literal( $v ) {
			if ( true === $v || 'true' === $v ) {
				return 'true';
			}
			if ( is_int( $v ) || is_float( $v ) ) {
				return self::js_num( $v );
			}
			return self::js_json( self::js_str( $v ) );
		}

		/* ----------------------------------------------------------------------------------------
		 * Output escapers
		 * ------------------------------------------------------------------------------------- */

		/**
		 * Identifier: only [A-Za-z0-9_].
		 *
		 * @param string $s Value.
		 * @return string
		 */
		private static function ident( $s ) {
			return preg_replace( '/[^A-Za-z0-9_]/', '', (string) $s );
		}

		/**
		 * File/folder name segment, cleaned like Wdkit_Php_Guard::safe_segment() (no directory
		 * separators, control characters or dot runs), so the paths printed into the PHP file match
		 * the folder the save handler writes to. A no-op for ordinary widget names.
		 *
		 * @param string $s Value.
		 * @return string
		 */
		private static function safe_file( $s ) {
			$s = str_replace( array( "\0", '/', '\\' ), '', (string) $s );
			$s = preg_replace( '/[\x00-\x1F\x7F]/', '', $s );
			$s = preg_replace( '/\.{2,}/', '.', $s );
			return trim( $s, " \t.\n\r" );
		}

		/**
		 * Inside a PHP single-quoted string.
		 *
		 * @param string $s Value.
		 * @return string
		 */
		private static function php_sq( $s ) {
			return addcslashes( (string) $s, "\\'" );
		}

		/**
		 * Inside a JS single-quoted string.
		 *
		 * @param string $s Value.
		 * @return string
		 */
		private static function esc_sq( $s ) {
			return strtr(
				(string) $s,
				array(
					'\\'           => '\\\\',
					"'"            => "\\'",
					"\n"           => '\\n',
					"\r"           => '\\r',
					"\xE2\x80\xA8" => '\\u2028',
					"\xE2\x80\xA9" => '\\u2029',
				)
			);
		}

		/**
		 * Inside a JS double-quoted string.
		 *
		 * @param string $s Value.
		 * @return string
		 */
		private static function esc_dq( $s ) {
			return strtr(
				(string) $s,
				array(
					'\\'           => '\\\\',
					'"'            => '\\"',
					"\n"           => '\\n',
					"\r"           => '\\r',
					"\xE2\x80\xA8" => '\\u2028',
					"\xE2\x80\xA9" => '\\u2029',
				)
			);
		}

		/**
		 * Inside a JS template literal.
		 *
		 * @param string $s Value.
		 * @return string
		 */
		private static function esc_bt( $s ) {
			return strtr(
				(string) $s,
				array(
					'\\' => '\\\\',
					'`'  => '\\`',
					'${' => '\\${',
				)
			);
		}

		/**
		 * A condition operator (unknown ones become ==).
		 *
		 * @param mixed $op Operator.
		 * @return string
		 */
		private static function operator( $op ) {
			return in_array( $op, self::$operators, true ) ? $op : '==';
		}

		/* ----------------------------------------------------------------------------------------
		 * Misc
		 * ------------------------------------------------------------------------------------- */

		/**
		 * Script/style handle hash (FNV-1a over UTF-16 code units, as extLinkHash).
		 *
		 * @param string $url URL.
		 * @return string
		 */
		private static function ext_link_hash( $url ) {
			$h     = 0x811c9dc5;
			$units = function_exists( 'mb_convert_encoding' ) ? mb_convert_encoding( $url, 'UTF-16BE', 'UTF-8' ) : $url;
			$step  = function_exists( 'mb_convert_encoding' ) ? 2 : 1;
			$len   = strlen( $units );
			for ( $i = 0; $i < $len; $i += $step ) {
				$code = 2 === $step ? ( ord( $units[ $i ] ) << 8 ) | ord( $units[ $i + 1 ] ) : ord( $units[ $i ] );
				$h    = ( $h ^ $code ) & 0xFFFFFFFF;
				$h    = ( $h * 0x01000193 ) & 0xFFFFFFFF;
			}
			return str_pad( dechex( $h ), 8, '0', STR_PAD_LEFT );
		}

		/**
		 * Dashicon_for: inserter icon for a Font Awesome class.
		 *
		 * @param mixed $fa_icon Icon class.
		 * @return string
		 */
		private static function dashicon_for( $fa_icon ) {
			$map = array(
				'search-plus'        => 'search',
				'search'             => 'search',
				'arrows-alt-v'       => 'image-flip-vertical',
				'arrows-alt-h'       => 'leftright',
				'arrows-alt'         => 'move',
				'clone'              => 'admin-page',
				'copy'               => 'admin-page',
				'film'               => 'format-gallery',
				'images'             => 'format-gallery',
				'image'              => 'format-image',
				'camera'             => 'camera',
				'history'            => 'backup',
				'clock'              => 'clock',
				'hourglass-end'      => 'clock',
				'hourglass-half'     => 'clock',
				'eye'                => 'visibility',
				'list-ol'            => 'editor-ol',
				'list-ul'            => 'editor-ul',
				'list'               => 'list-view',
				'quote-left'         => 'format-quote',
				'quote-right'        => 'format-quote',
				'users'              => 'groups',
				'user'               => 'admin-users',
				'chart-bar'          => 'chart-bar',
				'chart-line'         => 'chart-line',
				'chart-pie'          => 'chart-pie',
				'chart-area'         => 'chart-area',
				'percent'            => 'chart-bar',
				'calculator'         => 'calculator',
				'info-circle'        => 'info',
				'info'               => 'info',
				'bullhorn'           => 'megaphone',
				'sync'               => 'update',
				'redo'               => 'redo',
				'undo'               => 'undo',
				'hand-pointer'       => 'button',
				'mouse-pointer'      => 'button',
				'caret-square-right' => 'controls-forward',
				'text-height'        => 'editor-textcolor',
				'font'               => 'editor-textcolor',
				'heading'            => 'heading',
				'paragraph'          => 'editor-paragraph',
				'star'               => 'star-filled',
				'heart'              => 'heart',
				'video'              => 'video-alt3',
				'play'               => 'controls-play',
				'play-circle'        => 'controls-play',
				'music'              => 'format-audio',
				'map-marker-alt'     => 'location',
				'map-marker'         => 'location',
				'map'                => 'location-alt',
				'envelope'           => 'email',
				'phone'              => 'phone',
				'calendar'           => 'calendar-alt',
				'calendar-alt'       => 'calendar-alt',
				'shopping-cart'      => 'cart',
				'tag'                => 'tag',
				'tags'               => 'tag',
				'link'               => 'admin-links',
				'share-alt'          => 'share',
				'share'              => 'share',
				'bars'               => 'menu',
				'th'                 => 'grid-view',
				'th-large'           => 'grid-view',
				'columns'            => 'columns',
				'table'              => 'editor-table',
				'code'               => 'editor-code',
				'cog'                => 'admin-generic',
				'cogs'               => 'admin-generic',
				'lock'               => 'lock',
				'unlock'             => 'unlock',
				'bell'               => 'bell',
				'comment'            => 'admin-comments',
				'comments'           => 'admin-comments',
				'question-circle'    => 'editor-help',
				'check'              => 'yes',
				'check-circle'       => 'yes-alt',
				'times'              => 'no',
				'plus'               => 'plus',
				'minus'              => 'minus',
				'download'           => 'download',
				'upload'             => 'upload',
				'award'              => 'awards',
				'trophy'             => 'awards',
				'lightbulb'          => 'lightbulb',
				'globe'              => 'admin-site-alt3',
				'home'               => 'admin-home',
				'filter'             => 'filter',
				'sliders-h'          => 'admin-settings',
			);
			$s   = self::truthy( $fa_icon ) ? self::js_str( $fa_icon ) : '';
			foreach ( preg_split( '/[' . self::WS . ']+/u', $s ) as $class ) {
				$class = preg_replace( '/^fa-/', '', $class );
				if ( isset( $map[ $class ] ) ) {
					return $map[ $class ];
				}
			}
			return 'screenoptions';
		}

		/**
		 * keyUniqueID: 6 base-36 characters plus the 2-digit year.
		 *
		 * @return string
		 */
		private static function key_unique_id() {
			$chars = '0123456789abcdefghijklmnopqrstuvwxyz';
			$uid   = '';
			for ( $i = 0; $i < 6; $i++ ) {
				$uid .= $chars[ wp_rand( 0, 35 ) ];
			}
			return $uid . gmdate( 'y' );
		}

		/**
		 * UniqueNumber: 0..999999.
		 *
		 * @return int
		 */
		private static function unique_number() {
			return wp_rand( 0, 999999 );
		}
	}
}
