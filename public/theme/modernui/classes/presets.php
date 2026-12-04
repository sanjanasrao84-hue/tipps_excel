<?php
namespace theme_modernui;

defined('MOODLE_INTERNAL') || die();

/**
 * The ready-made design presets. Admin can pick one and still change any value.
 */
class presets {
    // Default preset: the "Learning Management" palette (octet.design), colours in brand-site order
    // #fbfcfe, #e2e6ee, #eeac5c, #c08cee, #1572fe, #292940.
    const DEFAULT = 'learningmanagement';

    public static function all(): array {
        return [
            'learningmanagement' => ['primary' => '#1572FE', 'accent' => '#EEAC5C', 'background' => '#FBFCFE', 'font' => 'inter',   'radius' => 'medium'],
            // Education-specific palettes (octet.design/colors/industry-specific/education).
            'eduinfographics'    => ['primary' => '#8450CB', 'accent' => '#EAB901', 'background' => '#F7E8CF', 'font' => 'poppins', 'radius' => 'medium'],
            'stemeducation'      => ['primary' => '#B07C59', 'accent' => '#3E4441', 'background' => '#C3A693', 'font' => 'system',  'radius' => 'sharp'],
            'eduplaytime'        => ['primary' => '#1E7995', 'accent' => '#A17C58', 'background' => '#D3CABE', 'font' => 'roboto',  'radius' => 'rounded'],
            'eduseminar'         => ['primary' => '#2A3B3D', 'accent' => '#A8987A', 'background' => '#EEF0E9', 'font' => 'inter',   'radius' => 'medium'],
            'adulteducation'     => ['primary' => '#1F2129', 'accent' => '#BAAD9F', 'background' => '#E4E9EB', 'font' => 'system',  'radius' => 'sharp'],
            // Original presets, kept as additional options.
            'indigo'  => ['primary' => '#4F46E5', 'accent' => '#06B6D4', 'background' => '#F8FAFC', 'font' => 'inter',   'radius' => 'medium'],
            'emerald' => ['primary' => '#047857', 'accent' => '#F59E0B', 'background' => '#F6FBF9', 'font' => 'roboto',  'radius' => 'medium'],
            'sunset'  => ['primary' => '#C2410C', 'accent' => '#DB2777', 'background' => '#FFFBF7', 'font' => 'poppins', 'radius' => 'rounded'],
            'mono'    => ['primary' => '#111827', 'accent' => '#6B7280', 'background' => '#FFFFFF', 'font' => 'system',  'radius' => 'sharp'],
        ];
    }

    public static function get(string $key): array {
        $all = self::all();
        return $all[$key] ?? $all[self::DEFAULT];
    }
}
