# Changelog

All notable changes to `masilia/ibexa-form` are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/) (before 1.0, a minor version may contain breaking changes).

## [Unreleased]

## [1.0.0] - 2026-12-07

First stable version: identical to 1.0.0-rc.1, which nobody found a defect in. What the contracts (`src/contracts`), the configuration, the routes, the tables and the console commands promise is now covered by Semantic Versioning: a break needs a new major version. The classes of `src/lib` and `src/bundle` are `@internal`. The details of the work are in the entry of 1.0.0-rc.1 below, and [UPGRADE.md](UPGRADE.md) says what to change when moving from the betas. A project that required the candidate with `^1.0@rc` can write `^1.0`.

## [1.0.0-rc.1] - 2026-12-06

First release candidate of 1.0: what the contracts (`src/contracts`), the configuration, the routes, the tables and the console commands promise is meant to stay the same in 1.0, and only a defect found in the candidate changes it. The classes of `src/lib` and `src/bundle` are `@internal`. Install it with `composer require masilia/ibexa-form:^1.0@rc`; the stable 1.0.0 follows when nobody has found one. See [UPGRADE.md](UPGRADE.md) to move from the betas.

### Changed
- Requires `masilia/ibexa-admin-kit` `^1.0` (it was `^0.2.4`), `masilia/ibexa-sites` `^1.0` (it was `^0.3`) and PHP `^8.3` (it was `>=8.3`, which also allowed PHP 9). Update them together: `composer update masilia/ibexa-form masilia/ibexa-sites masilia/ibexa-admin-kit`, then rebuild the admin (`php bin/console ibexa:encore:compile`) and hard-reload the page. The admin scripts import the kit from its entry points; nothing changes on the page. The development dependency on `masilia/ibexa-ai` is `^3.1` (the first version that works with the kit 1.0).
- The tools of the CI come from Packagist (`masilia/ibexa-dev-tools` `^1.0`: no `repositories` entry is left), the shared workflows are pinned to a tag, the tests of the admin scripts run against the kit that Composer resolves (not a clone of it), the imports of the kit are checked, and the comparison with the previous version (`roave/backward-compatibility-check`) is informative for a pre-release.

## [0.1.0-beta.3] - 2026-12-06

Third beta: the package no longer depends on classes that Ibexa marks `@internal`, so the `~5.0.0` pin of the Ibexa packages is gone. Nothing to run again: read [UPGRADE.md](UPGRADE.md) for what may matter to a project.

### Changed
- **No class that Ibexa marks `@internal` is used any more.** The tables of the submissions are read and written with DBAL (the criteria and sort clauses of `ibexa/core-search`, which are contracts, are put in SQL by the package), and the two migrations are plain Doctrine Migrations, listed in the `doctrine_migrations` configuration by the bundle. The package no longer requires `ibexa/core-persistence`, `ibexa/doctrine-migrations` (their `~5.0.0` pin is gone) nor `ibexa/twig-components` (it was never used); it requires `doctrine/doctrine-migrations-bundle` and `doctrine/migrations`. The floor of `ibexa/doctrine-schema` is `^5.0` again. The versions the migrations are recorded under do not change: nothing runs again.
- The current user of the page of the mails is read with `PermissionResolver` (the `getAPIUser()` of the security user is deprecated), and the field type is declared not indexable with a class of the package instead of `Ibexa\Core\FieldType\Unindexed`.

### Added
- Tests of the translation of the search criteria into SQL (the columns allowed, `%` and `_` as letters, empty lists, null, what is refused), run on a real table.
- The README lists the few classes of Ibexa outside the contracts that the package leans on ("Ibexa API outside the contracts"); the CI runs the tests against `5.0.x-dev` of Ibexa, informatively.

## [0.1.0-beta.2] - 2026-12-06

Second beta: the anti-spam question, and the corrections of a first audit. Read [UPGRADE.md](UPGRADE.md): two changes are visible to a project (the answers to a question with choices, and the copy to the visitor).

