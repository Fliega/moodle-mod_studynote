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

declare(strict_types=1);

namespace mod_studynote\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\helper;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_studynote\output\drawer;

/**
 * Personal data of the study notebook.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\user_preference_provider {
    /**
     * Describes the stored data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $tables = [
            'studynote_entries' => [
                'userid', 'cmid', 'chapterid', 'sectionnum', 'title', 'content', 'quotedtext', 'mediatimestamp', 'isshared',
                'isflashcard', 'cardbox', 'carddue', 'timecreated', 'timemodified',
            ],
            'studynote_feedback' => ['entryid', 'graderid', 'commenttext', 'timecreated', 'timemodified'],
            'studynote_grades' => ['userid', 'graderid', 'grade', 'timemodified'],
        ];
        foreach ($tables as $table => $fields) {
            $strings = array_map(fn($field) => "privacy:metadata:{$table}:{$field}", $fields);
            $collection->add_database_table($table, array_combine($fields, $strings), "privacy:metadata:{$table}");
        }
        $collection->add_user_preference(drawer::PREFERENCE, 'privacy:metadata:preference:draweropen');
        $collection->add_subsystem_link('core_ai', [], 'privacy:metadata:core_ai');
        $collection->add_subsystem_link('core_grades', [], 'privacy:metadata:core_grades');
        return $collection;
    }

    /**
     * SQL for all people with data in a notebook: authors, graded learners and teachers.
     *
     * @return string[] Queries that return studynoteid and userid
     */
    private static function people_sql(): array {
        return [
            'SELECT studynoteid, userid FROM {studynote_entries}',
            'SELECT e.studynoteid, f.graderid AS userid FROM {studynote_feedback} f JOIN {studynote_entries} e ON e.id = f.entryid',
            'SELECT studynoteid, userid FROM {studynote_grades}',
            'SELECT studynoteid, graderid AS userid FROM {studynote_grades}',
        ];
    }

    /**
     * Contexts with data of a person.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        foreach (self::people_sql() as $people) {
            $sql = "SELECT ctx.id
                      FROM {context} ctx
                      JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :level
                      JOIN {modules} m ON m.id = cm.module AND m.name = :name
                      JOIN ({$people}) p ON p.studynoteid = cm.instance
                     WHERE p.userid = :userid";
            $contextlist->add_from_sql($sql, ['level' => CONTEXT_MODULE, 'name' => 'studynote', 'userid' => $userid]);
        }
        return $contextlist;
    }

    /**
     * People with data in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist): void {
        $id = self::instance_id($userlist->get_context());
        if (!$id) {
            return;
        }
        foreach (self::people_sql() as $people) {
            $sql = "SELECT p.userid FROM ({$people}) p WHERE p.studynoteid = :studynoteid AND p.userid > 0";
            $userlist->add_from_sql('userid', $sql, ['studynoteid' => $id]);
        }
    }

    /**
     * Exports the data of a person.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        $user = $contextlist->get_user();
        foreach ($contextlist->get_contexts() as $context) {
            $id = self::instance_id($context);
            if (!$id) {
                continue;
            }
            helper::export_context_files($context, $user);
            $data = helper::get_context_data($context, $user);
            $data->notes = self::export_notes($id, (int) $user->id, $context);
            $data->grade = self::export_grade($id, (int) $user->id);
            $data->feedbackgiven = self::export_given($id, (int) $user->id);
            writer::with_context($context)->export_data([], $data);
        }
    }

    /**
     * Notes of a person with the feedback on them.
     *
     * @param int $studynoteid
     * @param int $userid
     * @param \context $context
     * @return array
     */
    private static function export_notes(int $studynoteid, int $userid, \context $context): array {
        global $DB;
        $sql = "SELECT e.*, f.commenttext
                  FROM {studynote_entries} e
             LEFT JOIN {studynote_feedback} f ON f.entryid = e.id
                 WHERE e.studynoteid = :studynoteid AND e.userid = :userid
              ORDER BY e.timecreated, e.id";
        $notes = [];
        foreach ($DB->get_records_sql($sql, ['studynoteid' => $studynoteid, 'userid' => $userid]) as $entry) {
            $notes[] = [
                'title' => $entry->title,
                'section' => $entry->sectionnum,
                'content' => format_text($entry->content, (int) $entry->contentformat, ['context' => $context]),
                'quotedtext' => $entry->quotedtext,
                'mediatimestamp' => $entry->mediatimestamp,
                'isshared' => transform::yesno($entry->isshared),
                'isflashcard' => transform::yesno($entry->isflashcard),
                'cardbox' => $entry->cardbox,
                'carddue' => $entry->carddue ? transform::datetime($entry->carddue) : '',
                'timecreated' => transform::datetime($entry->timecreated),
                'timemodified' => transform::datetime($entry->timemodified),
                'feedback' => $entry->commenttext,
            ];
        }
        return $notes;
    }

    /**
     * Grade of a person.
     *
     * @param int $studynoteid
     * @param int $userid
     * @return array
     */
    private static function export_grade(int $studynoteid, int $userid): array {
        global $DB;
        $grade = $DB->get_record('studynote_grades', ['studynoteid' => $studynoteid, 'userid' => $userid]);
        return $grade ? ['grade' => $grade->grade, 'timemodified' => transform::datetime($grade->timemodified)] : [];
    }

    /**
     * Feedback that a person has given, without the names and notes of learners.
     *
     * @param int $studynoteid
     * @param int $userid
     * @return array
     */
    private static function export_given(int $studynoteid, int $userid): array {
        global $DB;
        $sql = "SELECT f.id, f.commenttext, f.timemodified
                  FROM {studynote_feedback} f
                  JOIN {studynote_entries} e ON e.id = f.entryid
                 WHERE e.studynoteid = :studynoteid AND f.graderid = :userid
              ORDER BY f.id";
        return array_values(array_map(
            fn($row) => ['feedback' => $row->commenttext, 'timemodified' => transform::datetime($row->timemodified)],
            $DB->get_records_sql($sql, ['studynoteid' => $studynoteid, 'userid' => $userid]),
        ));
    }

    /**
     * Exports the preferences of a person.
     *
     * @param int $userid
     */
    public static function export_user_preferences(int $userid): void {
        $open = get_user_preferences(drawer::PREFERENCE, null, $userid);
        if ($open !== null) {
            $description = get_string('privacy:metadata:preference:draweropen', 'mod_studynote');
            writer::export_user_preference('mod_studynote', drawer::PREFERENCE, transform::yesno($open), $description);
        }
    }

    /**
     * Deletes the data of all people in a context.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/studynote/lib.php');
        $id = self::instance_id($context);
        if ($id) {
            studynote_delete_userdata($id);
        }
    }

    /**
     * Deletes the data of a person.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        foreach ($contextlist->get_contexts() as $context) {
            self::delete_people($context, [(int) $contextlist->get_user()->id]);
        }
    }

    /**
     * Deletes the data of several people in a context.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        self::delete_people($userlist->get_context(), $userlist->get_userids());
    }

    /**
     * Deletes notes and grades of people. Feedback they gave belongs to the learners: it stays without a name.
     *
     * @param \context $context
     * @param int[] $userids
     */
    private static function delete_people(\context $context, array $userids): void {
        global $DB;
        $id = self::instance_id($context);
        if (!$id || !$userids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['studynoteid'] = $id;
        $own = "studynoteid = :studynoteid AND userid {$insql}";
        $DB->delete_records_select('studynote_feedback', "entryid IN (SELECT id FROM {studynote_entries} WHERE {$own})", $params);
        $DB->delete_records_select('studynote_entries', $own, $params);
        $DB->delete_records_select('studynote_grades', $own, $params);
        $given = "graderid {$insql} AND entryid IN (SELECT id FROM {studynote_entries} WHERE studynoteid = :studynoteid)";
        $DB->set_field_select('studynote_feedback', 'graderid', 0, $given, $params);
        $DB->set_field_select('studynote_grades', 'graderid', 0, "graderid {$insql} AND studynoteid = :studynoteid", $params);
    }

    /**
     * Id of the notebook of a context.
     *
     * @param \context $context
     * @return int 0 if it is another context
     */
    private static function instance_id(\context $context): int {
        $cm = $context instanceof \core\context\module ? get_coursemodule_from_id('studynote', $context->instanceid) : null;
        return $cm ? (int) $cm->instance : 0;
    }
}
