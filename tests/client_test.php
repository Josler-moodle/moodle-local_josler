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
 * Tests of the client for the Josler Partner API.
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_josler;

use local_josler\api\api_exception;
use local_josler\api\client;

/**
 * Tests of the client for the Josler Partner API.
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_josler\api\client
 * @covers     \local_josler\api\api_exception
 */
#[\PHPUnit\Framework\Attributes\CoversClass(client::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(api_exception::class)]
final class client_test extends \advanced_testcase {
    /** @var string Base address used in the tests. Nothing is ever sent to it. */
    private const BASEURL = 'https://josler.example';

    /** @var string Client ID used in the tests. */
    private const CLIENTID = 'jc_0123456789abcdef0123456789abcdef';

    /** @var string Client secret used in the tests. */
    private const SECRET = 'test-secret-value';

    /** @var string Access token used in the tests. */
    private const TOKEN = 'test-access-token';

    /** @var array[] The requests that the client made in the current test. */
    private array $requests = [];

    /**
     * Makes a client that answers from a list in place of the network.
     *
     * @param array[] $responses The answers, in the order of the requests
     * @param string $baseurl Base address of the API
     * @return client
     */
    private function client_with_answers(array $responses, string $baseurl = self::BASEURL): client {
        $this->requests = [];
        $client = $this->getMockBuilder(client::class)
            ->setConstructorArgs([$baseurl, self::CLIENTID, self::SECRET])
            ->onlyMethods(['http_request'])
            ->getMock();
        $client->expects($this->exactly(count($responses)))
            ->method('http_request')
            ->willReturnCallback(function (string $method, string $url, array $headers, ?string $body = null) use (&$responses) {
                $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
                return array_shift($responses);
            });
        return $client;
    }

    /**
     * An answer of the server.
     *
     * @param int $status HTTP status code
     * @param array|string $body The body; an array is sent as JSON
     * @return array
     */
    private function answer(int $status, $body = ''): array {
        return [
            'status' => $status,
            'body' => is_array($body) ? json_encode($body) : $body,
            'errno' => 0,
            'blocked' => false,
        ];
    }

    /**
     * A request that got no answer.
     *
     * @param int $errno The cURL error number; 0 means that Moodle refused the address
     * @return array
     */
    private function no_answer(int $errno): array {
        return ['status' => 0, 'body' => '', 'errno' => $errno, 'blocked' => ($errno === 0)];
    }

    /**
     * The answer of a working token call.
     *
     * @return array
     */
    private function token_answer(): array {
        return $this->answer(200, [
            'access_token' => self::TOKEN,
            'token_type' => 'Bearer',
            'expires_in' => 300,
            'scope' => 'lms.connect',
        ]);
    }

    /**
     * Runs a call that must fail and returns the failure.
     *
     * @param callable $call The call
     * @return api_exception
     */
    private function failure_of(callable $call): api_exception {
        try {
            $call();
        } catch (api_exception $e) {
            return $e;
        }
        $this->fail('The call did not fail.');
    }

    /**
     * The whole way through Moodle's cURL class, with its mocked answers.
     */
    public function test_calls_through_moodle_curl(): void {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        // Moodle hands mocked answers out last in, first out: the answer to the last request is queued first.
        \curl::mock_response('');
        \curl::mock_response(json_encode(['id' => 15, 'saved' => true, 'created' => true, 'isActive' => true]));
        \curl::mock_response(json_encode(['organizationId' => 12, 'organizationName' => 'City Hospital', 'sandbox' => false]));
        \curl::mock_response(json_encode(['access_token' => self::TOKEN, 'token_type' => 'Bearer', 'expires_in' => 300]));

        // One client is one action: the token is asked for once and used for the three calls.
        $client = new client(self::BASEURL, self::CLIENTID, self::SECRET);

        $info = $client->get_connection();
        $this->assertSame('City Hospital', $info->organizationName);
        $this->assertFalse($info->sandbox);

        $result = $client->put_platform(['issuer' => 'https://moodle.example.org', 'clientId' => 'AbCdEf123456789']);
        $this->assertSame(15, $result->id);
        $this->assertTrue($result->saved);

        $client->delete_platform('https://moodle.example.org', 'AbCdEf123456789');
    }

