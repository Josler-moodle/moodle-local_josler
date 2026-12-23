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
 * The Josler connection page: status, test, connect and disconnect.
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use local_josler\api\api_exception;
use local_josler\local\connection;
use local_josler\output\status;

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

// Login, page set-up and the access check of the admin page (capability local/josler:manage).
admin_externalpage_setup('local_josler_connection');
require_capability('local/josler:manage', context_system::instance());

$action = optional_param('action', '', PARAM_ALPHA);
$pageurl = new moodle_url('/local/josler/index.php');

if ($action !== '') {
    // Every action changes something, so each one needs the session key of the user.
    require_sesskey();

    $connection = new connection();
    $message = '';
    $messagetype = notification::NOTIFY_SUCCESS;
    try {
        switch ($action) {
            case 'test':
                $info = $connection->test();
                $organization = isset($info->organizationName) ? (string) $info->organizationName : '';
                $message = get_string('testsuccess', 'local_josler', $organization);
                if (!empty($info->sandbox)) {
                    $message .= ' ' . get_string('sandboxnote', 'local_josler');
                    $messagetype = notification::NOTIFY_WARNING;
                }
                break;
            case 'connect':
                $message = get_string('connectsuccess', 'local_josler', $connection->connect());
                break;
            case 'disconnect':
                if ($connection->disconnect()) {
                    $message = get_string('disconnectsuccess', 'local_josler');
                } else {
                    $message = get_string('disconnectlocal', 'local_josler');
                    $messagetype = notification::NOTIFY_WARNING;
                }
                break;
            default:
                throw new moodle_exception('invalidparameter', 'debug');
        }
    } catch (api_exception $e) {
        // The text of this exception is made for the administrator and holds no secret.
        $message = $e->getMessage();
        $messagetype = notification::NOTIFY_ERROR;
    }

    // The message is plain text; names from Josler are part of it, so it is escaped here.
    redirect($pageurl, s($message), null, $messagetype);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('connection', 'local_josler'));
echo $OUTPUT->render_from_template('local_josler/status', (new status())->export_for_template($OUTPUT));
echo $OUTPUT->footer();
