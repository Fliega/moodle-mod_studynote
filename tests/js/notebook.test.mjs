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
 * The notebook in the browser: saving by itself, outages, two windows, flashcards, AI actions and the review page.
 *
 * @module     mod_studynote/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {load, modules, page, refusal, seen, server, settle, stub, template, text, type} from './kit/moodle.mjs';

const $ = (selector) => document.querySelector(selector);
const region = (name) => $(`[data-region="mod_studynote-${name}"]`);
const press = (name, place = document) => place.querySelector(`[data-studynote-action="${name}"]`).click();
const service = (name) => server.named(`mod_studynote_${name}`).map(({args}) => args);
const status = () => region('status').textContent;
const editor = () => $('#mod-studynote-text');
const write = (value) => type(editor(), value);
const asks = () => !window.dispatchEvent(new window.Event('beforeunload', {cancelable: true}));
const card = (id) => $(`[data-region="mod_studynote-card"][data-entryid="${id}"]`);

/** A note as the server returns it. */
const stored = (id, more = {}) => ({id, cmid: 4, sourcename: 'Raft &amp; Paxos', sourceplain: 'Raft & Paxos', sectionname: '', sourceurl: '', content: '<p>x</p>',
    rawcontent: 'x', contentformat: 1, quotedtext: '', quoteurl: '', timelabel: '', timeurl: '', isshared: false, isflashcard: false, version: `v${id}:00`, canedit: true,
    canshare: true, timemodified: '', feedback: '', feedbacktime: '', ...more});
/** A server that stores each new note under the next number. */
let last = 0;
const save = ({note}) => ({saved: true, note: stored(note.id || ++last, {rawcontent: note.content, quotedtext: note.quotedtext, isshared: note.isshared,
    isflashcard: note.isflashcard, version: `after ${note.content}:00`})});

/** Opens a page with the drawer, as somebody who left it open. */
const open = async({notes = [], ai = false} = {}) => {
    last = 10;
    page(`<div id="region-main"></div><div data-region="mod_studynote-root" data-studynoteid="1" data-contextid="5" data-userid="3" data-cmid="4"
        data-chapterid="0" data-pageurl="https://moodle.test/mod/page/view.php?id=4" data-source="Raft &amp; Paxos" data-writes="1">
        <div class="mod-studynote-drawer show"><span data-region="mod_studynote-source">Raft &amp; Paxos</span>
        ${template('composer', {canshare: true, cmid: 4, ai: ai && {summarise: true, cards: true}})}
        <p data-region="mod_studynote-status"></p><button data-studynote-action="new"></button><button data-studynote-action="study"></button></div></div>`);
    Object.assign(stubsOfMoodle('core/config'), {sesskey: 'key', userId: 3});
    stub('theme_boost/drawers', {eventTypes: {drawerShow: 'show', drawerShown: 'shown', drawerHide: 'hide', drawerHidden: 'hidden'},
        getDrawerInstanceForNode: () => ({isOpen: true, closeDrawer: () => undefined, openDrawer: () => undefined})});
    server.answers({
        'mod_studynote_get_notes': {prompt: '', notes},
        'core_get_fragment': {html: template('editor', {id: 'mod-studynote-text', format: 1}), javascript: ''},
        'mod_studynote_save_note': save,
    });
    (await load('drawer')).init();
    await settle();
};
/** Time passes until the notebook saves by itself. */
const wait = async(t, milliseconds = 800) => {
    t.mock.timers.tick(milliseconds);
    await settle();
};
const clock = (t) => t.mock.timers.enable({apis: ['setTimeout']});

test('all modules load', async() => {
    page();
    stub('theme_boost/drawers', {});
    await Promise.all(modules().map(load));
});

test('a note is saved by itself after a break, and always as the same note', async(t) => {
    await open();
    clock(t);
    write('p<0.05');
    await wait(t, 700);
    assert.equal(service('save_note').length, 0);
    write('p<0.05 & n>30');
    await wait(t);
    write('p<0.05 & n>30, again');
    await wait(t);
    assert.deepEqual(service('save_note').map(({note}) => [note.id, note.content, note.version]),
        [[0, 'p<0.05 & n>30', ''], [11, 'p<0.05 & n>30, again', 'after p<0.05 & n>30:00']]);
    assert.equal(status(), text('statussaved'));
    assert.equal(document.querySelectorAll('[data-region="mod_studynote-card"]').length, 1);
    assert.ok(!asks());
    assert.deepEqual(seen.pending, []);
});

