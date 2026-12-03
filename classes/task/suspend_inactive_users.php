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

namespace tool_suspendinactive\task;

use tool_suspendinactive\suspender;

/**
 * Daily task suspending users who have not accessed the site recently.
 *
 * @package    tool_suspendinactive
 * @copyright  2026 Miklós Antal
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class suspend_inactive_users extends \core\task\scheduled_task {
    /**
     * Task name shown in the scheduled tasks admin page.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('taskname', 'tool_suspendinactive');
    }

    /**
     * Run the task.
     */
    public function execute(): void {
        $config = get_config('tool_suspendinactive');
        if (empty($config->enabled)) {
            mtrace('tool_suspendinactive: disabled, nothing to do.');
            return;
        }
        try {
            $count = (new suspender($config))->run();
        } catch (\moodle_exception $e) {
            // Logged rather than rethrown: a failed task is retried within minutes, the plugin should act once a day.
            mtrace('tool_suspendinactive: ' . $e->getMessage());
            return;
        }
        $outcome = empty($config->dryrun) ? 'suspended.' : 'would be suspended (dry run).';
        mtrace("tool_suspendinactive: {$count} user(s) {$outcome}");
    }
}
