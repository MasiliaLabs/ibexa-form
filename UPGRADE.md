# Upgrade guide

What to change in your project when you move to a version that breaks something. The full list of changes is in the [CHANGELOG](CHANGELOG.md).

Before 1.0 a version may break something: when it does, this file says what to change, with before and after.

## From 0.1.0-beta.3 to 1.0.0

- `composer require masilia/ibexa-form:^1.0` (the betas needed the `@beta` flag; the stable version does not). Coming from 1.0.0-rc.1 there is nothing to change.
- Requires `masilia/ibexa-admin-kit` `^1.0` (it was `^0.2.4`), `masilia/ibexa-sites` `^1.0` (it was `^0.3`) and PHP `^8.3`. Update them together: `composer update masilia/ibexa-form masilia/ibexa-sites masilia/ibexa-admin-kit`. `masilia/ibexa-sites` 1.0 refuses (`conflict`) `masilia/ibexa-blocks` older than 0.13 and `masilia/editorial-toolbox` older than 1.0: update those too if the project has them.
- Rebuild the admin after updating (`php bin/console ibexa:encore:compile`) and hard-reload the page.
- No new table, no new migration, nothing changes in the configuration, the routes, the commands or the capabilities.

## From 0.1.0-beta.1 to 0.1.0-beta.2

No new table and no new migration: `composer update masilia/ibexa-form` (it installs `altcha-org/altcha` and declares the other dependencies the code always used), then clear the caches. What a project may need to do:

1. **The answers to a question with choices are now the label, not the value.** A menu, a set of radio buttons or of checkboxes used to keep the value of the choice (`option_1`) in the answer, in the list, the CSV and the mails. They now keep the label the visitor read (`Press`).
   - The answers that were kept before keep their value: nothing is converted (the label of that time is not known).
   - The definitions of the forms do not change. The builder no longer asks for the value of a choice: it makes one when a choice is added (`c_k3x9`) and it never changes. A value that you wrote stays as it is.
   - If a report, an export or an integration of yours compares an answer with the value of a choice, compare it with the label (or read `FormField::$options` for the value).
2. **The copy to the visitor is sent only when something stops robots.** Before: sent whenever the toggle was on. Now: only if the form has the **Anti-spam** question, or the site says `rate_limit`. Otherwise the team is still told and the copy is not sent (a notice is logged). Add the question to the form (builder: drag **Anti-spam**) or set `masilia_ibexa_form.system.<group>.rate_limit`.
3. **A refused form no longer answers 400 or 429.** A message that is too long or a visitor who sends too much now gets the form again with a message (the form was swallowed by the page in production). If something of yours watched for those codes, watch the log instead (the rate limit).
4. **To use the anti-spam question,** import the route (`routing_front.yaml`, see the README: Installation, step 2) and put the question in the form. Nothing changes for a form that does not have it.
5. **Check your list of migrations:** on a platform other than MySQL and MariaDB the two migrations of this package are now skipped with a message instead of stopping `ibexa:doctrine:migrations:migrate`.

## From 0.1.0-beta.2 to 0.1.0-beta.3

Nothing to run again: the two migrations keep their class names, so the versions already recorded in `doctrine_migration_versions` still match, and no table changes. `composer update masilia/ibexa-form`, then clear the caches. What may matter to a project:

1. **The migrations are Doctrine Migrations now.** `doctrine:migrations:migrate` and `ibexa:doctrine:migrations:migrate` both run them (as for the other Masilia packages). The bundle lists them in the `doctrine_migrations` configuration: the project must have `DoctrineMigrationsBundle` enabled, which Ibexa already requires.
2. **Composer constraints.** `ibexa/core-persistence`, `ibexa/doctrine-migrations` and `ibexa/twig-components` are no longer required by this package (Ibexa itself still installs the first two). If you required them only for this package, you can drop them.
3. **A project that extended the persistence** (a class that extends `SubmissionGateway` or `AnswerGateway`): they are `@internal` and no longer extend the gateway of `ibexa/core-persistence`; the contracts (`SubmissionService`, `SubmissionQuery`) did not change.
