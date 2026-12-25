<?php
/**
 * Programmatic hooks for external plugins to trigger WDesignKit's kit import
 * and full site creation flows without duplicating any internal logic.
 *
 * ──────────────────────────────────────────────────────────────────────────
 * HOOK 1 — Single template fetch (building block)
 * ──────────────────────────────────────────────────────────────────────────
 *   $result = apply_filters( 'wdkit_import_kit_content', [], [
 *       'template_id'     => 'abc123',           // required
 *       'editor'          => 'elementor',         // 'elementor' | 'gutenberg'
 *       'website_kit'     => 'my-kit-slug',       // optional
 *       'api_type'        => 'import_template',      // cloud endpoint (note: import_kit_template has no cloud route)
 *       'custom_meta'     => false,               // restore nxt-* post meta
 *   ] );
 *
 * ──────────────────────────────────────────────────────────────────────────
 * HOOK 2 — Full site creation (master hook — use this from Sprout MCP)
 * ──────────────────────────────────────────────────────────────────────────
 *   $result = apply_filters( 'wdkit_create_full_site', [], [
 *       'kit_id'      => 'my-kit-slug',      // required — WDesignKit kit ID
 *       'editor'      => 'elementor',         // 'elementor' | 'gutenberg'
 *       'templates'   => [                    // required — list from cloud
 *           [
 *               'id'           => 'tpl-123',
 *               'title'        => 'Home|Landing',
 *               'type'         => 'page',        // 'page' | 'section'
 *               'wp_post_type' => 'page',
 *           ],
 *           // ... more templates
 *       ],
 *       'site_name'   => 'My Business',       // optional
 *       'tagline'     => 'We build things',   // optional
 *       'skip'        => ['reset_site'],       // optional steps to skip
 *   ] );
 *
 * Progress lifecycle (fire-and-forget — Sprout listens, WDesignKit fires):
 *   add_action( 'wdkit_site_step', function( $step, $status, $data ) { }, 10, 3 );
 *   $step   : 'reset_site' | 'plugin_settings' | 'theme_settings' |
 *             'import_pages' | 'enable_widgets' | 'finalize'
 *   $status : 'start' | 'done' | 'fail'
 *   $data   : context array for the step
 *
 * @package Wdesignkit
 * @since   2.3.1
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ─── Hook 1: single template fetch ──────────────────────────────────────────
add_filter( 'wdkit_import_kit_content', 'wdkit_handle_kit_import_hook', 10, 2 );

// ─── Hook 2: full site creation ─────────────────────────────────────────────
add_filter( 'wdkit_create_full_site', 'wdkit_handle_create_full_site', 10, 2 );

// ════════════════════════════════════════════════════════════════════════════
// HOOK 1 — Single template fetch
// ════════════════════════════════════════════════════════════════════════════

/**
 * Handle the wdkit_import_kit_content filter.
 * Fetches one template's JSON content from WDesignKit cloud.
 *
 * @param array $output Ignored — always overwritten.
 * @param array $args   Import arguments. Required: template_id.
 * @return array{success:bool,message:string,description:string,id:string,response:array}
 */
