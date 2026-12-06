# Upgrade guide

What to change in your project when you move to a version that breaks something. The full list of changes is in the [CHANGELOG](CHANGELOG.md).

Before 1.0 a version may break something: when it does, this file says what to change, with before and after.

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
