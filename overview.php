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
 * Site-wide overview of the course checker results of all courses.
 *
 * Tab "courses": one row per course with the status of each check.
 * Tab "problems": one row per problem result (error, failed, warning) across all courses.
 *
 * @package    local_course_checker
 * @copyright  2026 Adomas Ciplys
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_course_checker\overview;
use local_course_checker\plugininfo\coursechecker;
use local_course_checker\translation_manager;

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

// Read the URL parameters: which tab, which check to filter by, which page of problems, and which action.
$tab = optional_param('tab', 'courses', PARAM_ALPHA);
$checkname = optional_param('check', '', PARAM_ALPHANUMEXT);
$page = optional_param('page', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$perpage = 100; // Problems per page.

// Checks login and the capability local/course_checker:viewoverview.
admin_externalpage_setup('local_course_checker_overview');
$context = context_system::instance();
// The URL of this page with the current tab. Used for the button, the filter and the reload after "Run all courses".
$baseurl = new moodle_url('/local/course_checker/overview.php', ['tab' => $tab]);

// The "Run all courses" button was pressed: check the form token and the permission,
// queue the checks for every course, then reload the page with a message.
if ($action === 'runall') {
    require_sesskey();
    require_capability('local/course_checker:runallchecks', $context);
    $count = overview::queue_all_courses($USER);
    redirect($baseurl, get_string('overview_queued', 'local_course_checker', $count));
}

/**
 * Returns the badge CSS classes for a check or result status.
 *
 * @param string $status error, failed, warning, info, successful or running.
 * @return string
 */
function local_course_checker_overview_badgeclass(string $status): string {
    $classes = [
        'error' => 'bg-danger',
        'failed' => 'bg-danger',
        'warning' => 'bg-warning text-dark',
        'info' => 'bg-info text-dark',
        'successful' => 'bg-success',
        'running' => 'bg-secondary',
    ];
    return $classes[$status] ?? 'bg-secondary';
}

/**
 * Returns the name of a check, e.g. "Link check" for "links".
 *
 * @param string $checkname
 * @return string
 */
function local_course_checker_overview_checkname(string $checkname): string {
    $sm = get_string_manager();
    $component = 'coursechecker_' . $checkname;
    return $sm->string_exists('pluginname', $component) ? get_string('pluginname', $component) : $checkname;
}

// The array $data collects everything the template shows. An empty string means "show nothing".
$data = ['runallbutton' => '', 'pendingnotice' => ''];

// Show the "Run all courses" button only to users who may use it. Pressing it asks for confirmation first,
// then sends action=runall back to this page.
if (has_capability('local/course_checker:runallchecks', $context)) {
    $button = new single_button(
        new moodle_url($baseurl, ['action' => 'runall', 'sesskey' => sesskey()]),
        get_string('overview_runall', 'local_course_checker'),
        'post',
        single_button::BUTTON_PRIMARY
    );
    $button->add_confirm_action(get_string('overview_runall_confirm', 'local_course_checker'));
    $data['runallbutton'] = $OUTPUT->render($button);
}

// Show that checks are still running, so the user knows the report is not complete yet.
$pending = overview::count_pending_tasks();
if ($pending > 0) {
    $data['pendingnotice'] = $OUTPUT->notification(get_string('overview_pending', 'local_course_checker', $pending), 'info', false);
}

// The two tabs at the top of the page: "Courses" and "Problems".
$data['tabs'] = $OUTPUT->tabtree([
    new tabobject(
        'courses',
        new moodle_url('/local/course_checker/overview.php', ['tab' => 'courses']),
        get_string('overview_tab_courses', 'local_course_checker')
    ),
    new tabobject(
        'problems',
        new moodle_url('/local/course_checker/overview.php', ['tab' => 'problems']),
        get_string('overview_tab_problems', 'local_course_checker')
    ),
], $tab);

// Short names of the enabled checks, e.g. "links" or "quiz". They decide the columns and the filter options.
$checknames = array_keys(coursechecker::get_enabled_plugins());

if ($tab === 'problems') {
    // Tab "Problems": one row per problem (error, failed or warning) in any course.

    // Dropdown to show the problems of one check only. The first option shows all checks.
    $options = ['' => get_string('overview_allchecks', 'local_course_checker')];
    foreach ($checknames as $name) {
        $options[$name] = local_course_checker_overview_checkname($name);
    }
    $select = new single_select($baseurl, 'check', $options, $checkname, null);
    $select->set_label(get_string('overview_check', 'local_course_checker'));

    // Load one page of problems, and the total number of problems for the paging bar.
    [$records, $total] = overview::get_problems($checkname, $page, $perpage);
    // Turn each problem into one table row.
    $rows = [];
    foreach ($records as $row) {
        $rows[] = [
            // Link to the checker report of this course.
            'courseurl' => (new moodle_url('/local/course_checker/index.php', ['courseid' => $row->course_id]))->out(false),
            'coursename' => format_string($row->fullname),
            'checkname' => local_course_checker_overview_checkname($row->check_name),
            'badgeclass' => local_course_checker_overview_badgeclass($row->status),
            'statustext' => get_string($row->status . '_checks', 'local_course_checker'),
            // The title is stored as a translation structure; it links to the page where the problem can be fixed.
            'title' => translation_manager::resolve($row->title, false),
            'link' => $row->link,
            // The message is also stored as a translation structure, e.g. "The link ... could not be reached".
            'message' => translation_manager::resolve($row->message),
        ];
    }
    // Data for the "Problems" tab. The "No problems found" notice is shown only when there are no problems.
    $data['problems'] = [
        'checkselect' => $OUTPUT->render($select),
        'hasrows' => $total > 0,
        'rows' => $rows,
        'pagingbar' => $OUTPUT->paging_bar($total, $page, $perpage, new moodle_url($baseurl, ['check' => $checkname])),
        'emptynotice' => $total > 0 ? '' :
            $OUTPUT->notification(get_string('overview_noproblems', 'local_course_checker'), 'success', false),
    ];
} else {
    // Tab "Courses": one row per course, one coloured badge per check.

    // Group the checks by course: one row per course, one column per enabled check.
    $courses = [];
    foreach (overview::get_checks() as $check) {
        $id = $check->course_id;
        if (!isset($courses[$id])) {
            $courses[$id] = (object) ['id' => $id, 'fullname' => $check->fullname, 'checks' => [], 'problems' => 0,
                'lastrun' => 0];
        }
        // Remember each check of the course, add up its problems, and keep the newest check time as "Last run".
        $courses[$id]->checks[$check->check_name] = $check;
        $courses[$id]->problems += $check->problems;
        $courses[$id]->lastrun = max($courses[$id]->lastrun, $check->timestamp);
    }

    // Courses with the most problems first. Courses with the same number of problems are sorted by name.
    uasort($courses, fn($a, $b) => $b->problems <=> $a->problems ?: strcmp($a->fullname, $b->fullname));

    // Turn each course into one table row. Each cell shows the status of one check and its number of problems.
    $rows = [];
    foreach ($courses as $course) {
        $cells = [];
        foreach ($checknames as $name) {
            // A check that has not run for this course yet is shown as "-".
            $check = $course->checks[$name] ?? null;
            $cells[] = $check === null ? ['ran' => false] : [
                'ran' => true,
                'badgeclass' => local_course_checker_overview_badgeclass($check->status),
                'text' => get_string($check->status . '_checks', 'local_course_checker') .
                    ($check->problems > 0 ? " ($check->problems)" : ''),
            ];
        }
        $rows[] = [
            'courseurl' => (new moodle_url('/local/course_checker/index.php', ['courseid' => $course->id]))->out(false),
            'coursename' => format_string($course->fullname),
            'cells' => $cells,
            'lastrun' => userdate($course->lastrun, get_string('strftimedatetimeshort', 'langconfig')),
        ];
    }
    // Data for the "Courses" tab. The column headers are the check names.
    $data['courses'] = [
        'checknames' => array_map(fn($name) => ['name' => local_course_checker_overview_checkname($name)], $checknames),
        'hasrows' => !empty($rows),
        'rows' => $rows,
        'emptynotice' => $rows ? '' :
            $OUTPUT->notification(get_string('overview_nocourses', 'local_course_checker'), 'info', false),
    ];
}

// Print the page: Moodle header, page title, the template filled with $data, Moodle footer.
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('overview', 'local_course_checker'));
echo $OUTPUT->render_from_template('local_course_checker/overview', $data);
echo $OUTPUT->footer();