    /**
     * The requests are the ones the contract describes.
     */
    public function test_requests(): void {
        $client = $this->client_with_answers([
            $this->token_answer(),
            $this->answer(200, ['organizationName' => 'City Hospital', 'platform' => null]),
            $this->answer(200, ['id' => 15, 'saved' => true]),
            $this->answer(204),
        ]);
        $platform = ['name' => 'City Hospital Moodle', 'issuer' => 'https://moodle.example.org', 'deploymentId' => '7'];

        $client->get_connection('https://moodle.example.org', 'AbCdEf123456789');
        $client->put_platform($platform);
        $client->delete_platform('https://moodle.example.org', 'AbCdEf123456789');

        [$token, $get, $put, $delete] = $this->requests;

        $this->assertSame('POST', $token['method']);
        $this->assertSame(self::BASEURL . '/api/partner/oauth/token', $token['url']);
        parse_str($token['body'], $form);
        $this->assertSame([
            'grant_type' => 'client_credentials',
            'client_id' => self::CLIENTID,
            'client_secret' => self::SECRET,
            'scope' => 'lms.connect',
        ], $form);
        $this->assertContains('Accept: application/json', $token['headers']);
        $this->assertContains('Content-Type: application/x-www-form-urlencoded', $token['headers']);

        $query = '?issuer=https%3A%2F%2Fmoodle.example.org&clientId=AbCdEf123456789';
        $this->assertSame('GET', $get['method']);
        $this->assertSame(self::BASEURL . '/api/partner/v1/lms/connection' . $query, $get['url']);
        $this->assertContains('Accept: application/json', $get['headers']);
        $this->assertContains('Authorization: Bearer ' . self::TOKEN, $get['headers']);

        $this->assertSame('PUT', $put['method']);
        $this->assertSame(self::BASEURL . '/api/partner/v1/lms/platform', $put['url']);
        $this->assertContains('Content-Type: application/json', $put['headers']);
        $this->assertSame($platform, json_decode($put['body'], true));

        $this->assertSame('DELETE', $delete['method']);
        $this->assertSame(self::BASEURL . '/api/partner/v1/lms/platform' . $query, $delete['url']);
        $this->assertContains('Authorization: Bearer ' . self::TOKEN, $delete['headers']);
    }

    /**
     * Without the query values the connection is asked for without a query.
     */
    public function test_get_connection_without_query(): void {
        $client = $this->client_with_answers([
            $this->token_answer(),
            $this->answer(200, ['organizationName' => 'City Hospital']),
        ]);

        $client->get_connection();

        $this->assertSame(self::BASEURL . '/api/partner/v1/lms/connection', $this->requests[1]['url']);
    }

    /**
     * Nothing is sent to an address that is not HTTPS.
     */
    public function test_refuses_address_without_https(): void {
        foreach (['http://josler.example', 'ftp://josler.example', 'josler.example', ''] as $baseurl) {
            $client = $this->client_with_answers([], $baseurl);
            $e = $this->failure_of(fn() => $client->get_connection());
            $this->assertSame(api_exception::ADDRESS_REFUSED, $e->get_case(), $baseurl);
        }
    }

    /**
     * Nothing is sent without a client ID and a secret.
     */
    public function test_refuses_missing_credentials(): void {
        $client = $this->getMockBuilder(client::class)
            ->setConstructorArgs([self::BASEURL, '', ''])
            ->onlyMethods(['http_request'])
            ->getMock();
        $client->expects($this->never())->method('http_request');

        $e = $this->failure_of(fn() => $client->get_connection());
        $this->assertSame(api_exception::NOT_CONFIGURED, $e->get_case());
    }

    /**
     * Failures of the token call become the cases of the contract.
     */
    public function test_token_failures(): void {
        $cases = [
            [401, ['error' => 'invalid_client', 'error_description' => 'The client is unknown.'], api_exception::INVALID_CLIENT],
            [400, ['error' => 'invalid_scope', 'error_description' => 'Use granted scopes.'], api_exception::SCOPE_MISSING],
            [400, ['error' => 'invalid_request'], api_exception::INVALID_REQUEST],
            [429, '', api_exception::RATE_LIMIT],
            [500, '', api_exception::UNAVAILABLE],
            [200, 'this is not JSON', api_exception::UNEXPECTED],
            [200, ['token_type' => 'Bearer'], api_exception::UNEXPECTED],
        ];
        foreach ($cases as [$status, $body, $expected]) {
            $client = $this->client_with_answers([$this->answer($status, $body)]);
            $e = $this->failure_of(fn() => $client->get_connection());
            $this->assertSame($expected, $e->get_case());
            $this->assertSame($status, $e->get_status());
        }
    }

