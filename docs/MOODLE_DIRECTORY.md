# Listing for the Moodle plugins directory

## Name

Case Study Workspace

## Short summary

Split screen for the Moodle quiz: case material on the left, questions on the right. With time limits and locks for single pages, extra time, evidence in the review, a reading report and QTI import.

## Description

Case Study Workspace is a quiz access rule that shows the material of a case next to its questions. Learners no longer scroll between a long text and the answers. It works with the normal Moodle quiz: attempts, autosave, grading and reports stay as they are.

The material comes from the question type Exhibit, which has to be installed first.

### During the attempt

- Exhibit on the left, questions on the right, with a line that learners can move by mouse, touch or keyboard
- The exhibit can stay for the following pages, for cases with one question on each screen
- On phones, exhibit and questions take turns
- Links in a question lead to a tab or a table row of the exhibit

### Exams with several stages

- Time limit for a single page, with its own countdown. When it is over, the answers are saved and the next page opens
- Pages that close when the learner goes on
- Extra time from quiz overrides also counts for pages
- The server checks all of this. Answers for a closed page are refused

### After the attempt

- Link a passage of the exhibit to a question. In the review, learners see where the answer was
- Reading report: time for each tab and question, compared between the highest and the lowest quarter, and the passages that were marked most
- A list of attempts with many right answers in very little time, as a hint for teachers

### Moving from another system

Import QTI 2.1, 2.2 and 3.0 packages. Passages become exhibits; choice, gap and essay items become questions next to them.

### Suite

- Exhibit (qtype_exhibit): the material in tabs, with highlighter, notes, tools and watermark. Mandatory. https://github.com/Fliega/moodle-qtype_exhibit
- Case Study Workspace (quizaccess_case): this plugin.

### Quick start

1. Install Exhibit, then this plugin.
2. Put an exhibit and its questions on one page of a quiz. The two panes appear by themselves.
3. For time limits and locks, open the quiz and choose Case pages.

### Permissions

Teachers who manage the quiz set the rules for pages. The reading report has its own capability. With separate groups, teachers see the learners of their groups.

### Privacy and GDPR

The plugin stores when pages were opened and closed, and how long learners read each tab and worked on each question. Learners are told about it before they start, and it can be switched off for the site or for a quiz. These times never change a grade. The Moodle Privacy API is implemented with export and deletion.

### Limits

- Quizzes with time limits or locks for pages can only be taken in a web browser, not in the Moodle App.
- No plugin can prevent a photo of the screen. Combine it with supervision or Safe Exam Browser for exams that matter.
- QTI items of other kinds are not imported. They are named after the import.

## Tags

split screen, case study, quiz, exam, time limit, access rule, QTI, exhibit

## Links

- Source code: https://github.com/Fliega/moodle-quizaccess_case
- Documentation: https://github.com/Fliega/moodle-quizaccess_case#readme
- Issue tracker: https://github.com/Fliega/moodle-quizaccess_case/issues
