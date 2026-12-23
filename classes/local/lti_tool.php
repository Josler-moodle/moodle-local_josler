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
 * The Josler External tool in Moodle.
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_josler\local;

use local_josler\api\api_exception;
use local_josler\api\client;

/**
 * Creates, updates, reads and removes the site-level LTI 1.3 External tool "Josler".
 *
 * All writes go through the functions of Moodle's own External tool activity (mod_lti). Every launch is done
 * by that activity; this class only sets the tool up.
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lti_tool {
    /** @var int Grade service setting "Use this service for grade sync and column management". */
    protected const GRADE_SYNC_AND_COLUMNS = 2;

    /** @var string[] The addresses of the Josler tool that the connection answer must hold. */
    protected const TOOL_URLS = ['launchUrl', 'loginUrl', 'jwksUrl', 'redirectUri', 'deepLinkingUrl'];

    /**
     * Loads the library of the External tool activity.
     */
    protected static function load_lti_library(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/lti/locallib.php');
    }

    /**
     * Reads the External tool.
     *
     * @param int $toolid ID of the tool
     * @return \stdClass|null The record of the tool, or null when it does not exist
     */
    public function get(int $toolid): ?\stdClass {
        global $DB;

        if ($toolid <= 0) {
            return null;
        }
        $record = $DB->get_record('lti_types', ['id' => $toolid]);
        return $record ?: null;
    }

    /**
     * Finds a site-level LTI 1.3 tool that already launches the same Josler address.
     *
     * This is the tool that an earlier installation of the plugin left behind because courses still use it.
     *
     * @param string $launchurl Launch address of the Josler tool
     * @return \stdClass|null The record of the tool, or null when there is none
     */
    public function find_by_launch_url(string $launchurl): ?\stdClass {
        global $DB;

        self::load_lti_library();
        $records = $DB->get_records('lti_types', ['course' => SITEID, 'ltiversion' => LTI_VERSION_1P3], 'id ASC');
        foreach ($records as $record) {
            if (empty($record->toolproxyid) && trim((string) $record->baseurl) === $launchurl) {
                return $record;
            }
        }
        return null;
    }

    /**
     * Creates the External tool, or updates it, with the addresses that Josler sent.
     *
     * A new tool starts in the state "pending", so courses do not see it before Josler knows this site.
     * An existing tool keeps its state, its LTI client ID, its custom parameters and its category limits.
     *
     * @param \stdClass $toolinfo The "tool" part of the connection answer of Josler
     * @param int $toolid ID of the tool the plugin made before, 0 when there is none
     * @return \stdClass The record of the tool
     * @throws api_exception
     */
    public function save(\stdClass $toolinfo, int $toolid = 0): \stdClass {
        global $DB;

        self::load_lti_library();
        $toolinfo = $this->clean_tool_info($toolinfo);
        $this->require_private_key();

        $existing = $this->get($toolid);
        if (!$existing) {
            $existing = $this->find_by_launch_url($toolinfo->launchUrl);
        }

        $config = new \stdClass();
        $config->lti_typename = $toolinfo->name;
        $config->lti_toolurl = $toolinfo->launchUrl;
        $config->lti_description = $toolinfo->description;
        $config->lti_ltiversion = LTI_VERSION_1P3;
        // The public key of Josler is read from its keyset address.
        $config->lti_keytype = LTI_JWK_KEYSET;
        $config->lti_publickeyset = $toolinfo->jwksUrl;
        $config->lti_initiatelogin = $toolinfo->loginUrl;
        $config->lti_redirectionuris = $toolinfo->redirectUri;
        // Deep Linking, so a teacher picks the journal club.
        $config->lti_contentitem = 1;
        $config->lti_toolurl_ContentItemSelectionRequest = $toolinfo->deepLinkingUrl;
        // Shown in the activity chooser, opened in a new window.
        $config->lti_coursevisible = LTI_COURSEVISIBLE_ACTIVITYCHOOSER;
        $config->lti_launchcontainer = LTI_LAUNCH_CONTAINER_WINDOW;
        // Name and email are shared, grades are accepted, the grade service syncs grades and manages columns.
        $config->lti_sendname = LTI_SETTING_ALWAYS;
        $config->lti_sendemailaddr = LTI_SETTING_ALWAYS;
        $config->lti_acceptgrades = LTI_SETTING_ALWAYS;
        $config->ltiservice_gradesynchronization = self::GRADE_SYNC_AND_COLUMNS;

        if ($existing) {
            // Without the current client ID Moodle would make a new one, and Josler would not know the tool any more.
            $config->lti_clientid = $existing->clientid;
            // Moodle removes the category limits on every update, so they are passed in again.
            $categories = $DB->get_fieldset_select(
                'lti_types_categories',
                'categoryid',
                'typeid = :typeid',
                ['typeid' => $existing->id]
            );
            $config->lti_coursecategories = implode(',', $categories);
            // Moodle also sets "Force SSL" back to off when it is not passed in.
            $current = lti_get_type_config($existing->id);
            if (!empty($current['forcessl'])) {
                $config->lti_forcessl = $current['forcessl'];
            }

            $type = new \stdClass();
            $type->id = $existing->id;
            lti_update_type($type, $config);
            $id = (int) $existing->id;
        } else {
            // The same values as the tool form of Moodle saves for the settings the plugin does not use.
            $config->lti_customparameters = '';
            $config->lti_organizationid_default = LTI_DEFAULT_ORGID_SITEID;
            $config->ltiservice_memberships = 0;
            $config->ltiservice_toolsettings = 0;

            $type = new \stdClass();
            $type->state = LTI_TOOL_STATE_PENDING;
            $type->course = SITEID;
            $id = (int) lti_add_type($type, $config);
        }

        $record = $this->get($id);
        if (!$record) {
            throw new api_exception(api_exception::TOOL_MISSING);
        }
        return $record;
    }

    /**
     * Makes the tool available to courses (state "configured").
     *
     * @param int $toolid ID of the tool
     */
    public function activate(int $toolid): void {
        self::load_lti_library();
        lti_set_state_for_type($toolid, LTI_TOOL_STATE_CONFIGURED);
    }

    /**
     * The LTI values of this Moodle site for one tool, as Moodle itself sends them in a launch.
     *
     * The issuer is the site address, the deployment ID is the ID of the tool, and the three addresses are
     * the ones Moodle publishes in /mod/lti/openid-configuration.php.
     *
     * @param \stdClass $tool The record of the tool
     * @return string[] issuer, clientId, deploymentId, authLoginUrl, accessTokenUrl, jwksUrl
     */
    public function get_platform_values(\stdClass $tool): array {
        global $CFG;

        return [
            'issuer' => $CFG->wwwroot,
            'clientId' => (string) $tool->clientid,
            'deploymentId' => (string) $tool->id,
            'authLoginUrl' => (new \moodle_url('/mod/lti/auth.php'))->out(false),
            'accessTokenUrl' => (new \moodle_url('/mod/lti/token.php'))->out(false),
            'jwksUrl' => (new \moodle_url('/mod/lti/certs.php'))->out(false),
        ];
    }

    /**
     * Counts the External tool activities that use the tool.
     *
     * @param int $toolid ID of the tool
     * @return int
     */
    public function count_activities(int $toolid): int {
        global $DB;

        return $DB->count_records('lti', ['typeid' => $toolid]);
    }

    /**
     * Removes the tool, but only when no activity uses it.
     *
     * @param int $toolid ID of the tool
     * @return bool True when the tool was removed
     */
    public function delete_if_unused(int $toolid): bool {
        if (!$this->get($toolid) || $this->count_activities($toolid) > 0) {
            return false;
        }
        self::load_lti_library();
        lti_delete_type($toolid);
        return true;
    }

    /**
     * Checks the "tool" part of the connection answer and returns it as clean values.
     *
     * @param \stdClass $toolinfo The "tool" part of the connection answer of Josler
     * @return \stdClass name, description and the five addresses
     * @throws api_exception When an address is missing or is not HTTPS, or the tool is not LTI 1.3
     */
    protected function clean_tool_info(\stdClass $toolinfo): \stdClass {
        $clean = new \stdClass();
        foreach (self::TOOL_URLS as $field) {
            $value = (isset($toolinfo->$field) && is_string($toolinfo->$field)) ? trim($toolinfo->$field) : '';
            if (!client::is_https_url($value)) {
                throw new api_exception(api_exception::UNEXPECTED, 200);
            }
            $clean->$field = $value;
        }
        if (isset($toolinfo->ltiVersion) && $toolinfo->ltiVersion !== LTI_VERSION_1P3) {
            throw new api_exception(api_exception::UNEXPECTED, 200);
        }

        $name = (isset($toolinfo->name) && is_string($toolinfo->name)) ? clean_param($toolinfo->name, PARAM_TEXT) : '';
        $name = trim($name) !== '' ? trim($name) : get_string('pluginname', 'local_josler');
        $clean->name = \core_text::substr($name, 0, 255);

        $description = (isset($toolinfo->description) && is_string($toolinfo->description))
            ? clean_param($toolinfo->description, PARAM_TEXT) : '';
        $clean->description = trim($description);

        return $clean;
    }

    /**
     * Makes sure Moodle has the private key that signs LTI 1.3 launches, as Moodle's own tool form does.
     *
     * @throws api_exception When the key does not exist and OpenSSL cannot make one
     */
    protected function require_private_key(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/lti/upgradelib.php');

        try {
            $warning = mod_lti_verify_private_key();
        } catch (\Throwable $e) {
            // PHP stops with an error when OpenSSL has no usable configuration.
            $warning = $e->getMessage();
        }
        if (!empty($warning)) {
            throw new api_exception(api_exception::TOOL_SETUP);
        }
    }
}
