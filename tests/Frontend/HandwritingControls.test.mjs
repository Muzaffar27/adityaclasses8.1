import test from 'node:test';
import assert from 'node:assert/strict';
import { growWorkingExtent, workingExtent, workingLimits } from '../../resources/js/utils/handwriting.mjs';

test('working extent keeps the original page dimensions and restores extended ink', () => {
    const page = { strokes: [[[.25, .5], [.8, .9]]], blocks: [] };
    assert.deepEqual(workingExtent(page), [1, 1]);
    page.strokes.push([[1.25, 3.1]]);
    assert.deepEqual(workingExtent(page), [2, 4]);
    assert.deepEqual(workingExtent(page, 5.1), [2, 6]);
    assert.deepEqual(page.strokes[0], [[.25, .5], [.8, .9]]);
});

test('working extent leaves room for typed blocks and grows near either scrollbar edge', () => {
    assert.deepEqual(workingExtent({ strokes: [], blocks: [{ x: 2.1, y: 4.9, value: 'x' }] }), [4, 6]);
    assert.equal(growWorkingExtent(2, 0, 80, 240), 2);
    assert.equal(growWorkingExtent(2, 0, 20, 240), 3);
    assert.equal(growWorkingExtent(6, 1, 40, 400), 7);
    assert.equal(growWorkingExtent(workingLimits[1], 1, 0, 400), workingLimits[1]);
});
