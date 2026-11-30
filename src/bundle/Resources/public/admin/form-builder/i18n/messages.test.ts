import assert from 'node:assert/strict';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';

import { DEFAULTS } from './messages';

const root = fileURLToPath(new URL('../', import.meta.url));
const translations = fileURLToPath(new URL('../../../../translations/', import.meta.url));

/** Every file of the builder that asks for a text, in whatever folder of it. */
function sources(folder: string): string[] {
    return readdirSync(folder).flatMap((name) => {
        const path = `${folder}${name}`;

        return statSync(path).isDirectory() ? sources(`${path}/`) : /\.(tsx|ts)$/.test(name) && !name.endsWith('.test.ts') ? [path] : [];
    });
}

function keysOf(language: string): string[] {
    const xml = readFileSync(`${translations}masilia_ibexa_form_builder.${language}.xlf`, 'utf8');

    return [...xml.matchAll(/<trans-unit id="([^"]+)"/g)].map((match) => match[1]);
}

test('every text of the builder has an entry in the translation files, in English and in French', () => {
    for (const language of ['en', 'fr']) {
        const known = new Set(keysOf(language));
        const missing = Object.keys(DEFAULTS).filter((key) => !known.has(key));

        assert.deepEqual(missing, [], `missing from the ${language} file`);
    }
});

test('every key that the code asks for has a text', () => {
    const asked = new Set<string>();
    for (const file of sources(root)) {
        const source = readFileSync(file, 'utf8');
        for (const match of source.matchAll(/\bt\(\s*'([a-z_.]+)'/g)) {
            asked.add(match[1]);
        }
        // the keys of what is found (a problem says its own)
        for (const match of source.matchAll(/key: '(problem\.[a-z_]+)'/g)) {
            asked.add(match[1]);
        }
    }

    assert.ok(asked.size > 40, 'the builder asks for its texts through t()');
    assert.deepEqual([...asked].filter((key) => !(key in DEFAULTS)).sort(), []);
});

test('no text of the builder is left that nothing asks for', () => {
    const everything = sources(root).map((file) => readFileSync(file, 'utf8')).join('\n');
    const unused = Object.keys(DEFAULTS).filter((key) => !everything.includes(`'${key}'`));

    assert.deepEqual(unused, []);
});

test('the French file translates what the English file says, and the parameters of a text are the same in both', () => {
    const parameters = (text: string): string[] => [...text.matchAll(/%[a-z]+%/g)].map((match) => match[0]).sort();
    const xml = (language: string): Map<string, string> => {
        const content = readFileSync(`${translations}masilia_ibexa_form_builder.${language}.xlf`, 'utf8');

        return new Map([...content.matchAll(/<trans-unit id="([^"]+)"[\s\S]*?<target>([\s\S]*?)<\/target>/g)].map((match) => [match[1], match[2]]));
    };
    const english = xml('en');
    const french = xml('fr');

    for (const key of Object.keys(DEFAULTS)) {
        assert.ok(french.has(key) && french.get(key) !== '', key);
        assert.deepEqual(parameters(french.get(key) ?? ''), parameters(english.get(key) ?? ''), key);
    }
});
