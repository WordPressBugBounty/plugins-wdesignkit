<?php
/**
 * Abilities: Check plugin dependencies for WDesignKit widgets (read-only). Installing them is a WDesignKit Pro ability.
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

wp_register_ability('wdesignkit/check-dependencies', [
    'label'       => __('Check Widget Dependencies', 'wdesignkit'),
    'description' => __(
        'Checks if required plugins and themes are installed and active for WDesignKit widgets. Verifies Elementor, The Plus Addons, Nexter, Bricks, and other dependencies.',
        'wdesignkit',
    ),
    'category'    => 'wdesignkit',
    'input_schema' => [
        'type'       => 'object',
        'properties' => [
            'builder' => [
                'type'        => 'string',
                'description' => 'Check dependencies for a specific builder. Leave empty to check all.',
                'enum'        => ['', 'elementor', 'gutenberg', 'gutenberg_core', 'bricks'],
            ],
        ],
        'additionalProperties' => false,
    ],
    'output_schema' => [
        'type'       => 'object',
        'properties' => [
            'success'      => ['type' => 'boolean'],
            'dependencies' => ['type' => 'array'],
        ],
    ],
    'execute_callback'    => 'wdesignkit_mcp_check_dependencies',
    'permission_callback' => 'wdesignkit_mcp_permission_callback',
    'meta' => [
        'public'       => true,
        'show_in_rest' => true,
        'mcp'          => ['public' => true],
        'annotations'  => [
            'instructions' => implode("\n", [
                'Checks plugin/theme dependencies for WDesignKit widget building.',
                'Returns status of each dependency: active, installed_inactive, or not_installed.',
                '"installed_inactive" means the plugin/theme exists on disk but is not currently enabled.',
                'Each entry includes version (installed version string), minimum_required_version (minimum needed), and is_version_compatible (bool or null when not installed).',
                'is_version_compatible is null when the dependency is not installed (no version to compare).',
                'Missing plugins and themes must be installed and activated by the site administrator from the WordPress Plugins / Themes screens; this ability does not install them.',
                'Pro/premium plugins (marked is_pro: true) must be installed manually.',
            ]),
            'readonly'    => true,
            'destructive' => false,
            'idempotent'  => true,
        ],
    ],
]);


/**
 * Canonical dependency manifest — single source of truth for both check-dependencies
 * and install-dependency. Add or update entries here only; the callbacks derive their
 * allowed/pro slug lists automatically.
 *
 * Entry keys:
 *   name, slug, required_for, optional, pro, minimum_version
 *   plugin_file  — relative path used by is_plugin_active() (omit or '' for built-ins)
 *   builtin      — true for WordPress core (always active, no install needed)
 *   theme        — true for theme-based dependencies (checked via wp_get_themes())
 */
function wdesignkit_mcp_dependency_manifest(): array {
    return [
        'elementor' => [
            [
                'name'            => 'Elementor',
                'slug'            => 'elementor',
                'plugin_file'     => 'elementor/elementor.php',
                'required_for'    => 'elementor',
                'optional'        => false,
                'pro'             => false,
                'minimum_version' => '3.0.0',
            ],
            [
                'name'            => 'The Plus Addons for Elementor (Free)',
                'slug'            => 'the-plus-addons-for-elementor-page-builder',
                'plugin_file'     => 'the-plus-addons-for-elementor-page-builder/theplus_elementor_addon.php',
                'required_for'    => 'elementor',
                'optional'        => true,
                'pro'             => false,
                'minimum_version' => '5.0.0',
            ],
            [
                'name'            => 'The Plus Addons for Elementor (Pro)',
                'slug'            => 'theplus_elementor_addon',
                'plugin_file'     => 'theplus_elementor_addon/theplus_elementor_addon.php',
                'required_for'    => 'elementor',
                'optional'        => true,
                'pro'             => true,
                'minimum_version' => '5.0.0',
            ],
        ],
        'gutenberg' => [
            [
                'name'            => 'The Plus Addons for Block Editor (Free)',
                'slug'            => 'the-plus-addons-for-block-editor',
                'plugin_file'     => 'the-plus-addons-for-block-editor/the-plus-addons-for-block-editor.php',
                'required_for'    => 'gutenberg',
                'optional'        => true,
                'pro'             => false,
                'minimum_version' => '3.0.0',
            ],
        ],
        'gutenberg_core' => [
            // gutenberg_core uses native WordPress blocks — no extra dependencies required.
            [
                'name'            => 'WordPress (Core Block Editor)',
                'slug'            => 'wordpress-core',
                'plugin_file'     => '',
                'required_for'    => 'gutenberg_core',
                'optional'        => false,
                'pro'             => false,
                'builtin'         => true,
                'minimum_version' => '6.0.0',
            ],
            [
                'name'            => 'Nexter Extension',
                'slug'            => 'nexter-extension',
                'plugin_file'     => 'nexter-extension/nexter-extension.php',
                'required_for'    => 'gutenberg_core',
                'optional'        => true,
                'pro'             => false,
                'minimum_version' => '2.0.0',
            ],
        ],
        'bricks' => [
            [
                'name'            => 'Bricks Builder',
                'slug'            => 'bricks',
                'theme'           => true,
                'required_for'    => 'bricks',
                'optional'        => false,
                'pro'             => true,
                'minimum_version' => '1.5.0',
            ],
        ],
    ];
}

