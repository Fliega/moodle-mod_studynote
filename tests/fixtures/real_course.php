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
 * Fills a new course with learners, pages and notes, for the real test in docs/TEST_PLAN.md.
 *
 * Only for test sites: it runs with developer debugging alone. Example:
 * php mod/studynote/tests/fixtures/real_course.php --learners=300 --password=...
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');

[$options] = cli_get_params(['learners' => 300, 'password' => '', 'help' => false], ['h' => 'help']);
if ($options['help']) {
    cli_writeln('Options: --learners=N (default 300), --password=TEXT for all new accounts (default: random).');
    exit(0);
}
if (!$CFG->debugdeveloper) {
    cli_error('This script creates accounts and works only on a site with developer debugging.');
}

$count = max(6, min(2000, (int) $options['learners']));
$password = $options['password'] !== '' ? $options['password'] : generate_password(20);
$start = microtime(true);
\core\session\manager::set_user(get_admin());
$generator = new testing_data_generator();

$run = 1;
while ($DB->record_exists('course', ['shortname' => "NOTES{$run}"])) {
    $run++;
}
$course = $generator->create_course([
    'shortname' => "NOTES{$run}",
    'fullname' => 'Biology A & B',
    'numsections' => 3,
    'enablecompletion' => 1,
    'groupmode' => SEPARATEGROUPS,
]);
$groups = [];
for ($i = 1; $i <= 6; $i++) {
    $groups[$i] = $generator->create_group(['courseid' => $course->id, 'name' => "Lab {$i}"])->id;
}

$pages = [];
foreach (['Osmosis', 'Diffusion & pressure', 'Is p<0.05 enough?', 'Größe der 細胞', 'Membranes', 'Summary'] as $i => $name) {
    $pages[] = (int) $generator->create_module('page', [
        'course' => $course->id,
        'section' => intdiv($i, 2) + 1,
        'name' => $name,
        'content' => '<p>Water moves through the membrane until both sides are equal.</p>',
    ])->cmid;
}
$hidden = $generator->create_module('page', ['course' => $course->id, 'section' => 3, 'name' => 'Hidden solution', 'visible' => 0]);
$activity = $generator->create_module('studynote', [
    'course' => $course->id,
    'section' => 0,
    'name' => 'Lab notebook',
    'grade' => 100,
    'groupmode' => SEPARATEGROUPS,
    'completion' => COMPLETION_TRACKING_AUTOMATIC,
    'completionnotes' => 3,
    'completionshared' => 1,
]);

$create = function (
    string $name,
    string $first,
    string $last,
    string $role,
    array $groupids
) use (
    $generator,
    $course,
    $password,
    $run
): \stdClass {
    $user = $generator->create_user([
        'username' => "notes{$run}{$name}",
        'firstname' => $first,
        'lastname' => $last,
        'email' => "notes{$run}{$name}@example.com",
        'password' => $password,
    ]);
    $generator->enrol_user($user->id, $course->id, $role);
    foreach ($groupids as $groupid) {
        $generator->create_group_member(['groupid' => $groupid, 'userid' => $user->id]);
    }
    return $user;
};
$create('teacher', 'Tara', 'Teacher', 'editingteacher', []);
$create('tutor', 'Tom', 'Tutor', 'teacher', [$groups[1]]);
$create('nogroup', 'Nora', 'Tutor', 'teacher', []);

$texts = [
    '<p>Diffusion is significant with p&lt;0.05, see A &amp; B. Größe, naïve, 細胞.</p>',
    '<h3>Steps</h3><ol><li>Fill the tube</li><li>Wait <strong>ten</strong> minutes</li></ol>',
    '<table><tbody><tr><td>Salt</td><td>3 g</td></tr></tbody></table>',
    '<p>' . str_repeat('Membranes keep the inside apart from the outside. ', 60) . '</p>',
    '<p>مرحبا بالعالم, Ελληνικά, Кириллица 😀</p>',
];
$notebook = \mod_studynote\local\notebook::from_id((int) $activity->id);
$notes = 0;
for ($i = 1; $i <= $count; $i++) {
    $last = $i % 50 ? sprintf('Learner %03d', $i) : "O'Neil & Sons";
    $user = $create((string) $i, "Lea{$i}", $last, 'student', [$groups[($i - 1) % 6 + 1]]);
    \core\session\manager::set_user($user);
    // The fifth learner has a long notebook.
    $own = $i === 5 ? 400 : 5;
    for ($k = 0; $k < $own; $k++) {
        \mod_studynote\local\notes::save($notebook, (object) [
            'id' => 0,
            'cmid' => $k % 5 === 4 ? 0 : $pages[($i + $k) % count($pages)],
            'chapterid' => 0,
            'content' => $texts[($i + $k) % count($texts)],
            'contentformat' => FORMAT_HTML,
            'quotedtext' => $k % 2 ? 'Both sides are "equal" & stable; p<0.05' : '',
            'mediatimestamp' => null,
            'isshared' => $k < 2,
            'isflashcard' => $k % 2,
        ]);
        $notes++;
    }
    \core\session\manager::set_user(get_admin());
}

cli_writeln("Course NOTES{$run}: {$CFG->wwwroot}/course/view.php?id={$course->id}");
cli_writeln("Notebook: {$CFG->wwwroot}/mod/studynote/view.php?id={$activity->cmid}, hidden page: {$hidden->cmid}");
cli_writeln("Accounts: notes{$run}teacher, notes{$run}tutor (Lab 1), notes{$run}nogroup, notes{$run}1 to notes{$run}{$count}");
cli_writeln("{$count} learners, {$notes} notes, " . round(microtime(true) - $start, 1) . ' seconds');
