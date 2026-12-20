import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { completeFinalAnswer, keyGroups, templates, editMathsEntry, mathsKeys } from '../../resources/js/utils/mathsKeypad.mjs';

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
