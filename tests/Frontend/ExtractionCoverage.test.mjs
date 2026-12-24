import test from 'node:test';
import assert from 'node:assert/strict';
import { skippedPageEvidence } from '../../scripts/questions/structured-pdf-source.mjs';
import { questionRegions, withoutPageFooter } from '../../scripts/questions/pdf-question-core.mjs';
import { recoverMathWorksheet, recoverVariationWorksheet, recoverLabelledMathCropWorksheet, recoverPercentageWorksheet } from '../../scripts/questions/math-worksheet-recovery.mjs';
import { recoverPracticeText, recoverElementaryMathText } from '../../scripts/questions/practice-text-recovery.mjs';
const item = (str, y=100) => ({str,width:str.length*6,height:12,transform:[12,0,0,12,50,840-y]});
const placed = (text, x, y) => ({ ...item(text, y), transform: [12, 0, 0, 12, x, 840 - y] });

test('elementary maths recovers complete written prompts in both columns and across lines', () => {
    const conversions = recoverElementaryMathText([
        item('Exercise 1. [km to m]', 80), placed('1. Convert 3 km into metres.', 50, 120),
        placed('3. Convert 0.08 km into metres.', 315, 120), placed('2. Convert 7.5 km into metres.', 50, 160),
        placed('4. Convert 12 km', 315, 160),
    ], 840, '17. Conversion');
    assert.deepEqual(conversions.map(q => q.text), ['Convert 3 km into metres.', 'Convert 7.5 km into metres.', 'Convert 0.08 km into metres.']);
    assert.deepEqual(recoverElementaryMathText([item('5. The sum of the interior angles of a polygon is 540 degrees.', 120),
        item('How many sides does it have?', 140)], 840, '21. Polygons'), [{label:'5.', instructions:'', text:'The sum of the interior angles of a polygon is 540 degrees. How many sides does it have?'}]);
    assert.deepEqual(recoverElementaryMathText([item('Worked example', 80), item('1. Convert 3 km into metres.', 120)], 840, '17. Conversion'), []);
});

test('worksheet recovery reads inequalities in two columns after the exercise heading', () => {
    const recovered = recoverMathWorksheet([
        placed('1) x > 4', 50, 85),
        placed('Exercise 1', 50, 120),
        placed('1) x ≤ 7', 50, 190), placed('4) 2y > 9', 315, 190),
        placed('Solution', 50, 240), placed('2) x < 4', 50, 260),
    ], 595, 840, 'Inequalities');
    assert.deepEqual(recovered.map(question => question.text), ['x ≤ 7', '2y > 9']);
});

test('practice text keeps complete multiple-choice options and excludes the answer section', () => {
    const rows = ['Question 1 – Multiple Choice Questions', '1. Where is the heart?',
        'A. Chest', 'B. Hand', 'C. Arm', 'D. Knee', '2. Which is a blood cell?',
        'A. Red blood cell', 'B. Nerve cell', 'Answers', '1. A'];
    const recovered = recoverPracticeText(rows.map((text, i) => item(text, 70 + i * 24)), 840, 'Biology', 'Heart & Blood');
    assert.deepEqual(recovered.map(question => question.text), ['Where is the heart?\nA. Chest\nB. Hand\nC. Arm\nD. Knee']);
});

test('double entry recovery splits only unanswered transactions under the explicit debit and credit prompt', () => {
    const rows = [placed('Question 1', 50, 70),
        placed('Complete the table below by writing the accounts to be debited and credited for each transaction.', 50, 100),
        placed('Account to be debited', 310, 150), placed('Account to be credited', 450, 150),
        placed('Started business with cash at bank $ 9000', 50, 190),
        placed('Purchased goods for $ 500', 50, 220),
        placed('Received rent $ 950', 50, 250), placed('Bank', 315, 250),
        placed('Paid commission $ 200', 50, 280)];
    const recovered = recoverPracticeText(rows, 840, 'Accounts', '2. Double Entry');
    assert.deepEqual(recovered.map(question => question.text), ['Started business with cash at bank $ 9000', 'Purchased goods for $ 500']);
    assert.equal(recoverPracticeText(rows.slice(3), 840, 'Accounts', '2. Double Entry').length, 0);
});

