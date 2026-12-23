<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Privacy API of the Josler plugin.
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_josler\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;

/**
 * Describes the personal data that goes to Josler, and back, through the External tool the plugin sets up.
 *
 * The plugin has no database tables and stores no personal data in Moodle. So there is nothing to find, to
 * export or to delete here. The data itself is sent by Moodle's External tool activity (mod_lti), and the
 * grade that comes back is stored by the gradebook; both have their own privacy providers.
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describes the data that is sent to Josler and that Josler sends back.
     *
     * @param collection $collection The collection to add the description to
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_external_location_link('josler', [
            'userid' => 'privacy:metadata:josler:userid',
            'username' => 'privacy:metadata:josler:username',
            'idnumber' => 'privacy:metadata:josler:idnumber',
            'fullname' => 'privacy:metadata:josler:fullname',
            'email' => 'privacy:metadata:josler:email',
            'role' => 'privacy:metadata:josler:role',
            'course' => 'privacy:metadata:josler:course',
            'grade' => 'privacy:metadata:josler:grade',
        ], 'privacy:metadata:josler');

        return $collection;
    }

    /**
     * Gets the contexts that hold data of a user. The plugin stores none.
     *
     * @param int $userid The user to search for
     * @return contextlist An empty list
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        return new contextlist();
    }

    /**
     * Gets the users who have data in a context. The plugin stores none.
     *
     * @param userlist $userlist The list to add users to
     */
    public static function get_users_in_context(userlist $userlist) {
    }

    /**
     * Exports the data of a user. The plugin stores none.
     *
     * @param approved_contextlist $contextlist The approved contexts to export from
     */
    public static function export_user_data(approved_contextlist $contextlist) {
    }

    /**
     * Deletes the data of all users in a context. The plugin stores none.
     *
     * @param \context $context The context to delete in
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
    }

    /**
     * Deletes the data of a user in the given contexts. The plugin stores none.
     *
     * @param approved_contextlist $contextlist The approved contexts and the user
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
    }

    /**
     * Deletes the data of several users in a context. The plugin stores none.
     *
     * @param approved_userlist $userlist The approved context and the users
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
    }
}
