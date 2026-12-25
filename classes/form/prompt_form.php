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

namespace mod_studynote\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form for the prompt of one activity.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class prompt_form extends \moodleform {
    /**
     * Fields of the form.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $options = ['context' => $this->_customdata['context'], 'maxfiles' => 0, 'enable_filemanagement' => false];
        $mform->addElement('editor', 'prompt', get_string('prompt', 'mod_studynote'), ['rows' => 8], $options);
        $mform->setType('prompt', PARAM_RAW);
        $mform->addHelpButton('prompt', 'prompt', 'mod_studynote');
        $this->add_action_buttons();
    }

    /**
     * Checks the length.
     *
     * @param array $data
     * @param array $files
     * @return array Errors by field
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (\core_text::strlen($data['prompt']['text']) > \mod_studynote\local\notes::MAX_CONTENT) {
            $errors['prompt'] = get_string('error:toolong', 'mod_studynote');
        }
        return $errors;
    }
}
