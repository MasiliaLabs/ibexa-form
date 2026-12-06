import assert from 'node:assert/strict';
import { test } from 'node:test';

import type { KindInfo } from '../types/catalog';
import type { Definition, Field } from '../types/definition';
import { emptyDefinition } from './model';
import { findProblems, isAddress } from './problems';

const kinds: KindInfo[] = [
    { id: 'text', label: 'kind.text.label', icon: 'edit', position: 10, input: true, options: false, settings: [] },
    { id: 'email', label: 'kind.email.label', icon: 'mail', position: 30, input: true, options: false, settings: [] },
    { id: 'select', label: 'kind.select.label', icon: 'list', position: 80, input: true, options: true, settings: [] },
    { id: 'antispam', label: 'kind.antispam.label', icon: 'shield', position: 150, input: false, options: false, settings: [] },
];

function field(over: Partial<Field>): Field {
    return { id: 'q', kind: 'text', step: 's1', label: 'Q', help: '', placeholder: '', required: false, options: [], settings: {}, ...over };
}

function form(fields: Field[], over: Partial<Definition> = {}): Definition {
    return { ...emptyDefinition(), fields, ...over };
}

const keys = (definition: Definition): string[] => findProblems(definition, kinds).map((problem) => problem.key);

test('a form with a question each way has nothing to fix', () => {
    assert.deepEqual(keys(form([field({}), field({ id: 'p', kind: 'select', options: [{ value: 'a', label: 'A' }] })])), []);
});

test('the anti-spam question can be added once only', () => {
    assert.deepEqual(keys(form([field({ id: 'a', kind: 'antispam', label: 'Anti-spam' }), field({})])), []);
    assert.deepEqual(keys(form([field({ id: 'a', kind: 'antispam', label: 'Anti-spam' }), field({ id: 'b', kind: 'antispam', label: 'Anti-spam' })])), ['problem.once_only']);
});

test('a form with no question says so', () => {
    assert.deepEqual(keys(form([])), ['problem.no_questions']);
});

test('a question needs its text, a kind that exists, and choices that are choices', () => {
    assert.deepEqual(keys(form([field({ label: '  ' })])), ['problem.blank_label']);
    assert.deepEqual(keys(form([field({ kind: 'nope' })])), ['problem.unknown_kind']);
    assert.deepEqual(keys(form([field({ kind: 'select' })])), ['problem.no_options']);
    assert.deepEqual(keys(form([field({ kind: 'select', options: [{ value: 'a', label: '' }] })])), ['problem.blank_option']);
    assert.deepEqual(keys(form([field({ kind: 'select', options: [{ value: 'a', label: 'A' }, { value: 'a', label: 'B' }] })])), ['problem.duplicate_option']);
});

test('what is said of a question names it, and points at it', () => {
    const [problem] = findProblems(form([field({ id: 'z', label: '' })]), kinds);

    assert.equal(problem.target, 'z');
    assert.deepEqual(problem.params, { name: '#1' });
});

test('the addresses to write to have to be addresses', () => {
    const definition = form([field({})], { notifications: { recipients: ['a@example.org', 'nope'], subject: '', replyToField: null, copyToSubmitter: false } });

    const problems = findProblems(definition, kinds);

    assert.deepEqual(problems.map((problem) => problem.key), ['problem.bad_recipient']);
    assert.deepEqual(problems[0].params, { address: 'nope' });
});

test('the question that holds the visitor address has to exist and be an e-mail', () => {
    const notifications = { recipients: [], subject: '', replyToField: 'q', copyToSubmitter: false };

    assert.deepEqual(keys(form([field({ id: 'q', kind: 'email' })], { notifications })), []);
    assert.deepEqual(keys(form([field({ id: 'q', kind: 'text' })], { notifications })), ['problem.reply_missing']);
    assert.deepEqual(keys(form([field({ id: 'other', kind: 'email' })], { notifications })), ['problem.reply_missing']);
});

test('a copy to the visitor needs the question that holds their address', () => {
    const notifications = { recipients: [], subject: '', replyToField: null, copyToSubmitter: true };

    assert.deepEqual(keys(form([field({})], { notifications })), ['problem.copy_needs_reply']);
});

test('a confirmation that leads to a page needs the page', () => {
    assert.deepEqual(keys(form([field({})], { confirmation: { type: 'location', message: '', locationId: null } })), ['problem.location_missing']);
    assert.deepEqual(keys(form([field({})], { confirmation: { type: 'location', message: '', locationId: 4 } })), []);
});

test('an address is something, an at sign and a domain', () => {
    assert.equal(isAddress('a@example.org'), true);
    assert.equal(isAddress(' a@example.org '), true);
    for (const wrong of ['', 'a', 'a@', '@example.org', 'a@example', 'a b@example.org']) {
        assert.equal(isAddress(wrong), false, wrong);
    }
});
