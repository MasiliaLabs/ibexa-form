import assert from 'node:assert/strict';
import { test } from 'node:test';

import { colourWarnings, contrastRatio, parseColour, SWATCHES } from './colour';
import { emptySettings, setToken } from './settings';

const BASE = { primary: '#1f4e79', contrast: '#ffffff', text: '#1c2430', muted: '#5b6575', background: '#f3f4f6', surface: '#ffffff', accent: '' };

test('a colour is read as #rgb or #rrggbb and nothing else', () => {
    assert.deepEqual(parseColour('#fff'), [255, 255, 255]);
    assert.deepEqual(parseColour('#1F4E79'), [31, 78, 121]);
    assert.equal(parseColour('red'), null);
    assert.equal(parseColour('#12'), null);
});

test('the contrast of black on white is 21 and of a colour on itself is 1', () => {
    assert.equal(contrastRatio('#000000', '#ffffff')?.toFixed(1), '21.0');
    assert.equal(contrastRatio('#777777', '#777777')?.toFixed(1), '1.0');
    assert.equal(contrastRatio('x', '#fff'), null);
});

test('the colours of the package are readable and a pale primary is warned about', () => {
    assert.deepEqual(colourWarnings(emptySettings(), BASE), []);

    const pale = colourWarnings(setToken(emptySettings(), 'primary', '#cccccc'), BASE);

    assert.deepEqual(pale.map((w) => w.key), ['contrast', 'primary']);
    assert.equal(pale[0].message, 'warn.band');
    assert.equal(pale[1].message, 'warn.label');
});

test('a colour that is not finished is not warned about', () => {
    assert.deepEqual(colourWarnings(setToken(emptySettings(), 'primary', '#12'), BASE), []);
});

test('every colour offered to start from is a colour', () => {
    for (const swatch of SWATCHES) {
        assert.notEqual(parseColour(swatch), null, swatch);
    }
});
