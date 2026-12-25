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
 * Lists the study notebooks of a course.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
$course = get_course($id);
require_course_login($course);

$params = ['context' => \core\context\course::instance($course->id)];
$event = \mod_studynote\event\course_module_instance_list_viewed::create($params);
$event->add_record_snapshot('course', $course);
$event->trigger();

$title = get_string('modulenameplural', 'mod_studynote');
$PAGE->set_url('/mod/studynote/index.php', ['id' => $id]);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(format_string($course->shortname) . ': ' . $title);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->navbar->add($title);

$table = new html_table();
$table->head = [get_string('sectionname', "format_{$course->format}"), get_string('name')];
foreach (get_fast_modinfo($course)->get_instances_of('studynote') as $cm) {
    if ($cm->uservisible) {
        $link = html_writer::link($cm->url, $cm->get_formatted_name(), $cm->visible ? [] : ['class' => 'dimmed']);
        $table->data[] = [get_section_name($course, $cm->sectionnum), $link];
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
echo $table->data ? html_writer::table($table) : $OUTPUT->notification(get_string('noactivities', 'mod_studynote'), 'info', false);
echo $OUTPUT->footer();
