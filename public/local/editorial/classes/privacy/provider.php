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

namespace local_editorial\privacy;

use context_system;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_editorial\post;

/**
 * Privacy: who wrote a post. The posts are the site's; when an author's data is deleted, only their name is taken off.
 *
 * @package    local_editorial
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {

    /**
     * What is stored.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        return $collection->add_database_table(post::TABLE, [
            'userid' => 'privacy:metadata:userid',
            'title' => 'privacy:metadata:title',
            'timecreated' => 'privacy:metadata:timecreated',
        ], 'privacy:metadata:post');
    }

    /**
     * Where a user has data.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $list = new contextlist();
        if ($DB->record_exists(post::TABLE, ['userid' => $userid])) {
            $list->add_system_context();
        }
        return $list;
    }

    /**
     * Who has data in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        if ($userlist->get_context() instanceof context_system) {
            $userlist->add_from_sql('userid', 'SELECT userid FROM {local_editorial_post} WHERE userid <> 0', []);
        }
    }

    /**
     * A user's posts.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof context_system) {
                continue;
            }
            $posts = [];
            foreach ($DB->get_records(post::TABLE, ['userid' => $contextlist->get_user()->id], 'id') as $post) {
                $posts[] = ['title' => format_string($post->title),
                    'timecreated' => \core_privacy\local\request\transform::datetime($post->timecreated)];
            }
            if ($posts) {
                writer::with_context($context)->export_data([get_string('pluginname', 'local_editorial')],
                    (object) ['posts' => $posts]);
            }
        }
    }

    /**
     * Every author's name off the posts.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if ($context instanceof context_system) {
            $DB->set_field(post::TABLE, 'userid', 0);
        }
    }

    /**
     * One author's.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof context_system) {
                $DB->set_field(post::TABLE, 'userid', 0, ['userid' => $contextlist->get_user()->id]);
            }
        }
    }

    /**
     * Several authors'.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;
        $ids = $userlist->get_userids();
        if ($ids && $userlist->get_context() instanceof context_system) {
            [$in, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
            $DB->set_field_select(post::TABLE, 'userid', 0, "userid $in", $params);
        }
    }
}
