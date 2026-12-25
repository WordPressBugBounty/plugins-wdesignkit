<?php
/**
 * Shared input sanitizers.
 *
 * Request values that arrive as JSON (AJAX payloads, decoded bundles) are decoded once and then
 * passed through wdkit_sanitize_deep(), so every scalar inside is cleaned with the most restrictive
 * callback that still keeps the field usable. Callers pick the callback per field: plain labels use
 * sanitize_text_field, multi-line text sanitize_textarea_field, HTML content wp_kses_post, URLs
 * esc_url_raw, ids absint.
 *
 * @package    Wdesignkit
 * @since      2.8.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wdkit_sanitize_key_text' ) ) {

	/**
	 * Sanitize an array key from decoded request or remote JSON.
	 *
	 * A key that holds no markup, no percent-encoded octets and only valid UTF-8 is returned as is,
	 * so whitespace in it survives: AI answers and section maps are matched back by exact key, and
	 * sanitize_text_field() would trim or collapse it. Any other key goes through
	 * sanitize_text_field().
	 *
	 * @since 2.8.7
	 *
	 * @param string $key Key to clean.
	 * @return string
	 */
	function wdkit_sanitize_key_text( $key ) {
		$key = (string) $key;

		if ( wp_check_invalid_utf8( $key ) === $key && false === strpos( $key, '<' ) && ! preg_match( '/%[a-f0-9]{2}/i', $key ) ) {
			return $key;
		}

		return sanitize_text_field( $key );
	}
}

if ( ! function_exists( 'wdkit_sanitize_deep' ) ) {

	/**
	 * Recursively sanitize an array, object or scalar.
	 *
	 * Booleans, integers, floats and null pass through unchanged: they cannot carry markup. Every
	 * string value goes through $callback, and every string key through wdkit_sanitize_key_text().
	 * Objects (json_decode without $assoc) come back as stdClass so callers keep their access style.
	 *
	 * @since 2.8.7
	 *
	 * @param mixed    $value    Value to clean.
	 * @param callable $callback Sanitizer applied to each string. Default sanitize_text_field.
	 * @return mixed Cleaned value of the same shape.
	 */
	function wdkit_sanitize_deep( $value, $callback = 'sanitize_text_field' ) {
		if ( is_array( $value ) ) {
			$clean = array();
			foreach ( $value as $key => $item ) {
				$key           = is_int( $key ) ? $key : wdkit_sanitize_key_text( (string) $key );
				$clean[ $key ] = wdkit_sanitize_deep( $item, $callback );
			}
			return $clean;
		}

		if ( is_object( $value ) ) {
			$clean = new stdClass();
			foreach ( get_object_vars( $value ) as $key => $item ) {
				$key           = wdkit_sanitize_key_text( (string) $key );
				$clean->{$key} = wdkit_sanitize_deep( $item, $callback );
			}
			return $clean;
		}

		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) || null === $value ) {
			return $value;
		}

		return call_user_func( $callback, (string) $value );
	}
}

if ( ! function_exists( 'wdkit_decode_json' ) ) {

	/**
	 * Decode a JSON string from a request and sanitize every value in it.
	 *
	 * The caller passes the raw value already run through wp_unslash(). Invalid JSON returns
	 * $fallback, so callers never have to handle null.
	 *
	 * @since 2.8.7
	 *
	 * @param string   $raw      JSON text, unslashed.
	 * @param callable $callback Sanitizer for each string value. Default sanitize_text_field.
	 * @param bool     $assoc    Decode objects as arrays. Default true.
	 * @param mixed    $fallback Returned when $raw is not valid JSON. Default empty array.
	 * @return mixed Sanitized decoded value, or $fallback.
	 */
	function wdkit_decode_json( $raw, $callback = 'sanitize_text_field', $assoc = true, $fallback = array() ) {
		if ( ! is_string( $raw ) || '' === $raw ) {
			return $fallback;
		}

		$decoded = json_decode( $raw, $assoc );
		if ( null === $decoded && JSON_ERROR_NONE !== json_last_error() ) {
			return $fallback;
		}

		return wdkit_sanitize_deep( $decoded, $callback );
	}
}

