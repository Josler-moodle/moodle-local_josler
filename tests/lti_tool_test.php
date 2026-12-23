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
 * Tests of the Josler External tool.
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_josler;

use local_josler\api\api_exception;
use local_josler\local\lti_tool;

#[\PHPUnit\Framework\Attributes\CoversClass(lti_tool::class)]
/**
 * Tests of the Josler External tool.
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_josler\local\lti_tool
 */
final class lti_tool_test extends \advanced_testcase {
    /** @var string Address of the Josler API in the tests. */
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
     * The "tool" part of a connection answer of Josler.
     *
     * @return \stdClass
     */
    private function tool_info(): \stdClass {
        return (object) [
            'name' => 'Josler',
            'description' => 'Journal clubs from Josler in your Moodle courses.',
            'ltiVersion' => '1.3.0',
            'launchUrl' => self::API . '/launch',
            'loginUrl' => self::API . '/login',
            'jwksUrl' => self::API . '/jwks',
            'redirectUri' => self::API . '/redirect',
            'deepLinkingUrl' => self::API . '/deeplink',
        ];
    }

    /**
     * A new tool is a site-level LTI 1.3 tool with the settings of the contract, and it waits in "pending".
     */
    public function test_save_creates_the_tool(): void {
        global $USER;

        $tool = (new lti_tool())->save($this->tool_info());

        $this->assertSame('Josler', $tool->name);
        $this->assertSame(self::API . '/launch', $tool->baseurl);
        $this->assertSame('josler.example', $tool->tooldomain);
        $this->assertSame('Journal clubs from Josler in your Moodle courses.', $tool->description);
        $this->assertSame(LTI_VERSION_1P3, $tool->ltiversion);
        $this->assertEquals(SITEID, $tool->course);
        $this->assertEquals($USER->id, $tool->createdby);
        $this->assertEquals(LTI_TOOL_STATE_PENDING, $tool->state);
        $this->assertEquals(LTI_COURSEVISIBLE_ACTIVITYCHOOSER, $tool->coursevisible);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{15}$/', $tool->clientid);
        $this->assertEmpty($tool->toolproxyid);

        $config = lti_get_type_config($tool->id);
        $this->assertSame(LTI_JWK_KEYSET, $config['keytype']);
        $this->assertSame(self::API . '/jwks', $config['publickeyset']);
        $this->assertSame(self::API . '/login', $config['initiatelogin']);
        $this->assertSame(self::API . '/redirect', $config['redirectionuris']);
        $this->assertEquals(1, $config['contentitem']);
        $this->assertSame(self::API . '/deeplink', $config['toolurl_ContentItemSelectionRequest']);
        $this->assertEquals(LTI_COURSEVISIBLE_ACTIVITYCHOOSER, $config['coursevisible']);
        $this->assertEquals(LTI_LAUNCH_CONTAINER_WINDOW, $config['launchcontainer']);
        $this->assertEquals(LTI_SETTING_ALWAYS, $config['sendname']);
        $this->assertEquals(LTI_SETTING_ALWAYS, $config['sendemailaddr']);
        $this->assertEquals(LTI_SETTING_ALWAYS, $config['acceptgrades']);
        $this->assertEquals(2, $config['ltiservice_gradesynchronization']);
        $this->assertNotEmpty($config['servicesalt']);
    }

    /**
     * Courses can use the tool after it was activated.
     */
    public function test_activate(): void {
        $helper = new lti_tool();
        $tool = $helper->save($this->tool_info());

        $helper->activate((int) $tool->id);

        $this->assertEquals(LTI_TOOL_STATE_CONFIGURED, $helper->get((int) $tool->id)->state);
    }

    /**
     * An update keeps the tool, its LTI client ID, its state and what the administrator set on it.
     */
    public function test_save_updates_the_tool(): void {
        global $DB;

        $helper = new lti_tool();
        $tool = $helper->save($this->tool_info());
        $helper->activate((int) $tool->id);
        // The administrator limited the tool to a category, forced SSL and added a custom parameter.
        $category = $this->getDataGenerator()->create_category();
        lti_type_add_categories($tool->id, (string) $category->id);
        lti_update_config((object) ['typeid' => $tool->id, 'name' => 'forcessl', 'value' => '1']);
        lti_update_config((object) ['typeid' => $tool->id, 'name' => 'customparameters', 'value' => 'site=main']);

        $info = $this->tool_info();
        $info->name = 'Josler journal clubs';
        $info->launchUrl = self::API . '/launch2';
        $updated = $helper->save($info, (int) $tool->id);

        $this->assertEquals($tool->id, $updated->id);
        $this->assertSame($tool->clientid, $updated->clientid);
        $this->assertSame('Josler journal clubs', $updated->name);
        $this->assertSame(self::API . '/launch2', $updated->baseurl);
        $this->assertEquals(LTI_TOOL_STATE_CONFIGURED, $updated->state);
        $this->assertSame(1, $DB->count_records('lti_types'));

        $config = lti_get_type_config($updated->id);
        $this->assertEquals(1, $config['forcessl']);
        $this->assertSame('site=main', $config['customparameters']);
        $this->assertSame(
            [(string) $category->id],
            array_map('strval', $DB->get_fieldset_select('lti_types_categories', 'categoryid', 'typeid = ?', [$tool->id]))
        );
    }