function wdkit_handle_kit_import_hook( array $output, array $args ): array {

	if ( ! class_exists( 'WDesignKit_Data_Query' ) ) {
		return [
			'success'     => false,
			'message'     => __( 'WDesignKit plugin is not loaded.', 'wdesignkit' ),
			'description' => '',
			'id'          => '',
			'response'    => [],
		];
	}

	$token = wdkit_kit_import_resolve_token();
	if ( ! wdkit_kit_import_can_authenticate( $token ) ) {
		return [
			'success'     => false,
			'message'     => __( 'Not logged in to WDesignKit cloud. Go to WP Admin → WDesignKit and click Login.', 'wdesignkit' ),
			'description' => '',
			'id'          => '',
			'response'    => [],
		];
	}

	$template_id = sanitize_text_field( (string) ( $args['template_id'] ?? '' ) );
	$editor      = sanitize_text_field( (string) ( $args['editor'] ?? 'elementor' ) );
	$website_kit = sanitize_text_field( (string) ( $args['website_kit'] ?? '' ) );
	// Default to 'import_template' — get_data() posts to api/wp/{api_type}, and there is NO
	// api/wp/import_kit_template route on the cloud (it 404s → "Unexpected response"). The
	// working endpoint is import_template, which is also what wdkit_import_kit_template() uses.
	$api_type    = sanitize_text_field( (string) ( $args['api_type'] ?? 'import_template' ) );
	$custom_meta = ! empty( $args['custom_meta'] );

	if ( $template_id === '' ) {
		return [
			'success'     => false,
			'message'     => __( 'template_id is required.', 'wdesignkit' ),
			'description' => '',
			'id'          => '',
			'response'    => [],
		];
	}

	// Mirrors $temp_args in wdkit_import_kit_template() exactly — only these
	// five keys are sent to the cloud for a kit import.
	$cloud_args = wdkit_kit_import_with_site_identity(
		[
			'token'       => $token,
			'template_id' => $template_id,
			'editor'      => $editor,
			'website_kit' => $website_kit,
			'unique_id'   => get_option( 'wdkit_unique_id', '' ),
		]
	);

	/**
	 * Fires just before WDesignKit makes the cloud import request.
	 *
	 * @param string $template_id Template ID being imported.
	 * @param array  $cloud_args  Arguments sent to the cloud API.
	 */
	do_action( 'wdkit_before_kit_import', $template_id, $cloud_args );

	$response = WDesignKit_Data_Query::get_data( $api_type, $cloud_args );

	if ( is_wp_error( $response ) ) {
		return [
			'success'     => false,
			'message'     => $response->get_error_message(),
			'description' => '',
			'id'          => $template_id,
			'response'    => [],
		];
	}

	if ( ! is_array( $response ) ) {
		return [
			'success'     => false,
			'message'     => __( 'Unexpected response from WDesignKit cloud.', 'wdesignkit' ),
			'description' => '',
			'id'          => $template_id,
			'response'    => [],
		];
	}

	// Cloud signals a soft failure via content === 'error' (line 2866 in class-api.php).
	if ( isset( $response['content'] ) && 'error' === $response['content'] ) {
		return [
			'success'     => false,
			'message'     => $response['message'] ?? 'Cloud returned a content error.',
			'description' => $response['description'] ?? '',
			'id'          => $template_id,
			'response'    => $response,
		];
	}

	// Restore nxt-* post meta onto the current post when custom_meta is requested.
	if ( $custom_meta && ! empty( $response['content'] ) ) {
		$current_post_id = get_the_ID();
		$decoded         = json_decode( (string) $response['content'], true );

		if ( $current_post_id && is_array( $decoded ) && ! empty( $decoded['custom_meta'] ) ) {
			// Key allow-list, object-safe unserialize, kses and slashing: see wdkit_import_post_meta().
			wdkit_import_post_meta( $current_post_id, $decoded['custom_meta'], true );
		}
	}

	$result = [
		'success'     => (bool) ( $response['success'] ?? ! empty( $response['content'] ) ),
		'message'     => $response['message'] ?? '',
		'description' => $response['description'] ?? '',
		'id'          => $template_id,
		'response'    => $response,
	];

	/**
	 * Fires after the kit import attempt completes.
	 *
	 * @param array  $result      Import result.
	 * @param string $template_id Template ID that was imported.
	 */
	do_action( 'wdkit_after_kit_import', $result, $template_id );

	return $result;
}

// ════════════════════════════════════════════════════════════════════════════
// HOOK 2 — Full site creation
// ════════════════════════════════════════════════════════════════════════════

/**
 * Handle the wdkit_create_full_site filter.
 *
 * Runs all 4 site-creation steps internally; fires wdkit_site_step actions
 * at start/done/fail of each step so external plugins can track progress
 * without knowing the internal sequence.
 *
 * @param array $output Ignored — always overwritten.
 * @param array $args {
 *   @type string   $kit_id     WDesignKit kit ID (required).
 *   @type string   $editor     'elementor' | 'gutenberg' (default: 'elementor').
 *   @type array    $templates  List of template objects from cloud (required).
 *   @type string   $site_name  Optional site title.
 *   @type string   $tagline    Optional site tagline.
 *   @type string[] $skip       Steps to skip: 'reset_site', 'plugin_settings',
 *                              'theme_settings', 'enable_widgets'.
 *   @type string   $session_id Optional. Pass a session id from a previous response to RESUME
 *                              that import: templates that already landed are skipped and only
 *                              the unfinished ones run. Omit to start a fresh import.
 *
 *   Optional and additive — omitting all of these gives exactly the previous behaviour:
 *   @type string   $import_type       'normal_import' | 'ai_import'.
 *   @type string   $site_type         Business/site type (required when import_type=ai_import).
 *   @type string   $site_description  Site description (required when import_type=ai_import).
 *   @type array    $ai_document       Pre-generated AI content: {pages, products, posts, taxonomy}.
 *   @type array    $images            Chosen stock images: [{url,width,height}].
 *   @type array    $products          Product records for WooCommerce.
 *   @type bool     $blog_post         Import blog posts (default true).
 *   @type array    $plugin_catalogue  Catalogue the templates' plugins_id resolve against.
 *   @type array    $site_global       Site-level globals (container width, body background).
 *   @type bool     $allow_destructive_cleanup  Default false. Gates every permanent deletion.
 *   @type string[] $approved_plugins  Plugin slugs the caller approves. Omit it to install every
 *                                     plugin the kit needs, as this hook always has; pass a list
 *                                     (even an empty one) and only those slugs are installed.
 * }
 * @return array{success:bool,message:string,site_url:string,home_page_id:int,shop_page_id:int,pages:array,steps:array,errors:array,session_id:string,status:string}
 */
