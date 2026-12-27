# Changelog

All notable changes to this plugin are listed here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and the versions follow [Semantic Versioning](https://semver.org/).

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
