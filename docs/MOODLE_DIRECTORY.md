# Listing for the Moodle Marketplace

## Name

Case Study Workspace: split screen for the quiz

## Short summary

Split screen for the Moodle quiz: case material on the left, questions on the right. With time limits and locks for single pages, extra time, evidence in the review, a reading report and QTI import. Requires qtype_exhibit. Moodle 4.5 to 5.3.

## Description

Scroll up to clause 7. Scroll down to question 5. What did clause 7 say again? In an exam with a long text, students spend a good part of their time on the way between text and answers.

Case Study Workspace puts both next to each other: the material on the left, the questions on the right, so the clause stays in view while they write. It is a rule for the normal Moodle quiz, so teachers who already use quizzes for case studies keep their questions, grades and reports. On a phone, students switch between the two sides.

**First you need Exhibit**

The material on the left comes from the question type qtype_exhibit. It holds texts, tables, PDF files, pictures and film in tabs. This plugin does not work without it. Install qtype_exhibit first, then this one. The other way round, Exhibit can be used alone, but then the text is above the questions again.

**An exam in contract law, page by page**

Page 1 has the contract and six questions, and 40 minutes. Page 2 has a letter from the other side and three questions, and 20 minutes. Students may not return to page 1, because the letter gives something away.

Open the quiz and choose Case pages. Enter 40 and 20 minutes, and tick for page 1 that it closes when the student leaves it. That is all. Each page has its own countdown. When it ends, the answers are saved and the next page opens.

A student with extra time has 90 minutes for the quiz instead of 60. This student gets 60 and 30 minutes for the two pages, without any further step from you. It only works if the quiz has a time limit of its own.

**Can somebody cheat the clock?**

The server decides what is open. A changed clock or a second window does not help. Answers that arrive up to 30 seconds late still count, because connections can be slow; you can change this number.

**When the server is slow or gone**

If the connection breaks just as the time of a page is over, the page waits and goes on by itself later. I have tried this, and also 50 students changing the page at the same moment on one busy laptop. It took a little more than a second.

**Going through the answers afterwards**

Open the review, select the sentence in the contract that settles question 5, and link it to the question. Students then see where the answer was. A report shows how long each tab was read, and compares the best quarter with the weakest. It also lists attempts with many right answers and hardly any reading. There may be a good reason, so ask before you judge. The times come from the browser and are no proof.

**Set your rules before the first student starts**

During the exam you can give more time, but not less. Turn off shuffling, or an exhibit may end up on another page than its questions. A quiz with page limits cannot be taken in the Moodle app. I have not tried Safe Exam Browser yet, nor real phones or Safari itself, so do a rehearsal with your own devices.

**Bringing cases from elsewhere**

QTI packages (2.1, 2.2 and 3.0) can be imported. Texts become exhibits, and choice, gap and essay items become questions. Anything else is left out and named.

**Where to find the settings**

Site administration > Plugins > Activity modules > Quiz > Case Study & Exhibit Suite. For a single quiz, look for "Case studies and exhibits" in its settings.

**Reading times are personal data**

The plugin stores when a student opened each page, and how long tabs were read and questions worked on. Students are told so before they begin. You can switch the measuring off for a quiz or the site. The times never change a grade. Moodle can export and delete them for each person, and they are not sent anywhere.

## Pictures

The first picture is the header drawing of the README as a still PNG. The others are screenshots of a running Moodle, in this order:

1. Case Study Workspace, a rule for the Moodle quiz. Laboratory values stand on the left, the question on the right. Below, page 1 is closed and a late answer was refused, page 2 has 4:20 left, page 3 is not open yet.
2. A case exam in Moodle: the patient chart stays on the left, with highlighter, calculator and notes, and the questions are on the right.
3. The pages of the quiz: which exhibit belongs to which questions, a time limit for each page, and whether a page closes for good.
4. The review after the exam: the laboratory values beside the question, with the right answer and the explanation.
5. The reading report: how long learners looked at each tab of the case and worked on each question.

## Tags

split screen, case study, quiz, exam, time limit, access rule, QTI, exhibit

## Links

- Source code: https://github.com/Fliega/moodle-quizaccess_case
- Documentation: https://github.com/Fliega/moodle-quizaccess_case#readme
- Issue tracker: https://github.com/Fliega/moodle-quizaccess_case/issues
