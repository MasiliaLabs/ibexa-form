import assert from 'node:assert/strict';
import { test } from 'node:test';

import type { KindInfo } from '../types/catalog';
import type { Definition } from '../types/definition';
import { emptyDefinition } from './model';
import {
    addField, addStep, duplicateField, fieldsOf, mergeLoses, mergeSteps, moveField, moveFieldBy, moveStep, removeField, removeStep, renameStep, setConfirmation,
    setNotifications, setSetting, updateField,
} from './ops';

const text: KindInfo = { id: 'text', label: 'kind.text.label', icon: 'edit', position: 10, input: true, options: false, settings: [] };
const select: KindInfo = { id: 'select', label: 'kind.select.label', icon: 'list', position: 80, input: true, options: true, settings: [] };
const seed = { label: 'New', options: [{ value: 'option_1', label: 'Option 1' }] };

/** Two steps; s1 has a, b and s2 has c. Built through the operations, so that they are what is tested. */
function form(): Definition {
    let definition = addStep(emptyDefinition(), () => 0.5);
    const [first, second] = definition.steps.map((step) => step.id);
    for (const [id, step] of [['a', first], ['b', first], ['c', second]] as const) {
        definition = addField(definition, text, step, null, { ...seed, label: id }, () => 0.1).definition;
        const added = definition.fields[definition.fields.length - 1];
        definition = { ...definition, fields: definition.fields.map((field) => (field === added || field.id === added.id ? { ...field, id, label: id } : field)) };
    }

    return definition;
}

const order = (definition: Definition, step: string): string[] => fieldsOf(definition, step).map((field) => field.id);

test('a question is added at the end of its step, with a new id, and choices when its kind has some', () => {
    const base = form();
    const first = base.steps[0].id;

    const { definition, id } = addField(base, select, first, null, seed);

    assert.deepEqual(order(definition, first), ['a', 'b', id]);
    assert.match(id, /^q_[a-z0-9]{4}$/);
    assert.deepEqual(definition.fields.find((field) => field.id === id)?.options, seed.options);
    assert.deepEqual(addField(base, text, first, null, seed).definition.fields.find((field) => !base.fields.includes(field))?.options, []);
});

test('a question is added at a place of its step', () => {
    const base = form();
    const first = base.steps[0].id;

    assert.deepEqual(order(addField(base, text, first, 0, seed, () => 0.9).definition, first).slice(1), ['a', 'b']);
    assert.equal(order(addField(base, text, first, 1, seed, () => 0.9).definition, first)[1].startsWith('q_'), true);
    assert.equal(order(addField(base, text, first, 99, seed, () => 0.9).definition, first)[2].startsWith('q_'), true);
});

test('a question is not added to a step that does not exist', () => {
    const base = form();

    assert.equal(addField(base, text, 'nowhere', null, seed).definition, base);
});

test('the operations leave the definition they are given as it was', () => {
    const base = form();
    const copy = structuredClone(base);

    moveField(base, 'a', base.steps[1].id, 0);
    removeField(base, 'a');
    removeStep(base, base.steps[0].id);
    updateField(base, 'a', { label: 'changed' });
    setSetting(base, 'a', 'maxLength', 5);

    assert.deepEqual(base, copy);
});

test('a question moves inside its step to the place it ends in', () => {
    const base = form();
    const [first] = base.steps.map((step) => step.id);

    assert.deepEqual(order(moveField(base, 'a', first, 1), first), ['b', 'a']);
    assert.deepEqual(order(moveField(base, 'b', first, 0), first), ['b', 'a']);
    assert.deepEqual(order(moveField(base, 'a', first, 99), first), ['b', 'a']);
});

test('a question moves to another step, at a place of it', () => {
    const base = form();
    const [first, second] = base.steps.map((step) => step.id);

    const moved = moveField(base, 'a', second, 0);

    assert.deepEqual(order(moved, first), ['b']);
    assert.deepEqual(order(moved, second), ['a', 'c']);
    assert.equal(moved.fields.find((field) => field.id === 'a')?.step, second);
    assert.deepEqual(moved.fields.map((field) => field.id), ['b', 'a', 'c'], 'the questions stay grouped by step');
});

test('a question moves to an empty step', () => {
    const base = addStep(form(), () => 0.3);
    const third = base.steps[2].id;

    assert.deepEqual(order(moveField(base, 'c', third, 0), third), ['c']);
});

test('moving up or down crosses into the next step at its end and its start', () => {
    const base = form();
    const [first, second] = base.steps.map((step) => step.id);

    assert.deepEqual(order(moveFieldBy(base, 'b', 1), second), ['b', 'c'], 'down from the last of a step: the start of the next');
    assert.deepEqual(order(moveFieldBy(base, 'c', -1), first), ['a', 'b', 'c'], 'up from the first of a step: the end of the one before');
    assert.deepEqual(order(moveFieldBy(base, 'a', 1), first), ['b', 'a']);
    assert.equal(moveFieldBy(base, 'a', -1), base, 'nothing above the first question of the first step');
    assert.equal(moveFieldBy(base, 'c', 1), base, 'nothing below the last question of the last step');
});

