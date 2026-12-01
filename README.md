# masilia/ibexa-form-builder

Forms that editors build in the Ibexa 5 admin, as a field of a content: questions and steps, a confirmation, who is told. Visitors send them on the front office; the submissions are kept, listed, exported and deleted in the admin.

Work in progress: not published yet (install it from a path or a VCS repository).

## Requirements

Ibexa OSS 5.0 (PHP 8.3+, Symfony 7.4) with `ibexa/core-persistence`, `ibexa/core-search`, `ibexa/doctrine-schema`, `ibexa/doctrine-migrations`, `ibexa/messenger`, `ibexa/cron` and `oneup/flysystem-bundle`; `masilia/ibexa-admin-kit` for the admin scripts. Optional: `symfony/rate-limiter`, `masilia/ibexa-ai`, `masilia/ibexa-blocks`, `masilia/ibexa-mailer`.

## Installation

1. `composer require masilia/ibexa-form-builder` and enable `Masilia\Bundle\IbexaFormBuilder\MasiliaIbexaFormBuilderBundle` (after the admin kit).
2. Import the routes of the admin: `config/routes/masilia_ibexa_form_builder_admin.yaml` with `resource: '@MasiliaIbexaFormBuilderBundle/Resources/config/routing_admin.yaml'`.
3. The tables: `ibexa:doctrine:migrations:migrate` (or, to run only this package: `ibexa:doctrine:migrations:execute 'Masilia\Bundle\IbexaFormBuilder\Migrations\InstallSchemaMigration' --up`). A new install gets them from `ibexa:doctrine:schema:dump-sql`. Ibexa's own messenger tables must exist too (`Ibexa\Bundle\Messenger\Migration\InstallSchemaMigration`).
4. The scripts of the builder: `yarn add @dnd-kit/core @dnd-kit/sortable @dnd-kit/utilities`, then `yarn ibexa-generate-tsconfig`, `bazinga:js-translation:dump public/assets --merge-domains` and `ibexa:encore:compile`. `bin/console assets:install` publishes the script of the front office (`masilia-form.js`).
5. A content type with a field of the type **Form** (`masilia_form`). The package does not create one; the host of this project has the block `form_builder` (migration `115_create_form_builder_block_content_type.yml`).
6. `cache:clear` and `cache:pool:clear cache.redis`.
7. **A worker**, or nothing is mailed: `messenger:consume ibexa.messenger.transport --bus=ibexa.messenger.bus`.
8. Give a role the policies of the module `masilia_form`.

Inside DDEV, prefix the commands with `ddev exec`.

## Configuration

By siteaccess or group, under `masilia_ibexa_form_builder.system.<scope>` (the defaults are the ones of `FormBuilderSettings`):

| Key | Default | |
|---|---|---|
| `enabled` | `true` | The forms are shown and accept submissions |
| `form_theme` | the package's | The Twig form theme of the forms |
| `from_address` | | The mails leave from it |
| `admin_notification` | `false` | The owner of the form is notified in the admin |
| `limits.max_fields`, `limits.max_length` | 60, 5000 | What a visitor may send |
| `uploads.max_size`, `uploads.mime_types` | 5 (MB), PDF, images, text, office | A question can ask for less, never more |
| `mail.attach_max_size` | 5 (MB) | Files up to this size are attached to the mail |
| `retention_days` | none | Submissions older than this are deleted by `masilia:form:purge` |
| `pagination.limit` | 25 | Submissions per page in the admin |
| `rate_limit.limit`, `rate_limit.interval` | none | Per visitor address (needs `symfony/rate-limiter`) |

The admin reads the settings in its own scope: what it needs to know of a site (the size of a file) goes in `default`.

## How a form is shown

A field of the type `masilia_form` is drawn by `ibexa_render_field(content, 'form')`. Its block calls the controller `FormController::viewAction` with `render(controller(...))`, as the query field of Ibexa does, and the page posts the form to itself. A valid form is handed to the processors (guard, keep, notify, confirm), then the visitor is redirected to `?masilia_form_sent=…` (or the page the editor chose). A fragment cannot redirect: a listener of the main request does.

Templates are in the design `standard` (`masilia_form/field.html.twig`, `form.html.twig`, `form_theme.html.twig`, `confirmation.html.twig`, `emails/…`): a design overrides them, or names another form theme with `form_theme`.