function wdesignkit_mcp_check_dependencies(array $input): array {
    // Guard against slow filesystem scans timing out on all-builders calls.
    wdesignkit_mcp_set_time_limit(60);

    if (!function_exists('is_plugin_active')) {
        include_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    $filter_builder = $input['builder'] ?? '';

    // Load the shared manifest — single source of truth.
    $all_deps = wdesignkit_mcp_dependency_manifest();

    $deps_to_check = [];
    if ($filter_builder !== '' && isset($all_deps[$filter_builder])) {
        $deps_to_check = $all_deps[$filter_builder];
    } else {
        foreach ($all_deps as $builder_deps) {
            $deps_to_check = array_merge($deps_to_check, $builder_deps);
        }
    }

    $results = [];

    // Hoist expensive lookups outside the loop — avoids repeated filesystem scans
    // that were causing ~4 min timeouts on all-builders calls.
    $all_plugins   = get_plugins();
    $all_themes    = wp_get_themes();
    $current_theme = get_stylesheet();
    $parent_theme  = get_template();

    foreach ($deps_to_check as $dep) {
        $min_version = $dep['minimum_version'] ?? '';

        // Built-in (WordPress core) — always active.
        if (!empty($dep['builtin'])) {
            $wp_version            = get_bloginfo('version');
            $is_version_compatible = ($min_version === '') ? null : version_compare($wp_version, $min_version, '>=');
            $results[] = [
                'name'                     => $dep['name'],
                'slug'                     => $dep['slug'],
                'status'                   => 'active',
                'version'                  => $wp_version,
                'minimum_required_version' => $min_version,
                'is_version_compatible'    => $is_version_compatible,
                'required_for'             => $dep['required_for'],
                'optional'                 => $dep['optional'] ?? false,
                'is_pro'                   => $dep['pro'] ?? false,
                'is_theme'                 => false,
            ];
            continue;
        }

        $status  = 'not_installed';
        $version = '';

        if (!empty($dep['theme'])) {
            // Check theme — uses pre-fetched $all_themes / $current_theme / $parent_theme.
            if ($current_theme === $dep['slug'] || $parent_theme === $dep['slug']) {
                $status  = 'active';
                $theme   = $all_themes[$dep['slug']] ?? null;
                $version = $theme ? ($theme->get('Version') ?: '') : '';
            } elseif (isset($all_themes[$dep['slug']])) {
                $status  = 'installed_inactive';
                $version = $all_themes[$dep['slug']]->get('Version') ?: '';
            }
        } else {
            // Check plugin.
            $plugin_file = $dep['plugin_file'] ?? '';
            if ($plugin_file && is_plugin_active($plugin_file)) {
                $status  = 'active';
                $version = $all_plugins[$plugin_file]['Version'] ?? '';
            } elseif ($plugin_file && isset($all_plugins[$plugin_file])) {
                $status  = 'installed_inactive';
                $version = $all_plugins[$plugin_file]['Version'] ?? '';
            }
        }

        // is_version_compatible is null when not installed (no version to compare).
        // When installed, compare against minimum_required_version if set.
        $is_version_compatible = null;
        if ($status !== 'not_installed' && $version !== '' && $min_version !== '') {
            $is_version_compatible = version_compare($version, $min_version, '>=');
        }

        $results[] = [
            'name'                     => $dep['name'],
            'slug'                     => $dep['slug'],
            'status'                   => $status,
            'version'                  => $version,
            'minimum_required_version' => $min_version,
            'is_version_compatible'    => $is_version_compatible,
            'required_for'             => $dep['required_for'],
            'optional'                 => $dep['optional'] ?? false,
            'is_pro'                   => $dep['pro'] ?? false,
            'is_theme'                 => $dep['theme'] ?? false,
        ];
    }

    return [
        'success'      => true,
        'dependencies' => $results,
    ];
}
