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
 * Admin pages of the Josler plugin: the settings and the link to the connection page.
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$connectionpage = new admin_externalpage(
    'local_josler_connection',
    new lang_string('connection', 'local_josler'),
    new moodle_url('/local/josler/index.php'),
    'local/josler:manage'
);

if ($hassiteconfig) {
    // Site administration > Plugins > Local plugins > Josler.
    $ADMIN->add('localplugins', new admin_category('local_josler_folder', new lang_string('pluginname', 'local_josler')));

    $settings = new admin_settingpage('local_josler_settings', new lang_string('settings', 'local_josler'));
    if ($ADMIN->fulltree) {
        $settings->add(new admin_setting_configselect(
            'local_josler/environment',
            new lang_string('environment', 'local_josler'),
            new lang_string('environmentdesc', 'local_josler'),
            'production',
            [
                'production' => get_string('environmentproduction', 'local_josler'),
                'other' => get_string('environmentother', 'local_josler'),
            ]
        ));

        // The address is saved only when it is empty or an HTTPS address.
        $settings->add(new admin_setting_configtext(
            'local_josler/apiurl',
            new lang_string('apiurl', 'local_josler'),
            new lang_string('apiurldesc', 'local_josler'),
            '',
            '/^(https:\/\/[A-Za-z0-9.\-]+(:[0-9]+)?(\/[A-Za-z0-9._~\/\-]*)?)?$/',
            50
        ));
        $settings->hide_if('local_josler/apiurl', 'local_josler/environment', 'neq', 'other');

        $settings->add(new admin_setting_configtext(
            'local_josler/clientid',
            new lang_string('clientid', 'local_josler'),
            new lang_string('clientiddesc', 'local_josler'),
            '',
            PARAM_ALPHANUMEXT,
            50
        ));

        // Moodle stores this value encrypted and never shows it again.
        $settings->add(new admin_setting_encryptedpassword(
            'local_josler/clientsecret',
            get_string('clientsecret', 'local_josler'),
            get_string('clientsecretdesc', 'local_josler')
        ));
    }
    $ADMIN->add('local_josler_folder', $settings);
    $ADMIN->add('local_josler_folder', $connectionpage);
} else {
    // Users who may manage the connection without the site configuration capability find the page under "Plugins".
    $ADMIN->add('modules', $connectionpage);
}