With `masilia/ibexa-blocks`, the bundle adds `masilia_form` to `masilia_ibexa_blocks.system.default.fields.ignored_types`; a siteaccess that lists its own `ignored_types` must add it.

### Cache and CSRF

The form is protected by Symfony's stateless CSRF token (same origin check on `Sec-Fetch-Site`, `Origin` or `Referer`): no session is started, so the page stays cacheable.

## Styling

The form links the stylesheet of the package, `bundles/masiliaibexaformbuilder/front/masilia-form.css` (plain CSS, published by `assets:install`, nothing to compile). It is a reading column of 40rem, fields and buttons with a visible focus, the steps with Previous / Next and the progress, the error and the confirmation states, in logical properties (a right-to-left site needs nothing more).

A theme dresses the forms by giving values to these custom properties on `.masilia-form-wrapper`, not by rewriting the rules. The defaults of the sheet have no specificity, so a rule of a theme wins whatever is loaded first (the sheet is linked from the body, after the CSS of the theme):

| Property | Default | |
|---|---|---|
| `--masilia-form-accent` | `#1f4e79` | Buttons, checked boxes, focus, the confirmation |
| `--masilia-form-accent-contrast` | `#ffffff` | Text on the accent |
| `--masilia-form-accent-text` | the accent | The accent as text or outline on the surface (the "Previous" button): set it when the accent does not read on the surface |
| `--masilia-form-text` | `#1c2430` | Text |
| `--masilia-form-muted` | `#5b6575` | Help, progress, intro texts |
| `--masilia-form-border` | `#c9d0da` | Border of the fields |
| `--masilia-form-surface` | `#ffffff` | Background of the fields |
| `--masilia-form-error` | `#b42318` | Required mark, invalid field, error messages |
| `--masilia-form-focus` | the accent | Outline of the focused field |
| `--masilia-form-radius` | `0.5rem` | Corners of fields and buttons |
| `--masilia-form-gap` | `1.25rem` | Space between the questions |
| `--masilia-form-font` | `inherit` | Font of the form |

```scss
.masilia-form-wrapper {
  --masilia-form-accent: var(--primary-color);
  --masilia-form-text: var(--text-color);
  --masilia-form-radius: 4px;
}
```

A design that wants to style everything itself overrides `masilia_form/form.html.twig` (and then does not link the sheet), or names its own form theme with the `form_theme` setting. The default form theme adds, to Symfony's div layout, `masilia-form__row--check` on the row of a single checkbox (the box first, then its label) and `masilia-form__choices` / `masilia-form__choice` around the radio buttons and checkboxes of a list.

## Mails

A submission sends two mails, by the worker of the queue: one to the people the form names, and, when the form says so, a copy to the visitor. They are made of four templates in `Resources/views/themes/standard/emails/`:

| Template | What it is |
|---|---|
| `masilia_form_layout.html.twig` | The skeleton of the mails (tables and inline styles, what mail clients read). It asks of the mails a `block content` only. |
| `masilia_form_answers.html.twig` | The answers, one under another: the label small above, the answer under it. |
| `masilia_form_submission.html.twig` | The mail to the people the form names: the subject as a title, the answers, the reference of the submission. |
| `masilia_form_copy.html.twig` | The copy to the visitor: an intro and the answers (no title, no size of the files). |

The mails fill the blocks `heading`, `intro`, `answers` and `reference` (inside `content`).

### Changing how they look

A design (a folder `templates/themes/<design>/emails/`) changes the mails by writing a file with the name of the one it changes. Three levels, from the common one to the rare one:

1. **Restyle**: write `emails/masilia_form_layout.html.twig`, extend the layout of the package by its physical name, and say the `brand`. Both mails follow.

   ```twig
   {% extends '@MasiliaIbexaFormBuilder/themes/standard/emails/masilia_form_layout.html.twig' %}
   {% set brand = {name: 'My site', primary: '#065f46', font: 'Georgia, serif'} %}
   ```

   `brand`, every key optional: `primary`, `contrast` (text on the primary), `text`, `muted`, `background`, `surface`, `border`, `font`, `radius`, `name`, `logo` (the address of an image). With a `name` or a `logo` the mail has a band of the primary colour at its top.
