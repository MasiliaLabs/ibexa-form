# Changelog

All notable changes to `masilia/ibexa-form-builder` are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/) (before 1.0, a minor version may contain breaking changes).

## [Unreleased]

### Added
- The field type `masilia_form`: the definition of a form (steps, questions, what follows a submission, who is told) is the value of a field, stored as JSON by Ibexa, with the versions, the drafts, the translations and the rights of any content.
- 14 kinds of question (text, long text, e-mail, phone, address, number, date, menu, radio buttons, checkboxes, checkbox, file, hidden value, text block), each a service tagged `masilia_form.field_kind`: a project adds its own by implementing `FieldKind`.
- The icons of the kinds of question "Long text" and "Hidden value" are icons that the icon set of Ibexa has (they were drawn as nothing in the palette); a test checks that every kind's icon is in the set.
- The builder asks first what kind of form it is: a **simple form** (the questions only: no step, no title of a step, no button of a step) or a **multi-step form** (the steps and their questions). Nothing of it is stored: a simple form is a definition with a single step. Going to a simple form merges the steps (the questions keep their order and their ids) and asks first when a title or a grouping would be lost.
- The builder, in the edit page of a content: questions dragged from a palette into steps and from step to step, settings of each question, confirmation (a message, or a page chosen in the content tree), notifications; what is wrong is listed as the form is built.
- The form on the front office, drawn by the block of the field (`ibexa_render_field`) and a fragment: steps without JavaScript, a honeypot, a stateless CSRF token (the page stays cacheable, no session), limits on what a visitor sends, an optional rate limit, files kept outside of `public/`.
- The submissions: tables `masilia_form_submission` and `masilia_form_submission_answer` (`schema.yaml` for a new install, a migration for a project that runs), read through `SubmissionService` and the policies `masilia_form` (`read_submissions`, `export_submissions`, `delete_submissions`, each limitable by section or subtree).
- In the admin: the tab "Submissions" of the view of a content, the list with filters and pager, one submission, the files, the CSV export, the deletion.
- These admin pages are made of the components of the admin of Ibexa: the table with its header (headline, select-all box, actions), the bulk delete (a button that a checked line enables, and the confirmation modal), the filters in Ibexa's fields (the language is a dropdown, the period is the range picker of the admin; the list reads the instants it writes, and `YYYY-MM-DD` still), the details component and the alert. Two entries are added to the admin build (`ibexa-admin-ui-masilia-form-submissions-js` and `-css`).
- The style of the form on the front office: a stylesheet of the package (`masilia-form.css`, linked by the form) with custom properties `--masilia-form-*` that a theme sets, and a form theme that lays out a single checkbox and the choices of a list.
- The mails of the forms have a layout and look like mails: a layout (`masilia_form_layout`), the table of the answers (`masilia_form_answers`) and the two mails that fill the blocks `heading`, `intro`, `answers` and `reference`. A design restyles them with one small file (it extends the layout and says its `brand`: colours, font, name, logo), remakes the skeleton, or changes a part; the handler renders in the namespace of the design of the site (`@<design>/emails/…`, given to the mails as `design`), because the design engine of Ibexa remembers what `@ibexadesign` stands for as long as a worker lives.
- The configuration under the form in the admin is three blocks of Ibexa's details component, as its tab "Details" has them (Sending, Notifications, Submissions: a small grey label above each value), and the title of a step is the header of a block of Ibexa.
- In the admin, the form in the view of a content is drawn in the form theme of the admin, disabled, with its configuration below (what follows a submission, who is mailed, whether the submissions are kept). It is compact (not as wide as the page) and a form of several steps is shown one step at a time, with a switcher and Previous / Next buttons, to simulate the visitor's way through it.
- Notifications through the queue of Ibexa's messenger: a mail to the people the form names (with the files attached up to a size), a copy to the visitor, and a notification in the admin for the owner of the form.
- `masilia:form:purge` (and the cron of Ibexa): submissions older than `retention_days` of their site are deleted, with their files; a content that is deleted takes its submissions.
- The assistant (with `masilia/ibexa-ai`): `form.kinds.list`, `form.submissions.count`, `form.submissions.list` and a skill.
- Settings by siteaccess under `masilia_ibexa_form_builder.system.<scope>`.

### Notes
- The persistence uses the gateways of `ibexa/core-persistence` and the migrations of `ibexa/doctrine-migrations`, which Ibexa marks `@internal`: both packages are kept to `~5.0.0`.
