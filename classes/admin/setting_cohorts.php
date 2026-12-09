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

namespace tool_suspendinactive\admin;

/**
 * Cohort multiselect that loads cohorts lazily, only when the setting is rendered or saved.
 *
 * @package    tool_suspendinactive
 * @copyright  2026 Miklós Antal
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_cohorts extends \admin_setting_configmultiselect {
    /**
     * Constructor.
     *
     * @param string $name Setting name, plugin/name.
     * @param string $visiblename Localised label.
     * @param string $description Localised description.
     */
    public function __construct(string $name, string $visiblename, string $description) {
        parent::__construct($name, $visiblename, $description, [], null);
    }

    #[\Override]
    public function load_choices() {
        global $DB;
        if (is_array($this->choices)) {
            return true;
        }
        $this->choices = $DB->get_records_menu('cohort', null, 'name ASC', 'id, name');
        return true;
    }
}
