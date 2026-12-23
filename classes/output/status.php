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
 * The status of the Josler connection, for the connection page.
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_josler\output;

use core\output\renderable;
use core\output\renderer_base;
use core\output\single_button;
use core\output\templatable;
use local_josler\local\config;
use local_josler\local\connection;
use local_josler\local\lti_tool;

/**
 * Collects what the connection page shows: state, organization, External tool, last check and the buttons.
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class status implements renderable, templatable {
    /**
     * Exports the data for the template local_josler/status.
     *
     * @param renderer_base $output The renderer
     * @return array
     */
    public function export_for_template(renderer_base $output) {
        $configured = config::is_configured();
        $connected = config::is_connected();
        $laststatus = config::get_last_status();
        $lastcheck = config::get_last_check();

        $toolhelper = new lti_tool();
        $tool = $toolhelper->get(config::get_tool_id());

        $failing = !in_array($laststatus, ['', connection::STATUS_OK, connection::STATUS_DISCONNECTED], true);
        if ($connected && $failing) {
            $statelabel = get_string('connectedfailing', 'local_josler');
            $stateclass = 'bg-warning text-dark';
        } else if ($connected) {
            $statelabel = get_string('connected', 'local_josler');
            $stateclass = 'bg-success text-white';
        } else if ($configured) {
            $statelabel = get_string('notconnected', 'local_josler');
            $stateclass = 'bg-secondary text-white';
        } else {
            $statelabel = get_string('notconfigured', 'local_josler');
            $stateclass = 'bg-secondary text-white';
        }

        $data = [
            'statelabel' => $statelabel,
            'stateclass' => $stateclass,
            'notconfigured' => !$configured,
            'settingsurl' => '',
            'ltidisabled' => !array_key_exists('lti', \core\plugininfo\mod::get_enabled_plugins()),
            'toolmissing' => $connected && !$tool,
            'environment' => get_string('environment' . config::get_environment(), 'local_josler'),
            'apiurl' => config::get_base_url(),
            'organization' => config::get_organization(),
            'hastool' => !empty($tool),
            'toolname' => $tool ? format_string($tool->name) : '',
            'toolclientid' => $tool ? (string) $tool->clientid : '',
            'tooldeploymentid' => $tool ? (string) $tool->id : '',
            'toolactivities' => $tool ? $toolhelper->count_activities((int) $tool->id) : 0,
            'lastcheck' => $lastcheck ? userdate($lastcheck) : get_string('never'),
            'lastresult' => $this->get_status_text($laststatus),
            'buttons' => [],
        ];

        if (!$configured && has_capability('moodle/site:config', \context_system::instance())) {
            $settingsurl = new \moodle_url('/admin/settings.php', ['section' => 'local_josler_settings']);
            $data['settingsurl'] = $settingsurl->out(false);
        }

        if ($configured) {
            $data['buttons'][] = $this->export_button($output, 'test', 'testconnection', single_button::BUTTON_SECONDARY);
            if ($connected) {
                $data['buttons'][] = $this->export_button($output, 'connect', 'connectagain', single_button::BUTTON_SECONDARY);
            } else {
                $data['buttons'][] = $this->export_button($output, 'connect', 'connect', single_button::BUTTON_PRIMARY);
            }
        }
        if ($connected) {
            $data['buttons'][] = $this->export_button($output, 'disconnect', 'disconnect', single_button::BUTTON_SECONDARY);
        }

        return $data;
    }

    /**
     * Exports one button. Each button is a POST form of its own that carries the session key.
     *
     * @param renderer_base $output The renderer
     * @param string $action The action the button starts: test, connect or disconnect
     * @param string $label The name of the language string for the label
     * @param string $type One of the BUTTON constants of single_button
     * @return \stdClass
     */
    protected function export_button(renderer_base $output, string $action, string $label, string $type): \stdClass {
        $url = new \moodle_url('/local/josler/index.php', ['action' => $action]);
        $button = new single_button($url, get_string($label, 'local_josler'), 'post', $type);
        return $button->export_for_template($output);
    }

    /**
     * The saved result of the last action or check, in words.
     *
     * @param string $status "ok", "disconnected", the case of a failure, or an empty string
     * @return string
     */
    protected function get_status_text(string $status): string {
        if ($status === '') {
            return '';
        }
        if ($status === connection::STATUS_OK) {
            return get_string('statusok', 'local_josler');
        }
        if ($status === connection::STATUS_DISCONNECTED) {
            return get_string('statusdisconnected', 'local_josler');
        }
        if (get_string_manager()->string_exists('error' . $status, 'local_josler')) {
            return trim(get_string('error' . $status, 'local_josler', (object) ['status' => 0, 'detail' => '']));
        }
        return $status;
    }
}
