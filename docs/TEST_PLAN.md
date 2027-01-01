# Test plan

Tester: ______  Date: ______  Plugin version: ______  Moodle: ______  PHP: ______  Database: ______  Browser: ______

Copy this file before you tick anything. The numbers of the cases stay the same; new cases get new numbers.

## Setup

- A test site with Moodle 4.5 to 5.3 on PostgreSQL or MariaDB, with cron running. Never use a production site: the script
  below creates accounts.
- *Site administration > Development > Debugging*: level DEVELOPER, messages displayed.
- Chrome or Firefox, and a phone or a window that is 390 pixels wide.

```bash
php mod/studynote/tests/fixtures/real_course.php --learners=300 --password='choose one'
```

In Moodle 5.1 and later the path starts with `public/`. The script prints the addresses and names. With `--learners=6` it
takes a few seconds and is enough for everything except the real test. The script is only in the repository, not in the ZIP
file of a release.

## Test data

`N` stands for the number of the course, for example `notes1teacher` in the course NOTES1.

| What | Details |
|---|---|
| Course | "Biology A & B", 3 sections, separate groups Lab 1 to Lab 6 |
| Pages | Osmosis, Diffusion & pressure, Is p<0.05 enough?, Größe der 細胞, Membranes, Summary; one hidden page "Hidden solution" |
| Notebook | "Lab notebook", 100 points, done after 3 notes and 1 shared note |
| `notesNteacher` | Teacher who edits |
| `notesNtutor` | Teacher who does not edit, member of Lab 1 |
| `notesNnogroup` | Teacher who does not edit, in no group |
| `notesN1`, `notesN7`, `notesN13` ... | Learners of Lab 1 |
| `notesN2`, `notesN8` ... | Learners of Lab 2 |
| `notesN5` | Learner with 400 notes, 2 of them shared; everybody else has 5 notes, 2 of them shared |

The notes hold a table, a list, a text of 3,000 characters, quotes with `p<0.05` and `&`, and one line in Arabic, Greek and
Cyrillic letters with an emoji.

## Automatic tests

From the folder of Moodle:

| What | Command | Passed when |
|---|---|---|
| Unit tests | `vendor/bin/phpunit --testsuite mod_studynote_testsuite` | OK, no failures |
| One unit test | `vendor/bin/phpunit --filter test_pdf_font mod/studynote/tests/export/study_guide_test.php` | OK |
| Browser | `php admin/tool/behat/cli/run.php --tags=@mod_studynote` | all scenarios passed |
| One scenario | add `--name="Text that could not be stored"` | 1 scenario passed |
| JavaScript | `node --test 'tests/js/*.test.mjs'` in the folder of the plugin, Node 22.15 or newer | `fail 0` |
| Code style and build | `npx grunt amd stylelint gherkinlint` in the folder of the plugin | no errors, `amd/build` unchanged |

## Short round

About 15 minutes with a course of 6 learners.

- [ ] TP-01 As `notesN1`, open the page "Osmosis" and the drawer at the right edge. Type "First words". The status changes to
  *Saved and synced*, and the note is in the list below the editor.
- [ ] TP-02 Load the page again. The note is still there.
- [ ] TP-03 Select a sentence of the page and choose *Save quote to notebook*. The quote is above the editor.
- [ ] TP-04 Share the note. As `notesNteacher`, open the notebook: the note is listed under the name of the learner.
- [ ] TP-05 Write feedback "Good & p<0.05" and the grade 77.5. As `notesN1`, both are shown as typed.
- [ ] TP-06 As `notesNtutor`, only learners of Lab 1 are listed. As `notesNnogroup`, nobody is.
- [ ] TP-07 As `notesN1`, choose *Export study guide (PDF)*. The file opens and shows the Arabic line.
- [ ] TP-08 Choose *Study flashcards*, turn a card and answer. The next card follows.
- [ ] TP-09 As `notesNteacher`, open "Osmosis", choose *Add prompt* in the drawer and write "What surprised you?". `notesN1`
  sees it above the editor.
- [ ] TP-10 Open the address of the notebook of `notesN1` without a login. Moodle asks for one.
- [ ] TP-11 Open the notebook at 390 pixels as teacher and as learner. Nothing is wider than the window.
- [ ] TP-12 The console of the browser is empty, and no page shows a PHP notice.

## Learner

- [ ] TP-20 Type, wait a second, type again. There is one note, not two. (Browser test)
- [ ] TP-21 Click *Add new note* three times fast. No empty notes are stored.
- [ ] TP-22 A note with 100,000 characters is stored, one with 100,001 is refused with a message, and the text stays in the
  editor.
