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
