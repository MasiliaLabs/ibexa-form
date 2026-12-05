import assert from 'node:assert/strict';
import { test } from 'node:test';

import { DEFAULTS } from '../i18n/messages';
import type { Measure, Rect, SlotElement } from '../types/preview';
import { SLOTS } from './keys';
import type { SlotKey } from './keys';
import { EDITOR_ROOM, EDITOR_WIDTH, isSlot, placeEditor, placeSlot, slotLabelKey, slotOf, smallestAt, textOf } from './slots';

/** An element with a chain of parents, as far as `closest('[data-slot]')` is concerned */
function chain(...slots: Array<string | null>): SlotElement {
    const build = (index: number): SlotElement => ({
        getAttribute: (name) => (name === 'data-slot' ? slots[index] : null),
        closest: () => {
            for (let i = index; i < slots.length; i++) {
                if (slots[i] !== null) {
                    return build(i);
                }
            }

            return null;
        },
    });

    return build(0);
}

test('a part is known by its name', () => {
    assert.equal(isSlot('band'), true);
    assert.equal(isSlot('nope'), false);
    assert.equal(isSlot(null), false);
    assert.equal(SLOTS.length, 9);
});

test('the part of an element is the closest one that carries a name', () => {
    assert.equal(slotOf(chain('tagline', 'brand', 'band')), 'tagline', 'the nested part wins');
    assert.equal(slotOf(chain(null, 'brand', 'band')), 'brand', 'a bit of the logo is the logo and name');
    assert.equal(slotOf(chain(null, null, null)), null, 'nothing to edit here');
    assert.equal(slotOf(chain('sky')), null, 'a name that is not a part is not one');
    assert.equal(slotOf(null), null);
});

test('every part has a name that people read, in the texts of the page', () => {
    for (const slot of SLOTS) {
        assert.ok(`mails.${slotLabelKey(slot)}` in DEFAULTS, `no text for ${slot}`);
    }
});

test('the text that a part writes depends on the mail', () => {
    assert.equal(textOf('footer', 'team'), 'team_footer');
    assert.equal(textOf('footer', 'recap'), 'recap_footer');
    assert.equal(textOf('title', 'recap'), 'recap_intro');
    assert.equal(textOf('title', 'team'), null, 'the title of the team mail is the subject of the form');
    assert.equal(textOf('tagline', 'team'), 'tagline');
    assert.equal(textOf('copyright', 'recap'), 'copyright');
    assert.equal(textOf('band', 'team'), null);
});

const frame = { offsetLeft: 100, offsetTop: 60, height: 900 };
const rect = (left: number, top: number, width = 200, height = 40): Rect => ({ left, top, width, height });

test('the editor opens under the part, beside it', () => {
    const placed = placeEditor(rect(50, 100), frame, { width: 1200 });

    assert.deepEqual(placed, { left: 150, top: 60 + 100 + 40 + 8, above: false });
});

test('the editor opens over a part that is near the bottom of the frame', () => {
    const placed = placeEditor(rect(50, 800), frame, { width: 1200 });

    assert.equal(placed.above, true);
    assert.equal(placed.top, 60 + 800 - 8);
});

test('a part at the top of a short frame does not open the editor over itself', () => {
    const placed = placeEditor(rect(50, 10), { ...frame, height: 200 }, { width: 1200 });

    assert.equal(placed.above, false, 'there is no room over it either: it opens under, as it can');
});

test('the editor stays inside the box, on both sides', () => {
    assert.equal(placeEditor(rect(700, 100), frame, { width: 900 }).left, 900 - EDITOR_WIDTH - 8);
    assert.equal(placeEditor(rect(-500, 100), { ...frame, offsetLeft: 0 }, { width: 900 }).left, 0);
    assert.ok(EDITOR_ROOM > 0);
});

test('a part that is most of the mail opens its editor inside it, at the top right', () => {
    const placed = placeEditor(rect(0, 0, 600, 900), frame, { width: 1200 });

    assert.deepEqual(placed, { left: 100 + 600 - EDITOR_WIDTH - 8, top: 60 + 8, above: false });
    assert.equal(placeEditor(rect(0, 24, 560, 800), { ...frame, offsetLeft: 0 }, { width: 400 }).left, 400 - EDITOR_WIDTH - 8, 'and inside the box');
});

test('two parts with the same rectangle: the later one, the inner one', () => {
    const rects = new Map<SlotKey, Rect>([['card', rect(0, 0, 100, 100)], ['content', rect(0, 0, 100, 100)]]);

    assert.equal(smallestAt(rects, 50, 50), 'content');
});

test('at a point on several parts the smallest one is picked', () => {
    const rects = new Map<SlotKey, Rect>([
        ['page', rect(0, 0, 600, 1000)],
        ['card', rect(20, 20, 560, 900)],
        ['band', rect(20, 20, 560, 200)],
        ['tagline', rect(40, 120, 200, 20)],
    ]);

    assert.equal(smallestAt(rects, 50, 130), 'tagline');
    assert.equal(smallestAt(rects, 300, 60), 'band');
    assert.equal(smallestAt(rects, 300, 500), 'card');
    assert.equal(smallestAt(rects, 5, 500), 'page');
    assert.equal(smallestAt(rects, 700, 500), null);
});

test('before anything is measured the editor opens at the corner of the box', () => {
    assert.deepEqual(placeSlot('band', null), { left: 0, top: 0, above: false });
});

test('the editor of a part that the mail has opens beside it', () => {
    const measure: Measure = { rects: new Map<SlotKey, Rect>([['band', rect(50, 100)]]), frame, containerWidth: 1200 };

    assert.deepEqual(placeSlot('band', measure), placeEditor(rect(50, 100), frame, { width: 1200 }));
});

test('the editor of a part that a mail written by a design does not have opens at the top of the frame', () => {
    const measure: Measure = { rects: new Map<SlotKey, Rect>(), frame, containerWidth: 1200 };

    assert.deepEqual(placeSlot('footer', measure), { left: 100, top: 60 + 8, above: false });
    assert.equal(placeSlot('footer', { ...measure, containerWidth: 300 }).left, 0, 'and inside a narrow box');
});