function wdkit_handle_create_full_site( array $output, array $args ): array {

	// ── Guard ────────────────────────────────────────────────────────────────
	if ( ! class_exists( 'WDesignKit_Data_Query' ) ) {
		return wdkit_site_error( 'WDesignKit plugin is not loaded.' );
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		return wdkit_site_error( 'Insufficient permissions.' );
	}

	$token = wdkit_kit_import_resolve_token();
	if ( ! wdkit_kit_import_can_authenticate( $token ) ) {
		return wdkit_site_error( 'Not logged in to WDesignKit cloud. Go to WP Admin → WDesignKit and click Login.' );
	}

	if ( ! class_exists( 'Wdkit_Import_Bridge' ) ) {
		return wdkit_site_error( 'Import engine is not available.' );
	}

	// ── Delegate ─────────────────────────────────────────────────────────────
	// The three guards above are unchanged and still run first, in the same order, so an
	// unauthenticated or under-privileged caller gets the same refusal it always got.
	//
	// Everything after them used to be ~280 lines of inline sequence here. It is now
	// Wdkit_Import_Runner, reached through Wdkit_Import_Bridge, which preserves this
	// function's args, its `wdkit_site_step` events and its return shape. What the caller
	// gains is the work the inline version could not do: AI merge, image substitution and
	// sideload, taxonomy, WooCommerce products, blog posts, navigation rewriting, global
	// colours and typography, theme-builder conditions, and resume after a failure.
	//
	// Resume: the response now carries `session_id`. Passing it back as `session_id` on a
	// later call re-runs only the templates that did not finish.
	return Wdkit_Import_Bridge::create_full_site( $args );
}

// ════════════════════════════════════════════════════════════════════════════
// Shared helpers
// ════════════════════════════════════════════════════════════════════════════

/**
 * Add this site's own credential to a kit-content request.
 *
 * Kit content is normally authenticated with the signed-in account's JWT. A sandbox has no
 * signed-in account — it is created for the user, not by them — so the cloud accepts the site's
 * poll token instead, which already identifies both the site and the account that owns it.
 *
 * Sent alongside the JWT rather than in place of it: when both are present the cloud prefers the
 * JWT, so an ordinary logged-in site behaves exactly as before.
 *
 * @param array $args Cloud request arguments.
 * @return array The same arguments, with poll_token and site_url added when this site has one.
 */
function wdkit_kit_import_with_site_identity( array $args ): array {
	if ( ! class_exists( 'Wdkit_Import_Remote' ) ) {
		return $args;
	}

	return array_merge( $args, Wdkit_Import_Remote::cloud_identity() );
}

/**
 * Whether a kit-content request can be authenticated at all.
 *
 * Either credential is enough: an account JWT, or this site's own poll token.
 *
 * @param string $token Resolved cloud JWT, possibly ''.
 * @return bool
 */
function wdkit_kit_import_can_authenticate( string $token ): bool {
	if ( '' !== $token ) {
		return true;
	}

	return class_exists( 'Wdkit_Import_Remote' ) && array() !== Wdkit_Import_Remote::cloud_identity();
}

/**
 * Whether this site is a real WP Launcher sandbox (it was provisioned with its own poll token
 * under Wdkit_Import_Remote::SANDBOX_TOKEN_OPTION and never signs in).
 *
 * Not the same as wdkit_kit_import_can_authenticate( '' ): every registered site also holds
 * `wdkit_import_poll_token`, so that answer is true on ordinary sites too (WDK-N1).
 *
 * @return bool
 */