for (const [state, message] of Object.entries({refused: 'statuserror', down: 'statuserror', garbage: 'statuserror', loggedout: 'error:session'})) {
    test(`text stays, and it is saved when the server is back: "${state}"`, async(t) => {
        await open();
        clock(t);
        server.state = state;
        write('Written without a connection');
        await wait(t);
        assert.equal(status(), text(message));
        assert.equal(editor().value, 'Written without a connection');
        assert.ok(asks());
        assert.deepEqual([seen.signin, seen.went, seen.pending], [[], [], []], 'Nobody is sent to the login page');
        server.state = 'ok';
        await wait(t, 10000);
        assert.equal(status(), text('statussaved'));
        assert.ok(!asks());
    });
}

test('after the end of the login a tab in the background is silent until the person comes back', async(t) => {
    await open();
    clock(t);
    const show = (state) => {
        document.visibilityState = state;
        document.dispatchEvent(new window.Event('visibilitychange'));
    };
    server.state = 'refused';
    show('hidden');
    write('In the background');
    await wait(t);
    await wait(t, 10000);
    assert.equal(service('save_note').length, 2, 'A lost connection is tried again');
    server.state = 'loggedout';
    await wait(t, 10000);
    const before = server.requests.length;
    await wait(t, 60000);
    assert.equal(server.requests.length, before);
    assert.deepEqual(seen.pending, []);
    server.state = 'ok';
    show('visible');
    await settle();
    assert.equal(status(), text('statussaved'));
});

test('a server that never answers does not stop the notebook', async(t) => {
    await open();
    clock(t);
    server.state = 'hanging';
    write('First');
    await wait(t);
    assert.equal(status(), text('statussaving'));
    await wait(t, 30000);
    assert.equal(status(), text('statuserror'));
    server.state = 'ok';
    await wait(t, 10000);
    assert.equal(status(), text('statussaved'));
});

test('a new note whose answer was lost is sent again as it was, then the rest follows', async(t) => {
    await open();
    clock(t);
    server.state = 'hanging';
    write('First');
    await wait(t);
    write('First and second');
    await wait(t);
    t.mock.timers.tick(29200);
    server.state = 'ok';
    await settle();
    await wait(t, 10000);
    assert.deepEqual(service('save_note').slice(1).map(({note}) => [note.id, note.content, note.again]),
        [[0, 'First', true], [11, 'First and second', false]]);
    assert.equal(status(), text('statussaved'));
});

test('a refusal is shown with its reason and not repeated until something changes', async(t) => {
    await open();
    clock(t);
    server.answers({'mod_studynote_save_note': () => {
        throw refusal('error:toolong', text('error:toolong'));
    }});
    write('Too long');
    await wait(t);
    assert.equal(status(), text('error:toolong'));
    await wait(t, 60000);
    assert.equal(service('save_note').length, 1);
    server.answers({'mod_studynote_save_note': save});
    write('Short');
    await wait(t);
    assert.equal(status(), text('statussaved'));
});

test('a note that was changed in another window is not overwritten', async(t) => {
    await open({notes: [stored(7, {rawcontent: 'Old', version: 'old:10', isshared: true})]});
    press('edit', card(7));
    await settle();
    clock(t);
    server.answers({
        'mod_studynote_save_note': ({note}) => ({saved: true, note: stored(8, {rawcontent: note.content, version: 'copy:00'})}),
        'mod_studynote_get_notes': {prompt: '', notes: [stored(8, {rawcontent: 'Mine'}), stored(7, {rawcontent: 'From the other window'})]},
    });
    write('Mine');
    await wait(t);
    assert.deepEqual([service('save_note')[0].note.id, service('save_note')[0].note.version], [7, 'old:10']);
    assert.equal(status(), text('statuscopied'));
    assert.equal(card(7).dataset.raw, 'From the other window');
    assert.ok($('#mod-studynote-private').checked, 'The copy is private');
    server.answers({'mod_studynote_save_note': save});
    write('Mine, longer');
    await wait(t);
    const {note} = service('save_note').at(-1);
    assert.deepEqual([note.id, note.version, note.isshared], [8, 'copy:00', false]);
});

