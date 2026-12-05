import assert from 'node:assert/strict';
import { test } from 'node:test';

import { fontById, fontOf, FONTS } from './fonts';

test('a font is a choice when its stack is one of the offered, whatever the quotes and spaces', () => {
    assert.equal(fontOf("'Source Sans 3', -apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif")?.id, 'source');
    assert.equal(fontOf('Georgia,  "Times New Roman", serif')?.id, 'georgia');
    assert.equal(fontOf('Verdana, sans-serif'), null);
});

test('a font is found by its name, and a name nobody offers is no font', () => {
    assert.equal(fontById('georgia')?.stack, "Georgia, 'Times New Roman', serif");
    assert.equal(fontById('custom'), null);
    assert.equal(FONTS.every((font) => fontById(font.id) === font), true);
});
