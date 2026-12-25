# Listing for the Moodle plugins directory

## Name

Study notebook: private notes, flashcards and feedback

## Short summary

Note-taking activity for Moodle 4.5 to 5.3: students write private notes beside pages, books, lessons and videos, revise with flashcards and export a study guide. Teachers set reflection prompts, comment on shared notes and grade them.

## Description

### Notes that stay with the course

Students often take notes in a separate document or on paper. Weeks later the sentence is there, but not the page, the chapter or the minute of the video it came from. Teachers who ask for a learning journal see the result only at the end.

Study notebook keeps both in the course. You add the activity once. After that, students can open a notebook at the side of the course pages and write while the material stays in view. Each note keeps the place it was written for and has a link back to it.

### What students can do

- Quote a sentence from a page, book, lesson or assignment and add their own thoughts
- Mark a moment in a video or audio recording and return to it with one click
- Turn a note into a flashcard and revise it at growing intervals, from one day to five weeks
- Download all their notes as a PDF, Markdown or text file, in the order of the course
- Decide for each note whether it stays private or is shared with the teacher

Notes save themselves while the student types.

### What teachers can do

- Ask a reflection question for any activity; students see it above their notes
- Read shared notes on one page and filter them by student, section and state
- Comment on single notes and give each student one grade, which goes to the gradebook
- Set activity completion by the number of notes written or shared

Typical uses are reading journals, preparation for a flipped classroom, notes on recorded lectures, and exam revision.

### Who sees what

A note is private until its author shares it, and the student can take it back. Private notes never appear on the teacher's review page. If the course uses separate groups, teachers without access to all groups see only the students of their own groups.

Seven capabilities control viewing, writing, sharing, grading, writing prompts, the AI actions and adding the activity. With the default roles, non-editing teachers can comment and grade, but only editing teachers and managers can write prompts.

### Privacy and data protection

The plugin stores the notes of each person with their quotes, time marks, flashcard progress and sharing state, the comments and grades of teachers, and whether the notebook was left open. All of this stays in the database of your Moodle site, and the plugin loads nothing from other servers. It implements the Moodle Privacy API, so data requests under the GDPR can export or delete the data of a person. As with all Moodle data, administrators with access to the database can read what is stored there.

### Optional AI actions

Everything above works without AI. If an administrator has set up an AI provider under Site administration > AI, where its address and key are entered too, students can ask for a summary of their notes or for three quiz cards, and teachers can ask for a draft comment that they check before saving. Without a provider, these buttons do not appear. Note text goes to the provider of your site only after a click and after the person has accepted the AI policy. To switch the actions off for a role, remove the capability `mod/studynote:useai`.

### Setup

1. Install the plugin and complete the upgrade. It needs no other plugin and no account with a service.
2. Turn editing on in a course and add the activity Study notebook. One is enough for the whole course.
3. Open any activity, open the notebook at the edge of the page and add a prompt if you want one.

There is one site setting. It decides whether the notebook also appears during quiz attempts, and it is off by default.

### Good to know before you install

- Videos in frames of other sites, such as H5P or Vimeo, cannot be marked with a time.
- Notes contain formatted text and links, but no uploaded files.
- The Moodle App opens the activity in the browser.
- Hiding the notebook in a quiz is not exam protection, because students can open their notes in another window.

## Tags

note-taking, notes, flashcards, reflection, learning journal, video annotation, study skills, feedback

## Links

- Source code: https://github.com/Fliega/moodle-mod_studynote
- Documentation: https://github.com/Fliega/moodle-mod_studynote#readme
- Issue tracker: https://github.com/Fliega/moodle-mod_studynote/issues

## Pictures

- `docs/screenshots/drawer.png`: The notebook beside a course page
- `docs/screenshots/review.png`: Shared notes on the review page of a teacher
