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
 * Callbacks of the study notebook.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_studynote\local\instance_cache;
use mod_studynote\local\notebook;
use mod_studynote\output\drawer;
use mod_studynote\output\notebook_page;

/**
 * What the activity supports.
 *
 * @param string $feature
 * @return bool|string|null Null if it is unknown
 */
function studynote_supports(string $feature): bool|string|null {
    return match ($feature) {
        FEATURE_GROUPS, FEATURE_GROUPINGS, FEATURE_MOD_INTRO, FEATURE_SHOW_DESCRIPTION, FEATURE_BACKUP_MOODLE2,
        FEATURE_COMPLETION_TRACKS_VIEWS, FEATURE_COMPLETION_HAS_RULES, FEATURE_GRADE_HAS_GRADE => true,
        FEATURE_GRADE_OUTCOMES => false,
        FEATURE_MOD_PURPOSE => MOD_PURPOSE_COLLABORATION,
        default => null,
    };
}

/**
 * Adds an activity.
 *
 * @param \stdClass $data
 * @param \mod_studynote_mod_form|null $mform
 * @return int Id
 */
function studynote_add_instance(\stdClass $data, $mform = null): int {
    global $DB;
    $data->timemodified = \core\di::get(\core\clock::class)->time();
    $data->id = $DB->insert_record('studynote', $data);
    instance_cache::purge((int) $data->course);
    studynote_grade_item_update($data);
    return $data->id;
}

/**
 * Changes an activity.
 *
 * @param \stdClass $data
 * @param \mod_studynote_mod_form|null $mform
 * @return bool
 */
function studynote_update_instance(\stdClass $data, $mform = null): bool {
    global $DB;
    $data->id = $data->instance;
    $data->timemodified = \core\di::get(\core\clock::class)->time();
    $DB->update_record('studynote', $data);
    instance_cache::purge((int) $data->course);
    studynote_grade_item_update($data);
    studynote_update_grades($data);
    return true;
}

/**
 * Deletes an activity with all notes.
 *
 * @param int $id
 * @return bool
 */
function studynote_delete_instance(int $id): bool {
    global $DB;
    $activity = $DB->get_record('studynote', ['id' => $id]);
    if (!$activity) {
        return false;
    }
    studynote_delete_userdata($id);
    $DB->delete_records('studynote_prompts', ['studynoteid' => $id]);
    $DB->delete_records('studynote', ['id' => $id]);
    studynote_grade_item_delete($activity);
    instance_cache::purge((int) $activity->course);
    return true;
}

/**
 * Deletes notes, feedback and grades of an activity.
 *
 * @param int $id
 */
function studynote_delete_userdata(int $id): void {
    global $DB;
    $entries = 'entryid IN (SELECT id FROM {studynote_entries} WHERE studynoteid = ?)';
    $DB->delete_records_select('studynote_feedback', $entries, [$id]);
    $DB->delete_records('studynote_entries', ['studynoteid' => $id]);
    $DB->delete_records('studynote_grades', ['studynoteid' => $id]);
}

/**
 * Data for the course page and for completion.
 *
 * @param \stdClass $coursemodule
 * @return \cached_cm_info|false
 */
function studynote_get_coursemodule_info(\stdClass $coursemodule): \cached_cm_info|false {
    global $DB;
    $fields = 'id, name, intro, introformat, completionnotes, completionshared';
    $activity = $DB->get_record('studynote', ['id' => $coursemodule->instance], $fields);
    if (!$activity) {
        return false;
    }
    $info = new \cached_cm_info();
    $info->name = $activity->name;
    if ($coursemodule->showdescription) {
        $info->content = format_module_intro('studynote', $activity, $coursemodule->id, false);
    }
    if ((int) $coursemodule->completion === COMPLETION_TRACKING_AUTOMATIC) {
        $info->customdata['customcompletionrules']['completionnotes'] = $activity->completionnotes;
        $info->customdata['customcompletionrules']['completionshared'] = $activity->completionshared;
    }
    return $info;
}

/**
 * Creates or changes the grade item, and stores grades in it.
 *
 * @param \stdClass $activity
 * @param array|string|null $grades Grades, or "reset"
 * @return int Result of grade_update()
 */
function studynote_grade_item_update(\stdClass $activity, $grades = null): int {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    $item = ['itemname' => $activity->name];
    if (isset($activity->cmidnumber)) {
        $item['idnumber'] = $activity->cmidnumber;
    }
    $max = (int) ($activity->grade ?? 0);
    if ($max > 0) {
        $item += ['gradetype' => GRADE_TYPE_VALUE, 'grademax' => $max, 'grademin' => 0];
    } else if ($max < 0) {
        $item += ['gradetype' => GRADE_TYPE_SCALE, 'scaleid' => -$max];
    } else {
        $item += ['gradetype' => GRADE_TYPE_NONE];
    }
    if ($grades === 'reset') {
        $item['reset'] = true;
        $grades = null;
    }
    return grade_update('mod/studynote', $activity->course, 'mod', 'studynote', $activity->id, 0, $grades, $item);
}

/**
 * Deletes the grade item.
 *
 * @param \stdClass $activity
 * @return int Result of grade_update()
 */
function studynote_grade_item_delete(\stdClass $activity): int {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    return grade_update('mod/studynote', $activity->course, 'mod', 'studynote', $activity->id, 0, null, ['deleted' => 1]);
}

/**
 * Grades for the gradebook.
 *
 * @param \stdClass $activity
 * @param int $userid 0 for all
 * @return \stdClass[] By user id
 */
