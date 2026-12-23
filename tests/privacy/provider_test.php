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
 * Tests of the Privacy API of the Josler plugin.
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_josler\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\metadata\types\external_location;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\tests\provider_testcase;

/**
 * Tests of the Privacy API of the Josler plugin.
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_josler\privacy\provider
 */
#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
final class provider_test extends provider_testcase {
    /**
     * The plugin names Josler as the one external place, and every text of the description exists.
     */
    public function test_get_metadata(): void {
        $collection = new collection('local_josler');

        $this->assertSame($collection, provider::get_metadata($collection));

        $items = $collection->get_collection();
        $this->assertCount(1, $items);
        $item = reset($items);
        $this->assertInstanceOf(external_location::class, $item);
        $this->assertSame('josler', $item->get_name());

        $strings = get_string_manager();
        $this->assertTrue($strings->string_exists($item->get_summary(), 'local_josler'));
        $fields = $item->get_privacy_fields();
        $this->assertSame(
            ['userid', 'username', 'idnumber', 'fullname', 'email', 'role', 'course', 'grade'],
            array_keys($fields)
        );
        foreach ($fields as $field => $identifier) {
            $this->assertTrue($strings->string_exists($identifier, 'local_josler'), $field);
        }
    }

    /**
     * Moodle accepts the provider: it describes the data and it answers data requests.
     */
    public function test_provider_is_compliant(): void {
        $manager = new \core_privacy\manager();

        $this->assertTrue($manager->component_is_compliant('local_josler'));
        $this->assertTrue(is_subclass_of(provider::class, \core_privacy\local\metadata\provider::class));
        $this->assertTrue(is_subclass_of(provider::class, \core_privacy\local\request\plugin\provider::class));
        $this->assertTrue(is_subclass_of(provider::class, \core_privacy\local\request\core_userlist_provider::class));
    }

    /**
     * The plugin stores no personal data, so no context and no user is ever found, exported or deleted.
     */
    public function test_plugin_stores_no_personal_data(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $context = \context_system::instance();

        $contextlist = provider::get_contexts_for_userid($user->id);
        $this->assertSame([], $contextlist->get_contextids());

        $userlist = new userlist($context, 'local_josler');
        provider::get_users_in_context($userlist);
        $this->assertSame([], $userlist->get_userids());

        // The requests to export and to delete do nothing and must not fail.
        $approvedcontexts = new approved_contextlist($user, 'local_josler', [$context->id]);
        provider::export_user_data($approvedcontexts);
        provider::delete_data_for_user($approvedcontexts);
        provider::delete_data_for_users(new approved_userlist($context, 'local_josler', [$user->id]));
        provider::delete_data_for_all_users_in_context($context);

        $this->assertFalse(\core_privacy\local\request\writer::with_context($context)->has_any_data());
    }
}
