<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace theme_eadtraining\output\core_user;

use core_user\output\myprofile\category;
use core_user\output\myprofile\node;
use core_user\output\myprofile\tree;
use moodle_url;
use theme_eadtraining\local\palettes;

/**
 * The profile page (user/profile.php): instead of one card per category, one panel with a section menu on the left
 * (User details, Courses, ... and, on the user's own profile, Colour theme) and the chosen section on the right.
 *
 * Same profile tree as core (core_user\output\myprofile\manager): every node a plugin adds is shown.
 *
 * @package   theme_eadtraining
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class myprofile_renderer extends \core_user\output\myprofile\renderer {

    /** @var string[] Font Awesome icon per core category name; others get the default. */
    const ICONS = [
        'contact' => 'fa-id-card',
        'coursedetails' => 'fa-graduation-cap',
        'miscellaneous' => 'fa-shapes',
        'reports' => 'fa-chart-column',
        'administration' => 'fa-gear',
        'loginactivity' => 'fa-clock-rotate-left',
        'privacyandpolicies' => 'fa-shield-halved',
    ];

    /**
     * The whole profile.
     *
     * @param tree $tree
     * @return string
     */
    public function render_tree(tree $tree) {
        $sections = [];
        foreach ($tree->categories as $category) {
            if ($section = $this->section($category)) {
                $sections[] = $section;
            }
        }
        if ($colours = $this->colour_section()) {
            $sections[] = $colours;
        }
        if (!$sections) {
            return '';
        }
        $sections[0]['active'] = true;
        return $this->render_from_template('theme_eadtraining/profile_tree', [
            'uniqid' => \html_writer::random_id('pf'),
            'sections' => $sections,
        ]);
    }

    /**
     * One category as a section: details (label and value) and links.
     *
     * @param category $category
     * @return array|null Nothing to show: null.
     */
    protected function section(category $category): ?array {
        $rows = [];
        $links = [];
        $blocks = [];
        foreach ($category->nodes as $node) {
            $title = (string) $node->title;
            $content = (string) $node->content;
            $url = is_object($node->url) ? $node->url->out(false) : null;
            if ($content !== '' && $title !== '') {
                $rows[] = [
                    'label' => $title,
                    'url' => $url,
                    'value' => $content,
                ];
            } else if ($content !== '') {
                $blocks[] = ['html' => $content];
            } else if ($url) {
                $links[] = ['title' => $title, 'url' => $url];
            } else if ($title !== '') {
                $blocks[] = ['html' => s($title)];
            }
        }
        if (!$rows && !$links && !$blocks) {
            return null;
        }
        return [
            'id' => clean_param($category->name, PARAM_ALPHANUMEXT),
            'title' => $category->title,
            'icon' => self::ICONS[$category->name] ?? 'fa-circle-info',
            'hasrows' => (bool) $rows,
            'rows' => $rows,
            'haslinks' => (bool) $links,
            'links' => $links,
            'blocks' => $blocks,
        ];
    }

    /**
     * Colour theme: on the user's own profile, when users may pick their colours (theme setting).
     *
     * @return array|null
     */
    protected function colour_section(): ?array {
        global $USER;
        $context = $this->page->context;
        if ($context->contextlevel != CONTEXT_USER || (int) $context->instanceid !== (int) $USER->id
                || isguestuser() || !palettes::users_can_choose()) {
            return null;
        }
        $all = palettes::all();
        $mine = palettes::user_key();
        $current = $mine ?? palettes::active_key();
        $choices = [];
        foreach (palettes::USER_CHOICES as $key) {
            if (!isset($all[$key])) {
                continue;
            }
            $choices[] = [
                'key' => $key,
                'name' => get_string("colortheme_{$key}", 'theme_eadtraining'),
                'primary' => $all[$key]['primary'],
                'swatches' => array_map(fn($color) => ['color' => $color], $all[$key]['swatches']),
                'current' => $key === $current,
                'sitedefault' => $key === palettes::active_key(),
            ];
        }
        return [
            'id' => 'colours',
            'title' => get_string('mycolortheme', 'theme_eadtraining'),
            'icon' => 'fa-palette',
            'colours' => [
                'action' => (new moodle_url('/theme/eadtraining/mycolortheme.php'))->out(false),
                'sesskey' => sesskey(),
                'choices' => $choices,
                // Back to the site colours: only when the user picked their own.
                'canreset' => $mine !== null,
            ],
        ];
    }
}
