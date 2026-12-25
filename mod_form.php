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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');

/**
 * Settings of the study notebook.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_studynote_mod_form extends \moodleform_mod {
    /** @var string[] Conditions for completion */
    private const RULES = ['completionnotes', 'completionshared'];

    /**
     * Fields of the form.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $mform->addElement('header', 'general', get_string('general', 'form'));

        $mform->addElement('text', 'name', get_string('name'), ['size' => 64]);
        $mform->setType('name', PARAM_TEXT);
        $mform->setDefault('name', get_string('defaultname', 'mod_studynote'));
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $this->standard_intro_elements();
        $this->standard_grading_coursemodule_elements();
        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    /**
     * Adds the conditions for completion.
     *
     * @return string[] Names of the fields
     */
    public function add_completion_rules(): array {
        $mform = $this->_form;
        $suffix = $this->get_suffix();
        $groups = [];
        foreach (self::RULES as $rule) {
            $label = get_string($rule, 'mod_studynote');
            $fields = [
                $mform->createElement('checkbox', "{$rule}enabled{$suffix}", '', $label),
                $mform->createElement('text', $rule . $suffix, $label, ['size' => 3]),
            ];
            $mform->setType($rule . $suffix, PARAM_INT);
            $mform->addGroup($fields, "{$rule}group{$suffix}", '', ' ', false);
            $mform->hideIf($rule . $suffix, "{$rule}enabled{$suffix}", 'notchecked');
            $groups[] = "{$rule}group{$suffix}";
        }
        return $groups;
    }

    /**
     * Whether a condition is chosen.
     *
     * @param array $data
     * @return bool
     */
    public function completion_rule_enabled($data): bool {
        $suffix = $this->get_suffix();
        foreach (self::RULES as $rule) {
            if (!empty($data["{$rule}enabled{$suffix}"]) && (int) $data[$rule . $suffix] > 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Fills the check boxes of the conditions.
     *
     * @param array $defaultvalues
     */
    public function data_preprocessing(&$defaultvalues): void {
        parent::data_preprocessing($defaultvalues);
        $suffix = $this->get_suffix();
        foreach (self::RULES as $rule) {
            $number = (int) ($defaultvalues[$rule . $suffix] ?? 0);
            $defaultvalues["{$rule}enabled{$suffix}"] = $number > 0 ? 1 : 0;
            $defaultvalues[$rule . $suffix] = max(1, $number);
        }
    }

    /**
     * Stores 0 for conditions that are not chosen.
     *
     * @param \stdClass $data
     */
    public function data_postprocessing($data): void {
        parent::data_postprocessing($data);
        if (empty($data->completionunlocked)) {
            return;
        }
        $suffix = $this->get_suffix();
        $automatic = (int) ($data->{'completion' . $suffix} ?? 0) === COMPLETION_TRACKING_AUTOMATIC;
        foreach (self::RULES as $rule) {
            if (!$automatic || empty($data->{"{$rule}enabled{$suffix}"})) {
                $data->{$rule . $suffix} = 0;
            }
        }
    }
}
