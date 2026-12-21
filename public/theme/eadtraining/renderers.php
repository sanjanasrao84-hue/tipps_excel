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

/**
 * Class renderer
 *
 * @package   theme_eadtraining
 * @copyright 2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core_course\management\helper;

/**
 * Class renderer
 */
class theme_eadtraining_core_course_management_renderer extends core_course_management_renderer {
    /**
     * Renders the category listing.
     *
     * Also preloads the "Hide category?" warnings with the category name and course count in bold: core's
     * management JS reads them from M.str before asking the server, so no core string has to change.
     *
     * @param core_course_category|null $category The currently selected category if there is one.
     * @return string
     */
    public function category_listing(?core_course_category $category = null) {
        $strings = [];
        foreach (['hidecategorymany', 'hidecategoryone'] as $identifier) {
            $strings[$identifier] = str_replace(
                ['{$a->category}', '{$a->coursecount}'],
                ['<strong>{$a->category}</strong>', '<strong>{$a->coursecount}</strong>'],
                get_string($identifier)
            );
        }
        $this->page->requires->js_init_code(
            'M.str.core = M.str.core || {}; Object.assign(M.str.core, ' . json_encode($strings) . ');'
        );
        $html = parent::category_listing($category);

        // The "+" (new category) sits next to the title.
        $cancreate = ($category && $category->can_create_subcategory()) || core_course_category::can_create_top_level_category();
        $add = '';
        if ($cancreate) {
            $label = get_string('createnewcategory');
            $parent = $category ?? core_course_category::top();
            $add = html_writer::link(
                new moodle_url('/course/editcategory.php', ['parent' => $parent->id]),
                '<i class="fa fa-plus" aria-hidden="true"></i>' . html_writer::span($label, 'visually-hidden'),
                ['class' => 'cm-iconbtn', 'title' => $label]
            );
        }
        return $this->card_header($html, 'category-listing-title', get_string('categories'), $add);
    }

    /**
     * Puts the title of a core listing card in a header row with something at its end (a button, a badge).
     *
     * Core builds the whole card in one method; only its h3 is swapped, so the rest stays core's.
     *
     * @param string $html The card.
     * @param string $id The id of its h3.
     * @param string $title HTML of the new title.
     * @param string $extra HTML after the title.
     * @return string
     */
    protected function card_header(string $html, string $id, string $title, string $extra = ''): string {
        $pattern = '~<h3\b[^>]*\bid="' . preg_quote($id, '~') . '"[^>]*>.*?</h3>~s';
        $header = html_writer::div(
            html_writer::tag('h3', $title, ['id' => $id, 'class' => 'cm-card-title', 'tabindex' => '-1']) . $extra,
            'cm-card-header'
        );
        return preg_replace_callback($pattern, fn() => $header, $html, 1) ?? $html;
    }

    /**
     * Actions above the category tree: "Create new category" is the "+" in the card header (category_listing()).
     *
     * @param core_course_category|null $category The currently selected category if there is one.
     * @return string
     */
    public function category_listing_actions(?core_course_category $category = null) {
        if (!core_course_category::can_approve_course_requests()) {
            return '';
        }
        $link = html_writer::link(new moodle_url('/course/pending.php'), get_string('coursespending'));
        return html_writer::div($link, 'listing-actions category-listing-actions');
    }

    /**
     * A category's actions, all of them in its "..." menu (core shows hide and move as separate icons before it).
     *
     * @param core_course_category $category
     * @param array|null $actions
     * @return string
     */
    public function category_listitem_actions(core_course_category $category, ?array $actions = null) {
        $actions = $actions ?? helper::get_category_listitem_actions($category);
        if (!$actions) {
            return '';
        }
        $label = get_string('actionsmenu');
        $menu = new action_menu();
        $menu->set_menu_trigger(
            $this->output->pix_icon('t/edit_menu', '') . html_writer::span($label, 'visually-hidden'),
            'iconsmall actionmenu'
        );
        $menu->triggerattributes['title'] = $label;
        $menu->attributes['class'] .= ' category-item-actions item-actions';
        $menu->attributes['role'] = 'menubar';
        foreach ($actions as $key => $action) {
            $menu->add(new action_menu_link_secondary(
                $action['url'],
                $action['icon'],
                $action['string'],
                ['data-action' => $key, 'class' => 'action-' . $key]
            ));
        }
        return $this->render($menu);
    }