2. **Remake the skeleton**: the same file, without extending the package: write your own layout, or extend the frame of the site (`{% extends '@my_design/emails/parts/frame.twig' %}`). The mails only need it to have a `block content`; they give `preheader` and `subject`.
3. **Change a content**: write `emails/masilia_form_answers.html.twig` (another table) or one of the mails. To change one part of a mail, extend it by its physical name and give the block:

   ```twig
   {% extends '@MasiliaIbexaFormBuilder/themes/standard/emails/masilia_form_submission.html.twig' %}
   {% block heading %}<h1>A new message for the Alliance</h1>{% endblock %}
   ```

The physical name (`@MasiliaIbexaFormBuilder/…`) is for extending: a file of a design that extends `@ibexadesign/…` under its own name would extend itself.

**Name the design, not `@ibexadesign`.** The design engine of Ibexa remembers what `@ibexadesign/x` stands for, for as long as a process lives, and a worker handles the messages of every site: the mail of the second site would have the design of the first. The handler therefore renders `@<design>/emails/…`, with the design of the siteaccess the form was sent on, and gives it to the mails as `design`: they name their layout and their answers with it. A template of yours that is rendered in a worker should do the same (`{% extends '@my_design/…' %}`, or `'@' ~ design ~ '/…'`). Restart the workers from time to time (`messenger:consume … --limit=100`), as any worker.

## Kinds of question

`text`, `textarea`, `email`, `tel`, `url`, `number`, `date`, `select`, `radio`, `checkboxes`, `checkbox`, `file`, `hidden`, `paragraph`. A project adds one:

```php
final class RatingKind implements \Masilia\Contracts\IbexaFormBuilder\FieldKind\FieldKind { /* identifier, isInput, settingsConstraints, buildFormField, toAnswer, describe */ }
```

Any service that implements `FieldKind` is tagged by autoconfiguration; the builder shows it in its palette (its label is a translation key, `kind.<id>.label`).

## Submissions

- Admin: the tab **Submissions** of the content (the latest ones), then the page that lists them with filters (language, period), one submission, its files, the CSV export (formula-looking cells are written as text) and the deletion.
- PHP: `Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionService` (`findSubmissions`, `countSubmissions`, `loadSubmission`, `deleteSubmission`), always for the current user. Events: `SubmissionCreatedEvent`, `SubmissionDeletedEvent`, `FormBuildEvent`.
- Policies of the module `masilia_form`: `read_submissions`, `export_submissions`, `delete_submissions`, each limitable by section or subtree. A query that does not say which form it reads is served only to a policy with no limitation.

## Privacy

Submissions are personal data. Files are kept in `var/masilia_form/`, outside of `public/`, and served only by the admin to who may read the submissions, with `Content-Security-Policy: sandbox`. `masilia:form:purge [--dry-run]` (every night through `ibexa:cron:run`) deletes what a site keeps for longer than its `retention_days`; a content that is deleted from Ibexa takes its submissions and their files with it. A form with `store: false` is only mailed (its files go once it is).

## The assistant

With `masilia/ibexa-ai`: `form.kinds.list`, `form.submissions.count`, `form.submissions.list` (an approval card: personal data) and a skill. A form is made with `content.create` / `content.update`, giving the value that `form.kinds.list` shows.

## Known limits

- **The visitor's address and the rate limit.** `rate_limit` tells visitors apart by `Request::getClientIp()`: behind Varnish or any proxy, set `framework.trusted_proxies` (and `trusted_headers`), or every visitor has the address of the proxy and one of them can use up the share of all.
- **A form that does not keep its submissions (`store: false`)** is only mailed. Its files go with the mail and are deleted once it is sent, so only a file up to `mail.attach_max_size` is written at all, and only when the form names someone to write to; a larger one is named in the mail and dropped. A mail that fails is tried again by the queue with its files; a message that fails for good leaves them in `var/masilia_form/` (look in the failed messages of the queue).
- **The page draws the form inline** (`render(controller())`): it reads what a visitor sent in the main request, so the fragment is not for ESI.
- **A policy with no limitation** (`masilia_form/read_submissions` without section or subtree) covers every form; the right to read the content of the form is asked on top for a limited policy and in the pages of the admin, not for a user whose policy is unlimited when the service is used directly (the assistant, a command).

- The builder and the pages of the admin were written without being driven in a browser; a first pass by a person is expected.
- A siteaccess that is a registry of its own (`masilia/ibexa-sites`) is read as any other siteaccess.
- The type of form (simple, or in steps) is not stored: it is the number of steps of the definition (and a title on the only step makes it a form in steps). The steps of the builder move with buttons, the questions with the mouse or the keyboard.

## License

MIT
