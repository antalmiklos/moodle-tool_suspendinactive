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

/**
 * English language strings.
 *
 * @package    tool_suspendinactive
 * @copyright  2026 Miklós Antal
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['batchsize'] = 'Maximum users per run';
$string['batchsize_desc'] = 'Upper limit of users suspended in one daily run, oldest access first. 0 means no limit.';
$string['dryrun'] = 'Dry run';
$string['dryrun_desc'] = 'Only report in the task log which users would be suspended. Nothing is changed.';
$string['enabled'] = 'Enable automatic suspension';
$string['enabled_desc'] = 'When enabled, the daily scheduled task suspends inactive users.';
$string['error:invalidconfig'] = 'Invalid settings: inactivity threshold {$a->days}, maximum users per run {$a->batch}, safety limit {$a->percent}%. Nothing was suspended.';
$string['error:outofrange'] = 'Enter a whole number between {$a->min} and {$a->max}.';
$string['error:safetycap'] = 'Safety limit reached: {$a->count} of {$a->active} active users ({$a->percent}% allowed) would be suspended. Nothing was suspended. Raise the safety limit or lower the maximum users per run.';
$string['excludedauth'] = 'Excluded authentication methods';
$string['excludedauth_desc'] = 'Users with these authentication methods are never suspended. LDAP and external database are excluded by default because their user sync can un-suspend users that still exist in the external source.';
$string['excludedcohorts'] = 'Excluded cohorts';
$string['excludedcohorts_desc'] = 'Members of these cohorts are never suspended.';
$string['inactivedays'] = 'Inactivity threshold (days)';
$string['inactivedays_desc'] = 'Suspend users whose last access to the site is older than this many days. Site administrators, the guest user and remote MNet users are always excluded.';
$string['includenever'] = 'Include never-accessed accounts';
$string['includenever_desc'] = 'Also suspend users who never accessed the site, but only when the account was created longer ago than the inactivity threshold. Accounts with no recorded creation date are never suspended.';
$string['maxpercent'] = 'Safety limit (%)';
$string['maxpercent_desc'] = 'Abort the run when it would suspend more than this percentage of all active users. In dry run only a warning is logged. 0 disables the check.';
$string['pluginname'] = 'Suspend inactive users';
$string['privacy:metadata'] = 'The Suspend inactive users plugin does not store any personal data.';
$string['taskname'] = 'Suspend inactive users';
