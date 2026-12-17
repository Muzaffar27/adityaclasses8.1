import test from 'node:test';
import assert from 'node:assert/strict';
import { skippedPageEvidence } from '../../scripts/questions/structured-pdf-source.mjs';
import { questionRegions, withoutPageFooter } from '../../scripts/questions/pdf-question-core.mjs';
import { recoverMathWorksheet } from '../../scripts/questions/math-worksheet-recovery.mjs';
import { recoverPracticeText } from '../../scripts/questions/practice-text-recovery.mjs';
const item = (str, y=100) => ({str,width:str.length*6,height:12,transform:[12,0,0,12,50,840-y]});
const placed = (text, x, y) => ({ ...item(text, y), transform: [12, 0, 0, 12, x, 840 - y] });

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