    /**
     * Failures of the calls after the token become the cases of the contract.
     */
    public function test_call_failures(): void {
        $cases = [
            [401, '', api_exception::INVALID_CLIENT],
            [403, '', api_exception::SCOPE_MISSING],
            [404, '', api_exception::NOT_FOUND],
            [409, ['status' => 409, 'detail' => 'This Moodle site is already connected.'], api_exception::CONFLICT],
            [429, ['retryAfterSeconds' => 30], api_exception::RATE_LIMIT],
            [502, '<html>Bad gateway</html>', api_exception::UNAVAILABLE],
            [422, ['status' => 422, 'detail' => 'The addresses must be HTTPS.'], api_exception::INVALID_REQUEST],
            [302, '', api_exception::UNEXPECTED],
            [200, '[]', api_exception::UNEXPECTED],
        ];
        foreach ($cases as [$status, $body, $expected]) {
            $client = $this->client_with_answers([$this->token_answer(), $this->answer($status, $body)]);
            $e = $this->failure_of(fn() => $client->put_platform(['issuer' => 'https://moodle.example.org']));
            $this->assertSame($expected, $e->get_case());
            $this->assertSame($status, $e->get_status());
        }
    }

    /**
     * The explanation of Josler is kept for a refused request, as short plain text.
     */
    public function test_detail_of_refused_request(): void {
        $client = $this->client_with_answers([
            $this->token_answer(),
            $this->answer(422, [
                'status' => 422,
                'title' => 'Invalid',
                'detail' => 'The <b>addresses</b> must have the same host as the issuer.',
                'errors' => ['jwksUrl' => ['Use the host of the issuer.']],
            ]),
        ]);

        $e = $this->failure_of(fn() => $client->put_platform([]));

        $this->assertSame(api_exception::INVALID_REQUEST, $e->get_case());
        $this->assertSame(
            'The addresses must have the same host as the issuer. jwksUrl: Use the host of the issuer.',
            $e->get_detail()
        );
        $this->assertStringContainsString($e->get_detail(), $e->getMessage());
    }

    /**
     * A timeout is tried once more, and only once.
     */
    public function test_timeout_is_retried_once(): void {
        $client = $this->client_with_answers([$this->no_answer(28), $this->no_answer(28)]);

        $e = $this->failure_of(fn() => $client->get_connection());

        $this->assertSame(api_exception::TIMEOUT, $e->get_case());
        $this->assertSame(0, $e->get_status());
        $this->assertCount(2, $this->requests);
    }

    /**
     * The call goes on when the second try gets an answer.
     */
    public function test_answer_after_one_timeout(): void {
        $client = $this->client_with_answers([
            $this->no_answer(28),
            $this->token_answer(),
            $this->no_answer(28),
            $this->answer(200, ['organizationName' => 'City Hospital']),
        ]);

        $this->assertSame('City Hospital', $client->get_connection()->organizationName);
    }

    /**
     * No answer, a TLS problem and an address that Moodle refuses become the cases of the contract.
     */
    public function test_transport_failures(): void {
        $cases = [
            // Could not resolve the host; could not connect.
            [6, api_exception::TIMEOUT],
            [7, api_exception::TIMEOUT],
            // TLS handshake failed; the certificate is not trusted.
            [35, api_exception::ADDRESS_REFUSED],
            [60, api_exception::ADDRESS_REFUSED],
            // Refused by the HTTP security settings of Moodle.
            [0, api_exception::ADDRESS_REFUSED],
        ];
        foreach ($cases as [$errno, $expected]) {
            $client = $this->client_with_answers([$this->no_answer($errno)]);
            $e = $this->failure_of(fn() => $client->get_connection());
            $this->assertSame($expected, $e->get_case(), (string) $errno);
            $this->assertCount(1, $this->requests);
        }
    }

    /**
     * The text of a failure never holds the secret or the token.
     */
    public function test_failure_text_is_safe_to_show(): void {
        $client = $this->client_with_answers([
            $this->token_answer(),
            $this->answer(400, ['detail' => 'Something is wrong.']),
        ]);

        $e = $this->failure_of(fn() => $client->get_connection());

        $text = $e->getMessage() . ' ' . $e->get_detail() . ' ' . $e->debuginfo;
        $this->assertStringNotContainsString(self::SECRET, $text);
        $this->assertStringNotContainsString(self::TOKEN, $text);
        $this->assertStringNotContainsString(self::CLIENTID, $text);
        $this->assertSame(
            get_string('errorinvalidrequest', 'local_josler', (object) ['detail' => 'Something is wrong.']),
            $e->getMessage()
        );
    }

    /**
     * Only an absolute HTTPS address counts as HTTPS.
     */
    public function test_is_https_url(): void {
        $this->assertTrue(client::is_https_url('https://joslerapi.journalclub.net'));
        $this->assertTrue(client::is_https_url('HTTPS://josler.example:8443/api/lti/launch'));
        $this->assertFalse(client::is_https_url('http://joslerapi.journalclub.net'));
        $this->assertFalse(client::is_https_url('//joslerapi.journalclub.net'));
        $this->assertFalse(client::is_https_url('https://'));
        $this->assertFalse(client::is_https_url(''));
    }
}