    /**
     * Renders the course listing with "Courses in <category>" and the number of courses in its header.
     *
     * @param core_course_category|null $category The currently selected category.
     * @param core_course_list_element|null $course The currently selected course.
     * @param int $page The page being displayed.
     * @param int $perpage The number of courses per page.
     * @param string|null $viewmode The view mode the page is in.
     * @return string
     */
    public function course_listing(
        ?core_course_category $category = null,
        ?core_course_list_element $course = null,
        $page = 0,
        $perpage = 20,
        $viewmode = 'default'
    ) {
        $html = parent::course_listing($category, $course, $page, $perpage, $viewmode);
        if ($category === null) {
            return $html;
        }
        return $this->card_header(
            $html,
            'course-listing-title',
            get_string('managecourses_coursesin', 'theme_eadtraining', $category->get_formatted_name()),
            html_writer::span($category->get_courses_count(), 'cm-count')
        );
    }

    /**
     * The top of the page: title, subtitle, view selector, course search and "Add a new course".
     *
     * @param \core_course\output\manage_categories_action_bar $actionbar
     * @return string
     */
    public function render_action_bar(\core_course\output\manage_categories_action_bar $actionbar): string {
        $data = $actionbar->export_for_template($this);
        $category = core_course_category::get((int) $this->page->url->get_param('categoryid'), IGNORE_MISSING);
        if (!$category || !$category->can_create_course()) {
            $category = core_course_category::get_nearest_editable_subcategory(core_course_category::top(), ['create']);
        }
        if ($category && $category->id) {
            $url = new moodle_url('/course/edit.php', ['category' => $category->id, 'returnto' => 'catmanage']);
            $data['addcourseurl'] = $url->out(false);
        }
        $data['issearch'] = $this->page->url->get_param('search') !== null;
        return $this->output->render_from_template('theme_eadtraining/course_management/header', $data);
    }

    /**
     * Renders the details of the selected course.
     *
     * What is shown, and to whom, is decided by core's helper: each detail and action is there only if the user may
     * see or do it.
     *
     * @param core_course_list_element $course The course to display details for.
     * @return string
     */
    public function course_detail(core_course_list_element $course) {
        global $DB;

        $details = helper::get_course_detail_array($course);
        // Core joins the entries of a list with line breaks.
        $lines = fn(string $key): array => array_values(array_filter(
            preg_split('~<br\s*/?>~', $details[$key]['value'] ?? ''),
            fn($line) => trim($line) !== ''
        ));

        $stats = [];
        foreach (['groupings' => 'fa-layer-group', 'groups' => 'fa-users'] as $key => $icon) {
            if (isset($details[$key])) {
                $stats[] = ['icon' => $icon, 'label' => $details[$key]['key'], 'value' => $details[$key]['value']];
            }
        }
        if (isset($details['roleassignments'])) {
            $stats[] = [
                'icon' => 'fa-user-tie',
                'label' => $details['roleassignments']['key'],
                'value' => $DB->count_records('role_assignments', ['contextid' => $course->get_context()->id]),
                'note' => implode(', ', $lines('roleassignments')),
            ];
        }

        $modules = [];
        if (isset($details['modulesused'])) {
            foreach (get_fast_modinfo($course->id)->get_used_module_names() as $modname => $name) {
                $modules[] = [
                    'name' => (string) $name,
                    'icon' => $this->output->image_url('monologo', 'mod_' . $modname)->out(false),
                ];
            }
        }
        $sections = [];
        foreach ($lines('sections') as $i => $name) {
            $sections[] = ['number' => $i + 1, 'name' => $name];
        }

        // The rest as label / value pairs, whatever core adds to them.
        $elsewhere = ['fullname', 'shortname', 'groupings', 'groups', 'roleassignments', 'enrolmentmethods', 'sections',
            'modulesused'];
        $pairs = [];
        foreach (array_diff_key($details, array_flip($elsewhere)) as $key => $detail) {
            $pairs[] = ['class' => $key, 'label' => $detail['key'], 'value' => $detail['value']];
        }

        $data = [
            'courseid' => $course->id,
            'visible' => $course->visible ? '1' : '0',
            'fullname' => $details['fullname']['value'],
            'shortname' => $details['shortname']['value'],
            'category' => $details['category']['value'],
            'actions' => $this->course_detail_actions($course),
            'hasstats' => (bool) $stats,
            'stats' => $stats,
            'pairs' => $pairs,
            'enrolment' => isset($details['enrolmentmethods']) ? ['methods' => $lines('enrolmentmethods')] : null,
            'modules' => isset($details['modulesused']) ? ['items' => $modules] : null,
            'sections' => isset($details['sections']) ? ['count' => count($sections), 'items' => $sections] : null,
        ];

        // Hiding or showing the course in the list (AJAX) also changes the status and the menu entry here.
        $this->page->requires->js_amd_inline(<<<'JS'
(function() {
    var detail = document.querySelector('.course-detail[data-id]');
    var item = detail && document.querySelector('.listitem-course[data-id="' + detail.dataset.id + '"]');
    if (item) {
        new MutationObserver(function() {
            detail.dataset.visible = item.dataset.visible;
        }).observe(item, {attributes: true, attributeFilter: ['data-visible']});
    }
})();
JS
        );
        return $this->output->render_from_template('theme_eadtraining/course_management/course_detail', $data);
    }

