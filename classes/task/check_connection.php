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
 * The hourly check of the Josler connection.
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_josler\task;

use local_josler\local\connection;

/**
 * Scheduled task: asks Josler once an hour whether it still knows this Moodle site.
 *
 * The result and the time are saved for the connection page. A failed check is written to the log as an event.
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class check_connection extends \core\task\scheduled_task {
    /**
     * The name of the task.
     *
     * @return string
     */
    public function get_name() {
        return get_string('taskcheckconnection', 'local_josler');
    }

    /**
     * Runs the check.
     */
    public function execute() {
        $result = (new connection())->check();
        if ($result === null) {
            mtrace(get_string('tasknotconnected', 'local_josler'));
        } else {
            mtrace(get_string('taskresult', 'local_josler', $result));
        }
    }
}
