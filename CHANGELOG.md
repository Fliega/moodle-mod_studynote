# Changelog

All notable changes to this plugin are listed here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and the versions follow [Semantic Versioning](https://semver.org/).

## 1.1.1 - 2027-01-01

### Changed

- Every template and stylesheet names its copyright holder and licence, as Moodle asks for. Nothing changes in use.

## 1.1.0 - 2027-01-01

### Fixed

- When the login ended while somebody wrote a note, Moodle opened the login page and the last words could be lost. The notebook now
  stays as it is, says what to do, and saves the text after a new login in another tab.
- With the same note open in two windows, the last one to save replaced the text of the other. Both texts are kept now: the second
  one becomes a private note of its own. The same happens when the note was deleted in the other window, which used to block the
  notebook.
- A note that was taken back in one window was shared again when somebody went on writing in another one.
- With a server that did not answer, the notebook said "Saving..." for ever. It now tries again. A new note whose answer was lost is
  no longer stored twice.
- A note that was refused, for example because it is too long, was sent every ten seconds without a reason on the page.
- Studying flashcards stopped after an answer that could not be stored, and some practice cards were lost when one of them could not
  be stored.
- A teacher whose login had ended while writing a reflection prompt got an error after the new login instead of the form.
- Pictures in summaries of an AI model are left out. Their address could have carried text of the notes to another site.
- A course named "A & B" gave study guides with "amp" in the file name.

## 1.0.1 - 2026-12-26

### Fixed

- Text was lost without a warning when a learner left a page after a note could not be saved, for example without a network.
  The browser now asks before the page is left.
- The study guide as PDF showed boxes instead of Arabic, Thai, Tamil and some other scripts. Together with an emoji or
  with Chinese letters the export could stop with an error. Letters of these scripts are printed now, and the font of
  `$CFG->pdfexportfont` is used if the site has set one.
- The button *Save quote to notebook* could be covered by buttons of other plugins, such as ReadAssist, and could not be clicked.
  It is now below the selected text, or further down when another button lies on one of its ends there.
- On phones, the button of the notebook lies below the open course index. It covered entries of the index.
- On Moodle 4.5, the notebook lay below the dark layer of the page on phones and tablets. Every tap closed it, so notes could
  not be written there. Descriptions for screen readers were also visible as text in the notebook and on the review page.
- On phones, a long name in the list of learners made the review page wider than the screen.

## 1.0.0 - 2026-12-25

First release, for Moodle 4.5 to 5.3.

### Added

- Notebook drawer on the pages of a course, with automatic saving
- Quotes from pages, books, lessons and assignments, and time stamps for video and audio
- Flashcards with growing intervals
- Study guide as PDF, Markdown or plain text
- Reflection prompts, review page, comments, grades and completion conditions
- Summaries, quiz cards and drafts of feedback through the AI subsystem of Moodle
- Privacy API, backup, restore and course reset
