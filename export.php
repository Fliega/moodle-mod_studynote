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
 * Sends the own notes as a study guide.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_studynote\export\pdf_compiler;
use mod_studynote\export\study_guide;
use mod_studynote\export\text_compiler;
use mod_studynote\local\notebook;

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/filelib.php');

$id = required_param('id', PARAM_INT);
$format = optional_param('format', 'pdf', PARAM_ALPHA);
$feedback = optional_param('feedback', true, PARAM_BOOL);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'studynote');
require_login($course, true, $cm);
$notebook = notebook::from_cm($cm);
require_capability('mod/studynote:view', $notebook->context);
require_capability('mod/studynote:addnote', $notebook->context);
if (!in_array($format, ['pdf', 'md', 'txt'], true)) {
    throw new moodle_exception('error:exportformat', 'mod_studynote');
}

// A long export must not block other pages of the same person.
\core\session\manager::write_close();
core_php_time_limit::raise();
raise_memory_limit(MEMORY_EXTRA);

$guide = study_guide::of_current_user($notebook, $feedback);
$content = $format === 'pdf' ? (new pdf_compiler($guide))->compile() : (new text_compiler($guide, $format === 'md'))->compile();

\mod_studynote\event\notebook_exported::create([
    'objectid' => $notebook->id,
    'context' => $notebook->context,
])->trigger();

$shortname = format_string($course->shortname, true, ['escape' => false]);
$filename = clean_filename($shortname . ' - ' . get_string('studyguide', 'mod_studynote') . '.' . $format);
send_file($content, $filename, 0, 0, true, true);
