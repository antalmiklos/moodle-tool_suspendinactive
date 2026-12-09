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

use context_helper;
use context_user;
use core\event\user_updated;
use moodle_exception;
use stdClass;

/**
 * Finds and suspends inactive users with a constant number of queries.
 *
 * Queries per run: one candidate SELECT, one optional COUNT for the safety cap,
 * then one UPDATE plus one confirming SELECT per 1000 suspended users.
 *
 * @package    tool_suspendinactive
 * @copyright  2026 Miklós Antal
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class suspender {
    /** @var int Maximum ids per UPDATE, keeps bound parameter count safe on all databases. */
    private const UPDATE_CHUNK = 1000;

    /** @var int Lowest accepted inactivity threshold in days. */
    public const MIN_DAYS = 1;

    /** @var stdClass Plugin configuration. */
    private stdClass $config;

    /**
     * Constructor.
     *
     * @param stdClass $config Result of get_config('tool_suspendinactive').
     */
    public function __construct(stdClass $config) {
        $this->config = $config;
    }

    /**
     * Suspend (or, in dry run, only report) inactive users.
     *
     * @param int|null $now Current time, injectable for tests.
     * @return int Number of users suspended or that would be suspended.
     * @throws moodle_exception On invalid configuration or when the safety cap is exceeded.
     */
    public function run(?int $now = null): int {
        global $DB;

        $now = $now ?? time();
        [$days, $limit, $maxpercent] = $this->validated_settings();
        $cutoff = $now - $days * DAYSECS;

        [$sql, $params] = $this->build_query($cutoff);
        $users = $DB->get_records_sql($sql, $params, 0, $limit);
        if (!$users) {
            return 0;
        }

        $dryrun = !empty($this->config->dryrun);
        $this->check_safety_cap(count($users), $maxpercent, $dryrun);

        if ($dryrun) {
            foreach ($users as $user) {
                mtrace("  would suspend {$user->username} (id {$user->id})");
            }
            return count($users);
        }

        $suspended = [];
        foreach (array_chunk(array_keys($users), self::UPDATE_CHUNK) as $ids) {
            [$insql, $inparams] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'uid');
            // The suspended = 0 guard protects against concurrent changes since the SELECT.
            $DB->execute(
                "UPDATE {user} SET suspended = 1, timemodified = :now WHERE suspended = 0 AND id $insql",
                ['now' => $now] + $inparams
            );
            // Confirm which rows this run changed, so events are only fired for those.
            $changed = $DB->get_fieldset_select(
                'user',
                'id',
                "suspended = 1 AND timemodified = :now AND id $insql",
                ['now' => $now] + $inparams
            );
            $suspended = array_merge($suspended, $changed);
        }

        foreach ($suspended as $userid) {
            $user = $users[$userid];
            // Preloading avoids one context query per user; users lacking a context get one created here.
            context_helper::preload_from_record($user);
            user_updated::create([
                'objectid' => $user->id,
                'relateduserid' => $user->id,
                'context' => context_user::instance($user->id),
                'other' => ['suspendedby' => 'tool_suspendinactive'],
            ])->trigger();
        }
        return count($suspended);
    }

    /**
     * Validate numeric settings instead of silently clamping them.
     *
     * @return int[] [inactive days, batch limit (0 = none), safety cap percent (0 = off)]
     * @throws moodle_exception When a value is out of range.
     */
    private function validated_settings(): array {
        $days = (int) ($this->config->inactivedays ?? 365);
        $limit = (int) ($this->config->batchsize ?? 0);
        $maxpercent = (int) ($this->config->maxpercent ?? 0);
        if ($days < self::MIN_DAYS || $limit < 0 || $maxpercent < 0 || $maxpercent > 100) {
            throw new moodle_exception(
                'error:invalidconfig',
                'tool_suspendinactive',
                '',
                (object) ['days' => $days, 'batch' => $limit, 'percent' => $maxpercent]
            );
        }
        return [$days, $limit, $maxpercent];
    }

    /**
     * Abort when a single run would suspend too large a share of active users.
     *
     * @param int $count Number of candidates found.
     * @param int $maxpercent Cap in percent, 0 disables the check.
     * @param bool $dryrun In dry run the cap only warns.
     * @throws moodle_exception When the cap is exceeded outside dry run.
     */
    private function check_safety_cap(int $count, int $maxpercent, bool $dryrun): void {
        global $DB;

        if ($maxpercent === 0) {
            return;
        }
        $active = $DB->count_records_select('user', 'deleted = 0 AND suspended = 0');
        if ($active === 0 || $count * 100 <= $active * $maxpercent) {
            return;
        }
        $a = (object) ['count' => $count, 'active' => $active, 'percent' => $maxpercent];
        if ($dryrun) {
            mtrace('  ' . get_string('error:safetycap', 'tool_suspendinactive', $a));
            return;
        }
        throw new moodle_exception('error:safetycap', 'tool_suspendinactive', '', $a);
    }

    /**
     * Build the single candidate selection query.
     *
     * @param int $cutoff Unix time; users last seen before this are inactive.
     * @return array [sql, params]
     */
    private function build_query(int $cutoff): array {
        global $CFG, $DB;

        $ctxcols = context_helper::get_preload_record_columns_sql('ctx');
        $where = ['u.deleted = 0', 'u.suspended = 0', 'u.mnethostid = :localhost'];
        $params = ['cutoff' => $cutoff, 'ctxlevel' => CONTEXT_USER, 'localhost' => $CFG->mnet_localhost_id];

        if (!empty($this->config->includenever)) {
            // Never-accessed accounts must have existed longer than the threshold. A timecreated of 0
            // means the age is unknown (legacy or imported rows), so those are never suspended.
            $where[] = '((u.lastaccess > 0 AND u.lastaccess < :cutoff)'
                . ' OR (u.lastaccess = 0 AND u.timecreated > 0 AND u.timecreated < :cutoff2))';
            $params['cutoff2'] = $cutoff;
        } else {
            $where[] = '(u.lastaccess > 0 AND u.lastaccess < :cutoff)';
        }

        // Site admins and the guest are never suspended; ids come from $CFG, so no query.
        $protected = array_filter(explode(',', ($CFG->siteadmins ?? '') . ',' . ($CFG->siteguest ?? '')));
        if ($protected) {
            [$insql, $inparams] = $DB->get_in_or_equal($protected, SQL_PARAMS_NAMED, 'prot', false);
            $where[] = "u.id $insql";
            $params += $inparams;
        }

        $authlist = array_filter(explode(',', $this->config->excludedauth ?? ''));
        if ($authlist) {
            [$insql, $inparams] = $DB->get_in_or_equal($authlist, SQL_PARAMS_NAMED, 'auth', false);
            $where[] = "u.auth $insql";
            $params += $inparams;
        }

        $cohortlist = array_filter(explode(',', $this->config->excludedcohorts ?? ''));
        if ($cohortlist) {
            [$insql, $inparams] = $DB->get_in_or_equal($cohortlist, SQL_PARAMS_NAMED, 'coh');
            $where[] = "NOT EXISTS (SELECT 1 FROM {cohort_members} cm WHERE cm.userid = u.id AND cm.cohortid $insql)";
            $params += $inparams;
        }

        // LEFT JOIN so users without a context record are still selected.
        $sql = "SELECT u.id, u.username, $ctxcols
                  FROM {user} u
             LEFT JOIN {context} ctx ON ctx.instanceid = u.id AND ctx.contextlevel = :ctxlevel
                 WHERE " . implode(' AND ', $where) . '
              ORDER BY u.lastaccess ASC, u.id ASC';
        return [$sql, $params];
    }
}
