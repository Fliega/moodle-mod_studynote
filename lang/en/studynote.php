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
 * English strings of the study notebook.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['addnewnote'] = 'Add new note';
$string['addprompt'] = 'Add prompt';
$string['aiassistant'] = 'Moodle AI study assistant';
$string['aicards'] = 'Generate 3 quiz cards';
$string['aidiscard'] = 'Discard';
$string['aidraft'] = 'Draft feedback with AI';
$string['aidrafted'] = 'Draft by AI. Check it, then save it.';
$string['aigenerated'] = 'AI-generated';
$string['aihint'] = 'Written by AI from your notes. It can be wrong, so check it before you use it.';
$string['aiinsert'] = 'Insert into note';
$string['aisavecards'] = 'Save as flashcards';
$string['aisummarise'] = 'Summarise notes';
$string['aiworking'] = 'The AI is working...';
$string['alllearners'] = 'All learners';
$string['allnotes'] = 'All notes';
$string['allsections'] = 'All sections';
$string['cachedef_courseinstances'] = 'Study notebooks of each course';
$string['cardagain'] = 'Repeat';
$string['cardknown'] = 'I knew it';
$string['cardsdone'] = 'You have studied all cards in this round.';
$string['cardsnone'] = 'You have no flashcards yet. Turn a note into a flashcard to study it here. The quoted passage becomes the front, your note the back.';
$string['cardsnotdue'] = 'No flashcard is due today. You can still study all of them.';
$string['cardsstudyall'] = 'Study all cards';
$string['cardwithoutquote'] = 'What did you note about "{$a}"?';
$string['closenotebook'] = 'Close notebook';
$string['completiondetail:notes'] = 'Write notes: {$a}';
$string['completiondetail:shared'] = 'Share notes for grading: {$a}';
$string['completionnotes'] = 'Learners must write this number of notes';
$string['completionshared'] = 'Learners must share this number of notes for grading';
$string['confirmdelete'] = 'Delete this note? Feedback on it is deleted as well. This cannot be undone.';
$string['coursenotes'] = 'General course notes';
$string['defaultname'] = 'Study notebook';
$string['drawertitle'] = 'Course study notebook';
$string['editing'] = 'You are editing an existing note.';
$string['editprompt'] = 'Edit prompt';
$string['error:aifailed'] = 'The AI service did not answer. Please try again later.';
$string['error:ainocards'] = 'The AI service returned no usable cards. Please try again.';
$string['error:ainonotes'] = 'Write a note here first.';
$string['error:aipolicy'] = 'You have to accept the AI policy of this site first.';
$string['error:aiunavailable'] = 'This AI action is not available here.';
$string['error:connection'] = 'The site cannot be reached. Please check your connection and try again.';
$string['error:exportformat'] = 'Unknown file format.';
$string['error:invalidgrade'] = 'This grade is outside of the allowed range.';
$string['error:noactivity'] = 'This activity does not exist or cannot have a prompt.';
$string['error:noflashcard'] = 'This note is not a flashcard.';
$string['error:nograding'] = 'This study notebook is not graded.';
$string['error:notreviewable'] = 'You cannot review this learner.';
$string['error:session'] = 'You are no longer logged in. Log in again in another tab, then go on here.';
$string['error:timeout'] = 'The site did not answer in time. Please try again.';
$string['error:toolong'] = 'This text is too long.';
$string['error:toomanynotes'] = 'You have reached the limit of {$a} notes in this notebook.';
$string['eventfeedbackgiven'] = 'Feedback given';
$string['eventnotebookexported'] = 'Notes exported';
$string['eventnotecreated'] = 'Note created';
$string['eventnotedeleted'] = 'Note deleted';
$string['eventnoteshared'] = 'Note shared for grading';
$string['exportmd'] = 'Export as Markdown';
$string['exportpdf'] = 'Export study guide (PDF)';
$string['exporttxt'] = 'Export as plain text';
$string['feedbacksaved'] = 'Feedback saved';
$string['flashcard'] = 'Flashcard';
$string['flashcards'] = 'Study flashcards';
$string['gradesaved'] = 'Grade saved';
$string['instructorfeedback'] = 'Instructor feedback';
$string['learner'] = 'Learner';
$string['makeflashcard'] = 'Make flashcard';
$string['makeprivate'] = 'Make private';
$string['modulename'] = 'Study notebook';
$string['modulename_help'] = 'The study notebook adds a notebook drawer to every page of the course.