    /**
     * Renders the actions of the course details: View, Edit and Enrolled users as buttons, the rest in a "More" menu.
     *
     * @param core_course_list_element $course The course to display actions for.
     * @return string
     */
    public function course_detail_actions(core_course_list_element $course) {
        $actions = helper::get_course_detail_actions($course);
        if (!$actions) {
            return '';
        }
        // Core gives only the one that applies now; both are there so the menu can follow the list (course_detail()).
        foreach (['hide' => 'show', 'show' => 'hide'] as $has => $other) {
            if (isset($actions[$has])) {
                $actions[$other] = [
                    'url' => new moodle_url($actions[$has]['url'], ['action' => $other . 'course']),
                    'string' => get_string($other),
                ];
                break;
            }
        }
        $icons = [
            'view' => 'fa-arrow-up-right-from-square', 'edit' => 'fa-pen', 'enrolledusers' => 'fa-users',
            'hide' => 'fa-eye-slash', 'show' => 'fa-eye', 'backup' => 'fa-box-archive',
            'restore' => 'fa-clock-rotate-left', 'delete' => 'fa-trash-can',
        ];
        $items = [];
        foreach (array_intersect_key($icons, $actions) + $actions as $key => $unused) {
            $items[$key] = [
                'key' => $key,
                'url' => $actions[$key]['url']->out(false),
                'label' => $actions[$key]['string'],
                'icon' => $icons[$key] ?? 'fa-circle',
            ];
        }
        $data = array_intersect_key($items, array_flip(['view', 'edit', 'enrolledusers', 'delete']));
        $data['more'] = array_values(array_diff_key($items, $data));
        $data['divider'] = isset($data['delete']) && $data['more'];
        $data['hasmore'] = isset($data['delete']) || $data['more'];
        return $this->output->render_from_template('theme_eadtraining/course_management/course_detail_actions', $data);
    }

    /**
     * Renders the category bulk actions.
     *
     * @param core_course_category|null $category The currently selected category if there is one.
     * @return string
     */
    public function category_bulk_actions(?core_course_category $category = null) {
        $this->sync_bulk_action_buttons();
        $this->page->requires->js_call_amd('theme_eadtraining/category_sort', 'init');
        return parent::category_bulk_actions($category);
    }

    /**
     * Renders the course bulk actions.
     *
     * @param core_course_category $category The currently selected category.
     * @return string
     */
    public function course_bulk_actions(core_course_category $category) {
        $this->sync_bulk_action_buttons();
        return parent::course_bulk_actions($category);
    }