if ( ! function_exists( 'wdkit_kses_template_string' ) ) {

	/**
	 * Sanitize one string of a template body (Elementor element tree or block markup).
	 *
	 * Follows the rule core applies to post content: a user with unfiltered_html may store markup
	 * as written, for anyone else it goes through wp_kses_post() (which also filters HTML inside
	 * block attributes). Meant as the callback for wdkit_decode_json().
	 *
	 * Strings without "<" hold no markup and are kept, so kses does not turn the "&" of an image URL
	 * into "&amp;" before the import looks that URL up. Serialized strings are kept because editing
	 * them breaks their length prefixes; wdkit_import_post_meta() filters those after unserializing,
	 * wdkit_merge_tp_globals() filters the global presets, which are never serialized, and post content
	 * is filtered again when Elementor or wp_insert_post() saves it.
	 *
	 * @since 2.9.0
	 *
	 * @param string $value String from the decoded template.
	 * @return string
	 */
	function wdkit_kses_template_string( $value ) {
		$value = (string) $value;

		if ( current_user_can( 'unfiltered_html' ) || false === strpos( $value, '<' ) || is_serialized( $value ) ) {
			return $value;
		}

		if ( ! has_blocks( $value ) ) {
			return wp_kses_post( $value );
		}

		// Block attributes hold a bare "&" as \u0026, which kses writes back as \u0026amp;. Undo only
		// that, for the same reason: the import has yet to download the URLs in those attributes. An
		// \u0026amp; the template already had is held as a marker so it stays as written. Re-serializing
		// first (kses does it too) gives every "&" that one spelling. The pattern skips an escaped
		// backslash, and an "&amp;" that starts another entity ("&amp;colon;"), so kses sees those.
		$value   = serialize_blocks( parse_blocks( $value ) );
		$pattern = '/(?<!\\\\)((?:\\\\\\\\)*)\\\\u0026amp;(?!#|(?i:[a-z][a-z0-9]*;))/';
		$marker  = 'wdkitamp' . md5( $value );
		$held    = preg_replace( $pattern, '${1}' . $marker, $value );
		$clean   = wp_kses_post( null === $held ? $value : $held );
		$undone  = preg_replace( $pattern, '${1}\\\\u0026', $clean );

		return str_replace( $marker, '\u0026amp;', null === $undone ? $clean : $undone );
	}
}

if ( ! function_exists( 'wdkit_import_post_meta' ) ) {

	/**
	 * Restore a template's custom post meta (`meta_key => array( value )`) on an imported post.
	 *
	 * The list comes from a cloud template or preset body, so every key and value is checked:
	 *  - only the Nexter `nxt-*` keys the exporter writes are accepted, in sanitize_key() form; any
	 *    other key (core, Elementor or third-party meta) is skipped, not renamed;
	 *  - serialized values are unserialized with allowed_classes => false (no object injection,
	 *    CWE-502), and objects are dropped;
	 *  - values are kept as exported only when the current user (or, on cron, the post author) may
	 *    post unfiltered HTML, the same rule core applies to post content; otherwise every string
	 *    is passed through wp_kses_post();
	 *  - values are wp_slash()ed because add/update_post_meta() unslash them, which would otherwise
	 *    strip the escapes out of JSON.
	 *
	 * @since 2.8.7
	 *
	 * @param int   $post_id   Post to write to.
	 * @param mixed $meta_list Decoded custom_meta (array or object).
	 * @param bool  $overwrite Update keys that already hold a value (false: only fill empty keys).
	 * @return int Number of meta keys written.
	 */
	function wdkit_import_post_meta( $post_id, $meta_list, $overwrite = false ) {
		$post_id = absint( $post_id );

		if ( is_object( $meta_list ) ) {
			$meta_list = json_decode( wp_json_encode( $meta_list ), true );
		}

		if ( empty( $post_id ) || empty( $meta_list ) || ! is_array( $meta_list ) ) {
			return 0;
		}

		$keep_raw = current_user_can( 'unfiltered_html' );
		if ( ! $keep_raw && wp_doing_cron() ) {
			$author   = (int) get_post_field( 'post_author', $post_id );
			$keep_raw = $author && user_can( $author, 'unfiltered_html' );
		}
		$written  = 0;

		foreach ( $meta_list as $meta_key => $meta_val ) {
			if ( ! is_string( $meta_key ) || 0 !== strpos( $meta_key, 'nxt-' ) || sanitize_key( $meta_key ) !== $meta_key ) {
				continue;
			}

			if ( is_protected_meta( $meta_key, 'post' ) || ! is_array( $meta_val ) || ! array_key_exists( 0, $meta_val ) ) {
				continue;
			}

			$value = $meta_val[0];
			if ( is_string( $value ) && is_serialized( $value ) ) {
				$value = unserialize( $value, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- allowed_classes => false: no object can be instantiated. maybe_unserialize() takes no options.
			}

			if ( is_object( $value ) ) {
				continue;
			}

			if ( ! $keep_raw ) {
				$value = wdkit_sanitize_deep( $value, 'wp_kses_post' );
			}

			if ( '' === get_post_meta( $post_id, $meta_key, true ) ) {
				add_post_meta( $post_id, $meta_key, wp_slash( $value ) );
				++$written;
			} elseif ( $overwrite ) {
				update_post_meta( $post_id, $meta_key, wp_slash( $value ) );
				++$written;
			}
		}

		return $written;
	}
}