### Added
- The **anti-spam question** (kind `antispam`): a proof of work that the visitor's browser solves, with the widget of ALTCHA (MIT) served by the package: no third party, no cookie, no consent to ask. It is not an answer (not kept, exported or mailed), has the setting `invisible`, and can be added once to a form. The challenge is signed with the secret of the site, expires, is used once and has a minimum delay before the form may be sent (`spam.*`); it comes from the route `GET /masilia-form/challenge` (`routing_front.yaml`, to import in the application), which is never cached.
- The checks on the text: `spam.max_links` and `spam.blocked_words` refuse, with a message to the visitor, a text answer that holds too many links or a word the site does not want. Both are off by default.
- `Masilia\Contracts\IbexaForm\FieldKind\GuardKind`: a kind that guards the form (adds a field, gives no answer). Additive: `FieldKind` did not change.
- Requires `altcha-org/altcha` (^2.4) and declares `symfony/string`.

### Changed
- **The copy to the visitor is sent only when something stops robots**: the form has the Anti-spam question, or the site says `rate_limit`. The copy writes to an address that the visitor typed, with what the visitor typed in it: without that, a robot could make the site write to any address. Without either, the team is still told and the copy is not sent (a notice is logged); the builder says so under the toggle.
- **Breaking (answers):** the answer to a question with choices (menu, radio buttons, checkboxes) keeps the **label** the visitor read, not the value of the choice: the list, the CSV and the mails say "Press", not `option_1`. The builder makes the value of a choice once, when the choice is added (`c_k3x9`), and no longer asks the editor for it: a label in any script (Arabic, say) needs no value made from it, and correcting a label does not change a published form. The answers kept before this change keep their value; the form definitions are not changed.
- The box of the anti-spam question is a card in the style of the form (rounded, a light shadow, a round-cornered box with a centred tick on a soft tint of the accent, an accent ring while it checks, a red card when it fails), made from the `--masilia-form-*` tokens: a theme that dresses the form dresses it. Light whatever the system's theme is; right-to-left, `prefers-reduced-motion` and `forced-colors` are handled.

### Fixed
- The dependencies that the code uses are declared: `symfony/serializer`, `symfony/options-resolver`, `symfony/security-core`, `symfony/event-dispatcher-contracts`, `symfony/translation` (it was a dev dependency), `psr/cache`, `knplabs/knp-menu` and `ext-mbstring`.
- On a platform other than MySQL and MariaDB the migrations are skipped with their reason instead of stopping `ibexa:doctrine:migrations:migrate`.
- The installation steps of the README and of the skill are complete: both migrations (`AddMailSettingsMigration` was missing), the bundles of the kit and of the registry of sites, the YAML of the routes, Ibexa 5.0.10 or later, the versions of `@dnd-kit`.
- A listener of `SubmissionCreatedEvent` that throws no longer undoes a submission that is stored: it is logged, the submission and its files are kept (the caller used to delete the files, leave a row naming them, and the visitor, told of an error, sent the form again).
- A copy of the submission to the visitor that fails (an address the mailer refuses) no longer makes the queue send the mail to the team again and again: once the team has been told, the failure of the copy is logged and the copy is not tried again. The address of the visitor is checked with the class that writes the mail.
- A form that is refused (a message that is too long, too many submissions by the same visitor) is drawn again with a message (and what the visitor typed, when the refusal is the rate limit; a message that is too long is not read into the form, so it comes back empty) instead of making the form disappear from the page (in production Symfony swallows an error thrown by a fragment; in debug it is a 500). A line break sent as CRLF now counts for one character, and a question that allows more than `limits.max_length` is let through up to its own limit.

## [0.1.0-beta.1] - 2026-12-06

