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
 * Client for the Josler Partner API.
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_josler\api;

/**
 * Calls the three LMS endpoints of the Josler Partner API over HTTPS.
 *
 * The access token lives only in this object, for one action. Neither the token nor the client secret is ever
 * logged, stored or put into an error text.
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class client {
    /** @var string The scope the plugin asks for. */
    public const SCOPE = 'lms.connect';

    /** @var int Seconds to wait for the connection. */
    public const CONNECT_TIMEOUT = 5;

    /** @var int Seconds to wait for the whole answer. */
    public const TIMEOUT = 15;

    /** @var string Path of the token endpoint. */
    protected const PATH_TOKEN = '/api/partner/oauth/token';

    /** @var string Path of the connection endpoint. */
    protected const PATH_CONNECTION = '/api/partner/v1/lms/connection';

    /** @var string Path of the platform endpoint. */
    protected const PATH_PLATFORM = '/api/partner/v1/lms/platform';

    /** @var int The cURL error number of a timeout (CURLE_OPERATION_TIMEDOUT). */
    protected const CURL_TIMEOUT = 28;

    /** @var int[] The cURL error numbers of TLS and certificate problems. */
    protected const CURL_TLS_ERRORS = [35, 51, 53, 54, 58, 59, 60, 64, 66, 77, 80, 82, 83, 90, 91, 98];

    /** @var int The longest explanation of Josler that is kept, in characters. */
    protected const MAX_DETAIL = 300;

    /** @var string Base address of the Josler API, without a slash at the end. */
    protected string $baseurl;

    /** @var string ID of the Partner API client. */
    protected string $clientid;

    /** @var string Secret of the Partner API client. */
    protected string $clientsecret;

    /** @var string|null Access token of this action, kept in memory only. */
    protected ?string $token = null;

    /**
     * Constructor.
     *
     * @param string $baseurl Base address of the Josler API; it must be HTTPS
     * @param string $clientid ID of the Partner API client
     * @param string $clientsecret Secret of the Partner API client
     */
    public function __construct(string $baseurl, string $clientid, string $clientsecret) {
        $this->baseurl = rtrim(trim($baseurl), '/');
        $this->clientid = trim($clientid);
        $this->clientsecret = trim($clientsecret);
    }

    /**
     * Whether an address is an absolute HTTPS address with a host.
     *
     * @param string $url The address
     * @return bool
     */
    public static function is_https_url(string $url): bool {
        $parts = parse_url($url);
        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }
        return strtolower($parts['scheme']) === 'https';
    }

    /**
     * Reads the connection: the organization of the client and the addresses of the Josler tool.
     *
     * With the address of this Moodle site and the LTI client ID of its Josler tool, the answer also says
     * whether Josler knows this site.
     *
     * @param string|null $issuer Address of this Moodle site
     * @param string|null $toolclientid LTI client ID of the Josler tool in Moodle
     * @return \stdClass The decoded answer
     * @throws api_exception
     */
    public function get_connection(?string $issuer = null, ?string $toolclientid = null): \stdClass {
        $query = [];
        if ($issuer !== null && $toolclientid !== null) {
            $query = ['issuer' => $issuer, 'clientId' => $toolclientid];
        }
        $response = $this->call('GET', self::PATH_CONNECTION, $query);
        return $this->decode_object($response);
    }

    /**
     * Registers this Moodle site in Josler, or updates it.
     *
     * @param array $platform The values of contract field names: name, issuer, clientId, deploymentId,
     *      authLoginUrl, accessTokenUrl, jwksUrl, lmsVersion, pluginVersion
     * @return \stdClass The decoded answer: id, saved, created, isActive
     * @throws api_exception
     */
    public function put_platform(array $platform): \stdClass {
        $body = json_encode($platform, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $response = $this->call('PUT', self::PATH_PLATFORM, [], $body);
        return $this->decode_object($response);
    }

    /**
     * Tells Josler to switch this Moodle site off. Josler keeps the links and the grades.
     *
     * @param string $issuer Address of this Moodle site
     * @param string $toolclientid LTI client ID of the Josler tool in Moodle
     * @throws api_exception
     */
    public function delete_platform(string $issuer, string $toolclientid): void {
        $this->call('DELETE', self::PATH_PLATFORM, ['issuer' => $issuer, 'clientId' => $toolclientid]);
    }

    /**
     * Gets the access token of this action. A new token is asked for once per client object and never stored.
     *
     * @return string
     * @throws api_exception
     */
    protected function get_token(): string {
        if ($this->token !== null) {
            return $this->token;
        }
        if ($this->clientid === '' || $this->clientsecret === '') {
            throw new api_exception(api_exception::NOT_CONFIGURED);
        }

        $body = http_build_query([
            'grant_type' => 'client_credentials',
            'client_id' => $this->clientid,
            'client_secret' => $this->clientsecret,
            'scope' => self::SCOPE,
        ], '', '&');
        $headers = [
            'Accept: application/json',
            'Content-Type: application/x-www-form-urlencoded',
        ];
        $response = $this->send('POST', $this->baseurl . self::PATH_TOKEN, $headers, $body);
        if ($response['status'] !== 200) {
            throw $this->exception_for($response);
        }

        $data = json_decode($response['body']);
        if (!is_object($data) || empty($data->access_token) || !is_string($data->access_token)) {
            throw new api_exception(api_exception::UNEXPECTED, $response['status']);
        }
        $this->token = $data->access_token;
        return $this->token;
    }

    /**
     * Calls one endpoint with a bearer token and returns the answer when it is a success.
     *
     * @param string $method GET, PUT or DELETE
     * @param string $path Path of the endpoint
     * @param array $query Query values
     * @param string|null $body JSON body
     * @return array The answer: status, body
     * @throws api_exception
     */
    protected function call(string $method, string $path, array $query = [], ?string $body = null): array {
        // The token call comes first; like every call it goes through send(), which refuses all but HTTPS.
        $token = $this->get_token();

        $url = $this->baseurl . $path;
        if ($query) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }
        $headers = [
            'Accept: application/json',
            'Authorization: Bearer ' . $token,
        ];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }

        $response = $this->send($method, $url, $headers, $body);
        if ($response['status'] < 200 || $response['status'] > 299) {
            throw $this->exception_for($response);
        }
        return $response;
    }

    /**
     * Sends one request, with one retry on a timeout, and turns transport problems into exceptions.
     *
     * @param string $method GET, POST, PUT or DELETE
     * @param string $url Full address
     * @param string[] $headers Request headers
     * @param string|null $body Request body
     * @return array The answer: status, body
     * @throws api_exception
     */
    protected function send(string $method, string $url, array $headers, ?string $body = null): array {
        // HTTPS only: nothing is sent to any other kind of address.
        if (!self::is_https_url($url)) {
            throw new api_exception(api_exception::ADDRESS_REFUSED);
        }

        $response = $this->http_request($method, $url, $headers, $body);
        if ($response['errno'] === self::CURL_TIMEOUT) {
            // One retry on a timeout. All calls of this client are safe to repeat.
            $response = $this->http_request($method, $url, $headers, $body);
        }

        if (!empty($response['blocked'])) {
            throw new api_exception(api_exception::ADDRESS_REFUSED);
        }
        if ($response['errno'] !== 0) {
            if (in_array($response['errno'], self::CURL_TLS_ERRORS, true)) {
                throw new api_exception(api_exception::ADDRESS_REFUSED);
            }
            throw new api_exception(api_exception::TIMEOUT);
        }
        return $response;
    }

    /**
     * Does one HTTP request with Moodle's own cURL class.
     *
     * The security helper of that class stays on, so the site's blocked hosts and allowed ports apply.
     * Redirects are not followed, so the token and the secret never go to another address.
     *
     * @param string $method GET, POST, PUT or DELETE
     * @param string $url Full address
     * @param string[] $headers Request headers
     * @param string|null $body Request body
     * @return array status (0 without an answer), body, errno (cURL error number), blocked (refused by Moodle)
     */
    protected function http_request(string $method, string $url, array $headers, ?string $body = null): array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $curl = new \curl();
        $curl->setHeader($headers);
        $options = [
            'CURLOPT_CONNECTTIMEOUT' => self::CONNECT_TIMEOUT,
            'CURLOPT_TIMEOUT' => self::TIMEOUT,
            'CURLOPT_FOLLOWLOCATION' => 0,
            'CURLOPT_MAXREDIRS' => 0,
            'CURLOPT_SSL_VERIFYPEER' => 1,
            'CURLOPT_SSL_VERIFYHOST' => 2,
        ];

        switch ($method) {
            case 'POST':
                $result = $curl->post($url, (string) $body, $options);
                break;
            case 'PUT':
                $result = $curl->put($url, (string) $body, $options);
                break;
            case 'DELETE':
                // The delete method of the Moodle class adds placeholder credentials for basic authentication.
                // With HTTP authentication switched off, the bearer header above is the only authorization sent.
                $result = $curl->delete($url, [], $options + ['CURLOPT_HTTPAUTH' => CURLAUTH_NONE]);
                break;
            default:
                $result = $curl->get($url, [], $options);
                break;
        }

        $info = $curl->get_info();
        $status = (int) ($info['http_code'] ?? 0);
        $errno = (int) $curl->get_errno();
        $answered = ($errno === 0 && $status !== 0);

        return [
            'status' => $status,
            'body' => $answered ? (string) $result : '',
            'errno' => $errno,
            // Without an error number and without a status, Moodle's HTTP security refused the address.
            'blocked' => ($errno === 0 && $status === 0),
        ];
    }

    /**
     * Decodes a JSON object answer.
     *
     * @param array $response The answer: status, body
     * @return \stdClass
     * @throws api_exception
     */
    protected function decode_object(array $response): \stdClass {
        $data = json_decode($response['body']);
        if (!($data instanceof \stdClass)) {
            throw new api_exception(api_exception::UNEXPECTED, $response['status']);
        }
        return $data;
    }

    /**
     * Makes the exception for an answer that is not a success.
     *
     * @param array $response The answer: status, body
     * @return api_exception
     */
    protected function exception_for(array $response): api_exception {
        $status = (int) $response['status'];
        $data = json_decode($response['body']);
        $error = ($data instanceof \stdClass && isset($data->error) && is_string($data->error)) ? $data->error : '';

        if ($status === 401) {
            return new api_exception(api_exception::INVALID_CLIENT, $status);
        }
        if ($status === 403 || ($status === 400 && $error === 'invalid_scope')) {
            return new api_exception(api_exception::SCOPE_MISSING, $status);
        }
        if ($status === 404) {
            return new api_exception(api_exception::NOT_FOUND, $status);
        }
        if ($status === 409) {
            return new api_exception(api_exception::CONFLICT, $status);
        }
        if ($status === 429) {
            return new api_exception(api_exception::RATE_LIMIT, $status);
        }
        if ($status >= 500) {
            return new api_exception(api_exception::UNAVAILABLE, $status);
        }
        if ($status === 400 || $status === 422) {
            return new api_exception(api_exception::INVALID_REQUEST, $status, $this->get_detail($data));
        }
        return new api_exception(api_exception::UNEXPECTED, $status);
    }

    /**
     * Reads the explanation of an error answer (problem details or an OAuth error) as short plain text.
     *
     * @param mixed $data The decoded error answer
     * @return string
     */
    protected function get_detail($data): string {
        if (!($data instanceof \stdClass)) {
            return '';
        }

        $parts = [];
        foreach (['detail', 'error_description', 'title'] as $name) {
            if (isset($data->$name) && is_string($data->$name) && trim($data->$name) !== '') {
                $parts[] = trim($data->$name);
                break;
            }
        }
        // Validation answers also name each field with its message.
        if (isset($data->errors) && $data->errors instanceof \stdClass) {
            foreach (get_object_vars($data->errors) as $field => $messages) {
                $message = is_array($messages) ? reset($messages) : $messages;
                if (is_string($message) && trim($message) !== '') {
                    $parts[] = $field . ': ' . trim($message);
                }
            }
        }

        $detail = clean_param(implode(' ', $parts), PARAM_TEXT);
        $detail = trim(preg_replace('/\s+/', ' ', $detail));
        return \core_text::substr($detail, 0, self::MAX_DETAIL);
    }
}
