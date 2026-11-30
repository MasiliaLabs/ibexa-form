import assert from 'node:assert/strict';
import { test } from 'node:test';

import type { KindInfo } from './catalog';
import type { Definition } from './model';
import { emptyDefinition } from './model';
import {
    addField, addStep, duplicateField, fieldsOf, moveField, moveFieldBy, moveStep, removeField, removeStep, renameStep, setConfirmation,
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
