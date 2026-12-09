<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace tool_suspendinactive;

use moodle_exception;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;

/**
 * Tests for the suspender.
 *
 * @package    tool_suspendinactive
 * @copyright  2026 Miklós Antal
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(suspender::class)]
final class suspender_test extends \advanced_testcase {
    /** @var int Fixed clock for deterministic cutoffs. */
    private const NOW = 1800000000;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Create a user with given access and creation times, written directly so the API cannot override them.
     *
     * @param int|null $daysago Days since last access, null for never accessed.
     * @param int $createddaysago Days since account creation.
     * @param array $record Extra user fields.
     * @return stdClass
     */
    private function make_user(?int $daysago, int $createddaysago = 1000, array $record = []): stdClass {
        global $DB;
        $user = $this->getDataGenerator()->create_user($record);
        $DB->update_record('user', (object) [
            'id' => $user->id,
            'lastaccess' => $daysago === null ? 0 : self::NOW - $daysago * DAYSECS,
            'timecreated' => self::NOW - $createddaysago * DAYSECS,
        ]);
        return $user;
    }

    /**
     * Build a config object with safe test defaults.
     *
     * @param array $overrides Values to override.
     * @return stdClass
     */
    private function config(array $overrides = []): stdClass {
        return (object) ($overrides + ['inactivedays' => 365, 'dryrun' => 0, 'batchsize' => 0, 'maxpercent' => 0]);
    }

    /**
     * Read the suspended flag.
     *
     * @param stdClass $user User record.
     * @return bool
     */
    private function is_suspended(stdClass $user): bool {
        global $DB;
        return (bool) $DB->get_field('user', 'suspended', ['id' => $user->id]);
    }

    /**
     * Dry run reports candidates without changing them.
     */
    public function test_dryrun_changes_nothing(): void {
        $old = $this->make_user(400);
        $this->assertSame(1, (new suspender($this->config(['dryrun' => 1])))->run(self::NOW));
        $this->assertFalse($this->is_suspended($old));
        $this->expectOutputRegex('/would suspend/');
    }

    /**
     * Only inactive users are suspended, admins are protected, one event per user.
     */
    public function test_suspends_only_inactive_and_fires_events(): void {
        global $DB;
        $old = $this->make_user(400);
        $recent = $this->make_user(10);
        $never = $this->make_user(null);
        $admin = get_admin();
        $DB->set_field('user', 'lastaccess', self::NOW - 400 * DAYSECS, ['id' => $admin->id]);

        $sink = $this->redirectEvents();
        $this->assertSame(1, (new suspender($this->config()))->run(self::NOW));
        $events = $sink->get_events();

        $this->assertTrue($this->is_suspended($old));
        $this->assertFalse($this->is_suspended($recent));
        $this->assertFalse($this->is_suspended($never));
        $this->assertFalse($this->is_suspended($admin));
        $this->assertCount(1, $events);
        $this->assertInstanceOf(\core\event\user_updated::class, $events[0]);
        $this->assertEquals($old->id, $events[0]->objectid);
    }

    /**
     * Never-accessed users are judged by creation time when enabled.
     */
    public function test_includenever_uses_creation_time(): void {
        global $DB;
        $oldnever = $this->make_user(null, 400);
        $newnever = $this->make_user(null, 10);
        $edgenever = $this->make_user(null, 365);
        $unknownage = $this->make_user(null);
        $DB->set_field('user', 'timecreated', 0, ['id' => $unknownage->id]);

        $this->assertSame(1, (new suspender($this->config(['includenever' => 1])))->run(self::NOW));
        $this->assertTrue($this->is_suspended($oldnever));
        $this->assertFalse($this->is_suspended($newnever));
        $this->assertFalse($this->is_suspended($edgenever));
        $this->assertFalse($this->is_suspended($unknownage));
    }

    /**
     * Users with an excluded auth method are kept.
     */
    public function test_excluded_auth(): void {
        $manual = $this->make_user(400);
        $nologin = $this->make_user(400, 1000, ['auth' => 'nologin']);
        $this->assertSame(1, (new suspender($this->config(['excludedauth' => 'nologin'])))->run(self::NOW));
        $this->assertTrue($this->is_suspended($manual));
        $this->assertFalse($this->is_suspended($nologin));
    }

    /**
     * Members of an excluded cohort are kept.
     */
    public function test_excluded_cohort(): void {
        $member = $this->make_user(400);
        $other = $this->make_user(400);
        $cohort = $this->getDataGenerator()->create_cohort();
        cohort_add_member($cohort->id, $member->id);
        $this->assertSame(1, (new suspender($this->config(['excludedcohorts' => (string) $cohort->id])))->run(self::NOW));
        $this->assertFalse($this->is_suspended($member));
        $this->assertTrue($this->is_suspended($other));
    }

    /**
     * The batch limit picks the longest-inactive users first.
     */
    public function test_batchsize_takes_oldest_first(): void {
        $oldest = $this->make_user(900);
        $older = $this->make_user(800);
        $old = $this->make_user(700);
        $this->assertSame(2, (new suspender($this->config(['batchsize' => 2])))->run(self::NOW));
        $this->assertTrue($this->is_suspended($oldest));
        $this->assertTrue($this->is_suspended($older));
        $this->assertFalse($this->is_suspended($old));
    }

    /**
     * Exceeding the safety cap aborts without changes.
     */
    public function test_safety_cap_aborts(): void {
        $old = $this->make_user(400);
        $this->make_user(10);
        // Two of five active users (admin and guest included) is 40%, above a 10% cap.
        $this->make_user(400);
        try {
            (new suspender($this->config(['maxpercent' => 10])))->run(self::NOW);
            $this->fail('Expected safety cap exception.');
        } catch (moodle_exception $e) {
            $this->assertSame('error:safetycap', $e->errorcode);
        }
        $this->assertFalse($this->is_suspended($old));
    }

    /**
     * In dry run the safety cap only logs a warning.
     */
    public function test_safety_cap_only_warns_in_dryrun(): void {
        $this->make_user(400);
        $count = (new suspender($this->config(['maxpercent' => 1, 'dryrun' => 1])))->run(self::NOW);
        $this->assertSame(1, $count);
        $this->expectOutputRegex('/Safety limit reached/');
    }

    /**
     * Data provider for invalid settings.
     *
     * @return array
     */
    public static function invalid_config_provider(): array {
        return [
            'zero days' => [['inactivedays' => 0]],
            'negative days' => [['inactivedays' => -5]],
            'negative batch' => [['batchsize' => -1]],
            'cap above 100' => [['maxpercent' => 101]],
        ];
    }

    /**
     * Invalid settings abort without changes.
     *
     * @param array $overrides Invalid values.
     */
    #[DataProvider('invalid_config_provider')]
    public function test_invalid_config_aborts(array $overrides): void {
        $old = $this->make_user(400);
        try {
            (new suspender($this->config($overrides)))->run(self::NOW);
            $this->fail('Expected invalid config exception.');
        } catch (moodle_exception $e) {
            $this->assertSame('error:invalidconfig', $e->errorcode);
        }
        $this->assertFalse($this->is_suspended($old));
    }

    /**
     * Query count does not grow with the number of suspended users.
     */
    public function test_query_count_is_constant(): void {
        global $DB;
        for ($i = 0; $i < 20; $i++) {
            $this->make_user(400);
        }
        $sink = $this->redirectEvents();
        $before = $DB->perf_get_queries();
        $this->assertSame(20, (new suspender($this->config(['maxpercent' => 100])))->run(self::NOW));
        // Candidate SELECT, safety COUNT, one UPDATE and one confirming SELECT.
        $this->assertSame(4, $DB->perf_get_queries() - $before);
        $this->assertCount(20, $sink->get_events());
    }
}