test('a question is duplicated right after itself, with its own id and its own copy of what it holds', () => {
    let base = form();
    base = updateField(base, 'a', { options: [{ value: 'x', label: 'X' }] });
    base = setSetting(base, 'a', 'maxLength', 10);

    const { definition, id } = duplicateField(base, 'a', () => 0.7);

    assert.deepEqual(order(definition, base.steps[0].id), ['a', id, 'b']);
    const copy = definition.fields.find((field) => field.id === id);
    copy?.options.push({ value: 'y', label: 'Y' });
    assert.equal(definition.fields.find((field) => field.id === 'a')?.options.length, 1);
    assert.deepEqual(copy?.settings, { maxLength: 10 });
});

test('a setting set to nothing is taken away, so that the kind keeps its default', () => {
    let definition = setSetting(form(), 'a', 'maxLength', 12);
    assert.deepEqual(definition.fields[0].settings, { maxLength: 12 });

    definition = setSetting(definition, 'a', 'maxLength', '');
    assert.deepEqual(definition.fields[0].settings, {});
    assert.deepEqual(setSetting(definition, 'a', 'x', false).fields[0].settings, { x: false }, 'false is a value');
});

test('removing the question that holds the visitor address leaves the form with no reply-to and no copy', () => {
    let definition = setNotifications(form(), { replyToField: 'a', copyToSubmitter: true });

    definition = removeField(definition, 'a');

    assert.equal(definition.notifications.replyToField, null);
    assert.equal(definition.notifications.copyToSubmitter, false);
    assert.equal(definition.fields.some((field) => field.id === 'a'), false);
});

test('a step is added at the end with an id of its own, and renamed', () => {
    const base = emptyDefinition();

    const added = renameStep(addStep(base, () => 0.2), addStep(base, () => 0.2).steps[1].id, 'Next');

    assert.equal(added.steps.length, 2);
    assert.equal(added.steps[1].title, 'Next');
    assert.match(added.steps[1].id, /^s_[a-z0-9]{4}$/);
});

test('a step that goes gives its questions to the step before it, or after it when it is the first', () => {
    const base = form();
    const [first, second] = base.steps.map((step) => step.id);

    const withoutSecond = removeStep(base, second);
    assert.deepEqual(withoutSecond.steps.map((step) => step.id), [first]);
    assert.deepEqual(order(withoutSecond, first), ['a', 'b', 'c']);

    const withoutFirst = removeStep(base, first);
    // the questions of the step that went come first, as the step did
    assert.deepEqual(order(withoutFirst, second), ['a', 'b', 'c']);
    assert.deepEqual(withoutFirst.steps.map((step) => step.id), [second]);
});

test('the last step cannot go, and a step that does not exist is left alone', () => {
    const base = emptyDefinition();

    assert.equal(removeStep(base, base.steps[0].id), base);
    assert.equal(removeStep(form(), 'nowhere').steps.length, 2);
});

test('steps move one place, and their questions follow them', () => {
    const base = form();
    const [first, second] = base.steps.map((step) => step.id);

    const moved = moveStep(base, second, -1);

    assert.deepEqual(moved.steps.map((step) => step.id), [second, first]);
    assert.deepEqual(moved.fields.map((field) => field.id), ['c', 'a', 'b']);
    assert.equal(moveStep(base, first, -1), base);
    assert.equal(moveStep(base, second, 1), base);
});

test('the confirmation and the notifications change by what is given and keep the rest', () => {
    const base = form();

    const changed = setNotifications(setConfirmation(base, { type: 'location', locationId: 5 }), { subject: 'Hello' });

    assert.deepEqual(changed.confirmation, { type: 'location', message: '', locationId: 5 });
    assert.equal(changed.notifications.subject, 'Hello');
    assert.deepEqual(changed.notifications.recipients, []);
});

test('the addresses typed are told apart by a new line, a comma or a semicolon, without the empty ones', async () => {
    const { parseRecipients } = await import('./ops');

    assert.deepEqual(parseRecipients('a@example.org\nb@example.org'), ['a@example.org', 'b@example.org']);
    assert.deepEqual(parseRecipients(' a@example.org, b@example.org ;c@example.org\n\n'), ['a@example.org', 'b@example.org', 'c@example.org']);
    assert.deepEqual(parseRecipients(''), []);
    assert.deepEqual(parseRecipients('a@example.org\n'), ['a@example.org'], 'a new line typed before the next address is not an address');
});

// ---- a form of one step

/** Three steps (with titles); s1 has a, b; s2 has c; s3 has d. */
function threeSteps(): Definition {
    let definition = renameStep(form(), form().steps[0].id, 'About you');
    definition = addStep(definition, () => 0.7);
    const [first, second, third] = definition.steps.map((step) => step.id);
    definition = renameStep(renameStep(definition, second, 'Your request'), third, 'Contact');
    const added = addField(definition, text, third, null, { ...seed, label: 'd' }, () => 0.4);
    definition = { ...added.definition, fields: added.definition.fields.map((field) => (field.id === added.id ? { ...field, id: 'd', label: 'd' } : field)) };
    assert.deepEqual(definition.steps.map((step) => step.id), [first, second, third]);

    return definition;
}