    /**
     * Keeps each bulk action button disabled while its select is.
     *
     * Core's moodle-course-management JS disables the "move to" and "sort by" selects until something is
     * selected but leaves the buttons enabled, so clicking one posts without the select and fails with
     * "A required parameter (movecategoriesto/movecoursesto/resortcategoriesby) was missing". An empty
     * "move to" choice would post 0 and move to the top level, so that disables the button too.
     *
     * @return void
     */
    protected function sync_bulk_action_buttons(): void {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        $this->page->requires->js_amd_inline(<<<'JS'
(function() {
    var pairs = {
        bulkmovecategories: 'menumovecategoriesto',
        bulkmovecourses: 'menumovecoursesto',
        bulksort: 'menuresortcategoriesby'
    };
    Object.keys(pairs).forEach(function(name) {
        var button = document.querySelector('input[name="' + name + '"]');
        var select = document.getElementById(pairs[name]);
        if (!button || !select) {
            return;
        }
        var sync = function() {
            button.disabled = select.disabled || select.value === '';
        };
        new MutationObserver(sync).observe(select, {attributes: true, attributeFilter: ['disabled']});
        select.addEventListener('change', sync);
        sync();
    });
})();
JS
        );
    }

    /**
     * Renders a category list item.
     *
     * This function gets called recursively to render sub categories.
     *
     * @param core_course_category $category The category to render as listitem.
     * @param core_course_category[] $subcategories The subcategories belonging to the category being rented.
     * @param int $totalsubcategories The total number of sub categories.
     * @param null $selectedcategory The currently selected category
     * @param int[] $selectedcategories The path to the selected category and its ID.
     * @return string
     * @throws Exception
     */
    public function category_listitem(
        core_course_category $category,
        array $subcategories,
        $totalsubcategories,
        $selectedcategory = null,
        $selectedcategories = []
    ) {
        $isexpandable = ($totalsubcategories > 0);
        $isexpanded = (!empty($subcategories));
        $activecategory = ($selectedcategory == $category->id);

        $attributes = [
            "class" => "listitem listitem-category list-group-item list-group-item-action",
            "data-id" => $category->id,
            "data-expandable" => $isexpandable ? "1" : "0",
            "data-expanded" => $isexpanded ? "1" : "0",
            "data-selected" => $activecategory ? "1" : "0",
            "data-visible" => $category->visible ? "1" : "0",
            "role" => "treeitem",
            "aria-expanded" => $isexpanded ? "true" : "false",
            // Read by core's management JS for the "Hide category?" confirmation.
            "data-course-count" => $category->get_courses_count(['recursive' => 1]),
            "data-category-name" => $category->get_formatted_name(),
        ];

        $text = $category->get_formatted_name();

        $textlabel = null;
        if (($parent = $category->get_parent_coursecat()) && $parent->id) {
            $a = (object) [
                "category" => $text,
                "parentcategory" => $parent->get_formatted_name(),
            ];
            $textlabel = get_string("categorysubcategoryof", "moodle", $a);
        }

        $showcheckbox = ($category->can_resort_subcategories() || $category->has_manage_capability());

        $viewcaturl = new moodle_url("/course/management.php", ["categoryid" => $category->id]);

        // Expand/collapse icon HTML (kept as HTML, injected via {{{icon}}}).
        if ($isexpanded) {
            $icon = $this->output->pix_icon(
                "t/switch_minus",
                get_string("collapse"),
                "moodle",
                ["class" => "tree-icon", "title" => ""]
            );
            $icon = html_writer::link(
                $viewcaturl,
                $icon,
                [
                    "class" => "float-start",
                    "data-action" => "collapse",
                    "title" => get_string("collapsecategory", "moodle", $text),
                    "aria-controls" => "subcategoryof" . $category->id,
                ]
            );
        } else if ($isexpandable) {
            $icon = $this->output->pix_icon(
                "t/switch_plus",
                get_string("expand"),
                "moodle",
                ["class" => "tree-icon", "title" => ""]
            );
            $icon = html_writer::link(
                $viewcaturl,
                $icon,
                [
                    "class" => "float-start",
                    "data-action" => "expand",
                    "title" => get_string("expandcategory", "moodle", $text),
                ]
            );
        } else {
            $icon = $this->output->pix_icon(
                "i/navigationitem",
                "",
                "moodle",
                ["class" => "tree-icon"]
            );
            $icon = html_writer::span($icon, "float-start");
        }

        $actions = helper::get_category_listitem_actions($category);
        $hasactions = !empty($actions) || $category->can_create_course();

        $nameclass = $hasactions ? "float-start categoryname aalink" : "float-start categoryname without-actions";

        $childrenhtml = "";
        if ($isexpanded) {
            $catatlevel = helper::get_expanded_categories($category->path);
            $catatlevel[] = array_shift($selectedcategories);
            $catatlevel = array_unique($catatlevel);

            foreach ($subcategories as $listitem) {
                $childcategories = (in_array($listitem->id, $catatlevel)) ? $listitem->get_children() : [];
                $childrenhtml .= $this->category_listitem(
                    $listitem,
                    $childcategories,
                    $listitem->get_children_count(),
                    $selectedcategory,
                    $selectedcategories
                );
            }
        }

        $countid = "course-count-" . $category->id;

        $data = [
            "attributes" => html_writer::attributes($attributes),
            "id" => $category->id,

            // Content.
            "name" => $text,
            "viewurl" => $viewcaturl->out(false),
            "nameclass" => $nameclass,
            "arialabel" => $textlabel,

            // Checkbox.
            "showcheckbox" => $showcheckbox,

            // Right side.
            "idnumber" => (string) $category->idnumber,
            "hasactions" => $hasactions,
            "actionshtml" => $hasactions ? $this->category_listitem_actions($category, $actions) : "",
            "coursecount" => $category->get_courses_count(),
            "countid" => $countid,

            // Left icon.
            "icon" => $icon,

            // Children.
            "expanded" => $isexpanded,
            "childrenhtml" => $childrenhtml,
        ];

        return $this->output->render_from_template("theme_eadtraining/course_management/category_listitem", $data);
    }

