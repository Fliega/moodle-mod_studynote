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
 * Lists the activities of the course and edits their prompts.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_studynote\form\prompt_form;
use mod_studynote\local\notebook;
use mod_studynote\local\prompts;
use mod_studynote\output\prompts_page;

require_once(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
$targetid = optional_param('cm', 0, PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'studynote');
require_login($course, true, $cm);
$notebook = notebook::from_cm($cm);
require_capability('mod/studynote:view', $notebook->context);
require_capability('mod/studynote:manageprompts', $notebook->context);

$listurl = new moodle_url('/mod/studynote/prompts.php', ['id' => $cm->id]);
$PAGE->set_url($targetid ? new moodle_url($listurl, ['cm' => $targetid]) : $listurl);
$PAGE->set_title(format_string($course->shortname) . ': ' . get_string('prompts', 'mod_studynote'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_activity_record($notebook->activity);
$PAGE->activityheader->disable();
$PAGE->set_secondary_active_tab('mod_studynote_prompts');
$PAGE->add_body_class('limitedwidth');

$targets = prompts::targets($notebook);
if ($targetid) {
    $target = $targets[$targetid] ?? null;
    if (!$target) {
        throw new moodle_exception('error:noactivity', 'mod_studynote', $listurl);
    }
    // As text, so that the number of the activity stays in the address when somebody has to log in again.
    $form = new prompt_form($PAGE->url->out(false), ['context' => $notebook->context]);
    $prompt = prompts::get($notebook->id, $targetid);
    if ($prompt) {
        $form->set_data(['prompt' => ['text' => $prompt->prompttext, 'format' => $prompt->promptformat]]);
    }
    if ($form->is_cancelled()) {
        redirect($listurl);
    }
    if ($data = $form->get_data()) {
        prompts::save($notebook, $target, $data->prompt['text'], (int) $data->prompt['format']);
        redirect($listurl, get_string('promptsaved', 'mod_studynote'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
}

echo $OUTPUT->header();
if ($targetid) {
    echo $OUTPUT->heading(get_string('promptfor', 'mod_studynote', $target->get_formatted_name()));
    $form->display();
} else {
    echo $OUTPUT->heading(get_string('prompts', 'mod_studynote'));
    $page = new prompts_page($notebook, $targets);
    echo $OUTPUT->render_from_template('mod_studynote/prompts', $page->export_for_template($OUTPUT));
}
echo $OUTPUT->footer();