test('a note that was taken back in another window is not shared again', async(t) => {
    await open({notes: [stored(7, {isshared: true, version: 'same:10'})]});
    press('edit', card(7));
    await settle();
    clock(t);
    server.answers({'mod_studynote_save_note': ({note}) => ({saved: true, note: stored(7, {rawcontent: note.content, isshared: false, version: 'new:00'})})});
    write('Longer');
    await wait(t);
    assert.ok($('#mod-studynote-private').checked);
    write('Longer still');
    await wait(t);
    assert.equal(service('save_note').at(-1).note.isshared, false);
});

test('the last words are sent when the page is closed, with the version they belong to', async() => {
    await open({notes: [stored(7, {version: 'known:00'})]});
    press('edit', card(7));
    await settle();
    write('Last words');
    assert.ok(!asks());
    await settle();
    assert.deepEqual([service('save_note')[0].note.content, service('save_note')[0].note.version], ['Last words', 'known:00']);
});

test('names and quotes are text', async() => {
    await open({notes: [stored(7, {quotedtext: '<img src=x onerror=alert(1)> A & B'})]});
    assert.equal(document.querySelectorAll('img').length, 0);
    assert.equal($('blockquote:not([data-region])').textContent, '<img src=x onerror=alert(1)> A & B');
    press('edit', card(7));
    await settle();
    assert.equal(region('quotetext').textContent, '<img src=x onerror=alert(1)> A & B');
});

test('a note is deleted after a question only', async() => {
    await open({notes: [stored(7)]});
    server.answers({'mod_studynote_delete_note': true});
    press('delete', card(7));
    await settle();
    seen.questions[0].answer(false);
    await settle();
    assert.equal(service('delete_note').length, 0);
    press('delete', card(7));
    await settle();
    seen.questions[1].answer(true);
    await settle();
    assert.deepEqual(service('delete_note'), [{studynoteid: 1, entryid: 7}]);
    assert.ok(!card(7));
});

test('studying goes on after an answer could not be stored', async() => {
    await open();
    server.answers({
        'mod_studynote_get_flashcards': [1, 2].map((id) => ({id, front: `Card ${id}`, sourcename: '', back: '', due: true})),
        'mod_studynote_review_flashcard': ({entryid}) => {
            if (entryid === 2) {
                throw refusal('invalidrecord', 'Deleted');
            }
            return {days: 1};
        },
    });
    press('study');
    await settle();
    const answer = async() => {
        $('[data-studynote-card="flip"]').click();
        $('[data-studynote-card="known"]').click();
        await settle();
    };
    server.state = 'refused';
    await answer();
    assert.equal(seen.alerts[0].message, text('error:connection'));
    assert.equal(region('front').textContent, 'Card 1', 'The same card again');
    server.state = 'ok';
    await answer();
    assert.equal(region('front').textContent, 'Card 2');
    await answer();
    assert.equal($('.mod-studynote-study p').textContent, text('cardsdone'), 'A deleted card ends the round and does not come back');
    assert.deepEqual(seen.pending, []);
});

test('practice cards are stored once each, also after a failure in between', async() => {
    await open({ai: true});
    const cards = ['One?', 'Two?', 'Three?'].map((question) => ({question, answer: 'p<0.05'}));
    server.answers({'mod_studynote_run_ai_action': {text: '', html: '', cards}, 'core_ai_get_policy_status': {status: true}});
    $('[data-studynote-ai="cards"]').click();
    await settle();
    let count = 0;
    server.answers({'mod_studynote_save_note': (args) => {
        if (++count === 2) {
            throw new TypeError('Failed to fetch');
        }
        return save(args);
    }});
    $('[data-studynote-ai="savecards"]').click();
    await settle();
    assert.equal(seen.alerts[0].message, text('error:connection'));
    $('[data-studynote-ai="savecards"]').click();
    await settle();
    assert.deepEqual(service('save_note').map(({note}) => [note.quotedtext, note.again]),
        [['One?', false], ['Two?', false], ['Two?', true], ['Three?', false]]);
    assert.match(service('save_note')[0].note.content, /p&lt;0\.05/);
});

