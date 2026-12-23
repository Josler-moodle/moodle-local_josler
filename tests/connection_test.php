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
 * Tests of the connection to Josler.
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_josler;

use local_josler\api\api_exception;
use local_josler\api\client;
use local_josler\event\connection_established;
use local_josler\event\connection_failed;
use local_josler\local\config;
use local_josler\local\connection;
use local_josler\local\lti_tool;
use local_josler\task\check_connection;

#[\PHPUnit\Framework\Attributes\CoversClass(connection::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(config::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(connection_established::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(connection_failed::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(check_connection::class)]
/**
 * Tests of the connection to Josler: test, connect, disconnect, hourly check, upgrade and uninstall.
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_josler\local\connection
 * @covers     \local_josler\local\config
 * @covers     \local_josler\event\connection_established
 * @covers     \local_josler\event\connection_failed
 * @covers     \local_josler\task\check_connection
 */
final class connection_test extends \advanced_testcase {
    /** @var string Address of the Josler API in the tests. Nothing is ever sent to it. */
    private const API = 'https://josler.example/api/lti';

    /**
     * Loads the External tool library and prepares the site.
     */
    protected function setUp(): void {
        global $CFG;

        parent::setUp();
        require_once($CFG->dirroot . '/mod/lti/locallib.php');

        $this->resetAfterTest();
        $this->setAdminUser();
        // An LTI 1.3 key exists already, so the tests do not depend on the OpenSSL set-up of the machine.
        set_config('kid', 'testkid', 'mod_lti');
        set_config('privatekey', 'test key', 'mod_lti');
    }

    /**
     * A connection answer of Josler.
     *
     * @param \stdClass|null $platform The "platform" part of the answer
     * @return \stdClass
     */
    private function connection_info(?\stdClass $platform = null): \stdClass {
        return (object) [
            'organizationId' => 12,
            'organizationName' => 'City Hospital',
            'clientName' => 'Moodle plugin',
            'sandbox' => false,
            'serverTime' => '2026-12-23T10:00:00Z',
            'tool' => (object) [
                'name' => 'Josler',
                'description' => 'Journal clubs from Josler in your Moodle courses.',
                'ltiVersion' => '1.3.0',
                'launchUrl' => self::API . '/launch',
                'loginUrl' => self::API . '/login',
                'jwksUrl' => self::API . '/jwks',
                'redirectUri' => self::API . '/launch',
                'deepLinkingUrl' => self::API . '/launch',
            ],
            'platform' => $platform,
        ];
    }

    /**
     * Puts the site into the connected state without any call to Josler.
     *
     * @return \stdClass The record of the External tool
     */
    private function connect_site(): \stdClass {
        $helper = new lti_tool();
        $tool = $helper->save($this->connection_info()->tool);
        $helper->activate((int) $tool->id);
        set_config('toolid', $tool->id, 'local_josler');
        set_config('organization', 'City Hospital', 'local_josler');
        set_config('laststatus', connection::STATUS_OK, 'local_josler');
        return $helper->get((int) $tool->id);
    }

    /**
     * The events of one class that were fired.
     *
     * @param \phpunit_event_sink $sink The sink that collected the events
     * @param string $classname The class of the events
     * @return \core\event\base[]
     */
    private function events_of(\phpunit_event_sink $sink, string $classname): array {
        return array_values(array_filter($sink->get_events(), fn($event) => $event instanceof $classname));
    }

    /**
     * A test saves its result and its time, and nothing else.
     */
    public function test_test_saves_only_the_result(): void {
        $client = $this->createMock(client::class);
        $client->expects($this->once())->method('get_connection')->willReturn($this->connection_info());
        $client->expects($this->never())->method('put_platform');

        $info = (new connection($client))->test();

        $this->assertSame('City Hospital', $info->organizationName);
        $this->assertSame(connection::STATUS_OK, config::get_last_status());
        $this->assertEqualsWithDelta(time(), config::get_last_check(), 5);
        $this->assertSame('', config::get_organization());
        $this->assertSame(0, config::get_tool_id());
        $this->assertFalse(config::is_connected());
    }

