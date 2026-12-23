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
 * Uninstall steps of the Josler plugin.
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Runs before Moodle removes the plugin.
 *
 * Josler is told to switch this Moodle site off (best effort). The External tool "Josler" is removed only
 * when no activity uses it, so course links are never lost. Moodle itself removes the settings, the
 * scheduled task and the capability of the plugin right after this function.
 *
 * @return bool
 */
function xmldb_local_josler_uninstall() {
    (new \local_josler\local\connection())->uninstall();

    return true;
}
