import assert from 'node:assert/strict';
import { test } from 'node:test';

import { clampStep, stepState } from './steps';

test('a step outside of the form is the nearest step inside it', () => {
    assert.equal(clampStep(-3, 4), 0);
    assert.equal(clampStep(9, 4), 3);
    assert.equal(clampStep(2, 4), 2);
});

test('what is not a number, or a form with one step, shows the first step', () => {
    assert.equal(clampStep(Number.NaN, 4), 0);
    assert.equal(clampStep(Number.POSITIVE_INFINITY, 4), 0);
    assert.equal(clampStep(5, 1), 0);
    assert.equal(clampStep(5, 0), 0);
});

test('a fractional index is cut to the step before it', () => {
    assert.equal(clampStep(1.9, 4), 1);
});

test('the first step has no previous one and the next one is there', () => {
    assert.deepEqual(stepState(0, 3), { index: 0, isFirst: true, isLast: false, current: 1, total: 3 });
});

test('a step in the middle is neither the first nor the last', () => {
    assert.deepEqual(stepState(1, 3), { index: 1, isFirst: false, isLast: false, current: 2, total: 3 });
});

test('the last step is where the submit button is shown', () => {
    assert.deepEqual(stepState(2, 3), { index: 2, isFirst: false, isLast: true, current: 3, total: 3 });
});

test('a form with one step is its first and its last step', () => {
    assert.deepEqual(stepState(0, 1), { index: 0, isFirst: true, isLast: true, current: 1, total: 1 });
});

test('an index that is out of the bounds is brought back to them in the state', () => {
    assert.deepEqual(stepState(7, 3), { index: 2, isFirst: false, isLast: true, current: 3, total: 3 });
    assert.deepEqual(stepState(-1, 3), { index: 0, isFirst: true, isLast: false, current: 1, total: 3 });
});
