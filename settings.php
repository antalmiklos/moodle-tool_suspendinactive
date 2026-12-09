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
 * Admin settings.
 *
 * @package    tool_suspendinactive
 * @copyright  2026 Miklós Antal
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

use tool_suspendinactive\admin\setting_cohorts;
use tool_suspendinactive\admin\setting_configint;
use tool_suspendinactive\suspender;

if ($hassiteconfig) {
    $settings = new admin_settingpage('tool_suspendinactive', get_string('pluginname', 'tool_suspendinactive'));
    $ADMIN->add('accounts', $settings);

    if ($ADMIN->fulltree) {
        $name = 'tool_suspendinactive';

        $settings->add(new admin_setting_configcheckbox(
            "$name/enabled",
            get_string('enabled', $name),
            get_string('enabled_desc', $name),
            0
        ));
        $settings->add(new admin_setting_configcheckbox(
            "$name/dryrun",
            get_string('dryrun', $name),
            get_string('dryrun_desc', $name),
            1
        ));
        $settings->add(new setting_configint(
            "$name/inactivedays",
            get_string('inactivedays', $name),
            get_string('inactivedays_desc', $name),
            365,
            suspender::MIN_DAYS
        ));
        $settings->add(new admin_setting_configcheckbox(
            "$name/includenever",
            get_string('includenever', $name),
            get_string('includenever_desc', $name),
            0
        ));
        $settings->add(new setting_configint(
            "$name/batchsize",
            get_string('batchsize', $name),
            get_string('batchsize_desc', $name),
            1000,
            0
        ));
        $settings->add(new setting_configint(
            "$name/maxpercent",
            get_string('maxpercent', $name),
            get_string('maxpercent_desc', $name),
            10,
            0,
            100
        ));

        $authchoices = [];
        foreach (core_component::get_plugin_list('auth') as $plugin => $unused) {
            $authchoices[$plugin] = get_string('pluginname', "auth_$plugin");
        }
        // LDAP and external DB sync can revive suspended users, so they are excluded by default.
        $settings->add(new admin_setting_configmultiselect(
            "$name/excludedauth",
            get_string('excludedauth', $name),
            get_string('excludedauth_desc', $name),
            array_values(array_intersect(['db', 'ldap'], array_keys($authchoices))),
            $authchoices
        ));

        $settings->add(new setting_cohorts(
            "$name/excludedcohorts",
            get_string('excludedcohorts', $name),
            get_string('excludedcohorts_desc', $name)
        ));
    }
}