    /**
     * Renders a course list item using Mustache template.
     *
     * @param core_course_category $category The currently selected category and the category the course belongs to.
     * @param core_course_list_element $course The course to produce HTML for.
     * @param int $selectedcourse The id of the currently selected course.
     * @return string
     * @throws Exception
     */
    public function course_listitem(
        core_course_category $category,
        core_course_list_element $course,
        $selectedcourse
    ) {
        return $this->course_card($course, $selectedcourse, [
            "canresort" => $category->can_resort_courses(),
            "moveicon" => $this->output->pix_icon("i/move_2d", get_string("dndcourse")),
            "showcheckbox" => $category->has_manage_capability(),
            "checkboxid" => "courselistitem" . $course->id,
            "actions" => $this->course_listitem_actions($category, $course),
        ]);
    }

    /**
     * Renders a course in the search results: the same card, with the name of its category.
     *
     * @param core_course_list_element $course The course to produce HTML for.
     * @param int $selectedcourse The id of the currently selected course.
     * @return string
     */
    public function search_listitem(core_course_list_element $course, $selectedcourse) {
        $category = core_course_category::get($course->category);
        return $this->course_card($course, $selectedcourse, [
            "showcheckbox" => $category->can_move_courses_out_of(),
            "checkboxid" => "coursesearchlistitem" . $course->id,
            "categoryname" => $category->get_formatted_name(),
            "actions" => $this->search_listitem_actions($course),
        ]);
    }

    /**
     * Renders a course card of the listing or of the search results.
     *
     * @param core_course_list_element $course The course.
     * @param int $selectedcourse The id of the currently selected course.
     * @param array $extra What differs between the two lists.
     * @return string
     */
    protected function course_card(core_course_list_element $course, $selectedcourse, array $extra): string {
        $coursename = $course->get_formatted_name();
        $deleting = $course->deletioninprogress == helper::COURSE_DELETION_IN_PROGRESS;
        return $this->output->render_from_template("theme_eadtraining/course_management/course_listitem", $extra + [
            "courseid" => $course->id,
            "selected" => $selectedcourse == $course->id,
            "datavisible" => !empty($course->visible) ? "1" : "0",
            "coursename" => $coursename,
            "viewcourseurl" => (new moodle_url($this->page->url, ["courseid" => $course->id]))->out(false),
            "shortname" => $course->get_formatted_shortname(),
            "idnumber" => (string) $course->idnumber,
            "bulkactionlabel" => get_string("bulkactionselect", "moodle", $coursename),
            "deletionbadge" => $deleting ? $this->render_course_scheduled_for_deletion_badge() : "",
        ]);
    }
}