test('standard form recovery keeps signed exponents and the actual exercise instructions across pages', () => {
    const context = {};
    const expression = (label, y) => [placed(label, 50, y), placed('3×10', 80, y), placed('×2×10', 150, y),
        placed('−2', 104, y - 5), placed('5', 180, y - 5)];
    const first = recoverMathWorksheet([placed('Evaluate the following using standard form. Give answers in standard form.', 50, 80),
        placed('(Do NOT use a calculator and SHOW ALL workings)', 50, 100), ...expression('(a)', 150)], 595, 840, '15. Standard Form', context);
    assert.deepEqual(first[0].math.children.filter(node => node.type === 'power').map(node => node.exponent.value), ['-2', '5']);
    assert.match(first[0].instructions, /Give answers in standard form/);
    const next = [...expression('(b)', 150), ...expression('(c)', 250)];
    assert.equal(recoverMathWorksheet(next, 595, 840, '15. Standard Form').length, 0);
    assert.equal(recoverMathWorksheet(next, 595, 840, '15. Standard Form', context)[0].instructions, first[0].instructions);
});

test('surds recovery keeps the fraction crop to the left of printed answers', () => {
    const rows = [placed('Simplify:', 60, 80), placed('1.', 60, 150), placed('4', 100, 144), placed('√2', 95, 160), placed('[Ans: 2√2]', 470, 150),
        placed('2.', 60, 300), placed('21', 100, 294), placed('√7', 95, 310), placed('[Ans: 3√7]', 470, 300)];
    const recovered = recoverMathWorksheet(rows, 595, 840, '3. Surds');
    assert.equal(recovered.length, 2);
    assert.ok(recovered[0].crop.y < 144 && recovered[0].crop.y + recovered[0].crop.height > 160);
    assert.ok(recovered.every(q => q.crop.x + q.crop.width < 470));
});

test('accounting recovery preserves a complete table question and excludes a separate answer section', () => {
    const rows = ['Question 1', 'Prepare a Trial Balance as at 31 March 2021.', '$', 'Purchases 300', 'Sales 400', 'Capital 500',
        'Cash 600', 'Answer:', 'Debit 300 Credit 400'];
    const recovered = recoverPracticeText(rows.map((text, i) => item(text, 70 + i * 30)), 840, 'Accounts', '3. Trial Balance');
    assert.equal(recovered.length, 1);
    assert.ok(recovered[0].crop.y + recovered[0].crop.height < 280);
});

test('standalone remainder questions retain superscript rows without crossing into the next question', () => {
    const recovered = recoverMathWorksheet([placed('Question 1.', 60, 80), placed('3', 200, 100),
        placed('Find the remainder when x + 1 is divided by x – 2.', 60, 105),
        placed('Question 2.', 60, 300), placed('Find the remainder when x + 3 is divided by x – 2.', 60, 325)], 595, 840, '7. Long Division');
    assert.equal(recovered.length, 2);
    assert.ok(recovered[0].crop.y <= 80 && recovered[0].crop.y + recovered[0].crop.height < 300);
});

test('variation worksheet continuation keeps the original instruction and skips blank answers', () => {
    const context = {};
    const first = recoverVariationWorksheet([item('Find the constant of proportionality "k".', 80),
        item('1. y varies directly as x, and y = 30 when x = 6.', 120), item('Ans: _______', 150)], 840, context);
    assert.equal(first[0].text, 'y varies directly as x, and y = 30 when x = 6.');
    const next = [item('2. y varies directly as x, and y = 52 when x = 4.', 100), item('Ans: _______', 150)];
    assert.equal(recoverVariationWorksheet(next, 840, {})[0], undefined);
    assert.equal(recoverVariationWorksheet(next, 840, context)[0].instructions, first[0].instructions);
});

test('binomial theorem recovery retains the raised power and rejects unconfirmed continuations', () => {
    const context = {};
    const expression = [placed('(a)', 50, 120), placed('(1 – 2x)', 80, 120), placed('4', 128, 115)];
    assert.equal(recoverMathWorksheet(expression, 595, 840, '8. Binomial Theorem').length, 0);
    const recovered = recoverMathWorksheet([placed('Expand each of the followings:', 50, 85), ...expression], 595, 840, '8. Binomial Theorem', context);
    assert.equal(recovered[0].text, '(1–2x)^4');
});