test('an AI model has more time than other requests', async(t) => {
    await open({ai: true});
    server.answers({'core_ai_get_policy_status': () => {
        server.state = 'hanging';
        return {status: true};
    }});
    clock(t);
    $('[data-studynote-ai="summarise"]').click();
    await settle();
    await wait(t, 60000);
    assert.equal(region('aistatus').textContent, text('aiworking'));
    await wait(t, 120000);
    assert.equal(seen.alerts[0].message, text('error:timeout'));
    assert.ok(!$('[data-studynote-ai="summarise"]').disabled);
});

test('nothing is sent to a model before the policy is accepted', async() => {
    await open({ai: true});
    seen.policy = false;
    server.answers({'core_ai_get_policy_status': {status: false}});
    $('[data-studynote-ai="summarise"]').click();
    await settle();
    seen.modals.at(-1).hide();
    await settle();
    assert.equal(service('run_ai_action').length, 0);
});

test('the page of the notebook follows changes, several of them with one request', async(t) => {
    page('<div data-region="mod_studynote-page" data-contextid="5" data-page="2"><div data-region="mod_studynote-list">Old</div></div>');
    server.answers({'core_get_fragment': {html: '<p>New</p>', javascript: ''}});
    (await load('notebook')).init();
    clock(t);
    for (let i = 0; i < 3; i++) {
        document.dispatchEvent(new window.Event('mod_studynote:changed'));
    }
    await wait(t, 300);
    assert.equal(region('list').textContent, 'New');
    assert.equal(server.named('core_get_fragment').length, 1);
    assert.deepEqual(seen.pending, []);
    server.state = 'loggedout';
    document.dispatchEvent(new window.Event('mod_studynote:changed'));
    await wait(t, 300);
    assert.equal(region('list').textContent, 'New');
    assert.deepEqual([seen.alerts[0].message, seen.signin], [text('error:session'), []]);
});

/** Opens the review page with one learner and one note. */
const review = async() => {
    page(template('grading_hub', {studynoteid: 1, userid: 9, learners: [], sections: [], statuses: [], total: 1, people: [{userid: 5,
        fullname: 'Ann <b>Lee</b>', picture: '', graded: true, points: {value: '', max: 100}, notes: [{...stored(7, {canedit: false}), comment: '', hasai: true}]}]}));
    Object.assign(stubsOfMoodle('core/config'), {sesskey: 'key', userId: 9});
    (await load('review')).init();
    await settle();
};
const reviewed = (name) => $(`[data-studynote-review="${name}"]`);
const answered = (name) => reviewed(name).parentElement.querySelector('[data-region="mod_studynote-reviewstatus"]').textContent;

test('a grade is stored as typed in any language, once for a double click', async() => {
    await review();
    assert.equal(document.querySelectorAll('b').length, 0, 'The name is text');
    server.answers({'mod_studynote_save_grade': true});
    for (const [value, grade] of [['77,5', 77.5], [' 1e1 ', 10], ['', null]]) {
        region('grade').value = value;
        reviewed('grade').click();
        reviewed('grade').click();
        await settle();
        assert.deepEqual(service('save_grade').at(-1), {studynoteid: 1, userid: 5, grade});
    }
    assert.equal(service('save_grade').length, 3);
    region('grade').value = 'abc';
    reviewed('grade').click();
    await settle();
    assert.equal(answered('grade'), text('error:invalidgrade'));
    assert.equal(service('save_grade').length, 3);
});

test('a comment stays in its field when it cannot be stored', async() => {
    await review();
    region('comment').value = 'n<30 is right';
    for (const [state, key] of [['refused', 'error:connection'], ['loggedout', 'error:session']]) {
        server.state = state;
        reviewed('feedback').click();
        await settle();
        assert.equal(answered('feedback'), text(key));
        assert.equal(region('comment').value, 'n<30 is right');
    }
    assert.deepEqual([seen.signin, seen.exceptions], [[], []]);
    server.state = 'ok';
    server.answers({'mod_studynote_save_feedback': true});
    reviewed('feedback').click();
    await settle();
    assert.equal(answered('feedback'), text('feedbacksaved'));
});
