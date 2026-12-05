import assert from 'node:assert/strict';
import { test } from 'node:test';

import { fieldDragId, kindDragId, parseDragId, resolveDrop, stepDropId } from './drop';
import type { Definition } from '../types/definition';
import { emptyDefinition } from './model';

function field(id: string, step: string) {
    return { id, kind: 'text', step, label: id, help: '', placeholder: '', required: false, options: [], settings: {} };
}

/** s1: a, b, c — s2: d — s3: nothing */
function form(): Definition {
    return {
        ...emptyDefinition(),
        steps: [{ id: 's1', title: '' }, { id: 's2', title: '' }, { id: 's3', title: '' }],
        fields: [field('a', 's1'), field('b', 's1'), field('c', 's1'), field('d', 's2')],
    };
}

test('the ids of what is dragged and dropped are read back', () => {
    assert.deepEqual(parseDragId(kindDragId('text')), { type: 'kind', id: 'text' });
    assert.deepEqual(parseDragId(fieldDragId('q_1a')), { type: 'field', id: 'q_1a' });
    assert.deepEqual(parseDragId(stepDropId('s2')), { type: 'step', id: 's2' });
    assert.equal(parseDragId('nonsense'), null);
    assert.equal(parseDragId('other:x'), null);
});

test('a kind dropped on a question is added before it, in its step', () => {
    assert.deepEqual(resolveDrop(form(), kindDragId('email'), fieldDragId('b')), { type: 'add', kind: 'email', step: 's1', index: 1 });
    assert.deepEqual(resolveDrop(form(), kindDragId('email'), fieldDragId('d')), { type: 'add', kind: 'email', step: 's2', index: 0 });
});

test('a kind dropped on a step is added at its end, empty or not', () => {
    assert.deepEqual(resolveDrop(form(), kindDragId('email'), stepDropId('s1')), { type: 'add', kind: 'email', step: 's1', index: 3 });
    assert.deepEqual(resolveDrop(form(), kindDragId('email'), stepDropId('s3')), { type: 'add', kind: 'email', step: 's3', index: 0 });
});

test('a question dropped on another takes the place of that one', () => {
    assert.deepEqual(resolveDrop(form(), fieldDragId('a'), fieldDragId('c')), { type: 'move', field: 'a', step: 's1', index: 2 });
    assert.deepEqual(resolveDrop(form(), fieldDragId('c'), fieldDragId('a')), { type: 'move', field: 'c', step: 's1', index: 0 });
    assert.deepEqual(resolveDrop(form(), fieldDragId('a'), fieldDragId('d')), { type: 'move', field: 'a', step: 's2', index: 0 });
});

test('a question dropped on a step goes to its end; in its own step that is after the others', () => {
    assert.deepEqual(resolveDrop(form(), fieldDragId('a'), stepDropId('s2')), { type: 'move', field: 'a', step: 's2', index: 1 });
    assert.deepEqual(resolveDrop(form(), fieldDragId('a'), stepDropId('s3')), { type: 'move', field: 'a', step: 's3', index: 0 });
    assert.deepEqual(resolveDrop(form(), fieldDragId('a'), stepDropId('s1')), { type: 'move', field: 'a', step: 's1', index: 2 });
});

test('nothing happens when it is dropped on itself, on nothing, or on what is not a place', () => {
    assert.equal(resolveDrop(form(), fieldDragId('a'), fieldDragId('a')), null);
    assert.equal(resolveDrop(form(), fieldDragId('a'), null), null);
    assert.equal(resolveDrop(form(), kindDragId('text'), kindDragId('email')), null);
    assert.equal(resolveDrop(form(), fieldDragId('a'), kindDragId('text')), null);
    assert.equal(resolveDrop(form(), fieldDragId('a'), fieldDragId('ghost')), null);
    assert.equal(resolveDrop(form(), fieldDragId('a'), stepDropId('ghost')), null);
    assert.equal(resolveDrop(form(), fieldDragId('ghost'), fieldDragId('a')), null);
    assert.equal(resolveDrop(form(), stepDropId('s1'), stepDropId('s2')), null);
});