    /**
     * A failed test is saved and written to the log with the case and the status code only.
     */
    public function test_failed_test_is_saved_and_logged(): void {
        $client = $this->createMock(client::class);
        $client->expects($this->once())->method('get_connection')
            ->willThrowException(new api_exception(api_exception::INVALID_CLIENT, 401));
        $sink = $this->redirectEvents();

        try {
            (new connection($client))->test();
            $this->fail('The test did not fail.');
        } catch (api_exception $e) {
            $this->assertSame(get_string('errorinvalidclient', 'local_josler'), $e->getMessage());
        }

        $this->assertSame(api_exception::INVALID_CLIENT, config::get_last_status());
        $events = $this->events_of($sink, connection_failed::class);
        $this->assertCount(1, $events);
        $this->assertSame(['case' => api_exception::INVALID_CLIENT, 'status' => 401], $events[0]->other);
        $this->assertEquals(CONTEXT_SYSTEM, $events[0]->contextlevel);
        $this->assertStringContainsString('invalidclient', $events[0]->get_description());
        $this->assertNotEmpty($events[0]::get_name());
    }

    /**
     * Without a client ID and a secret nothing is called.
     */
    public function test_settings_are_needed(): void {
        $this->assertFalse(config::is_configured());
        $this->redirectEvents();

        try {
            (new connection())->test();
            $this->fail('The test did not fail.');
        } catch (api_exception $e) {
            $this->assertSame(api_exception::NOT_CONFIGURED, $e->get_case());
        }
        $this->assertSame(api_exception::NOT_CONFIGURED, config::get_last_status());
    }

    /**
     * The settings give the address, the client ID and the decrypted secret.
     */
    public function test_settings(): void {
        $this->assertSame(config::ENVIRONMENT_PRODUCTION, config::get_environment());
        $this->assertSame(config::PRODUCTION_URL, config::get_base_url());

        set_config('clientid', ' jc_0123456789abcdef ', 'local_josler');
        set_config('clientsecret', \core\encryption::encrypt('test-secret-value'), 'local_josler');
        $this->assertSame('jc_0123456789abcdef', config::get_client_id());
        $this->assertSame('test-secret-value', config::get_client_secret());
        $this->assertTrue(config::is_configured());

        // The address of the settings counts only with the environment "other", and it must be HTTPS.
        set_config('apiurl', 'https://staging.josler.example/', 'local_josler');
        $this->assertSame(config::PRODUCTION_URL, config::get_base_url());
        set_config('environment', config::ENVIRONMENT_OTHER, 'local_josler');
        $this->assertSame('https://staging.josler.example', config::get_base_url());
        set_config('apiurl', 'http://staging.josler.example', 'local_josler');
        $this->assertFalse(config::is_configured());
        set_config('apiurl', '', 'local_josler');
        $this->assertFalse(config::is_configured());

        // A secret that this server cannot decrypt counts as missing.
        set_config('environment', config::ENVIRONMENT_PRODUCTION, 'local_josler');
        set_config('clientsecret', 'not an encrypted value', 'local_josler');
        $this->assertSame('', config::get_client_secret());
        $this->assertFalse(config::is_configured());

        $this->assertMatchesRegularExpression('/^\d{10}$/', config::get_plugin_version());
    }

