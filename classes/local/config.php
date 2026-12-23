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
 * Settings of the Josler plugin.
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_josler\local;

use local_josler\api\client;

/**
 * Reads and writes the settings of the plugin. All of them live in Moodle's own plugin configuration.
 *
 * Set by the administrator: environment, apiurl, clientid, clientsecret (encrypted).
 * Set by the plugin: toolid, organization, laststatus, lastcheck.
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class config {
    /** @var string Name of the plugin. */
    public const COMPONENT = 'local_josler';

    /** @var string Address of the Josler API in production. */
    public const PRODUCTION_URL = 'https://joslerapi.journalclub.net';

    /** @var string The environment "production". */
    public const ENVIRONMENT_PRODUCTION = 'production';

    /** @var string The environment "other", with an address of its own. */
    public const ENVIRONMENT_OTHER = 'other';

    /**
     * Reads one setting as text.
     *
     * @param string $name Name of the setting
     * @return string The value, or an empty string when it is not set
     */
    public static function get(string $name): string {
        $value = get_config(self::COMPONENT, $name);
        if ($value === false || $value === null) {
            return '';
        }
        return trim((string) $value);
    }

    /**
     * Saves one setting, or removes it.
     *
     * @param string $name Name of the setting
     * @param string|null $value The value, or null to remove the setting
     */
    public static function set(string $name, ?string $value): void {
        if ($value === null) {
            unset_config($name, self::COMPONENT);
        } else {
            set_config($name, $value, self::COMPONENT);
        }
    }

    /**
     * The chosen environment.
     *
     * @return string One of the ENVIRONMENT constants
     */
    public static function get_environment(): string {
        if (self::get('environment') === self::ENVIRONMENT_OTHER) {
            return self::ENVIRONMENT_OTHER;
        }
        return self::ENVIRONMENT_PRODUCTION;
    }

    /**
     * Base address of the Josler API, without a slash at the end.
     *
     * The address from the settings is used only with the environment "other".
     *
     * @return string The address; an empty string when "other" is chosen and no address is set
     */
    public static function get_base_url(): string {
        if (self::get_environment() === self::ENVIRONMENT_OTHER) {
            return rtrim(self::get('apiurl'), '/');
        }
        return self::PRODUCTION_URL;
    }

    /**
     * ID of the Partner API client.
     *
     * @return string
     */
    public static function get_client_id(): string {
        return self::get('clientid');
    }

    /**
     * Secret of the Partner API client, decrypted. It is used for the token call only.
     *
     * @return string The secret; an empty string when it is not set or cannot be decrypted on this server
     */
    public static function get_client_secret(): string {
        $stored = self::get('clientsecret');
        if ($stored === '') {
            return '';
        }
        try {
            return \core\encryption::decrypt($stored);
        } catch (\moodle_exception $e) {
            // For example after a move to a server with another encryption key: the secret must be entered again.
            return '';
        }
    }

    /**
     * Whether the settings are complete: an HTTPS address, a client ID and a secret.
     *
     * @return bool
     */
    public static function is_configured(): bool {
        return client::is_https_url(self::get_base_url())
            && self::get_client_id() !== ''
            && self::get_client_secret() !== '';
    }

    /**
     * ID of the External tool that the plugin made, 0 when there is none yet.
     *
     * @return int
     */
    public static function get_tool_id(): int {
        return (int) self::get('toolid');
    }

    /**
     * Name of the connected Josler organization.
     *
     * @return string The name; an empty string when the site is not connected
     */
    public static function get_organization(): string {
        return self::get('organization');
    }

    /**
     * Whether the site is connected: "Connect" worked and "Disconnect" was not used since.
     *
     * The name of the organization is saved by "Connect" and removed by "Disconnect".
     *
     * @return bool
     */
    public static function is_connected(): bool {
        return self::get_organization() !== '' && self::get_tool_id() > 0;
    }

    /**
     * Result of the last test, connect, disconnect or hourly check.
     *
     * @return string "ok", "disconnected", a case of the api_exception class, or an empty string
     */
    public static function get_last_status(): string {
        return self::get('laststatus');
    }

    /**
     * Time of the last test, connect, disconnect or hourly check.
     *
     * @return int Unix time, 0 when there was none
     */
    public static function get_last_check(): int {
        return (int) self::get('lastcheck');
    }

    /**
     * Version of the plugin code on disk, as it is sent to Josler.
     *
     * @return string For example "2026122300"
     */
    public static function get_plugin_version(): string {
        $plugininfo = \core_plugin_manager::instance()->get_plugin_info(self::COMPONENT);
        if ($plugininfo && !empty($plugininfo->versiondisk)) {
            return (string) $plugininfo->versiondisk;
        }
        return self::get('version');
    }
}
