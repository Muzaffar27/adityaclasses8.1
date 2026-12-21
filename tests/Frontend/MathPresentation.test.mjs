import test from 'node:test';
import assert from 'node:assert/strict';
import { formatMathText, splitQuestionChoices, practiceWorking } from '../../resources/js/utils/mathPresentation.mjs';

test('logarithm bases and operations render as mathematical symbols', () => {
    const html = formatMathText('Evaluate log base 10 of 1000 plus log base 10 of 100000.');
    assert.equal((html.match(/<msub>/g) ?? []).length, 2);
    assert.ok(html.includes('<msub><mi mathvariant="normal">log</mi><mn>10</mn></msub>'));
    assert.ok(html.includes('<mo>+</mo>'));
    assert.ok(!html.includes('log base'));
});

test('fraction operands retain their grouping and operation', () => {
    const html = formatMathText('Calculate 30/36 ÷ 3/10. Give your answer as a fraction.');
    assert.ok(html.includes('<mfrac><mn>30</mn><mn>36</mn></mfrac><mo>÷</mo><mfrac><mn>3</mn><mn>10</mn></mfrac>'));
    const rational = formatMathText('Write (12x + 342) / ((x + 27)(x + 30)) as A/(x + 27) + B/(x + 30).');
    assert.equal((rational.match(/<mfrac>/g) ?? []).length, 3);
    assert.ok(rational.includes('<mn>342</mn>'));
    assert.ok(rational.includes('<mn>27</mn>'));
    assert.ok(rational.includes('<mn>30</mn>'));
});

test('negative and grouped exponents are retained as superscripts', () => {
    const html = formatMathText('Expand (1 + 9x)^(-4). Find the coefficient of x^2.');
    assert.equal((html.match(/<msup>/g) ?? []).length, 2);
    assert.ok(html.includes('<mrow><mo>−</mo><mn>4</mn></mrow>'));
    assert.ok(!html.includes('^'));
    assert.ok(formatMathText('ar^(n − 1) = 1048576.').includes('<mi>a</mi><msup><mi>r</mi>'));
});

test('derivatives, inverse functions and signed working use conventional notation', () => {
    const derivative = formatMathText('Find dy/dx at x = 2.');
    assert.ok(derivative.includes('<mfrac><mrow><mi>d</mi><mi>y</mi></mrow><mrow><mi>d</mi><mi>x</mi></mrow></mfrac>'));
    assert.ok(formatMathText('f inverse(25)').includes('<msup><mi>f</mi><mrow><mo>−</mo><mn>1</mn></mrow></msup>'));
    assert.equal(formatMathText('Solve 1x + 3 = 7.'), 'Solve x + 3 = 7.');
    assert.equal(formatMathText('0.1x − 11x'), '0.1x − 11x');
    assert.ok(formatMathText('Midpoint y = (-25 + -11) / 2 = -18.').includes('<mfrac>'));
});

test('unrelated prose, units and unsafe input remain escaped', () => {
    assert.equal(formatMathText('Speed is 20 m/s and acceleration is 4 m/s².'), 'Speed is 20 m/s and acceleration is 4 m/s².');
    assert.equal(formatMathText('<img src=x onerror=alert(1)>'), '&lt;img src=x onerror=alert(1)&gt;');
    assert.equal(formatMathText('A & B'), 'A &amp; B');
    assert.ok(formatMathText('Calculate √(2+').includes('√(2+'));
});

test('choice numbering and stored working are preserved', () => {
    const text = 'Which state has a fixed shape and volume? Enter the correct option number. 1) Solid | 2) Liquid | 3) Gas';
    assert.deepEqual(splitQuestionChoices(text), { prompt: 'Which state has a fixed shape and volume? Enter the correct option number.', choices: ['Solid', 'Liquid', 'Gas'] });
    assert.deepEqual(splitQuestionChoices('Solve |x| = 3.'), { prompt: 'Solve |x| = 3.', choices: [] });
    const original = ['Cost of sales = 732 + 3372 - 904 = 3200. Gross profit = 10076 - 3200 = 6876.'];
    assert.deepEqual(practiceWorking({ text: 'Calculate cost of sales in dollars.' }, original), ['Cost of sales = 732 + 3372 - 904 = 3200.']);
    assert.ok(original[0].includes('Gross profit'));
    assert.deepEqual(practiceWorking({ text: 'Calculate gross profit in dollars.' }, original), original);
});