    /**
     * A tool that the plugin made before and lost track of is used again and not made a second time.
     */
    public function test_save_uses_the_tool_with_the_same_launch_address(): void {
        global $DB;

        $helper = new lti_tool();
        $tool = $helper->save($this->tool_info());

        // The plugin was uninstalled and installed again: it no longer knows the ID of its tool.
        $again = $helper->save($this->tool_info(), 0);

        $this->assertEquals($tool->id, $again->id);
        $this->assertSame($tool->clientid, $again->clientid);
        $this->assertSame(1, $DB->count_records('lti_types'));
    }

    /**
     * A tool with another launch address is left alone.
     */
    public function test_find_by_launch_url(): void {
        $helper = new lti_tool();
        $other = $this->tool_info();
        $other->launchUrl = 'https://other.example/launch';
        $helper->save($other);

        $this->assertNull($helper->find_by_launch_url(self::API . '/launch'));
        $this->assertNotNull($helper->find_by_launch_url('https://other.example/launch'));
    }

    /**
     * The answer of Josler is refused when an address is missing or not HTTPS, or the tool is not LTI 1.3.
     */
    public function test_save_refuses_bad_tool_values(): void {
        global $DB;

        $changes = [
            ['launchUrl', 'http://josler.example/api/lti/launch'],
            ['loginUrl', ''],
            ['jwksUrl', null],
            ['redirectUri', 'javascript:alert(1)'],
            ['deepLinkingUrl', ['https://josler.example']],
            ['ltiVersion', 'LTI-1p0'],
        ];
        foreach ($changes as [$field, $value]) {
            $info = $this->tool_info();
            $info->$field = $value;
            try {
                (new lti_tool())->save($info);
                $this->fail('The value of ' . $field . ' was accepted.');
            } catch (api_exception $e) {
                $this->assertSame(api_exception::UNEXPECTED, $e->get_case());
            }
        }
        $this->assertSame(0, $DB->count_records('lti_types'));
    }

    /**
     * Without a name from Josler the tool gets the name of the plugin.
     */
    public function test_save_uses_plugin_name_without_a_name(): void {
        $info = $this->tool_info();
        unset($info->name);

        $tool = (new lti_tool())->save($info);

        $this->assertSame(get_string('pluginname', 'local_josler'), $tool->name);
    }

    /**
     * The LTI values of the site are the ones Moodle itself sends in a launch.
     */
    public function test_get_platform_values(): void {
        global $CFG;

        $helper = new lti_tool();
        $tool = $helper->save($this->tool_info());

        $this->assertSame([
            'issuer' => $CFG->wwwroot,
            'clientId' => $tool->clientid,
            'deploymentId' => (string) $tool->id,
            'authLoginUrl' => $CFG->wwwroot . '/mod/lti/auth.php',
            'accessTokenUrl' => $CFG->wwwroot . '/mod/lti/token.php',
            'jwksUrl' => $CFG->wwwroot . '/mod/lti/certs.php',
        ], $helper->get_platform_values($tool));
    }

    /**
     * A tool is removed only when no activity uses it.
     */
    public function test_delete_if_unused(): void {
        $helper = new lti_tool();
        $used = $helper->save($this->tool_info());
        $other = $this->tool_info();
        $other->launchUrl = 'https://other.example/launch';
        $unused = $helper->save($other);

        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_module('lti', ['course' => $course->id, 'typeid' => $used->id]);

        $this->assertSame(1, $helper->count_activities((int) $used->id));
        $this->assertFalse($helper->delete_if_unused((int) $used->id));
        $this->assertNotNull($helper->get((int) $used->id));

        $this->assertSame(0, $helper->count_activities((int) $unused->id));
        $this->assertTrue($helper->delete_if_unused((int) $unused->id));
        $this->assertNull($helper->get((int) $unused->id));
        $this->assertEmpty(lti_get_type_config($unused->id));

        // A tool that does not exist is not removed either.
        $this->assertFalse($helper->delete_if_unused(0));
        $this->assertNull($helper->get(0));
    }
}