- [ ] TP-23 Paste `<script>alert(1)</script><img src=x onerror=alert(2)>` in the source view of the editor. The stored note has
  neither the script nor the handler.
- [ ] TP-24 In a book, take a note on the second chapter. The link of the note opens this chapter. (Unit test)
- [ ] TP-25 On a page with an uploaded video, set a time stamp at 0:42. A click on it goes back to 0:42. (Browser test)
- [ ] TP-26 Take a shared note back. It disappears from the review page at once; the learner still sees the feedback.
- [ ] TP-27 Answer a flashcard with *I knew it*. It is due tomorrow, then after 3, 7, 16 and 35 days. A wrong answer brings it
  back at once. (Unit test)
- [ ] TP-28 Write a third note and share one. The notebook is marked as done. Delete two notes: it is not done any more.
- [ ] TP-29 Export as Markdown and as plain text. Notes are in the order of the course, `<` and `&` are not doubled.
- [ ] TP-30 Export as PDF: Arabic letters are joined and run from right to left, an emoji is an empty box, the table has lines.
  Chinese letters are boxes unless the site sets a font with `$CFG->pdfexportfont`.
- [ ] TP-31 With another plugin that shows buttons above selected text (for example ReadAssist), the button for quotes is below
  the text and can be clicked.
- [ ] TP-32 The same with a wide bar below the text that covers only one end of the button. The button moves further down until
  nothing lies on it. (Browser test)
- [ ] TP-33 At 390 pixels, open the course index. The button of the notebook is behind it, and every entry can be tapped. Close the
  index and open the notebook. (Browser test)
- [ ] TP-34 Moodle 4.5 at 390 and 768 pixels: open the notebook, write "Turgor", share the note and close the notebook with its
  cross. The page behind is dark, the notebook is not. The words "Who can read this note" are not on the page.
  (Browser test)

## Teacher

- [ ] TP-40 Filter by learner, section and state. *Waiting for feedback* gets shorter with each comment.
- [ ] TP-41 The grades `101`, `-1` and `abc` are refused. `77,5` in a German account and `1e1` are stored as 77.5 and 10. An empty
  field removes the grade.
- [ ] TP-42 The grade is in the gradebook of the course.
- [ ] TP-43 Two teachers save a grade and a comment for the same learner at the same moment. Both answers are fine and one
  grade and one comment are stored.
- [ ] TP-44 In the drawer on "Osmosis" a teacher sees the number of waiting notes, no notes of learners.
- [ ] TP-45 Prompts can be written and removed on the page *Reflection prompts*. A tutor cannot open this page.
- [ ] TP-46 Choose Lab 2 in the group menu. Only its learners are listed, also after a filter.

## Refused access

Use the console of the browser for services, for example:

```js
require(['core/ajax'], a => a.call([{methodname: 'mod_studynote_delete_note',
    args: {studynoteid: 1, entryid: 2}}])[0].then(console.log, console.log));
```

- [ ] TP-50 `notesN2` cannot read, change, share, review or delete a note of `notesN1`, neither by page nor by service.
- [ ] TP-51 A teacher cannot comment on a private note, even with its number.
- [ ] TP-52 `notesNtutor` can comment and grade in Lab 1 and is refused for Lab 2.
- [ ] TP-53 Somebody who is not in the course gets neither the notebook nor an export.
- [ ] TP-54 A learner whose enrolment is suspended or has ended cannot write.
- [ ] TP-55 A request for the hidden page "Hidden solution" does not give away its name. The note becomes a general note.
- [ ] TP-56 A request with a wrong session key is refused.

## Failures

- [ ] TP-60 Open the drawer, switch the network off (developer tools, *Offline*) and type. The status says that the note is not
  saved. Leaving the page asks first. (Browser test)
- [ ] TP-61 Switch the network on and wait. The text is saved without another key, and leaving does not ask.
- [ ] TP-62 Log out in a second tab and type in the first. The status says that you are no longer logged in, and the text stays. Log in
  again in the second tab and go back: the note is saved within 10 seconds. (Browser test)
- [ ] TP-63 Type and close the tab within a second. The text is there on the next visit. (Browser test)
- [ ] TP-64 Hide the notebook, or hide its section: the drawer is gone for learners.
- [ ] TP-65 Delete the page "Osmosis". Its notes stay under the old name.
- [ ] TP-66 Empty course: the notebook and the review page say that there are no notes.

- [ ] TP-67 The same as TP-62, but `notesN2` logs in in the second tab. Nothing is stored in the notebook of `notesN2`.
- [ ] TP-68 After logging out, leave the second tab on the login page for a minute, then log in. The new login holds, and the first tab
  has sent nothing in the meantime. (JavaScript test)
