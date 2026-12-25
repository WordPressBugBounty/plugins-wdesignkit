<?php
/**
 * Cloud login storage.
 *
 * The cloud login used to be a transient (`wdkit_auth_<key>`). With a persistent object cache
 * (Redis, Memcached, W3TC object cache) WordPress keeps transients only in that cache, so a
 * flush, restart or eviction silently logged the site out while the browser still showed the
 * user as signed in. The login is now a normal, non-autoloaded option that carries its own
 * expiry, and every reader and writer goes through these functions.
 *
 * A login still stored as a transient is moved over the first time it is read, so updating the
 * plugin does not log anyone out.
 *
 * @package WDesignKit
 * @since   2.8.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WDKIT_AUTH_OPTION_PREFIX' ) ) {
	define( 'WDKIT_AUTH_OPTION_PREFIX', 'wdkit_auth_session_' );
}

if ( ! function_exists( 'wdkit_auth_raw' ) ) {
	/**
	 * Read the stored record for a key: { data, expires } or null. Migrates a legacy transient.
	 *
	 * @param string $key Session key (the part after `wdkit_auth_`).
	 * @return array|null
	 */
	function wdkit_auth_raw( $key ) {
		$key = is_string( $key ) ? trim( $key ) : '';

		if ( '' === $key ) {
			return null;
		}

		$record = get_option( WDKIT_AUTH_OPTION_PREFIX . $key, null );

		if ( ! is_array( $record ) || ! isset( $record['data'] ) ) {
			/* Legacy transient: move it over with its remaining lifetime. */
			$legacy = get_transient( 'wdkit_auth_' . $key );

			if ( false === $legacy || empty( $legacy ) ) {
				return null;
			}

			/* With an object cache the timeout lives only in that cache, so this read finds
			 * nothing. Fall back to the lifetime a normal login is given (90 days) rather than a
			 * short one: those are exactly the sites this store exists for. */
			$timeout = (int) get_option( '_transient_timeout_wdkit_auth_' . $key );
			$expires = $timeout > 0 ? $timeout : time() + 7776000;

			$record = array(
				'data'    => $legacy,
				'expires' => $expires,
			);

			update_option( WDKIT_AUTH_OPTION_PREFIX . $key, $record, false );
			delete_transient( 'wdkit_auth_' . $key );
		}

		$record['expires'] = isset( $record['expires'] ) ? (int) $record['expires'] : 0;

		return $record;
	}
}

if ( ! function_exists( 'wdkit_auth_get' ) ) {
	/**
	 * Same contract as get_transient(): the stored login, or false when missing or expired.
	 *
	 * @param string $key Session key.
	 * @return mixed
	 */
	function wdkit_auth_get( $key ) {
		$record = wdkit_auth_raw( $key );

		if ( null === $record ) {
			return false;
		}

		if ( $record['expires'] && $record['expires'] < time() ) {
			wdkit_auth_prune( $key, $record['expires'] );

			return false;
		}

		return $record['data'];
	}
}

if ( ! function_exists( 'wdkit_auth_timeout' ) ) {
	/**
	 * Expiry timestamp of a stored login (even an expired one), or null when there is none.
	 *
	 * @param string $key Session key.
	 * @return int|null
	 */
	function wdkit_auth_timeout( $key ) {
		$record = wdkit_auth_raw( $key );

		return ( null !== $record && $record['expires'] ) ? $record['expires'] : null;
	}
}

if ( ! function_exists( 'wdkit_auth_set' ) ) {
	/**
	 * Same contract as set_transient().
	 *
	 * @param string $key   Session key.
	 * @param mixed  $data  Login data ({ user_email, token, ... }).
	 * @param int    $ttl   Lifetime in seconds.
	 * @return bool
	 */
	function wdkit_auth_set( $key, $data, $ttl ) {
		$key = is_string( $key ) ? trim( $key ) : '';

		if ( '' === $key ) {
			return false;
		}

		delete_transient( 'wdkit_auth_' . $key );

		update_option(
			WDKIT_AUTH_OPTION_PREFIX . $key,
			array(
				'data'    => $data,
				'expires' => time() + max( 1, (int) $ttl ),
			),
			false
		);

		return true;
	}
}