test('number-line exercises keep each original representation and its separate label', () => {
    const rows = [placed('1. Write the following inequalities represented on the number line.', 50, 80),
        placed('(a)', 60, 130), placed('x ............', 450, 130), placed('–2 –1 0 1 2', 130, 145),
        placed('(b)', 60, 230), placed('............ x ............', 450, 230), placed('–2 –1 0 1 2', 130, 245)];
    const recovered = recoverLabelledMathCropWorksheet(rows, 595, 840, '9. Inequalities', {});
    assert.deepEqual(recovered.map(q=>q.label), ['(a)','(b)']);
    assert.ok(recovered[0].crop.y + recovered[0].crop.height < 230);
});

test('two-column fraction equations keep both numerators and denominators in independent crops', () => {
    const rows = [placed('Solve the following equations', 50, 80),
        placed('x', 80, 125), placed('5', 110, 125), placed('x + 1', 345, 125), placed('5', 390, 125),
        placed('1', 50, 135), placed(')', 56, 135), placed('=', 95, 135), placed('4', 315, 135), placed(')', 321, 135), placed('=', 377, 135),
        placed('8', 80, 145), placed('2', 110, 145), placed('12', 345, 145), placed('6', 390, 145)];
    const recovered = recoverMathWorksheet(rows, 595, 840, '8. Equations');
    assert.deepEqual(recovered.map(q=>q.label), ['1)', '4)']);
    assert.ok(recovered[0].crop.x + recovered[0].crop.width < 315);
    assert.ok(recovered[1].crop.y < 125 && recovered[1].crop.y + recovered[1].crop.height > 145);
});

test('percentage increase worksheets preserve both columns and distinguish independent subparts', () => {
    const rows = [placed('Exercise 1 – Percentage Increase and Decrease', 50, 80), placed('1. Increase:', 50, 110),
        placed('(a) Rs 50 by 10%', 60, 150), placed('(d) 20 kg by 120%', 345, 150),
        placed('Ans: ______', 60, 200), placed('Ans: ______', 345, 200)];
    const recovered = recoverPercentageWorksheet(rows, 595, 840);
    assert.deepEqual(recovered.map(q=>[q.label,q.text]), [['1(a)','Rs 50 by 10%'],['1(d)','20 kg by 120%']]);
});

test('complete text-only geometry and sine-rule prompts remain editable without a diagram', () => {
    const geometry = [item('Question 1', 80), item('Points A and B have coordinates (-2, 4) and (6, 8).', 110),
        item('Find the coordinates of the midpoint of AB.', 140)];
    assert.equal(recoverPracticeText(geometry, 840, 'Mathematics', '18. Coordinates Geometry')[0].text,
        'Points A and B have coordinates (-2, 4) and (6, 8). Find the coordinates of the midpoint of AB.');
    const sine = [item('Question 2', 80), item('In triangle ABC, side BC = 8 cm, side AC = 10 cm and angle BAC = 30 degrees.', 110),
        item('Angle ABC is acute. Find angle ABC using the sine rule.', 140), item('Give your answer to one decimal place.', 170)];
    assert.equal(recoverPracticeText(sine, 840, 'Mathematics', '20. Trigonometry').length, 1);
    assert.equal(recoverPracticeText([...geometry,item('Refer to the diagram below.', 170)], 840, 'Mathematics', '18. Coordinates Geometry').length, 0);
});

test('percentage worksheet recovery keeps both columns and leaves printed answers out', () => {
    const recovered = recoverMathWorksheet([
        placed('Exercise 1', 50, 85),
        placed('Express each of the following percentages as a fraction in its simplest form:', 50, 120),
        placed('(a) 25%', 50, 150), placed('(b) 12.5%', 330, 150),
        placed('Ans: 1/4', 50, 180), placed('Ans: 1/8', 330, 180),
    ], 595, 840, 'Percentage');
    assert.deepEqual(recovered.map(question => question.text), ['25%', '12.5%']);
});

test('math recovery reads independently answerable items in both columns', () => {
    const recovered = recoverMathWorksheet([
        placed('Question 2  Expand the following:', 60, 90),
        placed('(a) -3(x + 1) =', 60, 130), placed('(i) -5(2 + 9r) =', 310, 130),
        placed('(b) 2(x - 3) =', 60, 190), placed('(j) x + 2 = 5', 310, 190),
    ], 595, 840, 'Binomial Expansion');
    assert.deepEqual(recovered.map(question => question.label), ['(a)', '(i)', '(b)']);
    assert.equal(recovered[0].instructions, 'Expand the following:');
});

