<?php
/**
 * Abilities: Licence credit and storage overview (read-only). Activating, deleting and syncing keys are WDesignKit Pro abilities.
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit();
}

// Abilities need the WordPress Abilities API (WordPress 6.9+); the loader only includes this
// file when it exists, the guard keeps the file safe on its own.
if (!function_exists('wp_register_ability')) {
    return;
}


// ──────────────────────────────────────────────────────────────────────────────
// Licence Credit & Storage Overview
// ──────────────────────────────────────────────────────────────────────────────

wp_register_ability('wdesignkit/licence-overview', [
    'label'       => __('WDesignKit Licence Credit & Storage Overview', 'wdesignkit'),
    'description' => __(
        'Returns a combined overview of the locally stored WDesignKit licence record (plan, expiry, status) plus current AI credit balance fetched from the cloud. Set refresh: true to fetch fresh credit data; omit it to use locally cached licence data only.',
        'wdesignkit',
    ),
    'category'    => 'wdesignkit',
    'input_schema' => [
        'type'       => 'object',
        'properties' => [
            'refresh' => [
                'type'        => 'boolean',
                'description' => 'When true, fetches fresh AI credit data from the cloud (requires login). Defaults to false.',
            ],
        ],
        'additionalProperties' => false,
    ],
    'output_schema' => [
        'type'       => 'object',
        'properties' => [
            'success'       => ['type' => 'boolean'],
            'message'       => ['type' => 'string'],
            'licence'       => ['type' => ['object', 'null']],
            'credits'       => ['type' => ['object', 'null']],
            'credits_fresh' => ['type' => 'boolean'],
        ],
    ],
    'execute_callback'    => 'wdesignkit_mcp_licence_overview',
    'permission_callback' => 'wdesignkit_mcp_permission_callback',
    'meta' => [
        'public'       => true,
        'show_in_rest' => true,
        'mcp'          => ['public' => true],
        'annotations'  => [
            'instructions' => implode("\n", [
                'Returns the stored licence record and optionally live AI credit balance.',
                'licence is read from the wdkit_licence_data WordPress option (cached after activate/sync).',
                'Only plan and status fields are returned; the licence key is shown as its last four characters (key_last4) and customer details are never returned.',
                'Set refresh: true to fetch fresh credit data from the cloud — requires login.',
                'Use wdesignkit/sync-licence to refresh the licence record itself.',
            ]),
            'readonly'    => true,
            'destructive' => false,
            'idempotent'  => true,
        ],
    ],
]);

// ──────────────────────────────────────────────────────────────────────────────
// Callbacks
// ──────────────────────────────────────────────────────────────────────────────

function wdesignkit_mcp_licence_overview(array $input): array {
    $refresh = (bool) ($input['refresh'] ?? false);

    // Always read locally cached licence data
    $licence = wdesignkit_mcp_licence_public_fields(get_option('wdkit_licence_data', null));

    $credits       = null;
    $credits_fresh = false;

    if ($refresh) {
        if (!defined('WDKIT_SERVER_API_URL')) {
            return [
                'success'       => false,
                'message'       => 'WDesignKit plugin is not active.',
                'licence'       => $licence,
                'credits'       => null,
                'credits_fresh' => false,
            ];
        }

        $auth = wdesignkit_mcp_template_get_auth();
        if (empty($auth['logged_in'])) {
            return [
                'success'       => false,
                'message'       => $auth['message'] ?? 'Not logged in — cannot fetch fresh credit data. Set refresh: false to view cached licence only.',
                'licence'       => $licence,
                'credits'       => null,
                'credits_fresh' => false,
            ];
        }

        $cloud = wdesignkit_mcp_template_cloud_call('ai/credits/get', ['token' => $auth['token']], 'form');

        if (!empty($cloud['success'])) {
            $credits       = wdesignkit_mcp_licence_public_credits($cloud['data'] ?? null);
            $credits_fresh = true;
        }
    }

    $has_data = $licence !== null || $credits !== null;

    return [
        'success'       => true,
        'message'       => $has_data
            ? 'Licence overview loaded.' . ($credits_fresh ? ' Credits fetched fresh from cloud.' : ' Use refresh: true to fetch live credit data.')
            : 'No local licence data found. Activate a licence with wdesignkit/activate-licence first.',
        'licence'       => $licence,
        'credits'       => $credits,
        'credits_fresh' => $credits_fresh,
    ];
}

/**
 * The parts of the stored licence record an agent may see.
 *
 * Abilities results reach the AI client and its logs, so the full key and the
 * customer's name and email never leave the site: only the plan and status
 * fields, and the key's last four characters so a human can tell keys apart.
 *
 * @param mixed $record Stored wdkit_licence_data.
 * @return array|null
 */
function wdesignkit_mcp_licence_public_fields($record): ?array {
    if (!is_array($record)) {
        return null;
    }

    $fields = ['success', 'license', 'item_name', 'expires', 'license_limit', 'site_count', 'user_type', 'price_id'];
    $public = array_intersect_key($record, array_flip($fields));

    // The key is stored under different names depending on how it was saved.
    foreach (['ApiKey', 'api_key', 'licencekey', 'licence_key', 'key', 'item_api_key'] as $name) {
        $key = isset($record[$name]) && is_string($record[$name]) ? trim($record[$name]) : '';
        if ('' !== $key) {
            $public['key_last4'] = strlen($key) > 4 ? substr($key, -4) : '';
            break;
        }
    }

    return $public;
}

/**
 * The parts of the cloud credit response an agent may see.
 *
 * Only the counters and limits: account identifiers such as the user id stay
 * out of AI client logs, for the same reason as the licence fields above.
 *
 * @param mixed $data The "data" member of the ai/credits/get response.
 * @return array|null
 */
function wdesignkit_mcp_licence_public_credits($data): ?array {
    if (is_object($data)) {
        $data = json_decode(wp_json_encode($data), true);
    }

    if (!is_array($data)) {
        return null;
    }

    $public = array_intersect_key($data, array_flip(['credits', 'monthly_daily_limit', 'total_credits_limit', 'site_limit', 'site_limit_type']));

    if (isset($public['credits']) && is_array($public['credits'])) {
        // Counters only: numbers, never the ids the record carries.
        $public['credits'] = array_filter(
            array_diff_key($public['credits'], array_flip(['id', 'user_id', 'email', 'created_at', 'updated_at'])),
            static function ($value) {
                return is_numeric($value) || is_bool($value) || null === $value;
            }
        );
    }

    return $public;
}

