import { joinPdfText, textLines } from './pdf-question-core.mjs';

const section = /^(?:(?:Part|Section|Question)\s+(?:\d+|[A-Z])\s*[.:–—-]\s*)?(MCQs?|Multiple[ -]Choice Questions|Definition Questions|Short(?:[ -]Answer)? Questions)(?:\s*\([^()]+\))?\s*[:.]?$/i;
const exercise = /^(?:excercise|exercise|practice questions)\s*\d*\s*[:.]?$/i;
const numbered = /^(\d{1,2})[.)]\s+(.+)/;
const option = /^[(]?[A-D][.)]\s+/;
const end = /^(?:(?:worked\s+)?(?:examples?|solutions?|answers?|answer key)|part\s+\d+|section\s+\d+|fill in the blanks)\b/i;
const firstWord = /^(?:define|state|explain|describe|distinguish|identify|list|give|name|which|why|what|how|where|when)\b/i;

export function recoverPracticeText(items, height, subject, topic) {
    const prose = /^(?:accounts|accounting|biology)$/i.test(subject || '');
    const probability = /\bprobability\b/i.test(topic);
    if (!prose && !probability) return [];
    const rows = textLines(items, height).filter(row => row.y < height - 42).map(row => joinPdfText(row.items));
    const heading = rows.findIndex(row => prose ? section.test(row) : exercise.test(row));
    const continuation = heading < 0 && probability && Number(rows[0]?.match(numbered)?.[1]) > 1 && !rows.some(row => end.test(row));
    if (heading < 0 && !continuation) return [];
    const multipleChoice = /multiple[ -]choice|\bmcqs?\b/i.test(rows[heading] || '');
    const questions = [];
    let question = null;
    function finish() {
        if (!question) return;
        const [prompt, ...options] = question.lines;
        const text = question.lines.join(multipleChoice ? '\n' : ' ');
        const complete = multipleChoice
            ? options.length === 4 && options.every((choice, index) => new RegExp(`^\\(?${'ABCD'[index]}[.)]\\s+\\S`).test(choice))
            : /[?.]$/.test(text) && (prose ? firstWord.test(prompt) : /probability/i.test(text) && /\?$/.test(text));
        if (complete && !/_{2,}|\b(?:figure|diagram|table)\s+(?:below|above|shows?)\b/i.test(text)) {
            questions.push({ label: question.label, instructions: '', text });
        }
    }
    for (const row of rows.slice(heading + 1)) {
        if (end.test(row) || section.test(row) || exercise.test(row)) break;
        const marker = row.match(numbered);
        if (marker) {
            finish();
            question = { label: marker[1], lines: [marker[2]] };
        } else if (question && option.test(row)) {
            question.lines.push(row);
        } else if (question && !/^\d+\s*$|^website\s*:/i.test(row)) {
            question.lines[question.lines.length - 1] += ` ${row}`;
        }
    }
    finish();
    return continuation && questions.length < 2 ? [] : questions;
}
