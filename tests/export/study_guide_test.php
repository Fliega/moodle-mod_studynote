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

namespace mod_studynote\export;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/studynote/tests/studynote_testcase.php');

/**
 * Tests for the study guide.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_studynote\export\study_guide
 * @covers     \mod_studynote\export\pdf_compiler
 * @covers     \mod_studynote\export\text_compiler
 * @covers     \mod_studynote\export\safe_html
 */
final class study_guide_test extends \mod_studynote\studynote_testcase {
    /**
     * Markdown and plain text hold the own notes only.
     */
    public function test_text(): void {
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->note($other, ['content' => 'foreign', 'isshared' => 1]);
        $this->note($this->learner, [
            'content' => '<p>A <strong>leader</strong> sends:</p><ul><li>heartbeats<ul><li>often</li></ul></li><li>logs</li></ul>',
            'quotedtext' => "First line\nSecond line",
            'mediatimestamp' => 252,
            'feedback' => 'Good & short',
        ]);
        $this->note($this->learner, ['content' => 'General note', 'cmid' => 0]);
        $this->setUser($this->learner);
        $guide = study_guide::of_current_user($this->notebook(), true);
        $text = (new text_compiler($guide, true))->compile();
        $this->assertStringNotContainsString('foreign', $text);
        $this->assertStringContainsString("- heartbeats\n    - often\n- logs", $text);
        $this->assertStringContainsString("> First line\n> Second line", $text);
        $this->assertStringContainsString('A **leader** sends:', $text);
        $this->assertStringContainsString('#studynote-t=252)', $text);
        $this->assertStringContainsString('### [Raft & Paxos](', $text);
        $this->assertStringContainsString('Good & short', $text);
        // The notes on the course itself come first.
        $this->assertLessThan(strpos($text, 'Raft'), strpos($text, 'General note'));

        $guide = study_guide::of_current_user($this->notebook(), false);
        $text = (new text_compiler($guide, false))->compile();
        $this->assertStringNotContainsString('Good & short', $text);
        $this->assertStringNotContainsString('**', $text);
        $this->assertStringContainsString('General note', $text);
    }

    /**
     * The PDF is made from difficult texts without notices, and also from none.
     */
    public function test_pdf(): void {
        $this->setUser($this->learner);
        $empty = (new pdf_compiler(study_guide::of_current_user($this->notebook(), true)))->compile();
        $this->assertStringStartsWith('%PDF', $empty);
        $this->note($this->learner, [
            'content' => '<h2>Größe</h2><p>Ελληνικά, кириллица, n&lt;30 <img src="http://192.0.2.1/x.png" alt="x"></p>'
                . '<table><tr><td>1</td><td>2</td></tr></table><pre>a  b</pre><iframe src="https://a.test"></iframe>',
            'quotedtext' => '<b>quote</b>',
            'mediatimestamp' => 5,
            'feedback' => 'Feedback <i>x</i>',
        ]);
        $full = (new pdf_compiler(study_guide::of_current_user($this->notebook(), true)))->compile();
        $this->assertStringStartsWith('%PDF', $full);
        $this->assertGreaterThan(strlen($empty), strlen($full));
    }

    /**
     * Texts get a font that has their letters, and the font of the site comes first.
     */
    public function test_pdf_font(): void {
        global $CFG;
        $this->setUser($this->learner);
        $this->note($this->learner, ['content' => '<p>Größe, Ελληνικά, שלום</p><pre>code</pre>']);
        $has = function (string $font): bool {
            return str_contains((new pdf_compiler(study_guide::of_current_user($this->notebook(), true)))->compile(), $font);
        };
        $this->assertTrue($has('FreeSans'));
        $this->assertTrue($has('Courier'));
        $CFG->pdfexportfont = 'kozminproregular';
        $this->assertTrue($has('KozMinPro'));
        unset($CFG->pdfexportfont);

        // Chinese characters and emojis beside Arabic letters gave a PHP warning.
        $this->note($this->learner, ['content' => "<p>\u{0645}\u{0631}\u{062D}\u{0628}\u{0627} \u{7D30} \u{1F600}</p>"]);
        $this->assertFalse($has('FreeSans'));
    }

    /**
     * Only harmless elements reach the PDF library.
     *
     * @dataProvider reduce_provider
     * @param string $html
     * @param string $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('reduce_provider')]
    public function test_reduce(string $html, string $expected): void {
        $this->assertSame($expected, safe_html::reduce($html));
    }

    /**
     * HTML before and after.
     *
     * @return array
     */
    public static function reduce_provider(): array {
        return [
            'image' => ['<p>a<img src="http://x.test/a.png">b</p>', '<p>ab</p>'],
            'attributes' => ['<p style="background:url(x)" class="y">a</p>', '<p>a</p>'],
            'script' => ['<script>1</script><style>2</style>3', '3'],
            'library command' => ['<tcpdf method="Output" params="x">a</tcpdf>', 'a'],
            'link' => ['<a href="https://a.test/?b=1&amp;c=2">x</a>', '<a href="https://a.test/?b=1&amp;c=2">x</a>'],
            'bad link' => ['<a href="javascript:x">x</a>', 'x'],
            'text' => ['1 &lt; 2 &amp; ä', '1 &lt; 2 &amp; ä'],
            'span' => ['<div><span>a</span></div>', '<p>a</p>'],
            'nothing' => ['', ''],
        ];
    }
}
