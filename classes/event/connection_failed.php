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
 * The event "Josler connection failed".
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_josler\event;

/**
 * Fired when a test, a connect, a disconnect or the hourly check of the Josler connection failed.
 *
 * @property-read array $other {
 *      Extra information about the event. It never holds a secret or a token.
 *
 *      - string case: the case of the failure, for example "invalidclient" or "timeout"
 *      - int status: the HTTP status code of the answer of Josler, 0 when there was no answer
 * }
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class connection_failed extends \core\event\base {
    /**
     * Sets the fixed properties of the event.
     */
    protected function init() {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->context = \context_system::instance();
    }

    /**
     * The name of the event.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventconnectionfailed', 'local_josler');
    }

    /**
     * What happened, for the log.
     *
     * @return string
     */
    public function get_description() {
        return "The connection of the site to Josler failed " .
            "(case '{$this->other['case']}', HTTP status '{$this->other['status']}').";
    }

    /**
     * The page where the connection is managed.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/local/josler/index.php');
    }

    /**
     * Checks that the event carries the case and the status code, and nothing else.
     *
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();

        if (!isset($this->other['case']) || !isset($this->other['status'])) {
            throw new \coding_exception('The \'case\' and \'status\' values must be set in other.');
        }
        if (array_diff(array_keys($this->other), ['case', 'status'])) {
            throw new \coding_exception('Only the \'case\' and \'status\' values may be set in other.');
        }
    }

    /**
     * The values of "other" hold no IDs, so nothing is mapped when logs are restored.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}