Learners write notes next to the activity they are reading, quote passages, stamp the position in a video and study their notes as flashcards. A private draft is visible only to its author. Notes that are shared for grading appear in a review queue, where teachers comment on them and give a grade.

All notes can be exported as a PDF study guide.';
$string['modulenameplural'] = 'Study notebooks';
$string['mynotes'] = 'My notes';
$string['noactivities'] = 'There are no study notebooks in this course.';
$string['noactivitiesforprompts'] = 'There are no other activities in this course yet.';
$string['nonotes'] = 'There are no notes in this notebook.';
$string['nonoteshere'] = 'You have no notes here yet.';
$string['nonotesyet'] = 'You have no notes yet. Open the notebook at the edge of any page of this course and start writing.';
$string['noprompt'] = 'There is no prompt for this activity.';
$string['notesbelongto'] = 'New notes belong to:';
$string['notescount'] = 'Notes: {$a->total}, shared for grading: {$a->shared}';
$string['noteshere'] = 'Your notes on this activity';
$string['notetext'] = 'Text of the note';
$string['nothingtodo'] = 'You can neither write notes nor review them in this notebook.';
$string['opennotebook'] = 'Open notebook';
$string['openreviewqueue'] = 'Open review queue';
$string['otheractivities'] = 'Other activities';
$string['playfrom'] = 'Play from';
$string['pluginadministration'] = 'Study notebook administration';
$string['pluginname'] = 'Study notebook';
$string['privacy:metadata:core_ai'] = 'Notes are sent to the AI subsystem of Moodle when a learner asks for a summary or quiz cards, or when a teacher asks for a draft of feedback on a shared note. Names are not sent. The AI providers of the site process the text.';
$string['privacy:metadata:core_grades'] = 'Grades are stored in the gradebook as well.';
$string['privacy:metadata:preference:draweropen'] = 'Whether the notebook drawer stays open from page to page.';
$string['privacy:metadata:studynote_entries'] = 'Notes of learners.';
$string['privacy:metadata:studynote_entries:cardbox'] = 'How well the flashcard is known.';
$string['privacy:metadata:studynote_entries:carddue'] = 'When the flashcard is due again.';
$string['privacy:metadata:studynote_entries:chapterid'] = 'The chapter of a book the note belongs to.';
$string['privacy:metadata:studynote_entries:cmid'] = 'The activity the note belongs to.';
$string['privacy:metadata:studynote_entries:content'] = 'The text of the note.';
$string['privacy:metadata:studynote_entries:isflashcard'] = 'Whether the note is a flashcard.';
$string['privacy:metadata:studynote_entries:isshared'] = 'Whether teachers may read the note.';
$string['privacy:metadata:studynote_entries:mediatimestamp'] = 'The position in a video or audio.';
$string['privacy:metadata:studynote_entries:quotedtext'] = 'The passage that was quoted.';
$string['privacy:metadata:studynote_entries:sectionnum'] = 'The section of the course.';
$string['privacy:metadata:studynote_entries:timecreated'] = 'When the note was written.';
$string['privacy:metadata:studynote_entries:timemodified'] = 'When the note was last changed.';
$string['privacy:metadata:studynote_entries:title'] = 'The name of the activity when the note was written.';
$string['privacy:metadata:studynote_entries:userid'] = 'The author of the note.';
$string['privacy:metadata:studynote_feedback'] = 'Feedback of teachers on shared notes.';
$string['privacy:metadata:studynote_feedback:commenttext'] = 'The text of the feedback.';
$string['privacy:metadata:studynote_feedback:entryid'] = 'The note the feedback is about.';
$string['privacy:metadata:studynote_feedback:graderid'] = 'The teacher who gave the feedback.';
$string['privacy:metadata:studynote_feedback:timecreated'] = 'When the feedback was given.';
$string['privacy:metadata:studynote_feedback:timemodified'] = 'When the feedback was last changed.';
$string['privacy:metadata:studynote_grades'] = 'Grades of learners.';
$string['privacy:metadata:studynote_grades:grade'] = 'The grade.';
$string['privacy:metadata:studynote_grades:graderid'] = 'The teacher who gave the grade.';
$string['privacy:metadata:studynote_grades:timemodified'] = 'When the grade was last changed.';
$string['privacy:metadata:studynote_grades:userid'] = 'The learner who was graded.';
$string['privatedraft'] = 'Private draft';
$string['privatehint'] = 'Private drafts of learners are never shown here.';
$string['prompt'] = 'Reflection prompt';
$string['prompt_help'] = 'Learners see this prompt at the top of the notebook when they open the activity. Leave the text empty to remove the prompt.';
$string['promptfor'] = 'Reflection prompt for {$a}';
$string['prompts'] = 'Reflection prompts';
$string['promptsaved'] = 'The prompt was saved.';
$string['promptsintro'] = 'A prompt appears at the top of the notebook when learners open the activity.';
$string['queueempty'] = 'There are no shared notes that match the filter.';
$string['quotesaved'] = 'Quote added to the notebook';
$string['quoteselection'] = 'Quote selection';
$string['removeflashcard'] = 'Remove flashcard';
$string['removequote'] = 'Remove quote';
$string['resetnotes'] = 'Delete all notes, feedback and grades';
$string['reviewqueue'] = 'Review queue';
$string['savefeedback'] = 'Save feedback';
$string['savegrade'] = 'Save grade';
$string['savequote'] = 'Save quote to notebook';
$string['share'] = 'Share for grading';
$string['sharedforgrading'] = 'Shared for grading';
$string['sharednotescount'] = 'Shared notes that match the filter: {$a}.';
$string['showanswer'] = 'Show answer';
$string['showinquiz'] = 'Show the notebook during quiz attempts';
$string['showinquiz_desc'] = 'If this is off, the notebook drawer is hidden on the pages on which learners answer a quiz. Learners can still open their notes in another window, so this is no protection for exams.';
$string['showquote'] = 'Show in the activity';
$string['stamptime'] = 'Stamp time';
$string['statusall'] = 'All shared notes';
$string['statuscopied'] = 'This note was changed or deleted in another window. Your text is now a private note of its own.';
$string['statusdone'] = 'With feedback';
$string['statuserror'] = 'Not saved. Your text is still here, saving is tried again.';
$string['statussaved'] = 'Saved and synced';
$string['statussaving'] = 'Saving...';
$string['statuswaiting'] = 'Waiting for feedback';
$string['studyguide'] = 'Study guide';
$string['studynote:addinstance'] = 'Add a new study notebook';
$string['studynote:addnote'] = 'Write, edit and export own notes';
$string['studynote:grade'] = 'Review shared notes, give feedback and grades';
$string['studynote:manageprompts'] = 'Edit reflection prompts';
$string['studynote:sharenote'] = 'Share own notes for grading';
$string['studynote:useai'] = 'Use the AI study assistant';
$string['studynote:view'] = 'View the study notebook';
$string['tableofcontents'] = 'Table of contents';
$string['visibility'] = 'Who can read this note';
$string['waitinghere'] = 'Shared notes here that wait for feedback: {$a}';
$string['yourfeedback'] = 'Your feedback';
