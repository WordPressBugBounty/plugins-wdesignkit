<?php
/**
 * Ability: Export a local WDesignKit widget as a ZIP archive and return its download URL.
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

wp_register_ability('wdesignkit/export-widget', [
    'label'       => __('Export WDesignKit Widget', 'wdesignkit'),
    'description' => __(
        'Packages a local widget\'s JSON config (and thumbnail image if present) into a ZIP archive inside the widget\'s own folder and returns the download URL. The resulting .zip can be imported on another site via wdesignkit/import-widget.',
        'wdesignkit',
    ),
    'category'    => 'wdesignkit',
    'input_schema' => [
        'type'       => 'object',
        'properties' => [
            'builder' => [
                'type'        => 'string',
                'description' => 'Builder type the widget belongs to.',
                'enum'        => ['elementor', 'gutenberg', 'gutenberg_core', 'bricks'],
            ],
            'folder' => [
                'type'        => 'string',
                'description' => 'Widget folder name (from wdesignkit/list-widgets).',
            ],
        ],
        'required' => ['builder', 'folder'],
        'additionalProperties' => false,
    ],
    'output_schema' => [
        'type'       => 'object',
        'properties' => [
            'success'      => ['type' => 'boolean'],
            'message'      => ['type' => 'string'],
            'download_url' => ['type' => 'string'],
            'zip_path'     => ['type' => 'string'],
        ],
    ],
    'execute_callback'    => 'wdesignkit_mcp_export_widget',
    'permission_callback' => 'wdesignkit_mcp_permission_callback',
    'meta' => [
        'public'       => true,
        'show_in_rest' => true,
        'mcp'          => ['public' => true],
        'annotations'  => [
            'instructions' => implode("\n", [
                'Creates a .wdk ZIP archive (JSON + thumbnail) for the named widget.',
                'Does NOT require cloud login — this is purely local.',
                'Returns a direct download_url (within the WP uploads directory) the user can click to save the file.',
                'Use wdesignkit/list-widgets to find the correct folder and builder values.',
            ]),
            'readonly'    => false,
            'destructive' => false,
            'idempotent'  => true,
        ],
    ],
]);

function wdesignkit_mcp_export_widget(array $input): array {
    // Timeout guard: local ZipArchive creation — purely filesystem, should be fast.

    if (!defined('WDKIT_BUILDER_PATH') || !defined('WDKIT_SERVER_PATH')) {
        return ['success' => false, 'message' => 'WDesignKit plugin is not active.'];
    }

    if (!class_exists('ZipArchive')) {
        return ['success' => false, 'message' => 'PHP ZipArchive extension is not available on this server.'];
    }

    $builder = sanitize_text_field((string) ($input['builder'] ?? ''));
    $folder  = sanitize_file_name((string) ($input['folder'] ?? ''));

    $allowed_builders = ['elementor', 'gutenberg', 'gutenberg_core', 'bricks'];
    if (!in_array($builder, $allowed_builders, true)) {
        return ['success' => false, 'message' => 'Invalid builder type.'];
    }

    $widget_dir = WDKIT_BUILDER_PATH . '/' . $builder . '/' . $folder;

    if (!is_dir($widget_dir)) {
        return ['success' => false, 'message' => "Widget folder not found: {$builder}/{$folder}"];
    }

    $real_widget = realpath($widget_dir);
    $real_base   = realpath(WDKIT_BUILDER_PATH);
    if (!$real_widget || !$real_base || strpos($real_widget, $real_base . DIRECTORY_SEPARATOR) !== 0) {
        return ['success' => false, 'message' => 'Invalid widget path.'];
    }

    $files = array_diff(@scandir($widget_dir) ?: [], ['.', '..']);

    $json_file = null;
    $img_file  = null;
    $img_ext   = null;

    foreach ($files as $f) {
        $ext = pathinfo($f, PATHINFO_EXTENSION);
        if ($ext === 'json') {
            $json_file = $widget_dir . '/' . $f;
        } elseif (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) && $img_file === null) {
            $img_file = $widget_dir . '/' . $f;
            $img_ext  = $ext;
        }
    }

    if (!$json_file || !file_exists($json_file)) {
        return ['success' => false, 'message' => "No JSON config found in widget folder {$builder}/{$folder}"];
    }

    $archive_name = str_replace('-', '_', $folder) . '.zip';

    // Inside the widget's own folder, not the shared builder directory. Written
    // alongside the files it contains, so an export is scoped to its widget
    // instead of leaving one .zip per exported widget mixed in among the widget
    // folders. Safe to keep here: every consumer of a widget folder selects by
    // extension — the loaders act on .php only, the thumbnail lookups on
    // jpg/jpeg/png/webp, this exporter on .json — so a .zip is inert to all of
    // them. ZipArchive::OVERWRITE plus a name derived from the folder means one
    // archive per widget at most, so repeated exports replace rather than pile up.
    $archive_path = $widget_dir . '/' . $archive_name;

    $zip = new ZipArchive();
    if ($zip->open($archive_path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        return ['success' => false, 'message' => 'Could not create ZIP archive. Check filesystem permissions.'];
    }

    $zip->addFile($json_file, str_replace('-', '_', $folder) . '.json');

    if ($img_file && file_exists($img_file)) {
        $zip->addFile($img_file, str_replace('-', '_', $folder) . '.' . $img_ext);
    }

    $zip->close();

    $download_url = WDKIT_SERVER_PATH . '/' . $builder . '/' . $folder . '/' . $archive_name;

    return [
        'success'      => true,
        'message'      => "Widget '{$folder}' packaged as {$archive_name}.",
        'download_url' => $download_url,
        'zip_path'     => $archive_path,
    ];
}
