# Changelog

All notable changes to `masilia/ibexa-form-builder` are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/) (before 1.0, a minor version may contain breaking changes).

## [Unreleased]

### Added
- The field type `masilia_form`: the definition of a form (steps, questions, what follows a submission, who is told) is the value of a field, stored as JSON by Ibexa, with the versions, the drafts, the translations and the rights of any content.
- 14 kinds of question (text, long text, e-mail, phone, address, number, date, menu, radio buttons, checkboxes, checkbox, file, hidden value, text block), each a service tagged `masilia_form.field_kind`: a project adds its own by implementing `FieldKind`.
- The builder, in the edit page of a content: questions dragged from a palette into steps and from step to step, settings of each question, confirmation (a message, or a page chosen in the content tree), notifications; what is wrong is listed as the form is built.
- The form on the front office, drawn by the block of the field (`ibexa_render_field`) and a fragment: steps without JavaScript, a honeypot, a stateless CSRF token (the page stays cacheable, no session), limits on what a visitor sends, an optional rate limit, files kept outside of `public/`.
- The submissions: tables `masilia_form_submission` and `masilia_form_submission_answer` (`schema.yaml` for a new install, a migration for a project that runs), read through `SubmissionService` and the policies `masilia_form` (`read_submissions`, `export_submissions`, `delete_submissions`, each limitable by section or subtree).
- In the admin: the tab "Submissions" of the view of a content, the list with filters and pager, one submission, the files, the CSV export, the deletion.
- Notifications through the queue of Ibexa's messenger: a mail to the people the form names (with the files attached up to a size), a copy to the visitor, and a notification in the admin for the owner of the form.
- `masilia:form:purge` (and the cron of Ibexa): submissions older than `retention_days` of their site are deleted, with their files; a content that is deleted takes its submissions.
- The assistant (with `masilia/ibexa-ai`): `form.kinds.list`, `form.submissions.count`, `form.submissions.list` and a skill.
- Settings by siteaccess under `masilia_ibexa_form_builder.system.<scope>`.

### Notes
- The persistence uses the gateways of `ibexa/core-persistence` and the migrations of `ibexa/doctrine-migrations`, which Ibexa marks `@internal`: both packages are kept to `~5.0.0`.