function wdkit_kit_import_is_sandbox(): bool {
	if ( ! class_exists( 'Wdkit_Import_Remote' ) ) {
		return false;
	}

	$token = get_option( Wdkit_Import_Remote::SANDBOX_TOKEN_OPTION, '' );

	return is_string( $token ) && '' !== trim( $token );
}

/**
 * Resolve an active WDesignKit cloud token without depending on the abilities system.
 * Checks current WP user's stored login first, then every stored login (wdkit_auth_all()).
 *
 * @return string Token string, or empty string if not logged in.
 */
function wdkit_kit_import_resolve_token(): string {
	// Shared with every cloud ability — see wdesignkit_mcp_find_auth_session() in
	// includes/abilities/class-wdk-ability-main.php. It checks the account recorded at login
	// first, so the session is found even though its transient is keyed off the CLOUD email
	// rather than the WordPress user's. The local lookup below only tried the WP user's key and
	// then an unordered LIMIT 10 scan, which reported "not logged in" straight after a
	// successful login on any site that had accumulated a few stored sessions.
	if ( function_exists( 'wdesignkit_mcp_find_auth_session' ) ) {
		$session = wdesignkit_mcp_find_auth_session();

		return ! empty( $session['found'] ) ? (string) $session['data']['token'] : '';
	}

	// Fallback for the (unexpected) case where the abilities loader has not run.
	$current_user = wp_get_current_user();
	if ( $current_user && $current_user->user_email ) {
		$key  = strstr( $current_user->user_email, '@', true );
		$data = wdkit_auth_get( $key );
		if ( ! empty( $data['token'] ) ) {
			return (string) $data['token'];
		}
	}

	foreach ( wdkit_auth_all() as $record ) {
		if ( $record['expires'] && $record['expires'] < time() ) {
			continue;
		}
		$data = $record['data'];
		if ( is_array( $data ) && ! empty( $data['token'] ) ) {
			return (string) $data['token'];
		}
	}

	return '';
}

/**
 * Ask the cloud whether a stored login token is still accepted.
 *
 * The site keeps its copy of the login for up to 90 days, but the cloud can stop accepting the
 * token long before that (a logout or password change elsewhere blacklists it). The site then
 * still looks signed in, the person walks through the whole wizard, and the import fails at
 * "Importing Site Content" with "Login Error" after plugins are already installed (WDK-05).
 * One cheap authenticated call before the import starts catches that up front.
 *
 * @param string $token Cloud token.
 * @return string 'valid', 'rejected' (the cloud refused the token), or 'unknown' (no answer:
 *                network error, timeout, unexpected reply - the import is not blocked on that).
 */
function wdkit_cloud_login_state( string $token ): string {
	if ( '' === $token ) {
		return 'rejected';
	}

	$response = wp_remote_post(
		WDKIT_SERVER_API_URL . 'api/wp/login/api',
		array(
			'timeout' => 15,
			/* Without this the API answers a refused token with an HTML 401 page, which the
			 * check below cannot tell apart from a WAF page. */
			'headers' => array( 'Accept' => 'application/json' ),
			'body'    => array(
				'token'    => $token,
				'site_url' => home_url(),
			),
		)
	);

	if ( is_wp_error( $response ) ) {
		return 'unknown';
	}

	$code = (int) wp_remote_retrieve_response_code( $response );

	/* A 401 is a refusal only when it is the WDesignKit API's own JSON answer. A plain page
	 * can come from a WAF or a basic-auth layer in front of the API, and treating that as a
	 * rejection would forget a login that is still valid. */
	if ( 401 === $code ) {
		return is_array( json_decode( (string) wp_remote_retrieve_body( $response ), true ) ) ? 'rejected' : 'unknown';
	}

	if ( 200 !== $code ) {
		return 'unknown';
	}

	$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

	if ( ! is_array( $body ) ) {
		return 'unknown';
	}

	if ( ! empty( $body['success'] ) ) {
		return 'valid';
	}

	$status = isset( $body['status'] ) ? (string) $body['status'] : '';

	/* The JWT middleware's three refusals. A generic 'failed' is deliberately not one of them:
	 * it is not specific to the token, and treating it as a refusal would block and log out a
	 * valid user. */
	if ( in_array( $status, array( 'Token is Expired', 'Token is Invalid', 'Authorization Token not found' ), true ) ) {
		return 'rejected';
	}

	return 'unknown';
}

/**
 * Forget every stored login that carries this token, so the site stops presenting a login the
 * cloud no longer accepts.
 *
 * @param string $token Cloud token.
 * @return void
 */