test('math recovery keeps both simultaneous equations and excludes printed answers', () => {
    const recovered = recoverMathWorksheet([
        placed('2. Solve the simultaneous equations:', 60, 90), placed('[𝑨𝒏𝒔𝒘𝒆𝒓: x = 2, y = 3]', 360, 90),
        placed('2𝑥 + 𝑦 = 7', 70, 110), placed('𝑥 - 𝑦 = -1', 70, 130),
    ], 595, 840, 'Simultaneous Equations');
    assert.deepEqual(recovered, [{ label: '2', instructions: 'Solve the simultaneous equations:', text: '2x + y = 7\nx - y = -1' }]);
});

test('grouped statistics preserves the table and subparts inside one source crop', () => {
    const recovered = recoverMathWorksheet([
        placed('3. The heights of 40 children were measured.', 60, 90),
        placed('The results are summarised in the table below.', 65, 120),
        placed('Frequency     5   10   20   5', 65, 150),
        placed('(a) State the modal class.', 65, 210),
        placed('(b) Calculate the mean height.', 65, 230),
        placed('Solutions', 65, 250),
        placed('The modal class is 140 to 145.', 65, 265),
        placed('4. Unrelated question.', 60, 280),
    ], 595, 840, 'Statistics');
    assert.equal(recovered.length, 1);
    assert.equal(recovered[0].label, '3');
    assert.ok(recovered[0].crop.y < 90 && recovered[0].crop.y + recovered[0].crop.height > 230);
    assert.ok(recovered[0].crop.y + recovered[0].crop.height < 250);
});
test('skipped continuation pages with question labels are flagged without requiring an exercise heading',()=>{
    const result=skippedPageEvidence([item('(d) Find x.'),item('(e) Find y.',300)],840,3);
    assert.equal(result.audit_hint,'question_markers_found');
    assert.match(result.raw_text,/\(d\) Find x/);
    assert.equal('resolved' in result,false);
});
test('covers, exercises, revision text and unreadable pages remain distinct inspection hints',()=>{
    assert.equal(skippedPageEvidence([item('Student Name: Grade 8')],840,1).audit_hint,'possible_cover');
    assert.equal(skippedPageEvidence([item('Exercise 1')],840,2).audit_hint,'exercise_heading_found');
    assert.equal(skippedPageEvidence([item('Worked solution')],840,2).audit_hint,'examples_or_revision');
    assert.equal(skippedPageEvidence([],840,2).audit_hint,'no_readable_text');
    assert.equal(skippedPageEvidence([item('Some other content')],840,2).audit_hint,'inspection_required');
});
test('raw audit previews are bounded and question markers take priority over cover/revision wording',()=>{
    assert.equal(skippedPageEvidence([item('Revision'),item('1. Solve this.',150)],840,1).audit_hint,'question_markers_found');
    assert.equal(skippedPageEvidence([item('x'.repeat(4000))],840,2).raw_text.length,3000);
});

test('only isolated bottom-right page numbers with a known page offset are removed',()=>{
    const at=(str,x,y)=>({...item(str,y),transform:[12,0,0,12,x,840-y]});
    const footer=at('1',560,780), denominator=at('1',110,780), otherNumber=at('7',560,740);
    const result=withoutPageFooter([at('EXERCISE 1',50,90),at('1.',50,650),denominator,footer,otherNumber],595,840,2);
    // A row containing another mathematical item is not an isolated footer.
    assert.ok(result.includes(footer));
    const isolated=withoutPageFooter([at('1.',50,150),footer,otherNumber],595,840,2);
    assert.ok(!isolated.includes(footer)); assert.ok(isolated.includes(otherNumber));
});
test('continuation requires increasing labels in matching columns and known prior instructions',()=>{
    const first=questionRegions([item('EXERCISE 1',60),item('Simplify:',90),item('1.',140),item('2.',300)],595,840);
    const next=questionRegions([item('3.',80),item('4.',250)],595,840,first.continuation);
    assert.equal(next.regions.length,2);assert.match(next.regions[0].contextText,/Simplify/);
    assert.equal(questionRegions([item('1.',80)],595,840,first.continuation).reason,'continuation_not_confirmed');
    assert.equal(questionRegions([item('Solve these instead',30),item('3.',100)],595,840,first.continuation).reason,'new_instructions_without_heading');
    assert.equal(questionRegions([item('(c)',80)],595,840,first.continuation).reason,'continuation_not_confirmed');
});
