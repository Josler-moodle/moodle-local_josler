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
 * Upgrade steps of the Josler plugin.
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrades the plugin from an older version.
 *
 * The plugin has no database tables, so there are no schema steps. A later version adds its steps here, each
 * one in its own version check that ends with upgrade_plugin_savepoint().
 *
 * @param int $oldversion The version the site is upgrading from
 * @return bool
 */
function xmldb_local_josler_upgrade($oldversion) {
    // When the site is connected, Josler gets the values of this Moodle site again, with the new plugin
    // version. This is best effort: a failure never stops the upgrade, and the hourly check reports
    // a connection that does not work.
    (new \local_josler\local\connection())->resend_platform();

    return true;
}
