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
 * Integer text setting with lower and upper bounds enforced on save.
 *
 * @package    tool_suspendinactive
 * @copyright  2026 Miklós Antal
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_configint extends \admin_setting_configtext {
    /** @var int Lowest accepted value. */
    private int $min;

    /** @var int|null Highest accepted value, null for none. */
    private ?int $max;

    /**
     * Constructor.
     *
     * @param string $name Setting name, plugin/name.
     * @param string $visiblename Localised label.
     * @param string $description Localised description.
     * @param int $defaultsetting Default value.
     * @param int $min Lowest accepted value.
     * @param int|null $max Highest accepted value.
     */
    public function __construct(
        string $name,
        string $visiblename,
        string $description,
        int $defaultsetting,
        int $min,
        ?int $max = null
    ) {
        $this->min = $min;
        $this->max = $max;
        parent::__construct($name, $visiblename, $description, $defaultsetting, PARAM_INT);
    }

    #[\Override]
    public function validate($data) {
        $result = parent::validate($data);
        if ($result !== true) {
            return $result;
        }
        $value = (int) $data;
        if ($value < $this->min || ($this->max !== null && $value > $this->max)) {
            $a = (object) ['min' => $this->min, 'max' => $this->max ?? '-'];
            return get_string('error:outofrange', 'tool_suspendinactive', $a);
        }
        return true;
    }
}
