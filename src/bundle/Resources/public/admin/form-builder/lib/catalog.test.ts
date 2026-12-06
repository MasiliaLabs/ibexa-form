import assert from 'node:assert/strict';
import { test } from 'node:test';

import { kindOf, readCatalog } from './catalog';
import { uniqueId, isValidId } from './ids';

test('the kinds the page gives are read in the order of the palette', () => {
    const catalog = readCatalog({
        schema: 1,
        kinds: [
            { id: 'select', label: 'kind.select.label', icon: 'list', position: 80, input: true, options: true, settings: [] },
            { id: 'text', label: 'kind.text.label', icon: 'edit', position: 10, input: true, options: false, settings: [{ name: 'maxLength', type: 'integer', default: 255, min: 1, max: 1000 }] },
            { id: 'paragraph', position: 140, input: false },
        ],
    });

    assert.deepEqual(catalog.map((kind) => kind.id), ['text', 'select', 'paragraph']);
    assert.deepEqual(catalog[0].settings, [{ name: 'maxLength', type: 'integer', default: 255, min: 1, max: 1000 }]);
    assert.equal(catalog[1].options, true);
    assert.equal(catalog[2].input, false);
    assert.equal(catalog[2].label, 'kind.paragraph.label', 'a kind with no label is named after its id');
    assert.equal(kindOf(catalog, 'select')?.icon, 'list');
    assert.equal(kindOf(catalog, 'nope'), undefined);
});

test('what is not a kind, or a setting of a type nobody knows, is left out', () => {
    assert.deepEqual(readCatalog(undefined), []);
    assert.deepEqual(readCatalog({ kinds: 'no' }), []);
    assert.deepEqual(readCatalog({ kinds: [{ label: 'no id' }, 7, null, { id: '' }] }), []);

    const [kind] = readCatalog({ kinds: [{ id: 'x', settings: [{ name: 'a', type: 'weird' }, { name: 'b', type: 'boolean' }, { type: 'integer' }] }] });
    assert.deepEqual(kind.settings.map((setting) => setting.name), ['b']);
});

test('a new id is simple, is not taken, and is found even when the random source is stuck', () => {
    assert.match(uniqueId('q', [], () => 0.5), /^q_[a-z0-9]{4}$/);
    assert.equal(isValidId(uniqueId('q', [])), true);

    const stuck = uniqueId('q', ['q_0000'], () => 0);
    assert.notEqual(stuck, 'q_0000');
    assert.equal(isValidId(stuck), true);
    assert.notEqual(uniqueId('q', ['q_0000', 'q_2'], () => 0), 'q_2');
});

test('the rule for an id is the one of the PHP side', () => {
    for (const valid of ['q', 'q_1', 'Field-2', 'a'.repeat(64)]) {
        assert.equal(isValidId(valid), true, valid);
    }
    for (const invalid of ['', '1q', '_q', 'q q', 'é', 'a'.repeat(65)]) {
        assert.equal(isValidId(invalid), false, invalid);
    }
});

test('each choice gets a value of its own that nothing derives from its label', async () => {
    const { uniqueId } = await import('./ids');

    const first = uniqueId('c', [], () => 0.5);
    const second = uniqueId('c', [first], () => 0.5);

    assert.match(first, /^c_[0-9a-z]{4}$/);
    assert.notEqual(second, first, 'the same draw does not give the same value twice');
    assert.equal(isValidId(first), true, 'a value is a valid id, whatever the language of the label');
});
