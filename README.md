# masilia/ibexa-form

[![CI](https://github.com/MasiliaLabs/ibexa-form/actions/workflows/ci.yml/badge.svg)](https://github.com/MasiliaLabs/ibexa-form/actions/workflows/ci.yml)
[![Latest version](https://img.shields.io/packagist/v/masilia/ibexa-form.svg)](https://packagist.org/packages/masilia/ibexa-form)
[![Downloads](https://img.shields.io/packagist/dt/masilia/ibexa-form.svg)](https://packagist.org/packages/masilia/ibexa-form/stats)
[![PHP](https://img.shields.io/packagist/php-v/masilia/ibexa-form.svg)](https://packagist.org/packages/masilia/ibexa-form)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

Forms that editors build in the Ibexa 5 admin, as a field of a content: questions and steps, a confirmation, who is told. Visitors send them on the front office; the submissions are kept, listed, exported and deleted in the admin.

**What it does:** a field type **Form** whose value is the whole form (questions, steps, confirmation, who is told), a builder in the content edit page, the form on the front office (steps without JavaScript, honeypot, stateless CSRF token, an optional anti-spam question with no third party), the submissions kept, listed, exported and purged, mails to the team and to the visitor, and an admin page to set how those mails look for each site.

> **Release candidate.** `1.0.0-rc.1` is the current version (after three betas). The contracts, the configuration, the routes and the tables are meant to stay as they are in 1.0, and only a defect found in the candidate changes them; every change that breaks something is listed in the [CHANGELOG](CHANGELOG.md) (**Breaking**) and explained in [UPGRADE.md](UPGRADE.md).

## Screenshots

Taken on a demo site with made-up data. Click a picture to see it full size.

<table>
  <tr>
    <td width="33%"><a href="docs/images/builder-questions.png"><img src="docs/images/builder-questions.png" alt="The form builder in the content edit page: the questions on the left, the kinds of question to add on the right"></a><br><sub>The builder: questions, and the palette to add more.</sub></td>
    <td width="33%"><a href="docs/images/builder-settings.png"><img src="docs/images/builder-settings.png" alt="The Notifications tab of the form: who receives each submission, the subject, the visitor's address"></a><br><sub>Confirmation and notifications of a form.</sub></td>
    <td width="33%"><a href="docs/images/form-front.png"><img src="docs/images/form-front.png" alt="The contact form on the public page of the site"></a><br><sub>The form on the front office.</sub></td>
  </tr>
  <tr>
    <td width="33%"><a href="docs/images/submissions.png"><img src="docs/images/submissions.png" alt="The list of the submissions of a form in the admin, with filters, export and delete"></a><br><sub>The submissions of a form, in the admin.</sub></td>
    <td width="33%"><a href="docs/images/mails-page.png"><img src="docs/images/mails-page.png" alt="The Form mails page: language, mail and width choices, the parts to edit, and a preview of the mail"></a><br><sub>Form mails: how the mails of a site look.</sub></td>
    <td width="33%"><a href="docs/images/mails-editor.png"><img src="docs/images/mails-editor.png" alt="The editor of the band of the mail open beside the preview, with colour choices"></a><br><sub>A part of the mail opened for editing.</sub></td>
  </tr>
</table>

## Requirements

- PHP 8.3 or 8.4
- Ibexa OSS **5.0** (Symfony 7.4) with `ibexa/core-search`, `ibexa/doctrine-schema`, `ibexa/messenger`, `ibexa/cron` and `oneup/flysystem-bundle` (Composer installs them)
- MySQL or MariaDB (the migrations are written for them)
- For the admin pages: [`masilia/ibexa-admin-kit`](https://github.com/MasiliaLabs/ibexa-admin-kit) `^0.2.4` and [`masilia/ibexa-sites`](https://github.com/MasiliaLabs/ibexa-sites) `^0.3`: both are required, and both bundles must be enabled and set up (the page of the mails reads the sites of the registry; see their READMEs for their routes and migrations)
- Optional: `symfony/rate-limiter` (a limit of submissions by visitor), [`masilia/ibexa-ai`](https://github.com/MasiliaLabs/ibexa-ai) (the assistant reads the kinds of question and the submissions), [`masilia/ibexa-mailer`](https://github.com/MasiliaLabs/ibexa-mailer) (the mail transport of each site), [`masilia/ibexa-blocks`](https://github.com/MasiliaLabs/ibexa-blocks)

## Installation

1. `composer require masilia/ibexa-form:^1.0@rc` (`@rc` goes away at 1.0.0: Composer installs a pre-release only when it is asked to), and enable the bundles in `config/bundles.php`, the kit and the registry of sites before this one (Symfony Flex does it for a package that has a recipe; this one has none yet):

   ```php
   Masilia\Bundle\IbexaAdminKit\MasiliaIbexaAdminKitBundle::class => ['all' => true],
   Masilia\Bundle\IbexaSites\MasiliaIbexaSitesBundle::class => ['all' => true],
   Masilia\Bundle\IbexaForm\MasiliaIbexaFormBundle::class => ['all' => true],
   ```

2. Import the routes (`config/routes/masilia_ibexa_form_admin.yaml` and `config/routes/masilia_ibexa_form_front.yaml`):

   ```yaml
   # the submissions and the page "Form mails", in the admin
   masilia_ibexa_form_admin:
       resource: '@MasiliaIbexaFormBundle/Resources/config/routing_admin.yaml'

   # the challenge of the anti-spam question: GET /masilia-form/challenge, never cached (needed only if you use that question)
   masilia_ibexa_form_front:
       resource: '@MasiliaIbexaFormBundle/Resources/config/routing_front.yaml'
   ```

3. The tables: `doctrine:migrations:migrate` (or `ibexa:doctrine:migrations:migrate`: both read the same configuration) runs the two migrations of this package (`InstallSchemaMigration`: the submissions; `AddMailSettingsMigration`: the settings of the mails of each site, `masilia_form_mail_settings`). To run only this package, execute **both**: `doctrine:migrations:execute 'Masilia\Bundle\IbexaForm\Migrations\InstallSchemaMigration' --up`, then the same with `AddMailSettingsMigration`. They are Doctrine Migrations (the package lists them in the `doctrine_migrations` configuration by itself). A new install gets the tables from `ibexa:doctrine:schema:dump-sql`. On a platform other than MySQL and MariaDB the migrations are skipped with a message (the SQL is written for those two). Ibexa's own messenger tables must exist too (`Ibexa\Bundle\Messenger\Migration\InstallSchemaMigration`).
4. The scripts of the builder: `yarn add @dnd-kit/core@^6.3.1 @dnd-kit/sortable@^10 @dnd-kit/utilities@^3.2.2` (without them the build of the admin fails), then `yarn ibexa-generate-tsconfig`, `bazinga:js-translation:dump public/assets --merge-domains` and `ibexa:encore:compile`. `bin/console assets:install` publishes the script of the front office (`masilia-form.js`).
5. A content type with a field of the type **Form** (`masilia_form`). The package does not create one: add the field to a content type of your own in the admin (Content types), or with a migration:

   ```yaml
   -
       type: content_type
       mode: create
       content_type_group: Content
       identifier: form
       name:
           eng-GB: 'Form'
       name_pattern: '<title>'
       attributes:
           -
               identifier: title
               type: ibexa_string
               name:
                   eng-GB: 'Title'
               required: true
           -
               identifier: form
               type: masilia_form
               name:
                   eng-GB: 'Form'
               required: true
   ```
6. `cache:clear` and `cache:pool:clear cache.app`.
7. **A worker**, or nothing is mailed: `messenger:consume ibexa.messenger.transport --bus=ibexa.messenger.bus`.
8. Give a role the policies of the module `masilia_form`.

Inside DDEV, prefix the commands with `ddev exec`.

## Configuration

By siteaccess or group, under `masilia_ibexa_form.system.<scope>` (the defaults are the ones of `FormSettings`):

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
| `spam.secret` | derived from `kernel.secret` | Signs the challenges of the anti-spam question (see below) |
| `spam.challenge.cost`, `.expires`, `.min_seconds` | 5000, 3600 (s), 2 (s) | How hard the challenge is, how long it may be answered, the delay before a form may be sent |
| `spam.max_links` | none | The most links the text answers may hold (0: none at all) |
| `spam.blocked_words` | none | Words and phrases a text answer may not hold (case and accents do not matter) |

The admin reads the settings in its own scope: what it needs to know of a site (the size of a file) goes in `default`.

## How a form is shown

A field of the type `masilia_form` is drawn by `ibexa_render_field(content, 'form')`. Its block calls the controller `FormController::viewAction` with `render(controller(...))`, as the query field of Ibexa does, and the page posts the form to itself. A valid form is handed to the processors (guard, keep, notify, confirm), then the visitor is redirected to `?masilia_form_sent=…` (or the page the editor chose). A fragment cannot redirect: a listener of the main request does.

Templates are in the design `standard` (`masilia_form/field.html.twig`, `form.html.twig`, `form_theme.html.twig`, `confirmation.html.twig`, `emails/…`): a design overrides them, or names another form theme with `form_theme`.

With `masilia/ibexa-blocks`, the bundle adds `masilia_form` to `masilia_ibexa_blocks.system.default.fields.ignored_types`; a siteaccess that lists its own `ignored_types` must add it.

### Cache and CSRF

The form is protected by Symfony's stateless CSRF token (same origin check on `Sec-Fetch-Site`, `Origin` or `Referer`): no session is started, so the page stays cacheable.

## Spam protection

Every form has a **honeypot** (a field a person does not see; a robot that fills it gets "sent" and nothing is kept or mailed), the CSRF token above and, when the site says `rate_limit`, a limit of submissions by visitor. Two things more, both optional:

**The anti-spam question.** In the builder, drag the kind **Anti-spam** into the form (usually before the button to send). The visitor's browser solves a small proof of work ([ALTCHA](https://altcha.org), MIT): **no third party, no cookie, no tracking**, so there is nothing to put in front of a consent banner. The question is not an answer: it is not kept, not exported and not mailed. Its setting `invisible` hides the box (the check runs in the background as the visitor fills the form). A form can have the question once.

- The challenge is signed with the secret of the site (`spam.secret`, else one derived from `kernel.secret`), valid for `spam.challenge.expires` seconds, **used once** (the used ones are remembered in `cache.app`) and refused when the form comes back sooner than `spam.challenge.min_seconds` after the challenge was given.
- A page served from a cache is the same for everyone, so the challenge is not in the page: the widget asks for it from `GET /masilia-form/challenge`, which is never cached. **Import `routing_front.yaml`** (see Installation) or nobody can send a form that has the question.
- The widget (`altcha 3.8.0`, 122 KB) is in `public/front/altcha/` with its licence and is loaded **only by a form that has the question**. Its texts come from the translation domain `masilia_ibexa_form_front` (`challenge.*`, en and fr). It needs JavaScript: without it the visitor is told, and the server refuses the form.
- A visitor who fails is told why, beside the widget (the check failed, it expired, it was already used, wait a moment): nothing is lost in silence.

**The copy to the visitor** (the toggle of the Notifications tab) writes to an address that the visitor typed, with what they typed in it. It is sent **only when something stops robots**: the form has the Anti-spam question, or the site says `rate_limit`. Without either the team is still told and the copy is not sent (a notice is logged).

**Checks on the text.** `spam.max_links` and `spam.blocked_words` look at the answers of the questions of the kinds `text` and `textarea` (the address of an `url` question is not counted). They are off until a site says so. A visitor who is stopped is told ("too many links", "a word that is not allowed") and can write the message again; the word is not named.

```yaml
masilia_ibexa_form:
    system:
        example_group:
            spam:
                challenge: { min_seconds: 2 }
                max_links: 2
                blocked_words: [casino, 'work from home']
```

## Styling

The form links the stylesheet of the package, `bundles/masiliaibexaform/front/masilia-form.css` (plain CSS, published by `assets:install`, nothing to compile). It is a reading column of 40rem, fields and buttons with a visible focus, the steps with Previous / Next and the progress, the error and the confirmation states, in logical properties (a right-to-left site needs nothing more).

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

The anti-spam question reads the same tokens: its card takes the surface, the border, the radius, the text, the accent (the box when it is checked, the focus, the ring that turns) and the error colour from the table above, so a theme that dresses the form dresses it, with no rule of its own. It stays light whatever the system's theme is (the form has no dark mode), keeps a visible ring for the keyboard, slows its ring under `prefers-reduced-motion` and follows the system's colours under `forced-colors`.

```scss
.masilia-form-wrapper {
  --masilia-form-accent: var(--primary-color);
  --masilia-form-text: var(--text-color);
  --masilia-form-radius: 4px;
}
```

A design that wants to style everything itself overrides `masilia_form/form.html.twig` (and then does not link the sheet), or names its own form theme with the `form_theme` setting. The default form theme adds, to Symfony's div layout, `masilia-form__row--check` on the row of a single checkbox (the box first, then its label) and `masilia-form__choices` / `masilia-form__choice` around the radio buttons and checkboxes of a list.

## Mails

A submission sends two mails, by the worker of the queue: one to the people the form names (`emails/masilia_form_submission.html.twig`: the subject as the title of the band with the reference, the answers with the size of the files) and, when the form says so, a recap to the visitor (`emails/masilia_form_recap.html.twig`: an intro as the title of the band and the answers, no size, no reference). Both extend one layout, `emails/masilia_form_layout.html.twig` (in `Resources/views/themes/standard/`), which has the blocks `style` (the CSS, in classes, put inline by `inline_css`: what mail clients read), `header` (the band, with the blocks `brand`, the logo or the ring and the name, and `title`, which each mail fills), `content` (the block `answers`: one table, one row per answer, the label on the left and the value on the right; a long text, a `textarea` or more than 60 characters, has the whole width under its label; a list is chips, a file is its name and, for the team, its size in grey, yes is a tick) and `footer`. On a small screen (480 px and less, in the clients that read `@media`) the margins shrink and the two columns stack. Mail clients read no flex, grid or svg: the layout is blocks, inline-blocks and one table, and each background has a plain colour before the image or the gradient. The font, the colour and the background are on a `div` of the mail as well as on `body`, and the direction is on it too: Gmail drops `html` and `body`.

### The admin page "Form mails"

**Admin > Form mails** sets, for each site of the registry of sites (`masilia/ibexa-sites`), how its mails look and what they say. **The mail is drawn in the middle of the page and is edited by clicking it**: the part under the pointer is outlined and named, a click opens its editor beside it (the settings go into the mail as they are changed), and `Done`, `Esc` or a click elsewhere closes it. A row of buttons (**Edit: Band, Logo and name, …**) opens the same editors from the keyboard, and when a design replaced the mail by its own (which has no parts to click). What each part edits:

| Part | Editor |
|---|---|
| Band | its colour, the colour of its text, the image behind the title |
| Logo and name | the name, the logo, the accent (the ring of the logo and the rule of the footer) |
| Tagline | the text |
| Title | the text of the title of the recap, and the font of the titles (the title of the mail to the team is the subject of the form: the builder sets it) |
| Answers | the colour of the text and of the small text, the font |
| Footer, Copyright | the texts (the footer of the mail being shown) |
| Card, Background | the colour of the card and its corners; the colour behind |

What is not there yet (a tagline, a copyright, a name) is drawn as a place to click, in the preview only. In more detail:

- **Identity**: the name, the logo and the image behind the title (none, the rings of the package, or an image of the content). An image is picked with the native picker of Ibexa (`image_asset`: it opens in the Media, browses and searches the whole tree, shows the image when it is selected, and offers only what the person may read); the site keeps the **content**, and the address is made when a mail is sent (the variation in `mail.logo_variation`, `mail.hero_variation`, on the host of the site).
- **Colours** and **type**: the colours of the tokens below (with a warning, never a refusal, when a text is hard to read on its colour), the fonts (each ends with fonts every system has) and the corners.
- **Texts**, for each language of the site: a tagline (in the band), a copyright line (in the footer), the footers of the two mails and the title of the recap. What is empty is the translation of the package; a text written in one language only is used for the others.

Saving is enough to put it live: the next mail of the site has it. **What the admin sets comes before the config (`mail.tokens`), which comes before the defaults of the package**; "Back to the defaults" deletes what was set for the site. The preview is the real template, in the design of the site, with a made-up submission (`POST /api/masilia/form-mails/sites/{site}/preview`, the same code as the worker), with the parts marked `data-slot` and the empty ones drawn as places to click: **only in the preview, the mails that are sent have neither**. The page shows it in a frame that can be read by the page and runs nothing of the mail (`sandbox="allow-same-origin"`, without scripts); the clicks are taken by a layer over the frame. It needs the function `masilia_form/manage_mails` in a role. The structure of the mails (the blocks of the layout) is not in the admin: it stays in Twig, below.

**Deploying**: run the migration (`ibexa:doctrine:migrations:migrate`, it creates `masilia_form_mail_settings`) before the new version sends mails; without the table the mails are sent with the config alone and the error is logged. The page needs the assets (`yarn encore`/`ibexa:encore:compile`, `assets:install`, `bazinga:js-translation:dump public/assets --merge-domains`).

### Changing how they look in files

From the common to the rare:

1. **Tokens, in the config of the site.** Colours, font, name and logo are `mail.tokens`, by siteaccess or group (every key optional, what is not said is the default):

   ```yaml
   masilia_ibexa_form:
       system:
           example_group:
               mail:
                   tokens:
                       name: Example Site         # beside the ring of the logo, and in the footer
                       logo: 'https://example.org/logo.png'   # replaces the ring and the name
                       hero: 'https://example.org/bundles/masiliaibexaform/mail/hero-rings.png'   # the image behind the title
                       primary: '#065f46'         # the band, the labels
                       contrast: '#ffffff'        # the text on the primary colour
                       accent: '#d4a843'          # the ring of the logo and the rule of the footer (white ring and no rule by default)
                       text: '#1c2430'
                       muted: '#5b6575'           # the reference
                       background: '#f3f4f6'      # behind the mail, and the answers
                       surface: '#ffffff'         # the mail itself
                       font: "'Source Sans 3', Arial, sans-serif"
                       heading_font: "'Playfair Display', Georgia, serif"   # the title (Georgia by default)
                       radius: 16px
   ```

   The values go into a style, so they are checked when the configuration is read: a colour is `#rgb` or `#rrggbb`, the font names fonts, the radius is in `px`, `rem` or `em`, the logo and the hero are `http(s)` addresses.

   **The image behind the title.** The package serves rings (white, transparent: they sit on any primary colour) at `/bundles/masiliaibexaform/mail/hero-rings.png` after `assets:install`. A mail is read away from the site, so the address must be **absolute, on the host of the site** (`hero:` above; one per site, the rings and any image of yours). Without `hero` the band is its colour with a soft glow. A mail client that does not read the image keeps the colour.

   **The fonts.** A mail client shows a font only when it has it: `heading_font` and `font` should always end with a font that every system has (Georgia, Arial). The package adds no font link.
2. **A block of the layout, by the design engine.** Write `emails/masilia_form_layout.html.twig` in the folder of a design (`templates/themes/<design>/emails/`), extend the one of the package **by its physical name** and give the block. Both mails follow:

   ```twig
   {% extends '@MasiliaIbexaForm/themes/standard/emails/masilia_form_layout.html.twig' %}
   {% block footer %}<div class="footer">Example Site, 1 Example Street</div>{% endblock %}
   {% block style %}{{ parent() }} h1 { text-transform: uppercase; }{% endblock %}
   ```

   (The physical name is for extending: a file of a design that extends `@ibexadesign/…` under its own name would extend itself.)
3. **A whole mail.** Write `emails/masilia_form_submission.html.twig` or `emails/masilia_form_recap.html.twig` in the folder of a design: it replaces the one of the package for the sites of that design. It gets `message`, `answers` (label, kind, value), `subject` and `mail` (the tokens above). To change one part only, extend the package's by its physical name and give a block (`title`, `answers`).

   The mails say three things to the layout with `{% set %}`: `domain` (the translation domain of yes and no: `masilia_ibexa_form` for the team, `masilia_ibexa_form_front` for the visitor; the layout falls back to the first), `with_sizes` (show the size of the files) and `footer_text` (the line of the footer, shown when the site has a name). A mail of yours that extends the layout should set them; a design that extends a mail of the package should give **blocks**, not these variables, because the `set` of the parent runs after yours.

**`@ibexadesign` in a worker.** The siteaccess of the request is kept: Ibexa stamps each message with it and the worker restores it, so the config resolver (the tokens) answers for the right site. What was not right is the resolver of the design engine, which remembers what `@ibexadesign/x` stands for by the name alone, for as long as a process lives: the second site of a worker got the design of the first. The package decorates it (`DesignScopedTemplateNameResolver`) with a memory per design, so `@ibexadesign/…` works in a worker, and in the other packages that render mails there. What Twig still remembers by name is an `extends` whose parent is an expression (`{% extends layout_name %}`) and a `{% use '@ibexadesign/…' %}`: write a constant parent, and do not `use` a design template. Restart the workers from time to time (`messenger:consume … --limit=100`), as any worker.

## Kinds of question

`text`, `textarea`, `email`, `tel`, `url`, `number`, `date`, `select`, `radio`, `checkboxes`, `checkbox`, `file`, `hidden`, `paragraph`, `antispam` (a kind that guards the form: it implements `GuardKind`, adds a field and gives no answer). A project adds one:

```php
final class RatingKind implements \Masilia\Contracts\IbexaForm\FieldKind\FieldKind { /* identifier, isInput, settingsConstraints, buildFormField, toAnswer, describe */ }
```

Any service that implements `FieldKind` is tagged by autoconfiguration; the builder shows it in its palette (its label is a translation key, `kind.<id>.label`).

## Submissions

- Admin: the tab **Submissions** of the content (the latest ones), then the page that lists them with filters (language, period), one submission, its files, the CSV export (formula-looking cells are written as text) and the deletion.
- PHP: `Masilia\Contracts\IbexaForm\Submission\SubmissionService` (`findSubmissions`, `countSubmissions`, `loadSubmission`, `deleteSubmission`), always for the current user. Events: `SubmissionCreatedEvent`, `SubmissionDeletedEvent`, `FormBuildEvent`.
- Policies of the module `masilia_form`: `read_submissions`, `export_submissions`, `delete_submissions`, each limitable by section or subtree. A query that does not say which form it reads is served only to a policy with no limitation.

## Privacy

Submissions are personal data. Files are kept in `var/masilia_form/`, outside of `public/`, and served only by the admin to who may read the submissions, with `Content-Security-Policy: sandbox`. `masilia:form:purge [--dry-run]` (every night through `ibexa:cron:run`) deletes what a site keeps for longer than its `retention_days`; a content that is deleted from Ibexa takes its submissions and their files with it. A form with `store: false` is only mailed (its files go once it is).

## The assistant

With `masilia/ibexa-ai`: `form.kinds.list`, `form.submissions.count`, `form.submissions.list` (an approval card: personal data) and a skill. A form is made with `content.create` / `content.update`, giving the value that `form.kinds.list` shows.

## Ibexa API outside the contracts

This package uses **no class that Ibexa marks `@internal`** (it did before 0.1.0-beta.3: the gateways of `ibexa/core-persistence` and the migrations of `ibexa/doctrine-migrations`; it now reads and writes its tables with DBAL and its migrations are plain Doctrine Migrations). It does lean on a few classes of Ibexa that are not in `Ibexa\Contracts\*` but are the way Ibexa documents to extend it, and that a later patch release of Ibexa could change. They are where to look first when an Ibexa update breaks something:

| What | Used for |
|---|---|
| `Ibexa\Bundle\Core\...\SiteAccessAware\Configuration` and `ConfigurationProcessor` | the settings by siteaccess (`masilia_ibexa_form.system.<scope>`) |
| `YamlPolicyProvider`, `IbexaCoreExtension::addPolicyProvider` | the policies `masilia_form/*` |
| `Core\MVC\Symfony\Security\Authorization\Attribute` | to ask a policy in the controllers |
| `AdminUi\Menu\Event\ConfigureMenuEvent` | the item "Form mails" of the admin menu |
| `Core\MVC\Symfony\FieldType\View\ParameterProviderInterface`, `Core\FieldType\FieldType` | the field type and what its template is told |
| `ContentForms\Event\FormActionEvent`, `ContentForms\Form\ActionDispatcher\AbstractActionDispatcher` | the processors of a submission (guard, keep, tell, confirm) |
| `Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface`, `Event\ScopeChangeEvent`, `MVCEvents`, `Locale\LocaleConverterInterface` | to write the mails of a worker in the scope of the site of the form |
| `Core\Base\Exceptions\NotFoundException`, `UnauthorizedException` | the exceptions of the service of the submissions, as Ibexa's own |
| `DesignEngine\Templating\TemplateNameResolverInterface` and `ThemeTemplateNameResolver` | the design engine is **decorated** (`DesignScopedTemplateNameResolver`) so that a worker that sends the mails of several sites gives each its design: Ibexa keeps the first design it resolved for a template name. This is the most fragile point; a test covers it |

The CI runs the tests against the development branch of Ibexa 5.0 (`5.0.x-dev`, informative: it never stops a merge) to say early when a patch release changes one of them.

## Known limits

- **The visitor's address and the rate limit.** `rate_limit` tells visitors apart by `Request::getClientIp()`: behind Varnish or any proxy, set `framework.trusted_proxies` (and `trusted_headers`), or every visitor has the address of the proxy and one of them can use up the share of all.
- **The anti-spam question needs JavaScript, and a browser that runs a worker.** A visitor without it cannot send a form that has the question (they are told). It stops robots that do not run JavaScript, and makes the ones that do pay a little time for each submission; it does not stop a person who is paid to send spam.
- **A used challenge is remembered in `cache.app`.** With several servers, the cache must be shared (Redis), or a challenge can be used once on each server; clearing the cache (`cache:pool:clear cache.app`) makes the challenges that have not expired usable again. The check and the mark are not one atomic step: two submissions sent at the very same moment with the same challenge can both pass.
- **In the builder, the name of the anti-spam question** is shown in a "Text" box like the text block's: it is only a name for the editor, the visitor never sees it.
- **A form that does not keep its submissions (`store: false`)** is only mailed. Its files go with the mail and are deleted once it is sent, so only a file up to `mail.attach_max_size` is written at all, and only when the form names someone to write to; a larger one is named in the mail and dropped. A mail that fails is tried again by the queue with its files; a message that fails for good leaves them in `var/masilia_form/` (look in the failed messages of the queue).
- **The page draws the form inline** (`render(controller())`): it reads what a visitor sent in the main request, so the fragment is not for ESI.
- **A policy with no limitation** (`masilia_form/read_submissions` without section or subtree) covers every form; the right to read the content of the form is asked on top for a limited policy and in the pages of the admin, not for a user whose policy is unlimited when the service is used directly (the assistant, a command).
- **Beta: not yet proven by use.** The builder and the pages of the admin were written without being driven in a browser; a first pass by a person is expected.
- A siteaccess that is a registry of its own (`masilia/ibexa-sites`) is read as any other siteaccess.
- The type of form (simple, or in steps) is not stored: it is the number of steps of the definition (and a title on the only step makes it a form in steps). The steps of the builder move with buttons, the questions with the mouse or the keyboard.

## Support and contributing

- Issues: [github.com/MasiliaLabs/ibexa-form/issues](https://github.com/MasiliaLabs/ibexa-form/issues)
- Security: see [SECURITY.md](SECURITY.md)
- Contributing: see [CONTRIBUTING.md](CONTRIBUTING.md)
- What changed: [CHANGELOG.md](CHANGELOG.md); what to change in a project when a version breaks something: [UPGRADE.md](UPGRADE.md)

## License

MIT, see [LICENSE](LICENSE).