function wdkit_forget_cloud_token( string $token ): void {
	if ( '' === $token ) {
		return;
	}

	foreach ( wdkit_auth_all() as $key => $record ) {
		$data = is_object( $record['data'] ) ? (array) $record['data'] : $record['data'];

		if ( is_array( $data ) && isset( $data['token'] ) && hash_equals( (string) $data['token'], $token ) ) {
			wdkit_auth_delete( (string) $key );
		}
	}
}

/**
 * Ask the cloud whether it still accepts this site's own poll token.
 *
 * A site without a stored login fetches kit content with its poll token (Pro remote import, or
 * a sandbox). The token stays stored after the site was removed from the account, and then
 * every page is refused after the plugins and theme were installed. This makes the same
 * request the page import makes, for a template that does not exist: the cloud checks the
 * credential first, so nothing is imported or counted.
 *
 * @since 2.9.0
 *
 * @return string 'none' (no poll token), 'valid', 'rejected' or 'unknown' (no clear answer).
 */
function wdkit_cloud_site_state(): string {
	$identity = wdkit_kit_import_with_site_identity( array() );

	if ( empty( $identity['poll_token'] ) ) {
		return 'none';
	}

	$response = wp_remote_post(
		WDKIT_SERVER_API_URL . 'api/wp/import_template',
		array(
			'timeout' => 15,
			'headers' => array( 'Accept' => 'application/json' ),
			'body'    => array_merge( $identity, array( 'template_id' => 0 ) ),
		)
	);

	if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
		return 'unknown';
	}

	$body    = json_decode( (string) wp_remote_retrieve_body( $response ), true );
	$message = is_array( $body ) && isset( $body['message'] ) && is_string( $body['message'] ) ? $body['message'] : '';

	if ( 0 === strpos( $message, 'Login Error' ) || 'User Deactivated' === $message ) {
		return 'rejected';
	}

	return 'Invalid Template' === $message ? 'valid' : 'unknown';
}

/**
 * Whether the user has to log in to WDesignKit before a kit import can start.
 *
 * Asked before anything is installed or generated. When the cloud cannot be reached the answer
 * is no: only a refusal, or a site with nothing to authenticate with, stops an import.
 *
 * @since 2.9.0
 *
 * @return bool
 */
function wdkit_kit_import_login_required(): bool {
	$token    = wdkit_kit_import_resolve_token();
	$state    = '' === $token ? 'none' : wdkit_cloud_login_state( $token );
	$rejected = ( 'rejected' === $state );

	/* The refused login is forgotten below, so a second click on Import would find no
	 * login at all and go ahead. Remember the refusal for this user for a while. */
	$refused_key = 'wdkit_login_refused_' . get_current_user_id();
	if ( ! $rejected && 'none' === $state && get_transient( $refused_key ) ) {
		$rejected = true;
	}

	/* Written before the login is forgotten: the import screen asks twice at the same time (its
	 * AI check and the first stage), and the other request must not see a bare "no login". */
	if ( $rejected ) {
		set_transient( $refused_key, 1, 30 * MINUTE_IN_SECONDS );
	}

	/* A refused login is forgotten and the next stored one (another account on this
	 * site) is tried, so one dead token does not hide a working login. Bounded: each
	 * pass removes the token it rejected. */
	for ( $attempt = 0; 'rejected' === $state && $attempt < 5; $attempt++ ) {
		wdkit_forget_cloud_token( $token );
		$token = wdkit_kit_import_resolve_token();
		$state = '' === $token ? 'none' : wdkit_cloud_login_state( $token );
	}

	if ( 'valid' === $state ) {
		delete_transient( $refused_key );
	}

	if ( 'none' !== $state ) {
		return 'rejected' === $state;
	}

	/* No login left: the cloud refused the stored one (WDK-N1), or the site never had one while
	 * the browser still looks signed in (ClickUp 14ynqxzrh8e). A site the cloud knows by its
	 * own poll token (Pro remote import, sandbox) needs no login, as long as the cloud still
	 * accepts that token. */
	return $rejected || in_array( wdkit_cloud_site_state(), array( 'none', 'rejected' ), true );
}

/**
 * Build a standard error return for wdkit_create_full_site.
 *
 * @param string $message Human-readable error.
 * @return array
 */
function wdkit_site_error( string $message ): array {
	return [
		'success'      => false,
		'message'      => $message,
		'site_url'     => '',
		'home_page_id' => 0,
		'shop_page_id' => 0,
		'pages'        => [],
		'steps'        => [],
		'errors'       => [ [ 'message' => $message ] ],
	];
}