    /**
     * Connect makes the External tool, sends the LTI values of this site to Josler and activates the tool.
     */
    public function test_connect(): void {
        global $CFG;

        $sent = null;
        $client = $this->createMock(client::class);
        $client->expects($this->once())->method('get_connection')->willReturn($this->connection_info());
        $client->expects($this->once())->method('put_platform')->willReturnCallback(function (array $platform) use (&$sent) {
            $sent = $platform;
            return (object) ['id' => 15, 'saved' => true, 'created' => true, 'isActive' => true];
        });
        $sink = $this->redirectEvents();

        $organization = (new connection($client))->connect();

        $this->assertSame('City Hospital', $organization);
        $this->assertTrue(config::is_connected());
        $this->assertSame('City Hospital', config::get_organization());
        $this->assertSame(connection::STATUS_OK, config::get_last_status());

        $tool = (new lti_tool())->get(config::get_tool_id());
        $this->assertSame('Josler', $tool->name);
        $this->assertEquals(LTI_TOOL_STATE_CONFIGURED, $tool->state);

        $sitename = format_string(get_site()->fullname, true, ['context' => \context_system::instance(), 'escape' => false]);
        $this->assertSame([
            'name' => $sitename,
            'issuer' => $CFG->wwwroot,
            'clientId' => $tool->clientid,
            'deploymentId' => (string) $tool->id,
            'authLoginUrl' => $CFG->wwwroot . '/mod/lti/auth.php',
            'accessTokenUrl' => $CFG->wwwroot . '/mod/lti/token.php',
            'jwksUrl' => $CFG->wwwroot . '/mod/lti/certs.php',
            'lmsVersion' => $sent['lmsVersion'],
            'pluginVersion' => config::get_plugin_version(),
        ], $sent);
        $this->assertMatchesRegularExpression('/^\d+\.\d+(\.\d+)?$/', $sent['lmsVersion']);
        $this->assertStringStartsWith($sent['lmsVersion'], $CFG->release);

        $events = $this->events_of($sink, connection_established::class);
        $this->assertCount(1, $events);
        $this->assertSame(['case' => connection::STATUS_OK, 'status' => 200], $events[0]->other);
        $this->assertNotEmpty($events[0]->get_description());
        $this->assertCount(0, $this->events_of($sink, connection_failed::class));
    }

    /**
     * When Josler refuses the site, the new tool stays hidden from courses and the site is not connected.
     */
    public function test_failed_connect_leaves_the_tool_pending(): void {
        $client = $this->createMock(client::class);
        $client->expects($this->exactly(2))->method('get_connection')->willReturn($this->connection_info());
        $calls = 0;
        $client->expects($this->exactly(2))->method('put_platform')->willReturnCallback(function (array $platform) use (&$calls) {
            $calls++;
            if ($calls === 1) {
                throw new api_exception(api_exception::CONFLICT, 409);
            }
            return (object) ['id' => 15, 'saved' => true, 'created' => true, 'isActive' => true];
        });
        $sink = $this->redirectEvents();
        $connection = new connection($client);

        try {
            $connection->connect();
            $this->fail('The connect did not fail.');
        } catch (api_exception $e) {
            $this->assertSame(api_exception::CONFLICT, $e->get_case());
        }

        $this->assertFalse(config::is_connected());
        $this->assertSame(api_exception::CONFLICT, config::get_last_status());
        $tool = (new lti_tool())->get(config::get_tool_id());
        $this->assertEquals(LTI_TOOL_STATE_PENDING, $tool->state);
        $events = $this->events_of($sink, connection_failed::class);
        $this->assertCount(1, $events);
        $this->assertSame(['case' => api_exception::CONFLICT, 'status' => 409], $events[0]->other);

        // The next try uses the same tool and activates it.
        $connection->connect();

        $this->assertTrue(config::is_connected());
        $again = (new lti_tool())->get(config::get_tool_id());
        $this->assertEquals($tool->id, $again->id);
        $this->assertSame($tool->clientid, $again->clientid);
        $this->assertEquals(LTI_TOOL_STATE_CONFIGURED, $again->state);
    }

    /**
     * A sandbox client connects nothing: Josler saved nothing, so the tool stays hidden from courses.
     */
    public function test_connect_with_sandbox_client(): void {
        $client = $this->createMock(client::class);
        $client->expects($this->once())->method('get_connection')->willReturn($this->connection_info());
        $client->expects($this->once())->method('put_platform')
            ->willReturn((object) ['id' => 0, 'saved' => false, 'created' => false, 'isActive' => false]);
        $this->redirectEvents();

        try {
            (new connection($client))->connect();
            $this->fail('The connect did not fail.');
        } catch (api_exception $e) {
            $this->assertSame(api_exception::SANDBOX, $e->get_case());
        }

        $this->assertFalse(config::is_connected());
        $this->assertSame(api_exception::SANDBOX, config::get_last_status());
        $this->assertEquals(LTI_TOOL_STATE_PENDING, (new lti_tool())->get(config::get_tool_id())->state);
    }

