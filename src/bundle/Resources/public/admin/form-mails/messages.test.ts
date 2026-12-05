import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';

import { FONTS, HERO_CHOICES, RADII } from './doc';
import { DEFAULTS, t } from './messages';
import { TEXT_KEYS } from './types';

const translations = fileURLToPath(new URL('../../../translations/', import.meta.url));
const here = fileURLToPath(new URL('./', import.meta.url));

function keysOf(locale: string): Set<string> {
    const xliff = readFileSync(`${translations}masilia_ibexa_form_builder.${locale}.xlf`, 'utf8');

    return new Set([...xliff.matchAll(/<trans-unit id="([^"]+)"/g)].map((match) => match[1]));
}

test('every text of the page is in the translations of the admin, in English and in French', () => {
    for (const locale of ['en', 'fr']) {
        const known = keysOf(locale);
        const missing = Object.keys(DEFAULTS).filter((key) => !known.has(key));

        assert.deepEqual(missing, [], `missing in ${locale}`);
    }
});

test('every text the page asks for has its English text', () => {
    const asked = new Set<string>();
    for (const file of readdirSync(here).filter((name) => /\.tsx?$/.test(name) && !name.endsWith('.test.ts'))) {
        for (const match of readFileSync(here + file, 'utf8').matchAll(/\bt\('([a-z_.]+)'/g)) {
            asked.add(`mails.${match[1]}`);
        }
    }

    const unknown = [...asked].filter((key) => !(key in DEFAULTS));

    assert.deepEqual(unknown, [], 'texts asked for and not defined');
});

test('the keys of the page of the mails all start with mails.', () => {
    assert.deepEqual(Object.keys(DEFAULTS).filter((key) => !key.startsWith('mails.')), []);
});

test('the page asks for its texts without the prefix and gets them', () => {
    assert.equal(t('ui.title'), 'Form mails', 'not the key itself');
    assert.equal(t('texts.default', { text: 'x' }), 'By default: x', 'with its parameters');
    assert.equal(t('identity.name'), DEFAULTS['mails.identity.name']);
});

test('a text of the components of the kit is answered, and one nobody knows comes back as it is', () => {
    assert.equal(t('ids.dropdown.placeholder'), 'Select an item');
    assert.equal(t('ids.something.else'), 'ids.something.else', 'the kit takes that for "no translation"');
});

test('every text the page asks for is a text of its own, not the key', () => {
    for (const file of readdirSync(here).filter((name) => /\.tsx?$/.test(name) && !name.endsWith('.test.ts'))) {
        for (const match of readFileSync(here + file, 'utf8').matchAll(/\bt\('([a-z_.]+)'/g)) {
            assert.notEqual(t(match[1]), match[1], `${file}: t('${match[1]}') shows its key`);
        }
    }
});

test('the texts that the page builds from a name are all there', () => {
    const asked = [
        ...HERO_CHOICES.map((value) => `hero.${value}`),
        ...FONTS.map((font) => `font.${font.id}`),
        ...RADII.map((radius) => `radius.${radius.id}`),
        ...['primary', 'contrast', 'accent', 'text', 'muted', 'background', 'surface'].map((key) => `colour.${key}`),
        ...['primary', 'accent', 'surface'].map((key) => `colour.${key}.hint`),
        ...TEXT_KEYS.map((key) => `texts.${key}`),
        'texts.tagline.hint',
        'texts.copyright.hint',
        'warn.band',
        'warn.label',
        'warn.text',
        'warn.muted',
        'list.state.custom',
        'list.state.default',
        'preview.team',
        'preview.recap',
    ];

    assert.deepEqual(asked.filter((key) => t(key) === key), [], 'these texts show their key');
});
