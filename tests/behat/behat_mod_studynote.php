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

// No MOODLE_INTERNAL check here: this file is loaded by Behat before Moodle.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;

/**
 * Steps for the study notebook.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_studynote extends behat_base {
    /**
     * Parts of the pages of the plugin.
     *
     * @return behat_component_named_selector[]
     */
    public static function get_partial_named_selectors(): array {
        return [
            new behat_component_named_selector('Region', ["//*[@data-region = concat('mod_studynote-', %locator%)]"]),
        ];
    }

    /**
     * Opens the drawer and waits for the editor.
     *
     * @Given /^I open the study notebook$/
     */
    public function i_open_the_study_notebook(): void {
        $this->execute('behat_general::i_click_on', ['.mod-studynote-toggle', 'css_element']);
        $this->execute('behat_general::wait_until_the_page_is_ready');
    }

    /**
     * Checks that the open notebook, the course index and its button leave the text of the page free.
     *
     * @Then /^the text of the page should be free$/
     */
    public function the_text_should_be_free(): void {
        $places = [];
        try {
            $this->spin(function () use (&$places) {
                $places = $this->evaluate_script("(function() {
                    var place = function(element) {
                        var box = element ? element.getBoundingClientRect() : {left: 0, right: 0};
                        return [Math.round(box.left), Math.round(box.right)];
                    };
                    var index = document.querySelector('.drawer-left.show')
                        || document.querySelector('.drawer-left-toggle .btn');
                    return {
                        index: place(index),
                        text: place(document.querySelector('#region-main [role=main]')),
                        notebook: place(document.querySelector('.mod-studynote-drawer.show'))
                    };
                })()");
                return $places['index'][1] > 0
                    && $places['index'][1] <= $places['text'][0]
                    && $places['text'][1] <= $places['notebook'][0];
            }, false, behat_base::get_timeout());
        } catch (\Exception $e) {
            throw new ExpectationException('Something covers the text: ' . json_encode($places), $this->getSession());
        }
    }

    /**
     * Checks that the button of the notebook lies behind an open drawer or its shade.
     *
     * @Then /^the button of the notebook should be covered$/
     */
    public function the_button_should_be_covered(): void {
        $this->spin(
            fn() => $this->evaluate_script("(function() {
                var button = document.querySelector('.mod-studynote-toggle');
                var box = button.getBoundingClientRect();
                return box.width > 0
                    && !button.contains(document.elementFromPoint((box.left + box.right) / 2, (box.top + box.bottom) / 2));
            })()"),
            false,
            behat_base::get_timeout(),
            new ExpectationException('The button of the notebook lies on the open drawer', $this->getSession()),
        );
    }

    /**
     * Selects words in the content of the page, as with a mouse.
     *
     * @When /^I select the words "(?P<words>(?:[^"]|\\")*)" on the page$/
     * @param string $words Words inside of one paragraph
     */
    public function i_select_the_words(string $words): void {
        $words = json_encode($words);
        $found = $this->evaluate_script("(function() {
            var walker = document.createTreeWalker(document.querySelector('#region-main'), NodeFilter.SHOW_TEXT);
            while (walker.nextNode()) {
                var start = walker.currentNode.data.indexOf({$words});
                if (start >= 0) {
                    walker.currentNode.parentElement.scrollIntoView({block: 'center'});
                    var range = document.createRange();
                    range.setStart(walker.currentNode, start);
                    range.setEnd(walker.currentNode, start + {$words}.length);
                    document.getSelection().removeAllRanges();
                    document.getSelection().addRange(range);
                    return true;
                }
            }
            return false;
        })()");
        if (!$found) {
            throw new ExpectationException('The words are not on the page', $this->getSession());
        }
    }

    /**
     * Shows two bars at selected text a moment later, as other plugins do: one above, one below that starts right of the middle.
     *
     * @Given /^another plugin shows bars above and below selected text$/
     */
    public function another_plugin_shows_bars(): void {
        $this->execute_script("(function() {
            var bars = [0, 1].map(function() {
                var bar = document.createElement('div');
                bar.style.cssText = 'position: fixed; z-index: 1040; width: 300px; height: 40px; background: #ccc; display: none';
                document.body.append(bar);
                return bar;
            });
            var show = function() {
                var selection = document.getSelection();
                bars.forEach(function(bar, i) {
                    bar.style.display = selection.isCollapsed ? 'none' : 'block';
                    if (!selection.isCollapsed) {
                        var box = selection.getRangeAt(0).getBoundingClientRect();
                        var middle = (box.left + box.right) / 2;
                        bar.style.left = (i ? middle + 20 : middle - 150) + 'px';
                        bar.style.top = (i ? box.bottom + 2 : box.top - 42) + 'px';
                    }
                });
            };
            var timer = 0;
            document.addEventListener('selectionchange', function() {
                if (!timer) {
                    // The next step waits for the bars.
                    M.util.js_pending('mod_studynote/bars');
                }
                clearTimeout(timer);
                timer = setTimeout(function() {
                    show();
                    timer = 0;
                    M.util.js_complete('mod_studynote/bars');
                }, 300);
            });
        })()");
    }

    /**
     * Checks that nothing lies on the button that saves a quote, also not on its ends.
     *
     * @Then /^the button for quotes should be free$/
     */
    public function the_button_for_quotes_should_be_free(): void {
        $this->spin(
            fn() => $this->evaluate_script("(function() {
                var button = document.querySelector('.mod-studynote-pillbutton');
                var box = button.getBoundingClientRect();
                return box.width > 0 && [box.left + 5, (box.left + box.right) / 2, box.right - 5].every(function(x) {
                    return [box.top + 5, box.bottom - 5].every(function(y) {
                        return button.contains(document.elementFromPoint(x, y));
                    });
                });
            })()"),
            false,
            behat_base::get_timeout(),
            new ExpectationException('Something lies on the button for quotes', $this->getSession()),
        );
    }

    /**
     * Adds a silent recording to the page. A file in the repository would be too large for its use.
     *
     * @Given /^the page has a recording of "(?P<length>\d+)" seconds at second "(?P<position>\d+)"$/
     * @param string $length
     * @param string $position
     */
    public function the_page_has_a_recording(string $length, string $position): void {
        $this->execute_script("(function() {
            var rate = 8000, size = {$length} * rate, data = new DataView(new ArrayBuffer(44 + size));
            var text = function(at, value) {
                value.split('').forEach(function(c, i) {
                    data.setUint8(at + i, c.charCodeAt(0));
                });
            };
            text(0, 'RIFF'); data.setUint32(4, 36 + size, true); text(8, 'WAVEfmt ');
            data.setUint32(16, 16, true); data.setUint16(20, 1, true); data.setUint16(22, 1, true);
            data.setUint32(24, rate, true); data.setUint32(28, rate, true); data.setUint16(32, 1, true);
            data.setUint16(34, 8, true); text(36, 'data'); data.setUint32(40, size, true);
            new Uint8Array(data.buffer).fill(128, 44);
            var audio = document.createElement('audio');
            audio.id = 'recording';
            audio.controls = true;
            audio.addEventListener('loadedmetadata', function() {
                audio.currentTime = {$position};
            });
            audio.src = URL.createObjectURL(new Blob([data.buffer], {type: 'audio/wav'}));
            document.querySelector('#region-main [role=main]').append(audio);
        })()");
        $this->the_recording_should_be_at($position);
    }

    /**
     * Checks the position of the recording.
     *
     * @Then /^the recording should be at second "(?P<position>\d+)"$/
     * @param string $position
     */
    public function the_recording_should_be_at(string $position): void {
        $this->spin(
            function () use ($position) {
                $time = $this->evaluate_script("document.getElementById('recording').currentTime");
                return (int) round((float) $time) === (int) $position;
            },
            false,
            behat_base::get_timeout(),
            new ExpectationException('The recording is at another position', $this->getSession()),
        );
    }

    /**
     * Moves the recording.
     *
     * @When /^I move the recording to second "(?P<position>\d+)"$/
     * @param string $position
     */
    public function i_move_the_recording(string $position): void {
        $this->execute_script("document.getElementById('recording').currentTime = {$position}");
        $this->the_recording_should_be_at($position);
    }

    /**
     * Lets every request of the page fail from now on.
     *
     * @Given /^the page cannot reach the site$/
     */
    public function the_page_cannot_reach_the_site(): void {
        // Moodle 4.5 asks with XMLHttpRequest, later versions with fetch.
        $this->execute_script("(function() {
            var open = XMLHttpRequest.prototype.open;
            window.fetch = function() {
                return Promise.reject(new TypeError('Failed to fetch'));
            };
            XMLHttpRequest.prototype.open = function(method) {
                return open.call(this, method, 'data:,');
            };
        })()");
    }

    /**
     * Checks that the browser would ask before it leaves the page. Moodle ends its requests with this event, so this is the
     * last step on a page.
     *
     * @Then /^the browser should ask before the page is left$/
     */
    public function the_browser_should_ask(): void {
        $asks = $this->evaluate_script("(function() {
            var event = new Event('beforeunload', {cancelable: true});
            window.dispatchEvent(event);
            return event.defaultPrevented;
        })()");
        if (!$asks) {
            throw new ExpectationException('The page would be left without a question', $this->getSession());
        }
    }
}
