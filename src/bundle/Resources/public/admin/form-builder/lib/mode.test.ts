import assert from 'node:assert/strict';
import { test } from 'node:test';

import { initialMode } from './mode';
import { emptyDefinition } from './model';
import { addStep, renameStep } from './ops';

test('a form with one step and no title is opened as a simple form', () => {
    assert.equal(initialMode(emptyDefinition()), 'simple');
});

test('a form with several steps is opened as a form in steps, whatever their titles', () => {
    assert.equal(initialMode(addStep(emptyDefinition(), () => 0.5)), 'multi');
});

test('a form with one step that has a title is opened as a form in steps: the title is shown to the visitor, so the editor must see it', () => {
    assert.equal(initialMode(renameStep(emptyDefinition(), emptyDefinition().steps[0].id, 'Your details')), 'multi');
});

test('a title of spaces is no title', () => {
    assert.equal(initialMode(renameStep(emptyDefinition(), emptyDefinition().steps[0].id, '   ')), 'simple');
});
