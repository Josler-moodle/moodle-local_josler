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
 * The one exception type of the Josler plugin.
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_josler\api;

/**
 * A problem with the Josler connection, as a case and an HTTP status code.
 *
 * The message is a text for the site administrator. It holds no secret and no token, so it is safe to show and to log.
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class api_exception extends \moodle_exception {
    /** @var string The address is not HTTPS, Moodle's HTTP security refused it, or TLS failed. */
    public const ADDRESS_REFUSED = 'addressrefused';

    /** @var string This Moodle site belongs to another Josler organization (409). */
    public const CONFLICT = 'conflict';

    /** @var string Wrong client ID or secret, or a revoked client (401). */
    public const INVALID_CLIENT = 'invalidclient';

    /** @var string Josler refused the values that were sent (400 or 422). */
    public const INVALID_REQUEST = 'invalidrequest';

    /** @var string The client ID or the client secret is missing in the plugin settings. */
    public const NOT_CONFIGURED = 'notconfigured';

    /** @var string Josler does not know this Moodle site (404). */
    public const NOT_FOUND = 'notfound';

    /** @var string This Moodle site is switched off in Josler. */
    public const PLATFORM_INACTIVE = 'platforminactive';

    /** @var string Too many requests (429). */
    public const RATE_LIMIT = 'ratelimit';

    /** @var string A sandbox client: Josler checked the values but saved nothing. */
    public const SANDBOX = 'sandbox';

    /** @var string The client has no "lms.connect" scope (400 invalid_scope or 403). */
    public const SCOPE_MISSING = 'scopemissing';

    /** @var string Timeout or no answer. */
    public const TIMEOUT = 'timeout';

    /** @var string The External tool of the plugin does not exist in Moodle any more. */
    public const TOOL_MISSING = 'toolmissing';

    /** @var string Moodle could not prepare its LTI 1.3 key. */
    public const TOOL_SETUP = 'toolsetup';

    /** @var string Josler is not available (5xx). */
    public const UNAVAILABLE = 'unavailable';

    /** @var string An answer the plugin does not understand. */
    public const UNEXPECTED = 'unexpected';

    /** @var string One of the case constants of this class. */
    protected string $case;

    /** @var int The HTTP status code of the answer, 0 when there was no answer. */
    protected int $status;

    /** @var string A short explanation that Josler sent with the answer, or an empty string. */
    protected string $detail;

    /**
     * Constructor.
     *
     * @param string $case One of the case constants of this class
     * @param int $status The HTTP status code of the answer, 0 when there was no answer
     * @param string $detail A short explanation that Josler sent with the answer
     */
    public function __construct(string $case, int $status = 0, string $detail = '') {
        $this->case = $case;
        $this->status = $status;
        $this->detail = $detail;

        parent::__construct('error' . $case, 'local_josler', '', (object) ['status' => $status, 'detail' => $detail]);
    }

    /**
     * The case, for example "invalidclient" or "timeout".
     *
     * @return string
     */
    public function get_case(): string {
        return $this->case;
    }

    /**
     * The HTTP status code of the answer, 0 when there was no answer.
     *
     * @return int
     */
    public function get_status(): int {
        return $this->status;
    }

    /**
     * A short explanation that Josler sent with the answer, or an empty string.
     *
     * @return string
     */
    public function get_detail(): string {
        return $this->detail;
    }
}
