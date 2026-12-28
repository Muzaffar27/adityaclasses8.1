import test from 'node:test';
import assert from 'node:assert/strict';
import { recoverElementaryMathText } from '../../scripts/questions/practice-text-recovery.mjs';

function item(str, y, x = 10, width = 40) {
    return { str, transform: [1, 0, 0, 1, x, 800 - y], width, height: 10 };
}

test('coordinate questions require complete prompts and blank answer lines', () => {
    const read = items => recoverElementaryMathText(items, 800, '18. Coordinates Geometry');
    const page = [item('EXERCISE 1', 40), item('Find the gradient of line passing through the points.', 70),
        item('1. A(2 , 6) and B(-3 , 4)', 100), item('Ans: ______', 150)];
    assert.equal(read(page)[0].text, 'Find the gradient through (2, 6) and (-3, 4).');
    assert.deepEqual(read(page.slice(0, 3)), []);
    assert.deepEqual(read([...page, item('Worked example', 170)]), []);
    assert.deepEqual(read([...page, ...page.slice(2).map((row, i) => item(row.str, 200 + i * 50))]), []);
    assert.deepEqual(read([...page.slice(0, 3), item('Ans: 4', 150)]), []);
});

test('graph prompts retain the diagram path on curve-sketching worksheets', () => {
    const page = [item('Question 6', 40), item('2', 96, 50, 5),
        item('Draw the graph of y = x', 100),
        item('+ 3, showing clearly the point of intersection with the axes.', 100, 60, 300)];
    assert.equal(recoverElementaryMathText(page, 800, '10. Quadratics')[0].text,
        'Draw the graph of y = x² + 3 showing intersections with the axes.');
    assert.deepEqual(recoverElementaryMathText(page, 800, '5. Quadratic Curve Sketching'), []);
});

test('detached powers must align with the correct base and no other content can be discarded', () => {
    const read = items => recoverElementaryMathText(items, 800, '10. Quadratics');
    const page = [item('Question 1', 40), item('2', 96, 50, 5), item('2', 96, 160, 5),
        item('Write y = x', 100), item('+ 2x + 6 in the form y = a(x – h)', 100, 60, 100), item('+ k', 100, 170)];
    assert.equal(read(page)[0].text, 'Write y = x² + 2x + 6 in the form y = a(x − h)² + k.');
    assert.deepEqual(read(page.filter((_, i) => i !== 1)), []);
    assert.deepEqual(read(page.map((row, i) => i === 1 ? item('2', 96, 80) : row)), []);
    assert.deepEqual(read([...page, item('Question 2', 200)]), []);
    assert.deepEqual(read([...page, item('Solution', 200)]), []);
});