test('a form in steps becomes a simple one: a single step, no title, every question in it in the order of the steps', () => {
    const base = threeSteps();

    const merged = mergeSteps(base);

    assert.equal(merged.steps.length, 1);
    assert.deepEqual(merged.steps[0], { id: base.steps[0].id, title: '' });
    assert.deepEqual(order(merged, merged.steps[0].id), ['a', 'b', 'c', 'd']);
    assert.deepEqual(merged.fields.map((field) => field.step), ['a', 'b', 'c', 'd'].map(() => base.steps[0].id));
});

test('the questions are the same ones after the merge: ids, texts and settings are untouched', () => {
    const base = threeSteps();

    const merged = mergeSteps(base);

    assert.deepEqual(
        merged.fields.map(({ step: _step, ...rest }) => rest),
        base.fields.map(({ step: _step, ...rest }) => rest),
    );
    assert.equal(merged.submitLabel, base.submitLabel);
    assert.deepEqual(merged.notifications, base.notifications);
});

test('the steps keep their order after the merge, and the questions of a step theirs', () => {
    const base = threeSteps();
    // a definition whose list of questions is not grouped by step (as a hand-made JSON can be): b is listed before a, d before c
    const mixed: Definition = { ...base, fields: ['d', 'b', 'c', 'a'].map((id) => base.fields.find((field) => field.id === id)!) };

    assert.deepEqual(order(mergeSteps(mixed), base.steps[0].id), ['b', 'a', 'c', 'd']);
});

test('a form that has one step and no title is already simple: it is not changed', () => {
    const one = emptyDefinition();

    assert.equal(mergeSteps(one), one);
});

test('the only step loses its title when the form becomes a simple one', () => {
    const titled = renameStep(emptyDefinition(), emptyDefinition().steps[0].id, 'Your details');

    assert.equal(mergeSteps(titled).steps[0].title, '');
    assert.equal(mergeSteps(mergeSteps(titled)).steps[0].title, '', 'again: nothing more happens');
});

test('the merge is not given another definition: the one it is given is as it was', () => {
    const base = threeSteps();
    const before = JSON.stringify(base);

    mergeSteps(base);

    assert.equal(JSON.stringify(base), before);
});

test('making the form simple loses something when a step has a title', () => {
    assert.equal(mergeLoses(renameStep(emptyDefinition(), emptyDefinition().steps[0].id, 'Your details')), true);
});

test('making the form simple loses something when the questions are in several steps', () => {
    assert.equal(mergeLoses(form()), true);
});

test('making the form simple loses nothing when the other steps are empty and nothing has a title', () => {
    const empty = addStep(addStep(emptyDefinition(), () => 0.3), () => 0.8);
    const withQuestions = addField(empty, text, empty.steps[0].id, null, seed, () => 0.2).definition;

    assert.equal(mergeLoses(empty), false);
    assert.equal(mergeLoses(withQuestions), false, 'all the questions are in the first step already: only empty steps go');
    assert.equal(mergeLoses(emptyDefinition()), false);
});

test('a title made of spaces is not a title', () => {
    assert.equal(mergeLoses(renameStep(emptyDefinition(), emptyDefinition().steps[0].id, '   ')), false);
});

test('a form whose first step is empty and whose second has the questions merges silently: the questions keep their ids and go to the first step', () => {
    const two = addStep(emptyDefinition(), () => 0.3);
    const [first, second] = two.steps.map((step) => step.id);
    const added = addField(two, text, second, null, seed, () => 0.6);

    assert.equal(mergeLoses(added.definition), false, 'nothing is lost: only an empty step goes');
    const merged = mergeSteps(added.definition);
    assert.deepEqual(merged.steps, [{ id: first, title: '' }]);
    assert.deepEqual(merged.fields.map((field) => [field.id, field.step]), [[added.id, first]]);
});

test('two steps of which one is empty merge into the first, and the empty one is gone', () => {
    const two = addStep(emptyDefinition(), () => 0.3);
    const withQuestion = addField(two, text, two.steps[0].id, null, seed, () => 0.6).definition;

    const merged = mergeSteps(withQuestion);

    assert.equal(merged.steps.length, 1);
    assert.equal(merged.fields.length, 1);
});

test('merging a form in steps twice is merging it once', () => {
    const once = mergeSteps(threeSteps());

    assert.equal(mergeSteps(once), once);
});

test('a form without a question merges to one empty step', () => {
    const merged = mergeSteps(addStep(addStep(emptyDefinition(), () => 0.3), () => 0.8));

    assert.equal(merged.steps.length, 1);
    assert.deepEqual(merged.fields, []);
});