function studynote_get_user_grades(\stdClass $activity, int $userid = 0): array {
    global $DB;
    $conditions = ['studynoteid' => $activity->id] + ($userid ? ['userid' => $userid] : []);
    $fields = 'userid AS id, userid, grade AS rawgrade, graderid AS usermodified, timemodified AS dategraded';
    return $DB->get_records('studynote_grades', $conditions, '', $fields);
}

/**
 * Sends the stored grades to the gradebook.
 *
 * @param \stdClass $activity
 * @param int $userid 0 for all
 * @param bool $nullifnone Whether a learner without a grade gets an empty one
 */
function studynote_update_grades(\stdClass $activity, int $userid = 0, bool $nullifnone = true): void {
    $grades = $activity->grade ? studynote_get_user_grades($activity, $userid) : [];
    if (!$grades && $userid && $nullifnone) {
        $grades = [$userid => (object) ['userid' => $userid, 'rawgrade' => null]];
    }
    studynote_grade_item_update($activity, $grades ?: null);
}

/**
 * Whether an activity uses a scale.
 *
 * @param int $scaleid
 * @return bool
 */
function studynote_scale_used_anywhere(int $scaleid): bool {
    global $DB;
    return $scaleid && $DB->record_exists('studynote', ['grade' => -$scaleid]);
}

/**
 * Settings of the course reset.
 *
 * @param \MoodleQuickForm $mform
 */
function studynote_reset_course_form_definition($mform): void {
    $mform->addElement('header', 'studynoteheader', get_string('modulenameplural', 'mod_studynote'));
    $mform->addElement('checkbox', 'reset_studynote', get_string('resetnotes', 'mod_studynote'));
}

/**
 * Default settings of the course reset.
 *
 * @param \stdClass $course
 * @return array
 */
function studynote_reset_course_form_defaults($course): array {
    return ['reset_studynote' => 1];
}

/**
 * Removes the grades of a course from the gradebook.
 *
 * @param int $courseid
 * @param string $type Not used
 */
function studynote_reset_gradebook($courseid, $type = ''): void {
    global $DB;
    foreach ($DB->get_records('studynote', ['course' => $courseid]) as $activity) {
        studynote_grade_item_update($activity, 'reset');
    }
}

/**
 * Deletes notes, feedback and grades when a course is reset. Prompts stay.
 *
 * @param \stdClass $data
 * @return array Status for the report
 */
function studynote_reset_userdata($data): array {
    global $DB;
    if (empty($data->reset_studynote)) {
        return [];
    }
    foreach ($DB->get_fieldset_select('studynote', 'id', 'course = ?', [$data->courseid]) as $id) {
        studynote_delete_userdata((int) $id);
    }
    if (empty($data->reset_gradebook_grades)) {
        studynote_reset_gradebook($data->courseid);
    }
    return [[
        'component' => get_string('modulenameplural', 'mod_studynote'),
        'item' => get_string('resetnotes', 'mod_studynote'),
        'error' => false,
    ]];
}

/**
 * Preferences that the drawer changes.
 *
 * @return array
 */
function mod_studynote_user_preferences(): array {
    return [
        drawer::PREFERENCE => [
            'type' => PARAM_BOOL,
            'null' => NULL_NOT_ALLOWED,
            'default' => false,
            'permissioncallback' => [\core_user::class, 'is_current_user'],
        ],
    ];
}

/**
 * Adds the prompts to the menu of the activity.
 *
 * @param \settings_navigation $settings
 * @param \navigation_node $node
 */
function studynote_extend_settings_navigation(\settings_navigation $settings, \navigation_node $node): void {
    $cm = $settings->get_page()->cm;
    if ($cm && has_capability('mod/studynote:manageprompts', $cm->context)) {
        $url = new \moodle_url('/mod/studynote/prompts.php', ['id' => $cm->id]);
        $node->add(get_string('prompts', 'mod_studynote'), $url, \navigation_node::TYPE_SETTING, null, 'mod_studynote_prompts');
    }
}

/**
 * The notebook of a fragment request, for people who may write notes.
 *
 * @param array $args
 * @return notebook
 */
function mod_studynote_fragment_notebook(array $args): notebook {
    $context = $args['context'];
    if (!$context instanceof \core\context\module) {
        throw new \invalid_parameter_exception('Wrong context');
    }
    [, $cm] = get_course_and_cm_from_cmid($context->instanceid, 'studynote');
    require_capability('mod/studynote:view', $context);
    require_capability('mod/studynote:addnote', $context);
    return notebook::from_cm($cm);
}

/**
 * Text editor of the drawer. It is loaded when the drawer is opened for the first time.
 *
 * @param array $args
 * @return string
 */
function mod_studynote_output_fragment_editor(array $args): string {
    global $OUTPUT;
    $notebook = mod_studynote_fragment_notebook($args);
    $editor = editors_get_preferred_editor(FORMAT_HTML);
    $id = 'mod-studynote-text';
    $editor->use_editor($id, [
        'context' => $notebook->context,
        'autosave' => false,
        'maxfiles' => 0,
        'enable_filemanagement' => false,
        'noclean' => false,
    ]);
    // Only the plain text area has no format of its own. Line breaks must survive there.
    $format = $editor instanceof \textarea_texteditor ? FORMAT_MOODLE : FORMAT_HTML;
    return $OUTPUT->render_from_template('mod_studynote/editor', ['id' => $id, 'format' => $format]);
}

/**
 * The list of notes on the page of the activity, after a change in the drawer.
 *
 * @param array $args
 * @return string
 */
function mod_studynote_output_fragment_notebook(array $args): string {
    global $OUTPUT;
    $page = new notebook_page(mod_studynote_fragment_notebook($args), (int) ($args['page'] ?? 0));
    return $OUTPUT->render_from_template('mod_studynote/notebook_list', $page->export_for_template($OUTPUT));
}