if ( ! function_exists( 'wdkit_auth_delete' ) ) {
	/**
	 * Same contract as delete_transient(). Also clears a legacy transient.
	 *
	 * @param string $key Session key.
	 * @return bool
	 */
	function wdkit_auth_delete( $key ) {
		$key = is_string( $key ) ? trim( $key ) : '';

		if ( '' === $key ) {
			return false;
		}

		delete_transient( 'wdkit_auth_' . $key );

		return delete_option( WDKIT_AUTH_OPTION_PREFIX . $key );
	}
}

if ( ! function_exists( 'wdkit_auth_prune' ) ) {
	/**
	 * Delete an expired login, but only if it is still the record that was found expired.
	 *
	 * A login can be written for the same key between the read and the delete; deleting
	 * blindly would erase it. Re-read the row straight from the database (the option cache may
	 * hold the old value) and leave it alone if its expiry changed.
	 *
	 * @param string $key     Session key.
	 * @param int    $expires Expiry of the record that was read.
	 * @return void
	 */
	function wdkit_auth_prune( $key, $expires ) {
		global $wpdb;

		$raw = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
				WDKIT_AUTH_OPTION_PREFIX . $key
			)
		);

		if ( null !== $raw ) {
			$current = maybe_unserialize( $raw );

			if ( ! is_array( $current ) || (int) ( $current['expires'] ?? 0 ) !== (int) $expires ) {
				wp_cache_delete( WDKIT_AUTH_OPTION_PREFIX . $key, 'options' );

				return;
			}
		}

		wdkit_auth_delete( $key );
	}
}

if ( ! function_exists( 'wdkit_auth_all' ) ) {
	/**
	 * Every stored login, legacy transients included (they are migrated on the way).
	 *
	 * Reads keys from the options table rather than from the cache: options always live in
	 * the database, so this finds them with or without an object cache.
	 *
	 * @return array<string,array{data:mixed,expires:int}> Keyed by session key; expired ones are deleted, not returned.
	 */
	function wdkit_auth_all() {
		global $wpdb;

		$names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( WDKIT_AUTH_OPTION_PREFIX ) . '%',
				$wpdb->esc_like( '_transient_wdkit_auth_' ) . '%'
			)
		);

		/* With an object cache, a login still stored as a transient has no options row, so
		 * the scan above cannot see it. Probe the keys the plugin records for its logins; reading
		 * one migrates it into the options table. */
		if ( wp_using_ext_object_cache() ) {
			$known = array( get_option( 'wdkit_mcp_session_user', '' ) );

			$user_id = get_current_user_id();
			if ( $user_id ) {
				$known[] = get_user_meta( $user_id, 'wdkit_mcp_session_user', true );

				$user = wp_get_current_user();
				if ( $user && $user->user_email && function_exists( 'wdesignkit_cloud_session_key' ) ) {
					$known[] = wdesignkit_cloud_session_key( $user->user_email );
				}
			}

			foreach ( $known as $known_key ) {
				if ( is_string( $known_key ) && '' !== trim( $known_key ) ) {
					$names[] = WDKIT_AUTH_OPTION_PREFIX . trim( $known_key );
				}
			}
		}

		$out = array();

		foreach ( (array) $names as $name ) {
			if ( 0 === strpos( $name, WDKIT_AUTH_OPTION_PREFIX ) ) {
				$key = substr( $name, strlen( WDKIT_AUTH_OPTION_PREFIX ) );
			} else {
				$key = substr( $name, strlen( '_transient_wdkit_auth_' ) );
			}

			if ( '' === $key || isset( $out[ $key ] ) ) {
				continue;
			}

			$record = wdkit_auth_raw( $key );

			if ( null === $record ) {
				continue;
			}

			/* Transients were cleaned up by WordPress once expired; options are not, so the
			 * scan prunes them as it goes instead of letting dead tokens pile up. */
			if ( $record['expires'] && $record['expires'] < time() ) {
				wdkit_auth_prune( $key, $record['expires'] );
				continue;
			}

			$out[ $key ] = $record;
		}

		return $out;
	}
}