    /**
     * Disconnect tells Josler and keeps the External tool.
     */
    public function test_disconnect(): void {
        global $CFG;

        $tool = $this->connect_site();
        $client = $this->createMock(client::class);
        $client->expects($this->once())->method('delete_platform')->with($CFG->wwwroot, $tool->clientid);

        $this->assertTrue((new connection($client))->disconnect());

        $this->assertFalse(config::is_connected());
        $this->assertSame('', config::get_organization());
        $this->assertSame(connection::STATUS_DISCONNECTED, config::get_last_status());
        $this->assertEquals($tool->id, config::get_tool_id());
        $this->assertNotNull((new lti_tool())->get((int) $tool->id));
    }

    /**
     * A site that Josler does not know any more is disconnected without an error.
     */
    public function test_disconnect_when_josler_does_not_know_the_site(): void {
        $this->connect_site();
        $client = $this->createMock(client::class);
        $client->expects($this->once())->method('delete_platform')
            ->willThrowException(new api_exception(api_exception::NOT_FOUND, 404));

        $this->assertTrue((new connection($client))->disconnect());
        $this->assertFalse(config::is_connected());
    }

    /**
     * With a revoked client the site is disconnected in Moodle, and the caller learns that Josler was not told.
     */
    public function test_disconnect_with_revoked_client(): void {
        $this->connect_site();
        $client = $this->createMock(client::class);
        $client->expects($this->once())->method('delete_platform')
            ->willThrowException(new api_exception(api_exception::INVALID_CLIENT, 401));
        $sink = $this->redirectEvents();

        $this->assertFalse((new connection($client))->disconnect());

        $this->assertFalse(config::is_connected());
        $this->assertSame(connection::STATUS_DISCONNECTED, config::get_last_status());
        $this->assertCount(1, $this->events_of($sink, connection_failed::class));
    }

    /**
     * When Josler cannot be reached the site stays connected, so the administrator can try again.
     */
    public function test_disconnect_when_josler_does_not_answer(): void {
        $this->connect_site();
        $client = $this->createMock(client::class);
        $client->expects($this->once())->method('delete_platform')
            ->willThrowException(new api_exception(api_exception::TIMEOUT));
        $this->redirectEvents();

        try {
            (new connection($client))->disconnect();
            $this->fail('The disconnect did not fail.');
        } catch (api_exception $e) {
            $this->assertSame(api_exception::TIMEOUT, $e->get_case());
        }

        $this->assertTrue(config::is_connected());
        $this->assertSame(api_exception::TIMEOUT, config::get_last_status());
    }

    /**
     * The hourly check asks Josler for this site and saves the result.
     */
    public function test_check(): void {
        global $CFG;

        $tool = $this->connect_site();
        $platform = (object) ['id' => 15, 'isActive' => true, 'deploymentIds' => [(string) $tool->id]];
        $info = $this->connection_info($platform);
        $info->organizationName = 'City Hospital Group';
        $client = $this->createMock(client::class);
        $client->expects($this->once())->method('get_connection')->with($CFG->wwwroot, $tool->clientid)->willReturn($info);
        $sink = $this->redirectEvents();

        $this->assertSame(connection::STATUS_OK, (new connection($client))->check());

        $this->assertSame(connection::STATUS_OK, config::get_last_status());
        $this->assertSame('City Hospital Group', config::get_organization());
        $this->assertEqualsWithDelta(time(), config::get_last_check(), 5);
        $this->assertCount(0, $this->events_of($sink, connection_failed::class));
    }

