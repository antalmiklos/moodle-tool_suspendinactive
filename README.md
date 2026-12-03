# Suspend inactive users (tool_suspendinactive)

Moodle admin tool that suspends accounts nobody has used for a set number of days. A scheduled task runs once a day. Suspended users keep all their data and an administrator can reactivate them at any time.

- Requires Moodle 5.0 or later (PHP 8.2+)
- Maturity: alpha (0.1)
- Ships disabled, with dry run switched on

## Installation

1. Copy the plugin to `admin/tool/suspendinactive` in your Moodle directory.
2. Run the upgrade, either from Site administration > Notifications or on the command line:

   ```bash
   php admin/cli/upgrade.php --non-interactive
   ```

3. Configure it under Site administration > Users > Accounts > Suspend inactive users.

## Who gets suspended

A user is suspended only when all of these hold:

- Their last access to the site is older than the inactivity threshold, or they never accessed the site and "Include never-accessed accounts" is on and the account was created longer ago than the threshold. Accounts with no recorded creation date are always kept.
- They are not a site administrator or the guest account.
- They are not already suspended or deleted, and they belong to this site, not to another site on the network (MNet).
- Their authentication method is not excluded.
- They are not a member of an excluded cohort.

## Settings

| Setting | Default | What it does |
|---|---|---|
| Enable automatic suspension | Off | Master switch. While off, the daily task does nothing. |
| Dry run | On | Lists who would be suspended in the task log and changes nothing. |
| Inactivity threshold (days) | 365 | Minimum 1. Lower values are refused when saving. |
| Include never-accessed accounts | Off | Also suspends accounts that never logged in, judged by creation date. |
| Maximum users per run | 1000 | Longest-inactive users go first. 0 means no limit. |
| Safety limit (%) | 10 | Stops the run if it would suspend more than this share of active users. 0 turns it off. |
| Excluded authentication methods | LDAP, external database | Users with these methods are never suspended. |
| Excluded cohorts | None | Members of these cohorts are never suspended. |

LDAP and external database are excluded by default because their user sync can switch suspended users back on. Remove them from the list if your sync does not suspend or revive users.

The task runs daily at 03:17. Change the time under Site administration > Server > Scheduled tasks.

## Safeguards

- Out-of-range numbers are refused on the settings page, and the task refuses any that are already stored.
- The safety limit stops a run that would affect too many users. In dry run it only logs a warning.
- Users changed by someone else during a run are skipped.
- Every suspension writes a standard "User updated" event to the site logs.
- A blocked run is logged and waits for the next day instead of retrying every few minutes.

## Database cost

For up to 1000 suspended users a run makes four queries, whatever the size of the site:

1. One SELECT to find candidates, including their user contexts.
2. One COUNT for the safety limit, skipped when the limit is 0.
3. One UPDATE to suspend them in bulk.
4. One SELECT to confirm which rows changed.

Each further 1000 users adds one UPDATE and one SELECT.

## Going live

1. Add cohorts for staff and service accounts that must never be suspended.
2. Switch on "Enable automatic suspension" and leave dry run on.
3. After the next run, read the task log under Scheduled tasks. It lists every user who would be suspended.
4. Adjust the threshold and exclusions until the list is right. If the safety limit warns, raise it for the first run or lower the per-run maximum.
5. Switch dry run off. Suspensions start with the next daily run.

On a site with a large backlog of old accounts, the first runs will hit the per-run maximum. With the default of 1000, a backlog of 5000 accounts clears in five days.

## Known limits

- Suspended users are not notified by email.
- Open sessions are not ended. Moodle updates last access during use, so an inactive user has no live session.
- Accounts that logged in but have no recorded last access match neither rule and are never suspended.

## Running the tests

From the Moodle root, with PHPUnit initialised:

```bash
vendor/bin/phpunit admin/tool/suspendinactive/tests/suspender_test.php
```

The suite has been run on MySQL only.

## License

GNU GPL v3 or later. See <https://www.gnu.org/copyleft/gpl.html>.
