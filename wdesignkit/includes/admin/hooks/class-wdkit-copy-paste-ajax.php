<?php
/**
 * Cross-Domain Copy Paste AJAX Handler for WDesignKit
 *
 * Handles server-side logic for the cross-domain copy/paste feature.
 * Supports Elementor, Gutenberg, and Bricks builders.
 *
 * @link    https://wdesignkit.com/
 * @since   2.3.4
 *
 * @package wdesignkit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Wdkit_Copy_Paste_Ajax' ) ) {

	/**
	 * Wdkit_Copy_Paste_Ajax
	 *
	 * @since 2.3.4
	 */
	class Wdkit_Copy_Paste_Ajax {

		/**
		 * Member Variable
		 *
		 * @var instance
		 */
		private static $instance;

		/**
		 * Initiator
		 */
		public static function get_instance() {
			if ( ! isset( self::$instance ) ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		/**
		 * Constructor - register AJAX hooks
		 */
		public function __construct() {
			// Elementor media import (cross-domain image re-upload)
			add_action( 'wp_ajax_wdkit_cp_media_import', array( $this, 'wdkit_cp_media_import' ) );

			// Enable widgets/blocks on paste
			add_action( 'wp_ajax_wdkit_cp_live_paste', array( $this, 'wdkit_cp_live_paste' ) );

			// Check which WDesignKit widget IDs are installed locally.
			add_action( 'wp_ajax_wdkit_cp_check_widgets', array( $this, 'wdkit_cp_check_widgets' ) );
		}

		/**
		 * Check which WDesignKit custom widget IDs are installed locally for
		 * a given builder. Returns the missing list along with a friendly
		 * name (pulled from the widget's stored JSON when available) so the
		 * editor popup can show meaningful labels while it triggers
		 * downloads.
		 *
		 * Request:
		 *   POST kit_nonce
		 *   POST builder      = 'elementor' | 'gutenberg'
		 *   POST widget_ids   = JSON array of widget IDs *without* the wb- prefix
		 *
		 * Response:
		 *   { success: true, data: { installed: [...], missing: [{w_unique, name}] } }
		 *
		 * @since 2.3.5
		 */
		public function wdkit_cp_check_widgets() {

			// Verify nonce.
			if ( ! ( check_ajax_referer( 'wdkit_cp_nonce', 'kit_nonce', false ) || check_ajax_referer( 'wdkit_nonce', 'kit_nonce', false ) ) ) {
				wp_send_json_error( array( 'message' => __( 'Security check failed.', 'wdesignkit' ) ), 403 );
				return;
			}

			// Capability check — only users who can edit posts (i.e. anyone
			// who can reach the Elementor/Gutenberg editor) should hit this.
			// The endpoint only reads the local widget folder, no mutation.
			if ( ! current_user_can( 'edit_posts' ) ) {
				wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'wdesignkit' ) ), 403 );
				return;
			}

			$builder = isset( $_POST['builder'] ) ? sanitize_key( wp_unslash( $_POST['builder'] ) ) : '';
			// A JSON list of slug-like widget ids; each id is also regex-validated below.
			$raw_ids = isset( $_POST['widget_ids'] ) ? sanitize_text_field( wp_unslash( $_POST['widget_ids'] ) ) : '[]';

			// Whitelist builders — anything else gets rejected outright.
			if ( ! in_array( $builder, array( 'elementor', 'gutenberg' ), true ) ) {
				wp_send_json_error( array( 'message' => __( 'Invalid builder.', 'wdesignkit' ) ) );
				return;
			}

			// Defensive size cap — the editor sends a small list; refuse
			// anything that looks like an abuse attempt before we even
			// json_decode it.
			if ( ! is_string( $raw_ids ) || strlen( $raw_ids ) > 32768 ) {
				wp_send_json_error( array( 'message' => __( 'Payload too large.', 'wdesignkit' ) ) );
				return;
			}

			$widget_ids = wdkit_decode_json( $raw_ids, 'sanitize_text_field', true, array() );
			if ( ! is_array( $widget_ids ) ) {
				$widget_ids = array();
			}

			// Normalise + strict-validate each id:
			//   1. Strip wb- prefix.
			//   2. Allow only [A-Za-z0-9_-] characters (widget IDs are
			//      slug-like by construction). Drop anything else.
			//   3. Drop empties.
			//   4. Dedupe.
			//   5. Cap at 200 ids per request.
			$widget_ids = array_values( array_unique( array_filter( array_map(
				function ( $id ) {
					$id = sanitize_text_field( (string) $id );
					if ( 0 === strpos( $id, 'wb-' ) ) {
						$id = substr( $id, 3 );
					}
					return preg_match( '/^[A-Za-z0-9_-]+$/', $id ) ? $id : '';
				},
				$widget_ids
			) ) ) );

			if ( count( $widget_ids ) > 200 ) {
				$widget_ids = array_slice( $widget_ids, 0, 200 );
			}

			if ( empty( $widget_ids ) ) {
				wp_send_json_success( array( 'installed' => array(), 'missing' => array() ) );
				return;
			}

			// Resolve the builder directory. WDKIT_BUILDER_PATH is a plugin
			// constant; we still validate that the resolved path stays inside
			// the constant base (defensive — $builder is whitelisted above so
			// this is belt-and-braces).
			if ( ! defined( 'WDKIT_BUILDER_PATH' ) ) {
				wp_send_json_success( array(
					'installed' => array(),
					'missing'   => array_map(
						function ( $id ) { return array( 'w_unique' => $id, 'name' => 'Widget ' . $id ); },
						$widget_ids
					),
				) );
				return;
			}

			$builder_dir = trailingslashit( WDKIT_BUILDER_PATH ) . $builder;
			$real_base   = realpath( WDKIT_BUILDER_PATH );
			$real_dir    = realpath( $builder_dir );

			// Ensure the resolved builder dir is actually within the plugin's
			// builder root. Refuse to scan otherwise.
			if ( ! $real_base || ! $real_dir || 0 !== strpos( $real_dir, $real_base ) ) {
				wp_send_json_success( array(
					'installed' => array(),
					'missing'   => array_map(
						function ( $id ) { return array( 'w_unique' => $id, 'name' => 'Widget ' . $id ); },
						$widget_ids
					),
				) );
				return;
			}

			// Pre-index installed widgets in a single pass so the lookup
			// per requested id is O(1) instead of O(folders) — relevant on
			// sites with many installed widgets.
			$index = $this->wdkit_cp_index_installed_widgets( $builder_dir );

			$installed = array();
			$missing   = array();

			foreach ( $widget_ids as $w_unique ) {
				if ( isset( $index[ $w_unique ] ) ) {
					$installed[] = $w_unique;
				} else {
					$missing[] = array(
						'w_unique' => $w_unique,
						'name'     => 'Widget ' . $w_unique,
					);
				}
			}

			wp_send_json_success( array(
				'installed' => $installed,
				'missing'   => $missing,
			) );
		}

		/**
		 * Build a lookup map of locally-installed widget IDs for a given
		 * builder. Keyed by widget_id, value is the resolved name when we
		 * can read it from the JSON manifest.
		 *
		 * @since 2.3.5
		 *
		 * @param string $builder_dir Absolute path to the builder folder.
		 * @return array<string,string>
		 */
		private function wdkit_cp_index_installed_widgets( $builder_dir ) {

			$map = array();

			if ( ! is_dir( $builder_dir ) ) {
				return $map;
			}

			$entries = @scandir( $builder_dir );
			if ( ! is_array( $entries ) ) {
				return $map;
			}

			foreach ( $entries as $entry ) {
				if ( '.' === $entry || '..' === $entry ) {
					continue;
				}

				$folder_path = $builder_dir . '/' . $entry;
				if ( ! is_dir( $folder_path ) ) {
					continue;
				}

				$widget_id   = '';
				$widget_name = '';

				// Conventional folder naming is `<name>_<widget_id>` — the
				// suffix is enough to populate the map fast.
				$us = strrpos( $entry, '_' );
				if ( false !== $us ) {
					$candidate = substr( $entry, $us + 1 );
					if ( preg_match( '/^[A-Za-z0-9_-]+$/', $candidate ) ) {
						$widget_id = $candidate;
					}
				}

				// Read the JSON manifest when present so we can surface a
				// friendly widget name to the user. Suppress errors — a
				// broken/missing manifest is non-fatal here.
				$json_files = glob( $folder_path . '/*.json' );
				if ( ! empty( $json_files ) ) {
					$json = wp_json_file_decode( $json_files[0], array( 'associative' => true ) );
					if ( is_array( $json ) && isset( $json['widget_data']['widgetdata'] ) ) {
						$wd = $json['widget_data']['widgetdata'];
						if ( ! empty( $wd['widget_id'] ) ) {
							$widget_id = (string) $wd['widget_id'];
						}
						if ( ! empty( $wd['name'] ) ) {
							$widget_name = (string) $wd['name'];
						}
					}
				}

				if ( '' !== $widget_id ) {
					$map[ $widget_id ] = $widget_name;
				}
			}

			return $map;
		}

		/**
		 * Cross-domain media import.
		 * Re-uploads images from pasted element data into the local media library.
		 *
		 * @since 2.3.4
		 */
		public function wdkit_cp_media_import() {

			// Verify nonce (do not die on first call so we control the
			// response shape).
			if ( ! ( check_ajax_referer( 'wdkit_cp_nonce', 'kit_nonce', false ) || check_ajax_referer( 'wdkit_nonce', 'kit_nonce', false ) ) ) {
				wp_send_json_error( array( 'message' => __( 'Security check failed.', 'wdesignkit' ) ), 403 );
				return;
			}

			// Require both edit_posts + upload_files — this endpoint sideloads
			// remote images into the local media library.
			if ( ! current_user_can( 'edit_posts' ) || ! current_user_can( 'upload_files' ) ) {
				wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'wdesignkit' ) ), 403 );
				return;
			}

			// Raw Elementor element-tree JSON. It is size-capped, then decoded and sanitized leaf by
			// leaf through wdkit_decode_json() below, before anything reads it.
			$copy_content = isset( $_POST['copy_content'] ) ? wp_unslash( $_POST['copy_content'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Elementor element JSON; sanitized recursively by wdkit_decode_json() below.

			if ( empty( $copy_content ) || ! is_string( $copy_content ) ) {
				wp_send_json_error( array( 'message' => __( 'Empty content.', 'wdesignkit' ) ) );
				return;
			}

			// Defensive size cap — copy/paste payloads are bounded by the
			// editor, but the endpoint is logged-in-admin only so a generous
			// limit is fine. 5 MiB protects against accidental DoS.
			if ( strlen( $copy_content ) > 5 * 1024 * 1024 ) {
				wp_send_json_error( array( 'message' => __( 'Payload too large.', 'wdesignkit' ) ) );
				return;
			}

			/*
			 * Element settings carry HTML, CSS and URLs by design, so the leaves cannot go through
			 * sanitize_text_field(). A user without unfiltered_html gets every string through
			 * wp_kses_post(), the same limit WordPress puts on the HTML such a user may save. A user
			 * with unfiltered_html may already put any markup into Elementor, so their strings are
			 * kept as they are. Keys are sanitized either way.
			 *
			 * Nothing here is written to post meta: the tree goes back to the editor, and
			 * Elementor saves it through its own document save when the user saves the page.
			 */
			$leaf_cb = current_user_can( 'unfiltered_html' ) ? array( __CLASS__, 'wdkit_cp_keep_string' ) : 'wp_kses_post';
			$decoded = wdkit_decode_json( $copy_content, $leaf_cb, true, null );
			if ( ! is_array( $decoded ) ) {
				wp_send_json_error( array( 'message' => __( 'Invalid JSON payload.', 'wdesignkit' ) ) );
				return;
			}

			// Only needed for Elementor — uses Elementor's DB + elements manager.
			if ( ! class_exists( '\Elementor\Plugin' ) ) {
				wp_send_json_error( array( 'message' => __( 'Elementor not active.', 'wdesignkit' ) ) );
				return;
			}

			$data = array( $decoded );
			$data = $this->wdkit_replace_element_ids( $data );
			// Elementor's importer saves whatever the remote URL returns (an HTML page reached via a
			// redirect lands as "image.png"). Run the same payload check the kit importer uses on
			// the file Elementor writes for each pasted image, and refuse anything that is not a
			// real image. Elementor names that file after the fetched URL's basename and writes it
			// straight after the fetch, so only that write is checked: files other plugins write
			// during the paste are left alone.
			if ( ! class_exists( 'Wdkit_Import_Images' ) ) {
				require_once WDKIT_INCLUDES . 'admin/class-wdkit-import-images.php';
			}
			$rejected         = false;
			$max_bytes        = Wdkit_Import_Images::MAX_IMAGE_BYTES;
			$expect_upload    = null;  // Basename of the pasted image just fetched, awaiting its write.
			$await_attachment = false; // That write was seen; the next attachment row is its own.
			$payload_guard    = static function ( $upload ) use ( &$rejected, &$expect_upload, &$await_attachment, $max_bytes ) {
				if ( ! is_array( $upload ) || ! isset( $upload['bits'], $upload['name'] ) || null === $expect_upload || (string) $upload['name'] !== $expect_upload ) {
					return $upload;
				}
				$expect_upload    = null;
				$await_attachment = true;
				if ( strlen( (string) $upload['bits'] ) > $max_bytes ) {
					$rejected = true;
					return __( 'The downloaded image is larger than the allowed size.', 'wdesignkit' );
				}
				if ( ! Wdkit_Import_Images::is_image_payload( $upload['bits'], $upload['name'] ) ) {
					$rejected = true;
					return __( 'The downloaded file is not a valid image.', 'wdesignkit' );
				}
				return $upload;
			};
			/*
			 * Elementor fetches each pasted image URL with wp_safe_remote_get(). Depending on the
			 * WordPress version that check misses link-local (cloud metadata) and CGNAT addresses,
			 * resolves IPv4 only, and never pins the address it checked, so any user who may
			 * upload files could make the server probe its internal network (QA SEC-S-01).
			 *
			 * Requests for a URL taken from this paste therefore follow the kit importer's rules:
			 * the host must resolve to public addresses only, every redirect target is checked the
			 * same way before it is followed, curl is pinned to the checked address on every hop,
			 * and the body is size-capped. The site's own host stays allowed, as it is in core,
			 * so images copied between pages of the same site (often on a private IP locally)
			 * still import. Other HTTP calls made meanwhile, by plugins reacting to the new
			 * attachments, are left alone.
			 */
			if ( ! function_exists( 'wdesignkit_validate_external_url' ) ) {
				require_once WDKIT_INCLUDES . 'abilities/class-wdk-ability-main.php';
			}
			$paste_urls = array();
			array_walk_recursive(
				$data,
				static function ( $value ) use ( &$paste_urls ) {
					if ( is_string( $value ) && preg_match( '#^https?://#i', $value ) ) {
						$paste_urls[ $value ]                       = true;
						$paste_urls[ html_entity_decode( $value ) ] = true;
					}
				}
			);
			$home_host   = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
			$is_own_host = static function ( $url ) use ( $home_host ) {
				$host = wp_parse_url( (string) $url, PHP_URL_HOST );
				return '' !== $home_host && is_string( $host ) && strtolower( trim( $host, '.' ) ) === $home_host;
			};
			$blocked_msg = __( 'The requested URL resolves to a disallowed or internal address.', 'wdesignkit' );
			// Set when a guarded request is let through: the very next Requests call is that
			// request, whatever form Requests rewrote its URL into (case, default port, IDN).
			$pending     = false;
			$cap_args    = static function ( $args, $url ) use ( $max_bytes, &$paste_urls, &$pending, &$expect_upload, &$await_attachment ) {
				if ( ! isset( $paste_urls[ (string) $url ] ) ) {
					return $args;
				}
				// A new pasted image starts here: drop whatever the previous one left behind (a
				// fetch Elementor did not write, an attachment row that was never inserted, a
				// request WP_Http gave up on before Requests ran).
				$pending          = false;
				$expect_upload    = null;
				$await_attachment = false;
				$args['_wdkit_paste_guard'] = true;
				$args['reject_unsafe_urls'] = true;
				$args['redirection']        = min( 3, isset( $args['redirection'] ) ? (int) $args['redirection'] : 5 );
				if ( empty( $args['limit_response_size'] ) || (int) $args['limit_response_size'] > $max_bytes + 1 ) {
					$args['limit_response_size'] = $max_bytes + 1;
				}
				return $args;
			};
			$url_guard   = static function ( $pre, $args, $url ) use ( $is_own_host, $blocked_msg, &$pending ) {
				if ( false !== $pre || empty( $args['_wdkit_paste_guard'] ) ) {
					return $pre;
				}
				if ( ! $is_own_host( $url ) && ! wdesignkit_validate_external_url( (string) $url ) ) {
					return new WP_Error( 'wdkit_blocked_url', $blocked_msg );
				}
				$pending = true;
				return $pre;
			};
			// Core never calls pre_http_request for a redirect, and passes the first URL to
			// http_api_curl on every hop. Check each redirect target on the request's own Requests
			// hooks, where a thrown exception becomes the WP_Error that wp_safe_remote_get() returns
			// (and where it works without curl too).
			$redirect_check = static function ( $location ) use ( $is_own_host, $blocked_msg ) {
				if ( $is_own_host( $location ) || wdesignkit_validate_external_url( (string) $location ) ) {
					return;
				}
				$exception = class_exists( '\WpOrg\Requests\Exception' ) ? '\WpOrg\Requests\Exception' : 'Requests_Exception';
				throw new $exception( esc_html( $blocked_msg ), 'wdkit_blocked_url' );
			};
			$hooked         = new SplObjectStorage();
			$watch_redirect = static function ( $url, $headers, $body, $type, $options ) use ( &$paste_urls, &$pending, $hooked, $redirect_check ) {
				$hooks   = isset( $options['hooks'] ) ? $options['hooks'] : null;
				$guarded = $pending || isset( $paste_urls[ (string) $url ] );
				$pending = false;
				if ( ! $guarded || ! is_object( $hooks ) || ! method_exists( $hooks, 'register' ) || $hooked->contains( $hooks ) ) {
					return;
				}
				$hooked->attach( $hooks );
				$hooks->register( 'requests.before_redirect', $redirect_check );
			};
			// A pasted image was fetched: Elementor writes it next, under the URL's basename.
			$note_fetch     = static function ( $response, $args, $url ) use ( &$expect_upload ) {
				$code = wp_remote_retrieve_response_code( $response );
				// Elementor writes the body when the code is 200 or missing.
				if ( ! empty( $args['_wdkit_paste_guard'] ) && ( '' === $code || 200 === (int) $code ) ) {
					$expect_upload = basename( (string) $url );
				}
				return $response;
			};
			$pin_hop        = static function ( $handle, $request, $url ) use ( $is_own_host ) {
				if ( empty( $request['_wdkit_paste_guard'] ) ) {
					return;
				}
				$hop = curl_getinfo( $handle, CURLINFO_EFFECTIVE_URL ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_getinfo
				if ( is_string( $hop ) && '' !== $hop ) {
					$url = $hop;
				}
				if ( ! $is_own_host( $url ) ) {
					wdesignkit_curl_pin_validated_ip( $handle, $request, $url );
				}
			};

			// Elementor still inserts an attachment row when the file write is refused (no file,
			// empty MIME, its source-image hash saved), and later pastes of the same URL reuse
			// it. Collect the attachment Elementor creates right after each checked write, so broken
			// ones can be removed. Runs first on add_attachment, so an attachment another plugin
			// creates from its own add_attachment callback is never taken for Elementor's.
			$created          = array();
			$track_attachment = static function ( $attachment_id ) use ( &$created, &$await_attachment ) {
				if ( $await_attachment ) {
					$await_attachment = false;
					$created[]        = (int) $attachment_id;
				}
			};
			add_filter( 'wp_upload_bits', $payload_guard );
			add_action( 'add_attachment', $track_attachment, PHP_INT_MIN );
			add_filter( 'http_response', $note_fetch, PHP_INT_MAX, 3 );
			add_filter( 'http_request_args', $cap_args, PHP_INT_MAX, 2 );
			add_filter( 'pre_http_request', $url_guard, PHP_INT_MAX, 3 );
			add_action( 'requests-requests.before_request', $watch_redirect, 10, 5 ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores
			add_action( 'http_api_curl', $pin_hop, 10, 3 );
			try {
				$data = $this->wdkit_import_media( $data );
			} finally {
				remove_filter( 'wp_upload_bits', $payload_guard );
				remove_action( 'add_attachment', $track_attachment, PHP_INT_MIN );
				remove_filter( 'http_response', $note_fetch, PHP_INT_MAX );
				remove_filter( 'http_request_args', $cap_args, PHP_INT_MAX );
				remove_filter( 'pre_http_request', $url_guard, PHP_INT_MAX );
				remove_action( 'requests-requests.before_request', $watch_redirect, 10 ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores
				remove_action( 'http_api_curl', $pin_hop, 10 );
			}

			$removed = array();
			foreach ( $created as $attachment_id ) {
				$file = get_attached_file( $attachment_id );
				$mime = (string) get_post_mime_type( $attachment_id );
				if ( empty( $file ) || ! file_exists( $file ) || 0 !== strpos( $mime, 'image/' ) ) {
					$removed[ $attachment_id ] = (string) wp_get_attachment_url( $attachment_id );
					delete_post_meta( $attachment_id, '_elementor_source_image_hash' );
					wp_delete_attachment( $attachment_id, true );
				}
			}

			// One bad image must not sink the whole paste: the rest is pasted, and any media
			// control that pointed at a removed attachment is emptied instead of left dangling.
			if ( ! empty( $removed ) ) {
				$data = self::wdkit_cp_blank_removed_media( $data, $removed );
			}

			wp_send_json_success( $data );
		}

		/**
		 * Leaf callback for wdkit_decode_json() when the user has unfiltered_html: the string is
		 * kept unchanged.
		 *
		 * @since 2.8.6
		 *
		 * @param string $value Leaf string from the pasted element tree.
		 * @return string
		 */
		public static function wdkit_cp_keep_string( $value ) {
			return (string) $value;
		}

		/**
		 * Empty every `{ id, url }` media value that points at an attachment removed after a
		 * failed paste download.
		 *
		 * @since 2.8.6
		 *
		 * @param mixed $node    Pasted element data, walked recursively.
		 * @param array $removed Removed attachment id => its former URL.
		 * @return mixed
		 */
		private static function wdkit_cp_blank_removed_media( $node, $removed ) {
			if ( ! is_array( $node ) ) {
				return $node;
			}

			if ( isset( $node['id'] ) && isset( $removed[ (int) $node['id'] ] ) && array_key_exists( 'url', $node ) ) {
				$node['id']  = '';
				$node['url'] = '';
				return $node;
			}

			foreach ( $node as $key => $child ) {
				$node[ $key ] = self::wdkit_cp_blank_removed_media( $child, $removed );
			}

			return $node;
		}

		/**
		 * Live paste handler — enables required widgets/blocks before pasting.
		 *
		 * @since 2.3.4
		 */
		public function wdkit_cp_live_paste() {

			if ( ! check_ajax_referer( 'wdkit_nonce', 'kit_nonce', false ) ) {
				wp_send_json( $this->wdkit_cp_response( false, __( 'Invalid nonce.', 'wdesignkit' ), __( 'Security check failed. Please refresh and try again.', 'wdesignkit' ) ) );
				return;
			}

			// `manage_options` is required because this endpoint can mutate
			// site-wide options (Elementor experiment flags).
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json( $this->wdkit_cp_response( false, __( 'Insufficient permissions.', 'wdesignkit' ), __( 'You do not have permission to perform this action.', 'wdesignkit' ) ) );
				return;
			}

			$type = isset( $_POST['type'] ) ? strtolower( sanitize_text_field( wp_unslash( $_POST['type'] ) ) ) : '';

			switch ( $type ) {
				case 'enable_elementor_container':
					$response = $this->wdkit_enable_elementor_container();
					break;

				default:
					$response = array( 'success' => true, 'message' => 'ok' );
					break;
			}

			wp_send_json( $response );
		}

		/**
		 * Enable Elementor flexbox container experiment if not already active.
		 *
		 * @since 2.3.4
		 * @return array
		 */
		private function wdkit_enable_elementor_container() {

			$option_value = get_option( 'elementor_experiment-container', false );

			// `update_option` handles both create and update cases — no need
			// to branch on `false`.
			if ( 'active' !== $option_value ) {
				update_option( 'elementor_experiment-container', 'active' );
			}

			$widgets_name = isset( $_POST['widgets_name'] ) ? array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['widgets_name'] ) ) : array();

			return array(
				'success'    => true,
				'widgets'    => $widgets_name,
				'extensions' => '',
			);
		}

		/**
		 * Replace all element IDs with fresh unique IDs to avoid conflicts.
		 *
		 * @since 2.3.4
		 *
		 * @param array $data Element data array.
		 * @return array
		 */
		private function wdkit_replace_element_ids( $data ) {

			return \Elementor\Plugin::instance()->db->iterate_data(
				$data,
				function ( $element ) {
					$element['id'] = \Elementor\Utils::generate_random_string();
					return $element;
				}
			);
		}

		/**
		 * Import media (images) from pasted element data into local media library.
		 *
		 * @since 2.3.4
		 *
		 * @param array $data Element data array.
		 * @return array
		 */
		private function wdkit_import_media( $data ) {

			return \Elementor\Plugin::instance()->db->iterate_data(
				$data,
				function ( $element_data ) {
					$element = \Elementor\Plugin::instance()->elements_manager->create_element_instance( $element_data );

					if ( ! $element ) {
						return $element_data;
					}

					return $this->wdkit_run_on_import( $element );
				}
			);
		}

		/**
		 * Run on_import on element and its controls to handle media URLs.
		 *
		 * @since 2.3.4
		 *
		 * @param object $element Elementor element instance.
		 * @return array
		 */
		private function wdkit_run_on_import( $element ) {

			$element_data = $element->get_data();
			$on_import    = 'on_import';

			if ( method_exists( $element, $on_import ) ) {
				$element_data = $element->{$on_import}( $element_data );
			}

			foreach ( $element->get_controls() as $control ) {
				$control_type = \Elementor\Plugin::instance()->controls_manager->get_control( $control['type'] );
				$control_name = $control['name'];

				if ( ! $control_type ) {
					return $element_data;
				}

				if ( method_exists( $control_type, $on_import ) ) {
					if ( isset( $element_data['settings'][ $control_name ] ) ) {
						$element_data['settings'][ $control_name ] = $control_type->{$on_import}(
							$element->get_settings( $control_name ),
							$control
						);
					}
				}
			}

			return $element_data;
		}

		/**
		 * Build a standard response array.
		 *
		 * @since 2.3.4
		 *
		 * @param bool   $success     Success flag.
		 * @param string $message     Short message.
		 * @param string $description Detailed description.
		 * @return array
		 */
		private function wdkit_cp_response( $success = false, $message = '', $description = '' ) {
			// Note: no esc_html() here. JSON encoding via wp_send_json handles
			// transport-layer escaping, and the client renders these strings
			// with textContent (never innerHTML), so double-escaping just
			// produces visible HTML entities on screen.
			return array(
				'success'     => (bool) $success,
				'message'     => (string) $message,
				'description' => (string) $description,
			);
		}
	}

	Wdkit_Copy_Paste_Ajax::get_instance();
}