import test from 'node:test';
import assert from 'node:assert/strict';
import { worksheetRegions } from '../../scripts/questions/worksheet-regions.mjs';

const ap = 'ceee6f43c03cd854bc46eb64e727e23ae99c49a5ebdd15d41d7884c68ef0d79a';
const trig = 'cc4bd2f4853b835b643d751d4328cb2217b24396a435ced98fbe94d87db2ea59';

test('replacement PDFs and unverified progression pages have no preset crops', () => {
    assert.deepEqual(worksheetRegions('0' + ap.slice(1), 2, 330, 470), []);
    for (const page of [1, 3, 4, 5]) assert.deepEqual(worksheetRegions(ap, page, 330, 470), []);
    assert.deepEqual([2, 6, 7].flatMap(page => worksheetRegions(ap, page, 330, 470).map(q => q.label)), ['1(a)', '5', '6']);
});

test('trig continuation carries the interval and scales without overlapping rows', () => {
    const rows = worksheetRegions(trig, 3, 660, 940);
    assert.deepEqual(rows.map(q => q.label), ['1(d)', '1(e)', '1(f)']);
    let bottom = 0;
    for (const item of rows) {
        assert.match(item.instructions, /0° < x < 360°/);
        const { x, y, width, height } = item.crop;
        assert.ok(x >= 0 && width > 0 && x + width <= 660);
        assert.ok(y > bottom && height > 0 && y + height <= 940);
        bottom = y + height;
    }
    assert.equal(rows[0].crop.y, 68);
});