- [ ] TP-69 Hold the web server so that it does not answer, type "Turgor" and wait 30 seconds. The status says that the note is not
  saved. Release the server: there is one note, not two. (JavaScript and unit test)
- [ ] TP-90 Open a shared note of "Osmosis" in two windows and choose *Edit* in both. Write "Window two" in the second, then "Window one"
  in the first. Both texts are in the list, and the one of the first window is private. (Browser test)
- [ ] TP-91 As before, but take the note back in the second window and go on writing in the first. The note stays private. (Unit test)
- [ ] TP-92 As before, but delete the note in the second window. The text of the first one becomes a new note. (Unit test)
- [ ] TP-93 As `notesNteacher`, open the form of a prompt, log out in a second tab and press *Save changes*. After the login the form of
  the same activity is there. (Browser test)
- [ ] TP-94 Study two flashcards, switch the network off and answer the first. A message appears and the same card comes again. (JavaScript
  test)

## Backup, reset and privacy

- [ ] TP-70 Back the course up with user data and restore it twice into new courses. Notes, comments, grades and prompts are all
  there, and the links in notes lead into the new course.
- [ ] TP-71 Restore without user data: prompts only. Copy the activity: prompts only.
- [ ] TP-72 Reset the course with *Delete all notes, feedback and grades*. Notes, comments and grades are gone, prompts are left.
- [ ] TP-73 Export the data of `notesN1` in *Privacy and policies*. It holds the own notes with the feedback and no other name.
- [ ] TP-74 Delete the data of `notesN1`. The notes of all others are unchanged.

## AI actions

They need a provider under *Site administration > AI*.

- [ ] TP-80 Without a provider no AI button is shown. (Browser test)
- [ ] TP-81 With a provider, *Summarise notes* first asks to accept the AI policy, then shows a summary of the own notes only.
- [ ] TP-82 The draft of feedback is put into the field and stored only after *Save feedback*.
- [ ] TP-83 The provider answers with an error. A message is shown, and the page can still be used. (Unit test)

- [ ] TP-84 The provider fails after the first of three practice cards was stored. *Save* again: each card is there once. (JavaScript test)
- [ ] TP-85 A provider answers with `![x](https://example.com/?q=notes)`. The summary has no picture, and the browser calls no other
  site. (Unit test)

## Real test

300 learners in 6 groups with 1,895 notes, Moodle 5.3, PostgreSQL 18, separate groups.

1. Run the script with `--learners=300`.
2. As `notesN5` (400 notes): open the notebook, the drawer on "Osmosis", the flashcards and all three exports.
3. As `notesNteacher`: work through the first page of the review list, comment on five notes and save two grades.
4. As `notesNtutor`: the same for Lab 1. Compare the names with the members of the group.
5. Cut the network while a learner writes, connect again, log out in another tab (TP-60 to TP-62).
6. Back up, restore twice, reset, and export the data of one person (TP-70 to TP-74).
7. Look at the notebook, the review page, the prompts and the drawer at 390, 768, 1366 and 1920 pixels and in dark mode.
8. Read the PHP log. It has no line from `mod/studynote`.

To count the queries, set `$CFG->perfdebug = 15` and read the foot of the page.

| Measured with 1.0.1 | 6 learners | 300 learners | Limit |
|---|---|---|---|
| Queries, notebook of a learner | 66 | 66 | the same for both sizes |
| Queries, review page of a teacher | 73 | 73 | the same for both sizes |
| Time, notebook with 400 notes | | 0.24 s | 1 s |
| Time, review page | 0.26 s | 0.35 s | 1 s |
| Time, page of the course with the drawer | | 0.2 s | 1 s |
| PDF of 400 notes (255 KB) | | 3.0 s | 10 s |

Measured on a laptop with all services in containers.

## Tracing a bug

- A note is missing: look at `studynote_entries` for the user. `cmid` 0 means a general note. After a restore, `userid` and
  `cmid` are the new numbers.
- A teacher misses a learner: check that the note is shared (`isshared`), the group mode of the activity, the groups of the
  teacher, and that the enrolment is active.
- The drawer does not appear: the course needs a visible notebook the person can open. It is not shown during quiz attempts
  unless the site setting allows it. Purge the caches after a change of files.
- Not saved: look at the request `mod_studynote_save_note` in the network tab of the browser. `servicerequireslogin` means that
  the session has ended.
- Boxes in a PDF: the font has no such letters, see `$CFG->pdfexportfont` in `config-dist.php`.

A bug report needs the versions from the first line, the role, the steps, and the message with debugging on.
