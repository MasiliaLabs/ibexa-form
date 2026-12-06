---
name: masilia-ibexa-form
description: Build forms in the Ibexa 5 admin with masilia/ibexa-form (a field of the type masilia_form, questions and steps, 15 kinds of question (one is an anti-spam challenge), drag and drop builder, confirmation, mail and admin notifications, submissions kept, listed, exported and purged, assistant capabilities form.kinds.list / form.submissions.count / form.submissions.list). Use whenever the user talks about a form the editors build, form submissions or answers, the form_builder block, a kind of question to add, `masilia:form:purge`, a form that does not show or does not send, mails of a form that do not leave, or masilia/ibexa-form, even without the package name.
---

# masilia/ibexa-form

The definition of a form is the value of a field `masilia_form` (JSON in `ibexa_content_field.data_text`, a generic field type: no converter). The page draws it with `ibexa_render_field(content, 'form')`; the block of the field calls `FormController::viewAction` through `render(controller(...))` and the form posts to the page itself. Submissions are in `masilia_form_submission` and `masilia_form_submission_answer`.

## Install
`composer require masilia/ibexa-form`; enable `MasiliaIbexaFormBundle`; import `@MasiliaIbexaFormBundle/Resources/config/routing_admin.yaml`; run the migration (`ibexa:doctrine:migrations:execute 'Masilia\Bundle\IbexaForm\Migrations\InstallSchemaMigration' --up`, not `migrate` on a database that Ibexa did not migrate itself); `yarn add @dnd-kit/core @dnd-kit/sortable @dnd-kit/utilities`; `yarn ibexa-generate-tsconfig`; `ibexa:encore:compile --config-name ibexa`; `assets:install`; `cache:clear` and `cache:pool:clear cache.redis`. Create a content type with a field of the type `masilia_form`, and give roles `masilia_form/read_submissions`, `export_submissions`, `delete_submissions`. **Run a worker** (`messenger:consume ibexa.messenger.transport --bus=ibexa.messenger.bus`) or no mail leaves. Inside DDEV prefix with `ddev exec`.

## Everyday work
- Edit a content that has the field: the builder shows. First choose the type of form: **Simple form** (the questions only) or **Multi-step form** (steps with titles); going back to simple merges the steps after a confirmation. Drag a kind from the palette into the form (or into a step); open a question for its settings; the list "To fix before publishing" says what Ibexa would refuse.
- The submissions: tab **Submissions** of the content, then the list (filters, CSV export, deletion).
- Settings by siteaccess: `masilia_ibexa_form.system.<scope>` (`from_address`, `admin_notification`, `uploads.*`, `limits.*`, `retention_days`, `rate_limit.*`, `spam.*`, `form_theme`, `enabled`).
- Against robots: the honeypot and the CSRF token are always there; `rate_limit` limits by visitor; drag the kind **Anti-spam** into the form for the ALTCHA challenge (proof of work, no third party, no cookie; the setting `invisible` hides the box; once per form). It needs the route `routing_front.yaml` imported in the application (`GET /masilia-form/challenge`, never cached). `spam.max_links` and `spam.blocked_words` (off by default) refuse a text with too many links or a blocked word, and tell the visitor.
- `masilia:form:purge [--dry-run]` applies each siteaccess's `retention_days`.
- The look and the texts of the mails of a site, in the admin: **Admin > Form mails** (`masilia_form/manage_mails`): name, logo and image of the band (native image picker: the content is kept), colours, fonts, corners, and the texts by language, with the real mail drawn in the middle: **click a part of the mail to edit it** (a row of buttons does the same from the keyboard). What the admin sets comes before `mail.tokens` of the config, which comes before the defaults; the table `masilia_form_mail_settings` needs its migration. The structure stays in Twig:
- The look of the mails: two templates (`emails/masilia_form_submission.html.twig` to the people the form names, `emails/masilia_form_recap.html.twig` to the visitor) that extend `emails/masilia_form_layout.html.twig` (blocks `style`, `header` with `brand`/`title`, `content` with `answers`, `footer`; the answers are one table with a row for each: label and value side by side, a long text under its label). A site changes colours, fonts, name, logo and the image of the band (`hero`, an absolute address: the package serves `/bundles/masiliaibexaform/mail/hero-rings.png`) with `mail.tokens` in the config (`masilia_ibexa_form.system.<siteaccess or group>.mail.tokens`, see the README, Mails); a design gives a block to the layout (extend it by its physical name `@MasiliaIbexaForm/themes/standard/emails/…`) or writes a mail of the same name. Mails are rendered through `@ibexadesign` even in a worker: the package decorates the resolver of the design engine with a memory per design.
- Assistant: `form.kinds.list` then `content.create` / `content.update` with the value it shows; `form.submissions.count`, `form.submissions.list`.

## Rules
- The id of a question or a step never changes once the form is published: the answers are kept under it. Keep the ids when a form changes.
- A visitor's answers are personal data: say what was asked of `form.submissions.list`, no more. A file is named, never given.
- Add a kind by implementing `FieldKind` in a service (tagged by autoconfiguration); do not edit the package.
- Code reads submissions through `SubmissionService` (the current user's rights), never the tables.

## Troubleshooting
- A form with the anti-spam question cannot be sent ("the check failed", or the box never turns to "Verified"): `routing_front.yaml` is not imported (`debug:router masilia.form.challenge`), a cache serves `/masilia-form/challenge` (it must answer `no-store`), the browser has no JavaScript, or the servers do not share their `cache.app` and `spam.secret`.
- The block fails with "No renderer for the field type masilia_form": `masilia/ibexa-blocks` is there and the siteaccess lists its own `fields.ignored_types`: add `masilia_form`.
- The form does not show: `masilia_ibexa_form.system.<scope>.enabled`, or the form has no question.
- The form has no style: `assets:install` was not run (`/bundles/masiliaibexaform/front/masilia-form.css` gives a 404), or the browser keeps the old sheet. A theme changes the look with the custom properties `--masilia-form-accent`, `-accent-contrast`, `-accent-text`, `-text`, `-muted`, `-border`, `-surface`, `-error`, `-focus`, `-radius`, `-gap`, `-font` on `.masilia-form-wrapper` (see the README, Styling), not by rewriting `.masilia-form__*`.
- A mail has the look of another site: a template of yours uses `@ibexadesign/…` in a worker (the design engine remembers the first one); name the design.
- A valid submission is refused as "CSRF token is invalid": the request carries no `Sec-Fetch-Site: same-origin`, `Origin` nor `Referer` of the site (a proxy that strips them, a tool that posts).
- Nothing is mailed: no worker, no table `ibexa_messenger_messages` (`Ibexa\Bundle\Messenger\Migration\InstallSchemaMigration`), or no `from_address`. The messages of a form with no worker wait in `ibexa_messenger_messages`; a form with no recipient and no copy to the visitor sends none.
- The builder does not show: `ibexa:encore:compile --config-name ibexa` failed (`@dnd-kit` aliases come from `ibexa.config.setup.js`, then `yarn ibexa-generate-tsconfig`).
- `limits.max_length` (5000) is a cap on every value: a long text question that allows more gets a 400.
