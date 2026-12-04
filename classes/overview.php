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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Site-wide overview: runs the checks for all courses and reads the results of all courses.
 *
 * @package    local_course_checker
 * @copyright  2026 Adomas Ciplys
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_course_checker;

use core\task\manager;
use local_course_checker\plugininfo\coursechecker;
use local_course_checker\task\queue_check_task;
use stdClass;

/**
 * Site-wide overview: runs the checks for all courses and reads the results of all courses.
 */
class overview {
    /** @var string[] Result statuses that count as a problem. */
    const PROBLEM_STATUSES = ['error', 'failed', 'warning'];

    /** @var string Only the latest report of each course is shown in the overview. */
    const VERSION_NAME = 'latest';

    /**
     * Queues all enabled checks for every course on the site (except the front page).
     *
     * @param stdClass $user The user the checks run as.
     * @return int Number of courses queued.
     */
    public static function queue_all_courses(stdClass $user): int {
        global $DB;

        // Without enabled checks there is nothing to run.
        $checks = coursechecker::get_enabled_plugins();
        if (empty($checks)) {
            return 0;
        }

        // All courses except the front page.
        $courses = $DB->get_records_select('course', 'id <> :siteid', ['siteid' => SITEID]);
        foreach ($courses as $course) {
            // One background task per course. It runs on the next cron run and queues one task per check.
            // The last argument (false) turns off the message to the user, otherwise they get one message per course.
            $task = queue_check_task::instance($user, $course, $checks, self::VERSION_NAME, false);
            // The second argument (true) skips the task if the same task is already waiting in the queue.
            manager::queue_adhoc_task($task, true);
        }
        return count($courses);
    }

    /**
     * Counts the course checker tasks that are still waiting to run.
     *
     * @return int
     */
    public static function count_pending_tasks(): int {
        global $DB;

        // Moodle keeps background tasks in the table task_adhoc until they have run.
        return $DB->count_records('task_adhoc', ['component' => 'local_course_checker']);
    }

    /**
     * Returns the latest check of every checked course, one row per course and check.
     *
     * Each row has the number of problem results (error, failed, warning) of that check.
     *
     * @return array
     */
    public static function get_checks(): array {
        global $DB;

        // Builds "IN (:param1, :param2, :param3)" for the problem statuses, plus the values for it.
        [$insql, $params] = $DB->get_in_or_equal(self::PROBLEM_STATUSES, SQL_PARAMS_NAMED);
        $params['versionname'] = self::VERSION_NAME;

        // The inner SELECT counts the problems of each check.
        $sql = "SELECT ch.id, k.course_id, c.fullname, ch.check_name, ch.status, ch.timestamp,
                       (SELECT COUNT(1)
                          FROM {local_course_checker_check_result} r
                         WHERE r.check_id = ch.id AND r.status $insql) AS problems
                  FROM {local_course_checker} k
                  JOIN {course} c ON c.id = k.course_id
                  JOIN {local_course_checker_check} ch ON ch.checker_id = k.id
                 WHERE k.version_name = :versionname
              ORDER BY c.fullname, ch.check_name";

        return $DB->get_records_sql($sql, $params);
    }

    /**
     * Returns one page of problem results (error, failed, warning) across all courses.
     *
     * @param string $checkname Only results of this check, or '' for all checks.
     * @param int $page Page number, starting at 0.
     * @param int $perpage Results per page.
     * @return array [array $rows, int $total]
     */
    public static function get_problems(string $checkname, int $page, int $perpage): array {
        global $DB;

        // Only problems from the latest report of each course.
        [$insql, $params] = $DB->get_in_or_equal(self::PROBLEM_STATUSES, SQL_PARAMS_NAMED);
        $params['versionname'] = self::VERSION_NAME;
        $where = "k.version_name = :versionname AND r.status $insql";
        // The filter dropdown: only problems of one check.
        if ($checkname !== '') {
            $where .= ' AND ch.check_name = :checkname';
            $params['checkname'] = $checkname;
        }

        // From each result, go up to its check, its report and its course.
        $from = "FROM {local_course_checker_check_result} r
                 JOIN {local_course_checker_check} ch ON ch.id = r.check_id
                 JOIN {local_course_checker} k ON k.id = ch.checker_id
                 JOIN {course} c ON c.id = k.course_id
                WHERE $where";

        // Count all problems for the paging bar, then load only the rows of the current page.
        $total = $DB->count_records_sql("SELECT COUNT(1) $from", $params);
        $rows = $DB->get_records_sql(
            "SELECT r.id, r.status, r.title, r.link, r.message, ch.check_name, k.course_id, c.fullname
             $from
             ORDER BY c.fullname, ch.check_name, r.id",
            $params,
            $page * $perpage,
            $perpage
        );
        return [$rows, $total];
    }
}
