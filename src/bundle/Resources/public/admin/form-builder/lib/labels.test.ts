import assert from 'node:assert/strict';
import { test } from 'node:test';

import { kindLabel, settingLabel } from './labels';

/** A translator that knows a few keys and gives any other key back, as the kit's does */
const t = (key: string): string => ({ 'kind.text.label': 'Short text', 'kind.text.setting.maxLength': 'Maximum length' })[key] ?? key;

test('a kind is named by its translation', () => {
    assert.equal(kindLabel(t, 'text'), 'Short text');
});

test('a kind that nobody translated is named by its id', () => {
    assert.equal(kindLabel(t, 'rating'), 'rating');
});

test('a setting is named by its translation, else by its own name', () => {
    assert.equal(settingLabel(t, 'text', 'maxLength'), 'Maximum length');
    assert.equal(settingLabel(t, 'text', 'pattern'), 'pattern');
});
