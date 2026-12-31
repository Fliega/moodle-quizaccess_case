# Changelog

All changes that matter for users and developers. The format follows [Keep a Changelog](https://keepachangelog.com/).

## 1.0.2

### Fixed

- Reading report: teachers in groups that do not take part in activities saw the attempts of their members
- Reading report: titles of tabs such as "Na<135" were cut at the sign
- Evidence could be linked to an exhibit or a random question, where no learner could ever see it
- Evidence: two quick clicks stored a passage twice, and too many passages were refused with a technical message
- Case pages: a time out of range was saved differently from what the page showed
- Case pages and evidence: without a connection, the message was empty. It now says that nothing was saved, also
  when the server does not answer within 20 seconds
- Data requests: the latest autosaved notes and marks were missing, and so were teachers who had linked evidence without an attempt
- Restoring an edited backup with a doubled row stopped with a database error

## 1.0.1

### Changed

- All templates name the copyright holder and the licence

### Fixed

- The menu for a marked passage and the windows of the exhibit are no longer covered by the line between the panes
- Case pages: a rule that is refused because learners are working on the quiz no longer stays on the page as if it was saved
- Review: the keyboard focus stays on the buttons after evidence was removed

## 1.0.0

First release, for Moodle 4.5 to 5.3.

### Added

- Exhibits next to the questions, with a line that can be moved by mouse, touch and keyboard
- Exhibits that stay for the following pages
- Time limits for pages with extra time from quiz overrides, and pages that close when they are left
- Links from a question to a tab or a table row of the exhibit
- Evidence for the right answer in the review
- Reading report with times, marked passages and attempts to look at
- Import of QTI 2.1, 2.2 and 3.0 packages
- Backup and restore, scheduled clean-up, Privacy API
