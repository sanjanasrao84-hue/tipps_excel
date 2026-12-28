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
 * phpcs:disable Universal.OOStructures.AlphabeticExtendsImplements.ImplementsWrongOrder
 * Privacy Subsystem implementation for theme_eadtraining.
 *
 * @package   theme_eadtraining
 * @copyright 2025 Eduardo Kraus {@link https://eduardokraus.com}
 * @copyright based on work by 2018 Andrew Nicols <andrew@nicols.co.uk>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace theme_eadtraining\privacy;

use context;
use context_system;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\user_preference_provider;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * The EAD Training theme stores user preferences and accessibility usage logs.
 *
 * @package theme_eadtraining
 * @copyright 2025 Eduardo Kraus {@link https://eduardokraus.com}
 * @copyright based on work by 2018 Andrew Nicols <andrew@nicols.co.uk>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\core_userlist_provider,
    user_preference_provider {

    /** The user preferences for the course index. */
    const DRAWER_OPEN_INDEX = 'drawer-open-index';

    /** The user preferences for the blocks drawer. */
    const DRAWER_OPEN_BLOCK = 'drawer-open-block';

    /** Appearance panel and Dashboard preferences, without the theme_eadtraining_ prefix (local\appearance). */
    const APPEARANCE_PREFS = ['mode', 'colortheme', 'fontsize', 'density', 'motion', 'contrast', 'celebrated'];

    /** Updates marked as important. */
    const IMPORTANT_TABLE = 'theme_eadtraining_important';

    /** Accessibility log table name. */
    const ACCESSIBILITY_LOG_TABLE = 'theme_eadtraining_accesslog';

    /**
     * Returns metadata about this system.
     *
     * @param collection $items The initialised item collection to add items to.
     * @return collection A listing of user data stored through this system.
     */
    public static function get_metadata(collection $items): collection {
        $items->add_user_preference(self::DRAWER_OPEN_INDEX, 'privacy:metadata:preference:draweropenindex');
        $items->add_user_preference(self::DRAWER_OPEN_BLOCK, 'privacy:metadata:preference:draweropenblock');
        foreach (self::APPEARANCE_PREFS as $name) {
            $items->add_user_preference("theme_eadtraining_{$name}", "privacy:metadata:preference:{$name}");
        }

        $items->add_database_table(self::ACCESSIBILITY_LOG_TABLE, [
            'userid' => 'privacy:metadata:theme_eadtraining_accesslog:userid',
            'courseid' => 'privacy:metadata:theme_eadtraining_accesslog:courseid',
            'cmid' => 'privacy:metadata:theme_eadtraining_accesslog:cmid',
            'action' => 'privacy:metadata:theme_eadtraining_accesslog:action',
            'item' => 'privacy:metadata:theme_eadtraining_accesslog:item',
            'status' => 'privacy:metadata:theme_eadtraining_accesslog:status',
            'activeitems' => 'privacy:metadata:theme_eadtraining_accesslog:activeitems',
            'statejson' => 'privacy:metadata:theme_eadtraining_accesslog:statejson',
            'pageurl' => 'privacy:metadata:theme_eadtraining_accesslog:pageurl',
            'timecreated' => 'privacy:metadata:theme_eadtraining_accesslog:timecreated',
        ], 'privacy:metadata:theme_eadtraining_accesslog');

        $items->add_database_table(self::IMPORTANT_TABLE, [
            'userid' => 'privacy:metadata:theme_eadtraining_important:userid',
            'title' => 'privacy:metadata:theme_eadtraining_important:title',
            'description' => 'privacy:metadata:theme_eadtraining_important:description',
            'url' => 'privacy:metadata:theme_eadtraining_important:url',
            'timecreated' => 'privacy:metadata:theme_eadtraining_important:timecreated',
        ], 'privacy:metadata:theme_eadtraining_important');

        $items->add_database_table('theme_eadtraining_banners', [
            'usermodified' => 'privacy:metadata:theme_eadtraining_banners:usermodified',
            'timemodified' => 'privacy:metadata:theme_eadtraining_banners:timemodified',
        ], 'privacy:metadata:theme_eadtraining_banners');

        return $items;
    }

    /**
     * Returns contexts containing data for the supplied user.
     *
     * @param int $userid The user id.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $sql = "SELECT ctx.id
                  FROM {context} ctx
                 WHERE ctx.contextlevel = :contextlevel
                   AND (EXISTS (
                       SELECT 1
                         FROM {" . self::ACCESSIBILITY_LOG_TABLE . "} l
                        WHERE l.userid = :userid
                   ) OR EXISTS (
                       SELECT 1
                         FROM {" . self::IMPORTANT_TABLE . "} i
                        WHERE i.userid = :userid2
                   ))";
        $contextlist->add_from_sql($sql, [
            'contextlevel' => CONTEXT_SYSTEM,
            'userid' => $userid,
            'userid2' => $userid,
        ]);

        return $contextlist;
    }

    /**
     * Exports user data for approved contexts.
     *
     * @param approved_contextlist $contextlist Approved context list.
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;

        if (!in_array(context_system::instance()->id, $contextlist->get_contextids(), true)) {
            return;
        }

        $userid = $contextlist->get_user()->id;
        $important = $DB->get_records(self::IMPORTANT_TABLE, ['userid' => $userid], 'timecreated ASC, id ASC');
        if ($important) {
            writer::with_context(context_system::instance())->export_data(
                [get_string('privacy:importantpath', 'theme_eadtraining')],
                (object) ['records' => array_values($important)]
            );
        }

        $records = $DB->get_records(self::ACCESSIBILITY_LOG_TABLE, ['userid' => $userid], 'timecreated ASC, id ASC');
        if (!$records) {
            return;
        }

        writer::with_context(context_system::instance())->export_data(
            [get_string('privacy:accessibilitylogpath', 'theme_eadtraining')],
            (object) ['records' => array_values($records)]
        );
    }

    /**
     * Deletes all data for all users in the supplied context.
     *
     * @param context $context The context.
     * @return void
     */
    public static function delete_data_for_all_users_in_context(context $context) {
        global $DB;

        if ($context->contextlevel !== CONTEXT_SYSTEM) {
            return;
        }

        $DB->delete_records(self::ACCESSIBILITY_LOG_TABLE);
        $DB->delete_records(self::IMPORTANT_TABLE);
    }

    /**
     * Deletes data for a user in approved contexts.
     *
     * @param approved_contextlist $contextlist Approved context list.
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;

        if (!in_array(context_system::instance()->id, $contextlist->get_contextids(), true)) {
            return;
        }

        $DB->delete_records(self::ACCESSIBILITY_LOG_TABLE, ['userid' => $contextlist->get_user()->id]);
        $DB->delete_records(self::IMPORTANT_TABLE, ['userid' => $contextlist->get_user()->id]);
    }

    /**
     * Adds users with data in the supplied context.
     *
     * @param userlist $userlist The userlist to add users to.
     * @return void
     */
    public static function get_users_in_context(userlist $userlist) {
        if ($userlist->get_context()->contextlevel !== CONTEXT_SYSTEM) {
            return;
        }

        $userlist->add_from_sql('userid', 'SELECT DISTINCT userid FROM {' . self::ACCESSIBILITY_LOG_TABLE . '}', []);
        $userlist->add_from_sql('userid', 'SELECT DISTINCT userid FROM {' . self::IMPORTANT_TABLE . '}', []);
    }

    /**
     * Deletes user data for the supplied approved user list.
     *
     * @param approved_userlist $userlist Approved user list.
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;

        if ($userlist->get_context()->contextlevel !== CONTEXT_SYSTEM) {
            return;
        }

        $userids = $userlist->get_userids();
        if (!$userids) {
            return;
        }

        list($sql, $params) = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $DB->delete_records_select(self::ACCESSIBILITY_LOG_TABLE, "userid {$sql}", $params);
        $DB->delete_records_select(self::IMPORTANT_TABLE, "userid {$sql}", $params);
    }

    /**
     * Store all user preferences for the plugin.
     *
     * @param int $userid The userid of the user whose data is to be exported.
     * @throws \coding_exception
     */
    public static function export_user_preferences(int $userid) {
        $draweropenindexpref = get_user_preferences(self::DRAWER_OPEN_INDEX, null, $userid);

        if (isset($draweropenindexpref)) {
            $preferencestring = get_string('privacy:drawerindexclosed', 'theme_eadtraining');
            if ($draweropenindexpref == 1) {
                $preferencestring = get_string('privacy:drawerindexopen', 'theme_eadtraining');
            }
            writer::export_user_preference(
                'theme_eadtraining',
                self::DRAWER_OPEN_INDEX,
                $draweropenindexpref,
                $preferencestring
            );
        }

        $draweropenblockpref = get_user_preferences(self::DRAWER_OPEN_BLOCK, null, $userid);

        if (isset($draweropenblockpref)) {
            $preferencestring = get_string('privacy:drawerblockclosed', 'theme_eadtraining');
            if ($draweropenblockpref == 1) {
                $preferencestring = get_string('privacy:drawerblockopen', 'theme_eadtraining');
            }
            writer::export_user_preference(
                'theme_eadtraining',
                self::DRAWER_OPEN_BLOCK,
                $draweropenblockpref,
                $preferencestring
            );
        }

        foreach (self::APPEARANCE_PREFS as $name) {
            $value = get_user_preferences("theme_eadtraining_{$name}", null, $userid);
            if (isset($value)) {
                writer::export_user_preference('theme_eadtraining', "theme_eadtraining_{$name}", $value,
                    get_string("privacy:metadata:preference:{$name}", 'theme_eadtraining'));
            }
        }
    }
}
