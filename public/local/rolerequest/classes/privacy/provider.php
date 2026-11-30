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

namespace local_rolerequest\privacy;

use context;
use context_system;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider: role requests, stored in the system context.
 *
 * @package    local_rolerequest
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
        \core_privacy\local\metadata\provider,
        \core_privacy\local\request\core_userlist_provider,
        \core_privacy\local\request\plugin\provider {

    /**
     * Stored data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $fields = [];
        foreach (['userid', 'role', 'status', 'reviewerid', 'timecreated', 'timereviewed'] as $field) {
            $fields[$field] = "privacy:metadata:local_rolerequest:{$field}";
        }
        $collection->add_database_table('local_rolerequest', $fields, 'privacy:metadata:local_rolerequest');
        return $collection;
    }

    /**
     * The system context, when the user made or decided a request.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $contextlist = new contextlist();
        if ($DB->record_exists_select('local_rolerequest', 'userid = ? OR reviewerid = ?', [$userid, $userid])) {
            $contextlist->add_system_context();
        }
        return $contextlist;
    }

    /**
     * Users with data in the context.
     *
     * @param userlist $userlist
     * @return void
     */
    public static function get_users_in_context(userlist $userlist): void {
        if (!$userlist->get_context() instanceof context_system) {
            return;
        }
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_rolerequest}', []);
        $userlist->add_from_sql('reviewerid', 'SELECT reviewerid FROM {local_rolerequest} WHERE reviewerid IS NOT NULL', []);
    }

    /**
     * Exports the user's own requests.
     *
     * @param approved_contextlist $contextlist
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $context = context_system::instance();
        if (!in_array($context->id, $contextlist->get_contextids())) {
            return;
        }
        $userid = $contextlist->get_user()->id;
        $data = [];
        foreach ($DB->get_records('local_rolerequest', ['userid' => $userid], 'timecreated') as $request) {
            $data[] = (object) [
                'role' => $request->role,
                'status' => ['pending', 'approved', 'rejected'][(int) $request->status] ?? '',
                'timecreated' => transform::datetime($request->timecreated),
                'timereviewed' => $request->timereviewed ? transform::datetime($request->timereviewed) : null,
            ];
        }
        if ($data) {
            writer::with_context($context)->export_data([get_string('pluginname', 'local_rolerequest')],
                (object) ['requests' => $data]);
        }
    }

    /**
     * Deletes everything in the context.
     *
     * @param context $context
     * @return void
     */
    public static function delete_data_for_all_users_in_context(context $context): void {
        global $DB;
        if ($context instanceof context_system) {
            $DB->delete_records('local_rolerequest');
        }
    }

    /**
     * Deletes a user's requests (and forgets them as reviewer).
     *
     * @param approved_contextlist $contextlist
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        if (in_array(context_system::instance()->id, $contextlist->get_contextids())) {
            self::delete_users([$contextlist->get_user()->id]);
        }
    }

    /**
     * Deletes the requests of the users (and forgets them as reviewers).
     *
     * @param approved_userlist $userlist
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        if ($userlist->get_context() instanceof context_system) {
            self::delete_users($userlist->get_userids());
        }
    }

    /**
     * Deletes the requests of the users and clears them as reviewers.
     *
     * @param int[] $userids
     * @return void
     */
    private static function delete_users(array $userids): void {
        global $DB;
        if (!$userids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids);
        $DB->delete_records_select('local_rolerequest', "userid $insql", $params);
        $DB->set_field_select('local_rolerequest', 'reviewerid', null, "reviewerid $insql", $params);
    }
}
