# Study notebook for Moodle

An activity module that puts a private notebook next to every page of a course. Learners write while they read or watch,
teachers set reflection prompts, read what learners share and grade it.

[![CI](https://github.com/Fliega/moodle-mod_studynote/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-mod_studynote/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-mod_studynote?include_prereleases&label=release)](https://github.com/Fliega/moodle-mod_studynote/releases)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Compatibility](#compatibility) · [Installation](#installation) · [Usage](#usage) ·
[Changelog](CHANGELOG.md) · [Support](SUPPORT.md)

![A learner writes a note next to a page](docs/screenshots/drawer.png)

## Overview

Add one *Study notebook* to a course. From then on, a button at the edge of every page of that course opens a drawer
with an editor. A note remembers the activity, the book chapter, the quoted sentence or the position in a video to which
it belongs, and leads back there.

Notes are private until their author shares them. The review page never shows private drafts.

## Features

For learners:

- Drawer next to the content with the text editor of the site; notes are saved 0.8 seconds after the last key
- Quotes: select text in a page, book, lesson or assignment and choose *Save quote to notebook*
- Time stamps for video and audio on the page (HTML5 players and Video.js, which Moodle also uses for YouTube); a click goes back to that second
- Flashcards made from notes, repeated after 1, 3, 7, 16 and 35 days
- Study guide with all notes in the order of the course, as PDF, Markdown or plain text

For teachers:

- One reflection prompt for each activity, shown above the editor
- Review page with filters for learner, section and state, comments on each shared note and one grade for each learner
- Completion conditions: number of notes, number of shared notes
- With separate groups, only learners of the own groups are listed

Optional, with an AI provider set up in Moodle (*Site administration > AI*):

- Summary of the own notes on an activity
- Three quiz cards from the own notes
- Draft of feedback for a teacher, who has to check and save it

![The review page of a teacher](docs/screenshots/review.png)

## Compatibility

| | |
| --- | --- |
| Component | `mod_studynote` |
| Install path | `mod/studynote` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL and MariaDB (tested) |
| Themes | Boost and themes based on it |
| Release | 1.0.1 (stable) |
| Dependencies | None |

## Quality

| What | How much (version 1.0.1) |
| --- | --- |
| Unit tests | 70 tests with 366 checks, on Moodle 4.5 (PostgreSQL) and Moodle 5.3 (PostgreSQL and MariaDB) |
| Browser tests | 16 scenarios with 231 steps in Chrome, on Moodle 5.3 |
| Trial with learners | 300 learners in 6 groups with 1,895 notes; 400 notes of one person as PDF in 3 seconds |
| Access | 60 requests to the services as teacher, tutor of one group, tutor without a group, learner, outsider and visitor |
| Failures | Ended session, network switched off, slow server, two tabs at the same moment |

Not tested: Firefox and Safari, a screen reader, MySQL, and a real AI provider. The figures come from a test site and do not
replace a trial on your own site. The [test plan](docs/TEST_PLAN.md) describes the cases and the test data.

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-mod_studynote/releases) and upload it
   under *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to `mod/studynote`
   (`public/mod/studynote` in Moodle 5.1 and later).
2. Open *Site administration > Notifications* and complete the installation.

There is one site setting: *Show the notebook during quiz attempts* (off by default).

## Usage

1. Add the activity *Study notebook* to a course. One is enough for the whole course. If there are several, the drawer uses
   the first one the person can open.
2. Open an activity, open the drawer and choose *Add prompt*, or choose *Reflection prompts* in the menu of the notebook.
3. Learners write in the drawer. The activity itself lists all their notes, the flashcards and the exports.
4. Open the activity as a teacher to read shared notes, comment and grade.

Learners can take a shared note back. It then disappears from the review page together with its comment, which stays
visible to the learner.

## Capabilities

| Capability | Default roles | Purpose |
| --- | --- | --- |
| `mod/studynote:addinstance` | Editing teacher, manager | Add the activity |
| `mod/studynote:view` | Student, teachers, manager | Open the notebook |
| `mod/studynote:addnote` | Student | Write notes |
| `mod/studynote:sharenote` | Student | Share notes for grading |
| `mod/studynote:grade` | Teacher, editing teacher, manager | Read shared notes, comment and grade |
| `mod/studynote:manageprompts` | Editing teacher, manager | Write reflection prompts |
| `mod/studynote:useai` | Student, teachers, manager | Use the AI actions |

## Security and privacy

- Notes, comments and grades are stored in the database of the site. The plugin implements the privacy API: data can be
  exported and deleted for each person.
- Site administrators with access to the database, and people who can log in as a learner, can read private notes.
- AI actions use only the AI subsystem of Moodle. Nothing is sent without a click, and not before the person has accepted
  the AI policy of the site. The text of the notes is sent to the provider the site has chosen; the plugin adds no names.
  Remove `mod/studynote:useai` from a role to switch the actions off.
- If a condition counts notes, the completion report shows whether a learner has written enough of them.
- The plugin loads nothing from other servers.

## Backup and restore

Prompts are part of every backup. Notes, comments and grades are included with user data. Links in notes lead to the
activities of the restored course. A course reset can delete notes, comments and grades and keeps the prompts.

## Known limitations

- Players in frames of other sites, such as H5P or embedded Vimeo videos, cannot be stamped.
- A person can store 2,000 notes in a notebook, each with up to 100,000 characters.
- Emojis are printed as boxes in the PDF. Chinese, Japanese and Korean letters need a font for PDF files that the
  administrator sets with `$CFG->pdfexportfont`.
- Notes hold text, links and formatting, but no uploaded files.
- The Moodle App opens the activity in the browser.
- Hiding the notebook during quiz attempts does not protect an exam: learners can open their notes in another window.

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](SUPPORT.md)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md)
- Version history: [CHANGELOG.md](CHANGELOG.md)
- Notes on upgrades for administrators and developers: [UPGRADING.md](UPGRADING.md)

## License

Copyright 2026 [Fliega](https://github.com/Fliega). Licensed under the [GNU General Public License v3 or
later](LICENSE). Provided without warranty; use at your own risk.
