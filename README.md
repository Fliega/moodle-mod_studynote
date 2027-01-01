<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="Study notebook. On a page about enzymes one sentence is marked and a video stands at 12:40. Beside the page, a private note quotes the sentence, and a second note belongs to that second of the video."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-mod_studynote/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/reference.md"><img src="docs/images/button-reference.svg" width="120" alt="Reference"></a>
</p>

Notes in another app forget what they were about. Here a button at the edge of every page of a Moodle course opens a notebook,
and each note remembers its place: the activity, the chapter, the quoted sentence or the second of the video. One click leads
back.

![A course page about the Raft algorithm with the open notebook: a reflection prompt, the editor, and a note with a quote](docs/screenshots/drawer.png)

<table>
<tr>
<td width="50%" valign="top">

### The learner

writes, and the note saves itself. Notes become flashcards that return after 1, 3, 7, 16 and 35 days, and a study guide in the
order of the course, as PDF, Markdown or text.

</td>
<td width="50%" valign="top">

### The teacher

can set one question for each activity, reads what learners **share**, comments and gives one grade. Private drafts never appear on
the review page.

</td>
</tr>
</table>

<details>
<summary><b>How private is private?</b> Hidden from teachers, not from whoever runs the site</summary>

<br>

Administrators with access to the database, and people who can log in as a learner, can read private notes. If completion counts
notes, its report shows whether a learner has written enough of them. A shared note can be taken back; it then leaves the review
page together with its comment.

</details>

<details>
<summary><b>During a quiz</b>, the notebook is hidden, but that does not protect an exam</summary>

<br>

Learners can still open their notes in another window. *Show the notebook during quiz attempts* is the only site setting, and off
by default.

</details>

<details>
<summary><b>AI is optional</b>: a summary, three quiz cards, a draft of feedback</summary>

<br>

They appear only when an AI provider is set up in Moodle. Nothing is sent without a click, and not before the person has accepted
the AI policy of the site. The text of the notes then goes to that provider, without names. Take `mod/studynote:useai` away from a
role to switch it off. This part was not tried with a real provider.

</details>

<details>
<summary><b>Limits</b>: no H5P or Vimeo time stamps, no files in notes</summary>

<br>

- Time stamps work with HTML5 players and Video.js, which Moodle also uses for YouTube, but not with players in frames of other
  sites.
- Notes hold text, links and formatting. Up to 2,000 notes per person.
- Themes based on Boost. The Moodle App opens the activity in the browser.

</details>

### Start

Install the [ZIP](https://github.com/Fliega/moodle-mod_studynote/releases) on Moodle 4.5 to 5.3 (folder `mod/studynote`, from 5.1 `public/mod/studynote`). Then add **one**
*Study notebook* to a course. It covers all its pages.

## Quality

<details>
<summary>76 unit tests, and 300 learners with 1,895 notes. Not tried on Firefox, Safari or MySQL, nor with a real AI provider.</summary>

<br>

| What | How much (version 1.1.0; rows marked * are from 1.0.1) |
|---|---|
| Unit tests | 76 tests with 389 checks, Moodle 4.5 and 5.3, each on PostgreSQL and MariaDB |
| Browser tests | 19 scenarios with 293 steps in Chrome, Moodle 4.5 and 5.3 |
| JavaScript tests | 22 tests in Node.js 22, among them two windows with the same note, a silent server and an ended login |
| Trial * | 300 learners in 6 groups with 1,895 notes; 400 notes of one person as PDF in 3 seconds |
| Access * | 60 requests as teacher, tutor of one group, tutor without a group, learner, outsider and visitor |
| Outages * | session ended, network off, slow server, two tabs at the same moment |

A screen reader was not tried either. The [test plan](docs/TEST_PLAN.md) describes the cases and the test data.

</details>

---

[Reference](docs/reference.md) | [Changes](CHANGELOG.md) | [Help](SUPPORT.md) | [Security](SECURITY.md) | [Contribute](CONTRIBUTING.md) | GPL v3 or later, by [Fliega](http://fliega.com), no warranty
