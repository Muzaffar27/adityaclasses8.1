import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { completeFinalAnswer, keyGroups, templates, editMathsEntry, mathsKeys, suggestedKeyGroups } from '../../resources/js/utils/mathsKeypad.mjs';

test('partial templates are drafts and zero is complete', () => {
    const cases = JSON.parse(readFileSync(new URL('../Fixtures/maths-answers.json', import.meta.url)));
    for (const value of cases.incomplete) assert.equal(completeFinalAnswer(value), false, value);
    for (const value of cases.complete) assert.equal(completeFinalAnswer(value), true, value);
});
test('every template is reachable, labelled and all letters are retained', () => {
    const all = Object.values(keyGroups).flat();
    for (const value of Object.keys(templates)) assert.ok(all.some(key => key.value === value && key.name), value);
    for (const letter of 'abcdefghijklmnopqrstuvwxyz') assert.ok(keyGroups.ABC.some(key => key.value === letter));
});
test('keypad inserts and replaces at the selected cursor position', () => {
    assert.deepEqual(editMathsEntry('34', 1, 1, '/'), { value: '3/4', caret: 2 });
    assert.deepEqual(editMathsEntry('2+3', 1, 2, '×'), { value: '2×3', caret: 2 });
    assert.deepEqual(editMathsEntry('', 0, 0, '√('), { value: '√(', caret: 2 });
});
test('delete respects selected ranges and whole Unicode characters', () => {
    assert.deepEqual(editMathsEntry('2𝑥', 3, 3, 'backspace'), { value: '2', caret: 1 });
    assert.deepEqual(editMathsEntry('1234', 1, 3, 'backspace'), { value: '14', caret: 1 });
    assert.deepEqual(editMathsEntry('', 0, 0, 'backspace'), { value: '', caret: 0 });
});
test('length limits preserve existing work and symbols have visible labels', () => {
    assert.equal(editMathsEntry('1234', 4, 4, '5', 4).limitReached, true);
    for (const symbol of ['/', '^', '×', '÷', '√']) assert.ok(mathsKeys.some(key => key.symbol === symbol && key.label.length > 2));
    for (const symbol of ['%', 'π', '°']) assert.ok(Object.values(keyGroups).flat().some(key => key.symbol === symbol && key.name));
});

test('suggested keys use the visible question and retain the full keypad separately', () => {
    const arithmetic = suggestedKeyGroups({ text: 'Calculate 24 + 18.' });
    assert.deepEqual(Object.keys(arithmetic), ['123', 'Maths']);
    assert.ok(!arithmetic.Maths.some(key => key.value === '^' || key.value === 'mixed'));
    const fraction = suggestedKeyGroups({ math: { type: 'fraction', numerator: { type: 'number', value: '3' }, denominator: { type: 'number', value: '4' } } });
    assert.ok(fraction.Maths.some(key => key.value === 'mixed'));
    const algebra = suggestedKeyGroups({ text: 'Solve for x: x² + 2x = 5.' });
    assert.ok(algebra.Vars.some(key => key.value === 'x'));
    assert.ok(algebra.Maths.some(key => key.value === '^'));
    const trigonometry = suggestedKeyGroups({ text: 'Use the sine rule to calculate the angle.' });
    assert.ok(trigonometry.Trig.some(key => key.value === 'sin'));
    assert.equal(trigonometry.More, undefined);
    const calculus = suggestedKeyGroups({ text: 'Differentiate the function.' });
    assert.ok(calculus.More.some(key => key.value === 'dy/dx'));
    assert.ok(!calculus.More.some(key => key.value === 'nPr'));
    assert.equal(suggestedKeyGroups({ text: 'What is photosynthesis?' }), null);
    assert.ok(keyGroups.Trig.some(key => key.value === 'sin'));
});
