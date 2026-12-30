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

namespace theme_eadtraining\output;

use action_link;
use core\navigation\views\view;
use lang_string;
use moodle_page;
use moodle_url;
use navigation_node;

/**
 * Creates a navbar for boost that allows easy control of the navbar items.
 *
 * @package   theme_eadtraining
 * @copyright 2025 Eduardo Kraus {@link https://eduardokraus.com}
 * @copyright based on work by 2021 Adrian Greeve <adrian@moodle.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class navbar implements \renderable {

    /** @var array The individual items of the navbar. */
    protected $items = [];
    /** @var moodle_page The current moodle page. */
    protected $page;
    /** @var array Breadcrumb visibility settings. */
    protected $breadcrumbsettings = [];

    /**
     * Takes a navbar object and picks the necessary parts for display.
     *
     * @param \moodle_page $page The current moodle page.
     */
    public function __construct(\moodle_page $page) {
        $this->page = $page;
        foreach ($this->page->navbar->get_items() as $item) {
            $this->items[] = $item;
        }
        $this->load_breadcrumb_settings();
        $this->prepare_nodes_for_boost();
    }

    /**
     * Loads the breadcrumb visibility settings.
     */
    protected function load_breadcrumb_settings(): void {
        $this->breadcrumbsettings = [
            "showmycoursescourses" => get_config("theme_eadtraining", "breadcrumb_show_mycourses_courses"),
            "showcategories" => get_config("theme_eadtraining", "breadcrumb_show_categories"),
            "showcourse" => get_config("theme_eadtraining", "breadcrumb_show_course"),
            "shownavigationduplicates" => get_config("theme_eadtraining", "breadcrumb_show_navigation_duplicates"),
            "showsections" => get_config("theme_eadtraining", "breadcrumb_show_sections"),
            "shownolinkitems" => get_config("theme_eadtraining", "breadcrumb_show_no_link_items"),
        ];
    }

    /**
     * Returns whether a breadcrumb setting is enabled.
     *
     * @param string $key The setting key.
     *
     * @return bool
     */
    protected function is_breadcrumb_setting_enabled(string $key): bool {
        return !empty($this->breadcrumbsettings[$key]);
    }

    /**
     * Prepares the navigation nodes for use with boost.
     */
    protected function prepare_nodes_for_boost(): void {
        global $PAGE;

        // Site administration pages (/admin/...) show the way there (Site administration > Users > Cohorts), even the steps
        // that are also in the sidebar or the tabs, so it's clear how the page was reached.
        // Also the Site administration pages outside /admin/ (Manage badges, Manage courses and categories...): their
        // path starts at the Site administration node.
        $adminpath = $this->page->has_set_url() && strpos($this->page->url->get_path(), '/admin/') !== false;
        $rootitem = $this->get_item('root');
        $adminpath = $adminpath || ($rootitem && $rootitem->type == \navigation_node::TYPE_SITE_ADMIN);

        // Remove the navbar nodes that already exist in the primary navigation menu. Not on the site's own pages (outside a
        // course): their path starts at Home, as in Site administration.
        if (!$adminpath && $this->page->course->id != SITEID && !$this->is_breadcrumb_setting_enabled("shownavigationduplicates")) {
            $this->remove_items_that_exist_in_navigation($PAGE->primarynav);
        }

        // Defines whether section items with an action should be removed by default.
        $removesections = !$this->is_breadcrumb_setting_enabled("showsections");

        if ($this->page->context->contextlevel == CONTEXT_COURSECAT) {
            // Remove the 'Permissions' navbar node in the Check permissions page.
            if ($this->page->pagetype === 'admin-roles-check') {
                $this->remove('permissions');
            }
            if ($this->page->pagetype === 'course-edit') {
                $this->order_add_course_path();
            }
        }
        if ($this->page->context->contextlevel == CONTEXT_COURSE) {
            $courseformat = course_get_format($this->page->course);
            if (method_exists($courseformat, "can_sections_be_removed_from_navigation")) {
                $removesections = $courseformat->can_sections_be_removed_from_navigation();
            }
            // Remove any duplicate navbar nodes.
            $this->remove_duplicate_items();

            // Remove 'My courses' and 'Courses' if we are in the course context.
            if (!$this->is_breadcrumb_setting_enabled("showmycoursescourses")) {
                $this->remove('mycourses');
                $this->remove('courses');
            }
            // Remove the course category breadcrumb nodes.
            if (!$this->is_breadcrumb_setting_enabled("showcategories")) {
                foreach ($this->items as $key => $item) {
                    // Remove if it is a course category breadcrumb node.
                    $this->remove($item->key, \breadcrumb_navigation_node::TYPE_CATEGORY);
                }
            }
            // Remove the course breadcrumb node.
            if (
                !$this->is_breadcrumb_setting_enabled("showcourse") &&
                strpos($this->page->pagetype, 'course-view-section-') !== 0
            ) {
                $this->remove($this->page->course->id, \breadcrumb_navigation_node::TYPE_COURSE);
            }
            // Remove the navbar nodes that already exist in the secondary navigation menu.
            if (!$this->is_breadcrumb_setting_enabled("shownavigationduplicates")) {
                $this->remove_items_that_exist_in_navigation($PAGE->secondarynav);
            }

            switch ($this->page->pagetype) {
                case 'group-groupings':
                case 'group-grouping':
                case 'group-overview':
                case 'group-assign':
                    // Remove the 'Groups' navbar node in the Groupings, Grouping, group Overview and Assign pages.
                    $this->remove('groups');
                case 'backup-backup':
                case 'backup-restorefile':
                case 'backup-copy':
                case 'course-reset':
                    // Remove the 'Import' navbar node in the Backup, Restore, Copy course and Reset pages.
                    $this->remove('import');
                case 'course-user':
                    $this->remove('mygrades');
                    $this->remove('grades');
            }
        }

        // Remove 'My courses' if we are in the module context.
        if ($this->page->context->contextlevel == CONTEXT_MODULE) {
            if (!$this->is_breadcrumb_setting_enabled("showmycoursescourses")) {
                $this->remove('mycourses');
                $this->remove('courses');
            }
            // Remove the course category breadcrumb nodes.
            if (!$this->is_breadcrumb_setting_enabled("showcategories")) {
                foreach ($this->items as $key => $item) {
                    // Remove if it is a course category breadcrumb node.
                    $this->remove($item->key, \breadcrumb_navigation_node::TYPE_CATEGORY);
                }
            }
            $courseformat = course_get_format($this->page->course);
            if (method_exists($courseformat, "can_sections_be_removed_from_navigation")) {
                $removesections = $courseformat->can_sections_be_removed_from_navigation();
                if ($removesections) {
                    // If the course sections are removed, we need to add the anchor of current section to the Course.
                    $coursenode = $this->get_item($this->page->course->id);
                    if (!is_null($coursenode) && $this->page->cm->sectionnum !== null) {
                        $coursenode->action = course_get_format($this->page->course)->get_view_url($this->page->cm->sectionnum);
                    }
                }
            }
        }

        if ($this->page->context->contextlevel == CONTEXT_SYSTEM) {
            // Remove the navbar nodes that already exist in the secondary navigation menu.
            if (!$adminpath && !$this->is_breadcrumb_setting_enabled("shownavigationduplicates")) {
                $this->remove_items_that_exist_in_navigation($PAGE->secondarynav);
            }
        }

        // The Site administration home is admin/search.php, a hidden admin page named "Search": core adds it to the
        // path, giving "Site administration > Search". There it names the open tab instead ("General" when the page
        // loads; amd/src/admin_tab_breadcrumb.js follows the tabs, which switch in the page); after a search it reads
        // "Search results".
        if ($adminpath && preg_match('~/admin/search\.php$~', $this->page->url->get_path())) {
            $searchnode = $this->get_item('search');
            if ($searchnode && trim((string) $this->page->url->get_param('query')) !== '') {
                $searchnode->text = get_string('searchresults', 'admin');
            } else if ($searchnode) {
                $searchnode->text = get_string('general');
                $searchnode->add_attribute('data-region', 'admintab-breadcrumb');
                $this->page->requires->js_call_amd('theme_eadtraining/admin_tab_breadcrumb', 'init');
            }
        }

        $this->remove_repeated_names();
        if ($adminpath) {
            $this->add_admin_tab();
            $this->remove_admin_groups();
        }

        // Set the designated one path for courses.
        $mycoursesnode = $this->get_item('mycourses');
        if (!is_null($mycoursesnode)) {
            $url = new \moodle_url('/my/courses.php');
            $mycoursesnode->action = $url;
            $mycoursesnode->text = get_string('mycourses');
        }

        $this->remove_no_link_items(
            $removesections,
            !$this->is_breadcrumb_setting_enabled("shownolinkitems")
        );

        // Don't display the navbar if there is only one item. Apparently this is bad UX design.
        if ($this->item_count() <= 1) {
            $this->clear_items();
            return;
        }

        // Make sure that the last item is not a link. Not sure if this is always a good idea.
        $this->remove_last_item_action();
    }

    /**
     * "Add a new course" (course/edit.php in a category): core builds Courses > categories > Manage courses and
     * categories > Add a new course. Put "Manage courses and categories" before the categories, and point the
     * categories at their management page, which lists their courses:
     * Courses > Manage courses and categories > Parent > Category > Add a new course.
     */
    protected function order_add_course_path(): void {
        $manageurl = new \moodle_url('/course/management.php');
        $manage = null;
        $categories = [];
        $before = [];
        $after = [];
        foreach ($this->items as $item) {
            // The category nodes are shared with any other navbar built for this page, and already point at
            // management.php?categoryid=X if one was: check the type first and match the management URL exactly.
            if ($item->type == \breadcrumb_navigation_node::TYPE_CATEGORY) {
                $categories[] = $item;
            } else if ($item->action instanceof \moodle_url && $item->action->compare($manageurl, URL_MATCH_EXACT)) {
                $manage = $item;
            } else if (!$categories && !$manage) {
                $before[] = $item;
            } else {
                $after[] = $item;
            }
        }
        if (!$manage || !$categories) {
            return;
        }
        foreach ($categories as $category) {
            $category->action = new \moodle_url('/course/management.php', ['categoryid' => $category->key]);
        }
        $this->items = array_merge($before, [$manage], $categories, $after);
    }

    /**
     * Site administration pages reached from the General tab: put "General" after "Site administration", as the
     * other tabs (Users, Courses...) already are, e.g. Site administration > General > Badges > Manage badges.
     *
     * The tabs are built by core\navigation\views\secondary::load_admin_navigation(): a top-level admin category gets
     * its own tab when it is displayed and not a short branch; every other top-level item is on the General tab.
     */
    protected function add_admin_tab(): void {
        $index = null;
        foreach ($this->items as $i => $item) {
            if ($item->key === 'root' && $item->type == \navigation_node::TYPE_SITE_ADMIN) {
                $index = $i;
                break;
            }
        }
        $next = $index === null ? null : ($this->items[$index + 1] ?? null);
        if (!$next || $this->get_item('siteadmingeneral') || $next->key === 'search') {
            return;
        }
        $root = $this->page->settingsnav->find('root', \navigation_node::TYPE_SITE_ADMIN);
        if (!$root) {
            return;
        }
        $top = $root->get($next->key);
        if ($top && $top->display && !$top->is_short_branch()) {
            return; // A tab of its own (Users, Courses...), already in the path.
        }
        $general = new \breadcrumb_navigation_node([
            'text' => get_string('general'),
            'action' => new moodle_url('/admin/search.php', [], 'link' . $root->key),
            'key' => 'siteadmingeneral',
            'type' => \navigation_node::TYPE_CUSTOM,
        ]);
        array_splice($this->items, $index + 1, 0, [$general]);
    }

    /**
     * Some pages add their own name to the path (Browse list of users), which already ends with it: of two steps in a row with the same name, only the last stays.
     */
    protected function remove_repeated_names(): void {
        foreach ($this->items as $i => $item) {
            $next = $this->items[$i + 1] ?? null;
            if ($next && (string) $item->text === (string) $next->text) {
                unset($this->items[$i]);
            }
        }
        $this->items = array_values($this->items);
    }

    /**
     * Site administration: the path is the way there, the tab and then the page (Site administration > Users > Cohorts),
     * without the groups the page is listed under (Accounts, Activity modules...). A group's own page keeps its name.
     */
    protected function remove_admin_groups(): void {
        $tab = null;
        foreach ($this->items as $i => $item) {
            if ($item->key === 'root' && $item->type == \navigation_node::TYPE_SITE_ADMIN) {
                $tab = $i + 1;
            } else if ($tab !== null && $i > $tab && !$item->is_last() && $item->action instanceof moodle_url
                    && str_ends_with($item->action->get_path(), '/admin/category.php')) {
                unset($this->items[$i]);
            }
        }
        $this->items = array_values($this->items);
    }

    /**
     * Get all the boostnavbaritem elements.
     *
     * @return boostnavbaritem[] Theme navbar items.
     */
    public function get_items(): array {
        return $this->items;
    }

    /**
     * Removes all navigation items out of this boost navbar
     */
    protected function clear_items(): void {
        $this->items = [];
    }

    /**
     * Retrieve a single navbar item.
     *
     * @param string|int $key The identifier of the navbar item to return.
     *
     * @return \breadcrumb_navigation_node|null The navbar item.
     */
    protected function get_item($key): ?\breadcrumb_navigation_node {
        foreach ($this->items as $item) {
            if ($key === $item->key) {
                return $item;
            }
        }
        return null;
    }

    /**
     * Counts all of the navbar items.
     *
     * @return int How many navbar items there are.
     */
    protected function item_count(): int {
        return count($this->items);
    }

    /**
     * Remove a boostnavbaritem from the boost navbar.
     *
     * @param string|int $itemkey An identifier for the boostnavbaritem
     * @param int|null $itemtype An additional type identifier for the boostnavbaritem (optional)
     */
    protected function remove($itemkey, ?int $itemtype = null): void {

        $itemfound = false;
        foreach ($this->items as $key => $item) {
            if ($item->key === $itemkey) {
                // If a type identifier is also specified, check whether the type of the breadcrumb item matches the
                // specified type. Skip if types to not match.
                if (!is_null($itemtype) && $item->type !== $itemtype) {
                    continue;
                }
                unset($this->items[$key]);
                $itemfound = true;
                break;
            }
        }
        if (!$itemfound) {
            return;
        }

        $itemcount = $this->item_count();
        if ($itemcount <= 0) {
            return;
        }

        $this->items = array_values($this->items);
        // Set the last item to last item if it is not.
        $lastitem = $this->items[$itemcount - 1];
        if (!$lastitem->is_last()) {
            $lastitem->set_last(true);
        }
    }

    /**
     * Removes the action from the last item of the boostnavbaritem.
     */
    protected function remove_last_item_action(): void {
        $item = end($this->items);
        $item->action = null;
        reset($this->items);
    }

    /**
     * Returns the second last navbar item. This is for use in the mobile view where we are showing just the second
     * last item in the breadcrumb navbar.
     *
     * @return breakcrumb_navigation_node|null The second last navigation node.
     */
    public function get_penultimate_item(): ?\breadcrumb_navigation_node {
        $number = $this->item_count() - 2;
        return ($number >= 0) ? $this->items[$number] : null;
    }

    /**
     * Remove items that have no actions associated with them and optionally remove items that are sections.
     *
     * The only exception is the last item in the list which may not have a link but needs to be displayed.
     *
     * @param bool $removesections Whether section items should be also removed (only applies when they have an action)
     * @param bool $removenolinkitems Whether items without links should be removed
     */
    protected function remove_no_link_items(bool $removesections = true, bool $removenolinkitems = true): void {
        foreach ($this->items as $key => $value) {
            $shouldremove = false;

            if ($removenolinkitems && !$value->has_action()) {
                $shouldremove = true;
            }

            if ($removesections && $value->type == \navigation_node::TYPE_SECTION) {
                $shouldremove = true;
            }

            if (!$value->is_last() && $shouldremove) {
                unset($this->items[$key]);
            }
        }
        $this->items = array_values($this->items);
    }

    /**
     * Remove breadcrumb items that already exist in a given navigation view.
     *
     * This method removes the breadcrumb items that have a text => action match in a given navigation view
     * (primary or secondary).
     *
     * @param view $navigationview The navigation view object.
     */
    protected function remove_items_that_exist_in_navigation(view $navigationview): void {
        // Loop through the navigation view items and create a 'text' => 'action' array which will be later used
        // to compare whether any of the breadcrumb items matches these pairs.
        $navigationviewitems = [];
        foreach ($navigationview->children as $child) {
            [$childtext, $childaction] = $this->get_node_text_and_action($child);
            if ($childaction) {
                $navigationviewitems[$childtext] = $childaction;
            }
        }
        // Loop through the breadcrumb items and if the item's 'text' and 'action' values matches with any of the
        // existing navigation view items, remove it from the breadcrumbs.
        foreach ($this->items as $item) {
            [$itemtext, $itemaction] = $this->get_node_text_and_action($item);
            if ($itemaction) {
                if (array_key_exists($itemtext, $navigationviewitems) &&
                    $navigationviewitems[$itemtext] === $itemaction) {
                    $this->remove($item->key);
                }
            }
        }
    }

    /**
     * Remove duplicate breadcrumb items.
     *
     * This method looks for breadcrumb items that have identical text and action values and removes the first item.
     */
    protected function remove_duplicate_items(): void {
        $taken = [];
        // Reverse the order of the items before filtering so that the first occurrence is removed instead of the last.
        $filtereditems = array_values(array_filter(array_reverse($this->items), function($item) use (&$taken) {
            [$itemtext, $itemaction] = $this->get_node_text_and_action($item);
            if ($itemaction) {
                if (array_key_exists($itemtext, $taken) && $taken[$itemtext] === $itemaction) {
                    return false;
                }
                $taken[$itemtext] = $itemaction;
            }
            return true;
        }));
        // Reverse back the order.
        $this->items = array_reverse($filtereditems);
    }

    /**
     * Helper function that returns an array of the text and the outputted action url (if exists) for a given
     * navigation node.
     *
     * @param navigation_node $node The navigation node object.
     *
     * @return array
     */
    protected function get_node_text_and_action(navigation_node $node): array {
        $text = $node->text instanceof lang_string ? $node->text->out() : $node->text;
        $action = null;
        if ($node->has_action()) {
            if ($node->action instanceof moodle_url) {
                $action = $node->action->out();
            } else if ($node->action instanceof action_link) {
                $action = $node->action->url->out();
            } else {
                $action = $node->action;
            }
        }
        return [$text, $action];
    }
}