if ( ! function_exists( 'wdkit_auth_account' ) ) {
	/**
	 * Which cloud account a token belongs to, as a hash: the same for every token of one
	 * account, '' when the token cannot be read.
	 *
	 * The token's signature is not checked here, so use this only to tell accounts apart
	 * (tokens the cloud has answered for, or stored logins), never to grant anything.
	 *
	 * @since 2.9.0
	 *
	 * @param mixed $token Cloud token (JWT).
	 * @return string
	 */
	function wdkit_auth_account( $token ) {
		$parts = is_string( $token ) ? explode( '.', $token ) : array();

		if ( 3 !== count( $parts ) ) {
			return '';
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- the payload of a JWT is base64url.
		$payload = json_decode( (string) base64_decode( strtr( $parts[1], '-_', '+/' ) ), true );
		$account = is_array( $payload ) && isset( $payload['sub'] ) && is_scalar( $payload['sub'] ) ? (string) $payload['sub'] : '';

		return '' === $account ? '' : substr( hash( 'sha256', 'wdkit_account|' . $account ), 0, 32 );
	}
}

if ( ! function_exists( 'wdkit_auth_tokens' ) ) {
	/**
	 * A token for every cloud account that is signed in on this site.
	 *
	 * @since 2.9.0
	 *
	 * @return array<string,string> Token by account (see wdkit_auth_account()).
	 */
	function wdkit_auth_tokens() {
		$tokens = array();

		foreach ( wdkit_auth_all() as $record ) {
			$token   = is_array( $record['data'] ) && isset( $record['data']['token'] ) ? $record['data']['token'] : '';
			$account = wdkit_auth_account( $token );

			if ( '' !== $account ) {
				$tokens[ $account ] = $token;
			}
		}

		return $tokens;
	}
}

if ( ! function_exists( 'wdkit_licence_store' ) ) {
	/**
	 * Store the licence record the cloud sent, and remember whose it is.
	 *
	 * A site has one record but can have several signed-in accounts, so a record that is not
	 * valid does not replace the valid one of another account.
	 *
	 * @since 2.9.0
	 *
	 * @param array $licence Sanitized licence record.
	 * @param mixed $token   Cloud token the record was received with.
	 * @return bool Whether it was stored.
	 */
	function wdkit_licence_store( $licence, $token ) {
		$account = wdkit_auth_account( $token );
		$owner   = (string) get_option( 'wdkit_licence_account', '' );

		// A record stored before 2.9.0 does not say whose it is, so it counts as another
		// account's while one is signed in.
		$others = '' !== $owner ? $owner !== $account : (bool) array_diff( array_keys( wdkit_auth_tokens() ), array( $account ) );

		if ( $others && ( ! isset( $licence['license'] ) || 'valid' !== $licence['license'] ) ) {
			$stored = get_option( 'wdkit_licence_data', array() );

			if ( is_array( $stored ) && isset( $stored['license'] ) && 'valid' === $stored['license'] ) {
				return false;
			}
		}

		update_option( 'wdkit_licence_account', $account, false );
		update_option( 'wdkit_licence_data', $licence, false );

		/** This action is documented in includes/class-wdkit-extension-api.php */
		do_action( 'wdkit_licence_synced', $licence );

		return true;
	}
}

if ( ! function_exists( 'wdkit_licence_forget' ) ) {
	/**
	 * Remove the stored licence record, unless it is another account's.
	 *
	 * @since 2.9.0
	 *
	 * @param mixed $token    Token of the account that has no licence, or is no longer signed in.
	 * @param bool  $released Whether the account released its key.
	 * @return bool Whether the record was removed.
	 */
	function wdkit_licence_forget( $token, $released = false ) {
		$account = wdkit_auth_account( $token );
		$owner   = (string) get_option( 'wdkit_licence_account', '' );

		if ( '' !== $owner ) {
			$keep = '' !== $account ? $owner !== $account : isset( wdkit_auth_tokens()[ $owner ] );
		} else {
			// A record stored before 2.9.0 does not say whose it is: that one account has no
			// licence, or signed out, proves nothing while another one is signed in.
			$keep = ! $released && array_diff( array_keys( wdkit_auth_tokens() ), array( $account ) );
		}

		if ( $keep ) {
			return false;
		}

		delete_option( 'wdkit_licence_data' );

		return true;
	}

	/**
	 * The note of whose record it was goes with the record.
	 *
	 * @since 2.9.0
	 *
	 * @return void
	 */
	function wdkit_licence_account_forget() {
		delete_option( 'wdkit_licence_account' );
	}

	add_action( 'delete_option_wdkit_licence_data', 'wdkit_licence_account_forget', 10, 0 );
}
