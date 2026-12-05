import assert from 'node:assert/strict';
import { test } from 'node:test';

import { createLatest } from './latest';

test('the answer to the only request counts', () => {
    const latest = createLatest();

    assert.equal(latest.isLatest(latest.next()), true);
});

test('the answer to an old request does not count once a newer one was made', () => {
    const latest = createLatest();
    const first = latest.next();
    const second = latest.next();

    assert.equal(latest.isLatest(first), false, 'it came back late');
    assert.equal(latest.isLatest(second), true);
});

test('two sets of requests do not know each other', () => {
    const a = createLatest();
    const b = createLatest();
    const call = a.next();
    b.next();
    b.next();

    assert.equal(a.isLatest(call), true);
});