First published version, in beta: the API may still change before 1.0.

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
- The mails of the forms look like mails: two templates, one to the people the form names (`emails/masilia_form_submission.html.twig`) and one recap to the visitor (`emails/masilia_form_recap.html.twig`), that extend one layout with the blocks `style`, `header` (`brand`, `title`), `content` (`answers`) and `footer` (`emails/masilia_form_layout.html.twig`: a band in the colour of the site with a ring or a logo, the title in a serif font, chips, a box for files, a rule in the footer; style in classes put inline by `inline_css`: the package requires `twig/cssinliner-extra`). A site says its colours, font, name and logo in `mail.tokens` of its config (checked when the configuration is read); a design gives a block to the layout or writes a file of the same name (design engine). `@ibexadesign` is now safe in a worker: the package decorates the template name resolver of the design engine of Ibexa, which remembered the design of the first siteaccess it served, with a memory per design (`DesignScopedTemplateNameResolver`; the package requires `ibexa/design-engine`). The band can have an image behind the title (`mail.tokens.hero`; the package serves `mail/hero-rings.png`), and the title has its own font (`heading_font`). The answers are compact: one table with a row for each answer, label and value side by side (a long text keeps the whole width under its label), a smaller band, and a `@media` for small screens that stacks the columns.
- The page **Admin > Form mails** (`masilia_form/manage_mails`): for each site of the registry of sites, the name, the logo, the image behind the title (native image picker, the content is kept and its address made when a mail is sent), the colours, the fonts, the corners and the texts by language (tagline, copyright, footers, intro of the recap), with the real mail drawn beside the settings. What it sets is kept in `masilia_form_mail_settings` (a migration) and comes before the config and the defaults; every value is checked again when it is read, since it goes into the style of the mail. The layout has a tagline and a copyright line; the handler writes the mails in the language of the form (it used the language of the worker) and finds the site by the siteaccess Ibexa restores. `masilia/ibexa-sites` is required now. The mail is edited by clicking it: the preview marks its parts (`data-slot`, in the preview only) and a click opens the editor of the part beside it; a row of buttons does the same from the keyboard.
- The configuration under the form in the admin is three blocks of Ibexa's details component, as its tab "Details" has them (Sending, Notifications, Submissions: a small grey label above each value), and the title of a step is the header of a block of Ibexa.
- In the admin, the form in the view of a content is drawn in the form theme of the admin, disabled, with its configuration below (what follows a submission, who is mailed, whether the submissions are kept). It is compact (not as wide as the page) and a form of several steps is shown one step at a time, with a switcher and Previous / Next buttons, to simulate the visitor's way through it.
- Notifications through the queue of Ibexa's messenger: a mail to the people the form names (with the files attached up to a size), a copy to the visitor, and a notification in the admin for the owner of the form.
- `masilia:form:purge` (and the cron of Ibexa): submissions older than `retention_days` of their site are deleted, with their files; a content that is deleted takes its submissions.
- The assistant (with `masilia/ibexa-ai`): `form.kinds.list`, `form.submissions.count`, `form.submissions.list` and a skill.
- Settings by siteaccess under `masilia_ibexa_form.system.<scope>`.

### Changed
- Requires `ibexa/core-persistence` and `ibexa/doctrine-migrations` at `~5.0.0`: the persistence uses the gateways of `ibexa/core-persistence` and the migrations of `ibexa/doctrine-migrations`, which Ibexa marks `@internal`: both packages are kept to `~5.0.0`.

[Unreleased]: https://github.com/MasiliaLabs/ibexa-form/compare/1.0.0...HEAD
[1.0.0]: https://github.com/MasiliaLabs/ibexa-form/compare/1.0.0-rc.1...1.0.0
[1.0.0-rc.1]: https://github.com/MasiliaLabs/ibexa-form/compare/0.1.0-beta.3...1.0.0-rc.1
[0.1.0-beta.3]: https://github.com/MasiliaLabs/ibexa-form/compare/0.1.0-beta.2...0.1.0-beta.3
[0.1.0-beta.2]: https://github.com/MasiliaLabs/ibexa-form/compare/0.1.0-beta.1...0.1.0-beta.2
[0.1.0-beta.1]: https://github.com/MasiliaLabs/ibexa-form/releases/tag/0.1.0-beta.1
