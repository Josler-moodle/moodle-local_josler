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
 * The connection of this Moodle site to Josler.
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_josler\local;

use local_josler\api\api_exception;
use local_josler\api\client;
use local_josler\event\connection_established;
use local_josler\event\connection_failed;

/**
 * Tests, makes, checks and ends the connection of this Moodle site to Josler.
 *
 * The plugin remembers four values: toolid (the External tool), organization (set while the site is
 * connected), laststatus and lastcheck (the result and the time of the last action or check).
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class connection {
    /** @var string Last status: the last action or check worked. */
    public const STATUS_OK = 'ok';

    /** @var string Last status: the site was disconnected. */
    public const STATUS_DISCONNECTED = 'disconnected';

    /** @var client|null The API client; made from the settings when it is first needed. */
    protected ?client $client;

    /** @var lti_tool The External tool of the plugin. */
    protected lti_tool $tool;

    /**
     * Constructor.
     *
     * @param client|null $client An API client to use in place of the one made from the settings
     * @param lti_tool|null $tool A tool helper to use in place of the default one
     */
    public function __construct(?client $client = null, ?lti_tool $tool = null) {
        $this->client = $client;
        $this->tool = $tool ?? new lti_tool();
    }

    /**
     * Tests the client ID and the secret. Nothing but the result of the test is saved.
     *
     * @return \stdClass The connection answer of Josler: organizationName, sandbox and more
     * @throws api_exception
     */
    public function test(): \stdClass {
        try {
            $info = $this->get_client()->get_connection();
        } catch (api_exception $e) {
            $this->record_failure($e);
            throw $e;
        }
        $this->record_status(self::STATUS_OK);
        return $info;
    }

    /**
     * Connects the site: sets up the External tool "Josler" and registers this Moodle site in Josler.
     *
     * @return string Name of the Josler organization
     * @throws api_exception
     */
    public function connect(): string {
        try {
            $client = $this->get_client();
            $info = $client->get_connection();
            if (!isset($info->tool) || !($info->tool instanceof \stdClass)) {
                throw new api_exception(api_exception::UNEXPECTED, 200);
            }

            // The tool comes first: its ID and its LTI client ID are part of what Josler needs.
            $tool = $this->tool->save($info->tool, config::get_tool_id());
            config::set('toolid', (string) $tool->id);

            $result = $client->put_platform($this->get_platform($tool));
            if (empty($result->saved)) {
                // A sandbox client: Josler checked the values and saved nothing.
                throw new api_exception(api_exception::SANDBOX, 200);
            }
            if (isset($result->isActive) && !$result->isActive) {
                throw new api_exception(api_exception::PLATFORM_INACTIVE, 200);
            }

            // Josler knows the site now, so courses may use the tool.
            $this->tool->activate((int) $tool->id);
        } catch (api_exception $e) {
            $this->record_failure($e);
            throw $e;
        }

        $organization = $this->get_organization_name($info);
        config::set('organization', $organization);
        $this->record_status(self::STATUS_OK);
        connection_established::create(['other' => ['case' => self::STATUS_OK, 'status' => 200]])->trigger();

        return $organization;
    }

    /**
     * Disconnects the site: Josler switches this Moodle site off. The External tool stays, so course links are kept.
     *
     * @return bool True when Josler was told; false when it could not be told because the client is not valid any more
     * @throws api_exception When Josler could not be reached; the site then stays connected
     */
    public function disconnect(): bool {
        global $CFG;

        $told = true;
        $tool = $this->tool->get(config::get_tool_id());
        if ($tool && !empty($tool->clientid)) {
            try {
                $this->get_client()->delete_platform($CFG->wwwroot, $tool->clientid);
            } catch (api_exception $e) {
                if ($this->is_client_problem($e)) {
                    // This client cannot tell Josler anything any more. The site is disconnected here all the same.
                    $this->log_failure($e);
                    $told = false;
                } else if ($e->get_case() !== api_exception::NOT_FOUND) {
                    // Josler could not be reached: the site stays connected, so the administrator can try again.
                    $this->record_failure($e);
                    throw $e;
                }
                // Not found: Josler does not know the site, so there is nothing left to switch off.
            }
        }

        config::set('organization', null);
        $this->record_status(self::STATUS_DISCONNECTED);
        return $told;
    }

    /**
     * Checks the connection, as the hourly task does. Saves the result and fires an event when the check fails.
     *
     * @return string|null "ok", the case of the failure, or null when the site is not connected
     */
    public function check(): ?string {
        global $CFG;

        if (!config::is_connected()) {
            return null;
        }

        try {
            $tool = $this->tool->get(config::get_tool_id());
            if (!$tool || empty($tool->clientid)) {
                throw new api_exception(api_exception::TOOL_MISSING);
            }
            $info = $this->get_client()->get_connection($CFG->wwwroot, $tool->clientid);
            if (!isset($info->platform) || !($info->platform instanceof \stdClass)) {
                throw new api_exception(api_exception::NOT_FOUND, 200);
            }
            if (empty($info->platform->isActive)) {
                throw new api_exception(api_exception::PLATFORM_INACTIVE, 200);
            }
        } catch (api_exception $e) {
            $this->record_failure($e);
            return $e->get_case();
        }

        config::set('organization', $this->get_organization_name($info));
        $this->record_status(self::STATUS_OK);
        return self::STATUS_OK;
    }

    /**
     * Sends the values of this Moodle site to Josler again, for example after an upgrade of the plugin.
     *
     * It is quiet on purpose: it saves no status, fires no event and never throws.
     *
     * @return bool True when the values were sent and saved
     */
    public function resend_platform(): bool {
        if (!config::is_connected()) {
            return false;
        }
        $tool = $this->tool->get(config::get_tool_id());
        if (!$tool || empty($tool->clientid)) {
            return false;
        }

        try {
            $result = $this->get_client()->put_platform($this->get_platform($tool));
        } catch (\moodle_exception $e) {
            return false;
        }
        return !empty($result->saved);
    }

    /**
     * Cleans up when the plugin is uninstalled.
     *
     * Josler is told to switch this Moodle site off (best effort). The External tool is removed only when no
     * activity uses it. Moodle itself removes the settings of the plugin afterwards.
     */
    public function uninstall(): void {
        $tool = $this->tool->get(config::get_tool_id());
        if (!$tool) {
            return;
        }
        if (config::is_connected()) {
            $this->delete_platform_quietly($tool);
        }
        $this->tool->delete_if_unused((int) $tool->id);
    }

    /**
     * Tells Josler to switch this Moodle site off, without ever throwing.
     *
     * @param \stdClass $tool The record of the External tool
     * @return bool True when Josler was told
     */
    protected function delete_platform_quietly(\stdClass $tool): bool {
        global $CFG;

        if (empty($tool->clientid)) {
            return false;
        }
        try {
            $this->get_client()->delete_platform($CFG->wwwroot, $tool->clientid);
        } catch (\moodle_exception $e) {
            return false;
        }
        return true;
    }

    /**
     * The API client, made from the settings.
     *
     * @return client
     * @throws api_exception When the settings are not complete
     */
    protected function get_client(): client {
        if ($this->client === null) {
            if (!config::is_configured()) {
                throw new api_exception(api_exception::NOT_CONFIGURED);
            }
            $this->client = new client(config::get_base_url(), config::get_client_id(), config::get_client_secret());
        }
        return $this->client;
    }

    /**
     * The values of this Moodle site that Josler stores as the LMS platform.
     *
     * @param \stdClass $tool The record of the External tool
     * @return string[]
     */
    protected function get_platform(\stdClass $tool): array {
        global $CFG;

        $site = get_site();
        $name = trim(format_string($site->fullname, true, ['context' => \context_system::instance(), 'escape' => false]));
        if ($name === '') {
            $name = (string) parse_url($CFG->wwwroot, PHP_URL_HOST);
        }

        // Josler wants the plain version number, for example "5.3.2" out of "5.3.2+ (Build: 20261215)".
        $release = (string) $CFG->release;
        $lmsversion = preg_match('/^\d+(\.\d+)*/', $release, $matches) ? $matches[0] : $release;

        return ['name' => \core_text::substr($name, 0, 200)]
            + $this->tool->get_platform_values($tool)
            + [
                'lmsVersion' => \core_text::substr($lmsversion, 0, 100),
                'pluginVersion' => \core_text::substr(config::get_plugin_version(), 0, 50),
            ];
    }

    /**
     * Name of the organization in a connection answer.
     *
     * @param \stdClass $info The connection answer of Josler
     * @return string Never empty, because the saved name also says that the site is connected
     */
    protected function get_organization_name(\stdClass $info): string {
        $name = '';
        if (isset($info->organizationName) && is_string($info->organizationName)) {
            $name = trim(clean_param($info->organizationName, PARAM_TEXT));
        }
        if ($name === '' && isset($info->organizationId) && is_scalar($info->organizationId)) {
            $name = '#' . clean_param((string) $info->organizationId, PARAM_ALPHANUMEXT);
        }
        if ($name === '') {
            $name = get_string('pluginname', 'local_josler');
        }
        return \core_text::substr($name, 0, 255);
    }

    /**
     * Whether a failure means that the client itself is no longer usable.
     *
     * @param api_exception $e The failure
     * @return bool
     */
    protected function is_client_problem(api_exception $e): bool {
        return in_array($e->get_case(), [
            api_exception::INVALID_CLIENT,
            api_exception::SCOPE_MISSING,
            api_exception::NOT_CONFIGURED,
        ], true);
    }

    /**
     * Saves the result and the time of an action or a check.
     *
     * @param string $status "ok", "disconnected" or the case of a failure
     */
    protected function record_status(string $status): void {
        config::set('laststatus', $status);
        config::set('lastcheck', (string) time());
    }

    /**
     * Saves a failure as the last result and writes it to the log.
     *
     * @param api_exception $e The failure
     */
    protected function record_failure(api_exception $e): void {
        $this->record_status($e->get_case());
        $this->log_failure($e);
    }

    /**
     * Writes a failure to the log as an event. The event holds the case and the status code only.
     *
     * @param api_exception $e The failure
     */
    protected function log_failure(api_exception $e): void {
        connection_failed::create([
            'other' => ['case' => $e->get_case(), 'status' => $e->get_status()],
        ])->trigger();
    }
}
