import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';

import { DEFAULTS } from './messages';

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
