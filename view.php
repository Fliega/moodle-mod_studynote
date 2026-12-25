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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Shows the activity: the review queue for teachers, the own notes for everybody who writes notes.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_studynote\local\notebook;
use mod_studynote\output\notebook_page;
use mod_studynote\output\review_page;

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/completionlib.php');

$id = required_param('id', PARAM_INT);
$tab = optional_param('tab', '', PARAM_ALPHA);
$page = optional_param('page', 0, PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'studynote');
require_login($course, true, $cm);
$notebook = notebook::from_cm($cm);
require_capability('mod/studynote:view', $notebook->context);

$event = \mod_studynote\event\course_module_viewed::create(['objectid' => $notebook->id, 'context' => $notebook->context]);
$event->add_record_snapshot('course', $course);
$event->add_record_snapshot('studynote', $notebook->activity);
$event->trigger();
(new completion_info($course))->set_module_viewed($cm);

$cangrade = $notebook->can('grade');
$canwrite = $notebook->can('addnote');
$review = $cangrade && (!$canwrite || $tab !== 'notes');

$PAGE->set_url('/mod/studynote/view.php', ['id' => $cm->id] + ($cangrade && $canwrite && !$review ? ['tab' => 'notes'] : []));
$PAGE->set_title(format_string($course->shortname) . ': ' . format_string($notebook->activity->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_activity_record($notebook->activity);
$PAGE->add_body_class('limitedwidth');

if ($review) {
    $renderable = new review_page(
        $notebook,
        $page,
        optional_param('user', 0, PARAM_INT),
        optional_param('section', 'all', PARAM_ALPHANUMEXT),
        optional_param('status', 'waiting', PARAM_ALPHA),
    );
    $template = 'mod_studynote/grading_hub';
} else {
    $renderable = new notebook_page($notebook, $page);
    $template = 'mod_studynote/notebook';
}

echo $OUTPUT->header();
if ($cangrade && $canwrite) {
    $tabs = [
        new tabobject('review', new moodle_url($PAGE->url, ['tab' => 'review']), get_string('reviewqueue', 'mod_studynote')),
        new tabobject('notes', new moodle_url($PAGE->url, ['tab' => 'notes']), get_string('mynotes', 'mod_studynote')),
    ];
    echo $OUTPUT->tabtree($tabs, $review ? 'review' : 'notes');
}
if ($review) {
    groups_print_activity_menu($cm, $PAGE->url);
}
if ($review || $canwrite) {
    echo $OUTPUT->render_from_template($template, $renderable->export_for_template($OUTPUT));
} else {
    echo $OUTPUT->notification(get_string('nothingtodo', 'mod_studynote'), 'info', false);
}
echo $OUTPUT->footer();
