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
 * Scheduled task that runs all enabled checks for every course.
 *
 * @package    local_course_checker
 * @copyright  2026 Adomas Ciplys
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_course_checker\task;

use core\task\scheduled_task;
use local_course_checker\overview;

/**
 * Scheduled task that runs all enabled checks for every course.
 *
 * Disabled by default. Enable it under Site administration > Server > Scheduled tasks.
 */
class check_all_courses extends scheduled_task {
    /**
     * {@inheritDoc}
     */
    public function get_name(): string {
        return get_string('check_all_courses_task', 'local_course_checker');
    }

    /**
     * {@inheritDoc}
     */
    public function execute(): void {
        // The checks run as the main admin, because a scheduled task has no user.
        $count = overview::queue_all_courses(get_admin());
        mtrace("Queued checks for $count courses.");
    }
}