    /**
     * A failed check is saved and written to the log, and the site stays connected.
     */
    public function test_failed_check(): void {
        $tool = $this->connect_site();
        $cases = [
            [$this->connection_info(), api_exception::NOT_FOUND, 200],
            [$this->connection_info((object) ['id' => 15, 'isActive' => false]), api_exception::PLATFORM_INACTIVE, 200],
            [new api_exception(api_exception::UNAVAILABLE, 503), api_exception::UNAVAILABLE, 503],
        ];
        foreach ($cases as [$answer, $case, $status]) {
            $client = $this->createMock(client::class);
            $call = $client->expects($this->once())->method('get_connection');
            if ($answer instanceof api_exception) {
                $call->willThrowException($answer);
            } else {
                $call->willReturn($answer);
            }
            $sink = $this->redirectEvents();

            $this->assertSame($case, (new connection($client))->check());

            $this->assertSame($case, config::get_last_status());
            $this->assertTrue(config::is_connected());
            $events = $this->events_of($sink, connection_failed::class);
            $this->assertCount(1, $events);
            $this->assertSame(['case' => $case, 'status' => $status], $events[0]->other);
            $sink->close();
        }

        // The External tool was deleted in Moodle: Josler is not even asked.
        lti_delete_type($tool->id);
        $client = $this->createMock(client::class);
        $client->expects($this->never())->method('get_connection');
        $this->redirectEvents();
        $this->assertSame(api_exception::TOOL_MISSING, (new connection($client))->check());
    }

    /**
     * A site that is not connected is not checked.
     */
    public function test_check_does_nothing_when_not_connected(): void {
        $client = $this->createMock(client::class);
        $client->expects($this->never())->method('get_connection');

        $this->assertNull((new connection($client))->check());
        $this->assertSame('', config::get_last_status());
    }

    /**
     * The scheduled task has a name and reports that there is nothing to check on a site that is not connected.
     */
    public function test_scheduled_task(): void {
        $task = new check_connection();
        $this->assertSame(get_string('taskcheckconnection', 'local_josler'), $task->get_name());

        $this->expectOutputString(get_string('tasknotconnected', 'local_josler') . "\n");
        $task->execute();
    }

    /**
     * After an upgrade the values of the site go to Josler again; a failure stays quiet.
     */
    public function test_resend_platform(): void {
        $client = $this->createMock(client::class);
        $client->expects($this->never())->method('put_platform');
        $this->assertFalse((new connection($client))->resend_platform());

        $tool = $this->connect_site();
        $sent = null;
        $client = $this->createMock(client::class);
        $client->expects($this->once())->method('put_platform')->willReturnCallback(function (array $platform) use (&$sent) {
            $sent = $platform;
            return (object) ['id' => 15, 'saved' => true, 'created' => false, 'isActive' => true];
        });
        $this->assertTrue((new connection($client))->resend_platform());
        $this->assertSame($tool->clientid, $sent['clientId']);
        $this->assertSame(config::get_plugin_version(), $sent['pluginVersion']);

        $client = $this->createMock(client::class);
        $client->expects($this->once())->method('put_platform')
            ->willThrowException(new api_exception(api_exception::UNAVAILABLE, 500));
        $sink = $this->redirectEvents();
        $this->assertFalse((new connection($client))->resend_platform());
        $this->assertSame(connection::STATUS_OK, config::get_last_status());
        $this->assertCount(0, $this->events_of($sink, connection_failed::class));
    }

    /**
     * Uninstall tells Josler and removes the External tool that no activity uses.
     */
    public function test_uninstall_removes_unused_tool(): void {
        global $CFG;

        $tool = $this->connect_site();
        $client = $this->createMock(client::class);
        $client->expects($this->once())->method('delete_platform')->with($CFG->wwwroot, $tool->clientid);

        (new connection($client))->uninstall();

        $this->assertNull((new lti_tool())->get((int) $tool->id));
    }

    /**
     * Uninstall keeps the External tool that an activity uses, also when Josler cannot be told.
     */
    public function test_uninstall_keeps_used_tool(): void {
        $tool = $this->connect_site();
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_module('lti', ['course' => $course->id, 'typeid' => $tool->id]);
        $client = $this->createMock(client::class);
        $client->expects($this->once())->method('delete_platform')
            ->willThrowException(new api_exception(api_exception::TIMEOUT));

        (new connection($client))->uninstall();

        $this->assertNotNull((new lti_tool())->get((int) $tool->id));
    }
}
