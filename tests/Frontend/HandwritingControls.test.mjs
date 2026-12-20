import test from 'node:test';
import assert from 'node:assert/strict';
import { scrollArrowPositions } from '../../resources/js/utils/handwriting.mjs';

test('scroll arrows avoid the writing toolbar at different scroll positions', () => {
    for (const toolbar of [{ top: 0, bottom: 62 }, { top: 100, bottom: 162 }, { top: 300, bottom: 362 }, { top: 480, bottom: 542 }]) {
        const positions = scrollArrowPositions(650, toolbar);
        assert.ok(positions);
        assert.ok(positions.down - positions.up >= 52);
        for (const top of [positions.up, positions.down]) {
            assert.ok(top >= 4 && top + 44 <= 646);
            assert.ok(top + 44 <= toolbar.top || top >= toolbar.bottom);
        }
    }
});

test('scroll arrows sit side by side if there is room for only one control row', () => {
    const positions = scrollArrowPositions(140, { top: 0, bottom: 62 });
    assert.ok(positions.sideBySide);
    assert.equal(positions.up, positions.down);
    assert.ok(positions.up >= 70 && positions.up + 44 <= 136);
});
