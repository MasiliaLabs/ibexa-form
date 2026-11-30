import assert from 'node:assert/strict';
import { test } from 'node:test';

import { emptyDefinition, parseDefinition, serializeDefinition } from './model';

const stored = JSON.stringify({
    schema: 1,
    steps: [{ id: 's1', title: 'Vous' }, { id: 's2', title: '' }],
    fields: [
        { id: 'f_name', kind: 'text', step: 's1', label: 'Nom', help: '', placeholder: '', required: true, options: [], settings: { maxLength: 80 } },
        { id: 'f_pick', kind: 'select', step: 's2', label: 'Choix', help: '', placeholder: '', required: false, options: [{ value: 'a', label: 'A' }, 'b'], settings: [] },
    ],
    submitLabel: 'Envoyer',
    confirmation: { type: 'location', message: '', locationId: 99 },
    notifications: { recipients: ['a@example.org', ''], subject: 'Sujet', replyToField: 'f_mail', copyToSubmitter: true },
    store: false,
});

test('a stored definition is read as it is', () => {
    const definition = parseDefinition(stored);

    assert.deepEqual(definition.steps, [{ id: 's1', title: 'Vous' }, { id: 's2', title: '' }]);
    assert.equal(definition.fields[0].required, true);
    assert.deepEqual(definition.fields[0].settings, { maxLength: 80 });
    assert.equal(definition.confirmation.type, 'location');
    assert.equal(definition.confirmation.locationId, 99);
    assert.deepEqual(definition.notifications.recipients, ['a@example.org']);
    assert.equal(definition.notifications.replyToField, 'f_mail');
    assert.equal(definition.store, false);
});

test('the settings that PHP stored as an empty list are an empty object', () => {
    assert.deepEqual(parseDefinition(stored).fields[1].settings, {});
});

test('a choice that is a plain text stands for its value and its label', () => {
    assert.deepEqual(parseDefinition(stored).fields[1].options, [{ value: 'a', label: 'A' }, { value: 'b', label: 'b' }]);
});

test('what is not JSON, or has nothing, is an empty form with its first step', () => {
    for (const source of ['', 'not json', '"text"', '[]', 'null']) {
        assert.deepEqual(parseDefinition(source), emptyDefinition(), source);
    }
});

test('a question in a step that does not exist goes to the first step', () => {
    const definition = parseDefinition(JSON.stringify({ steps: [{ id: 'one' }], fields: [{ id: 'q', kind: 'text', step: 'gone', label: 'Q' }] }));

    assert.equal(definition.fields[0].step, 'one');
});

test('a form that says nothing keeps its submissions and has no confirmation page', () => {
    const definition = parseDefinition('{}');

    assert.equal(definition.store, true);
    assert.equal(definition.confirmation.type, 'message');
    assert.equal(definition.confirmation.locationId, null);
});

test('a location that is not a whole positive number is no location', () => {
    for (const locationId of [0, -3, 1.5, '12', null]) {
        assert.equal(parseDefinition(JSON.stringify({ confirmation: { type: 'location', locationId } })).confirmation.locationId, null, String(locationId));
    }
});

test('a form with no question is an empty input, a form with questions is its JSON and reads back the same', () => {
    assert.equal(serializeDefinition(emptyDefinition()), '');

    const definition = parseDefinition(stored);
    assert.deepEqual(parseDefinition(serializeDefinition(definition)), definition);
});
