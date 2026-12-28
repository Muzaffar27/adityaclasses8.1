import { joinPdfText, textLines } from './pdf-question-core.mjs';

const section = /^(?:(?:Part|Section|Question)\s+(?:\d+|[A-Z])\s*[.:–—-]\s*)?(MCQs?|Multiple[ -]Choice Questions|Definition Questions|Short(?:[ -]Answer)? Questions)(?:\s*\([^()]+\))?\s*[:.]?$/i;
const exercise = /^(?:excercise|exercise|practice questions)\s*\d*\s*[:.]?$/i;
const numbered = /^(\d{1,2})[.)]\s+(.+)/;
const option = /^[(]?[A-D][.)]\s+/;
const end = /^(?:(?:worked\s+)?(?:examples?|solutions?|answers?|answer key)|part\s+\d+|section\s+\d+|fill in the blanks)\b/i;
const firstWord = /^(?:define|state|explain|describe|distinguish|identify|list|give|name|which|why|what|how|where|when)\b/i;

// Only accept whole pages with complete, self-contained questions. A partial
// match must fall through so the ordinary extractor can report open issues.
export function recoverCoordinateOrQuadraticPage(items, height, topic) {
    // Curve-sketching worksheets already use diagram crops. Switching them to
    // plain text would change the fingerprints linked to reviewed questions.
    if (/\bquadratics?\s+curve\s+sketching\b/i.test(topic)) return [];
    const rows = textLines(items, height).map(row => ({
        ...row, text: joinPdfText(row.items).normalize('NFKC').replace(/[−–]/g, '-'),
    }));
    if (rows.at(-1)?.y > height * .9 && /^\d+ Website : adityaclasses\.mu$/i.test(rows.at(-1).text)) rows.pop();
    const result = [];
    if (/\bcoordinates? geometry\b/i.test(topic)) {
        const heading = rows.shift()?.text.match(/^EXERCISE (\d+)$/i);
        const prompt = new Map([
            ['Find the gradient of line passing through the points.', 'Find the gradient through'],
            ['Find the length of the following two points.', 'Find the distance between'],
            ['Find the coordinates of the midpoint of the following points.', 'Find the midpoint of'],
        ]).get(rows.shift()?.text);
        if (!heading || !prompt) return [];
        while (rows.length) {
            const match = rows.shift().text.match(/^(\d+)\. [A-Z]\((-?\d+) *, *(-?\d+)\) and [A-Z]\((-?\d+) *, *(-?\d+)\)$/);
            if (!match || !/^Ans: *_+$/.test(rows.shift()?.text ?? '')) return [];
            const [, label, x, y, u, v] = match;
            result.push({ label: 'Ex '+heading[1]+' Q'+label, instructions: '', text: prompt+' ('+x+', '+y+') and ('+u+', '+v+').' });
        }
    } else if (/\bquadratics?\b/i.test(topic)) {
        if (rows[0]?.text === 'Practice Exercises') rows.shift();
        while (rows.length) {
            const label = rows.shift().text.match(/^Question (\d+)$/)?.[1];
            const powers = rows.shift(), line = rows.shift();
            if (!label || !line || line.y - powers.y < 3 || line.y - powers.y > 9) return [];
            const parts = line.items.map(item => ({ ...item }));
            for (const power of powers.items) {
                const bases = parts.filter(item => /[x)]$/.test(item.text.trim()) && Math.abs(item.x + item.width - power.x) < 2);
                if (power.text.trim() !== '2' || bases.length !== 1) return [];
                bases[0].text = bases[0].text.trimEnd()+'²';
            }
            const expression = joinPdfText(parts).replace(/[–-]/g, '−');
            const write = expression.match(/^Write y = (\d*x² [+−] *\d*x [+−] *\d+) in the form y = a\(x − h\)² \+ k$/);
            const graph = expression.match(/^Draw the graph of y = (−? *(?:[1-9]\d*)?(?:\(x [+−] *\d+\)|x)² [+−] *\d+), showing clearly the point of intersection with the axes\.$/);
            if (!write && !graph) return [];
            const formula = (write || graph)[1].replace(/ −(?=\d)/g, ' − ');
            const text = write ? 'Write y = '+formula+' in the form y = a(x − h)² + k.'
                : 'Draw the graph of y = '+formula+' showing intersections with the axes.';
            result.push({ label, text, instructions: '' });
        }
    }
    return new Set(result.map(q => q.label)).size === result.length ? result : [];
}

// Written elementary maths prompts are complete questions, even if they contain no equation.
export function recoverElementaryMathText(items, height, topic) {
    if (/\b(?:coordinates? geometry|quadratics?)\b/i.test(topic)) return recoverCoordinateOrQuadraticPage(items, height, topic);
    const conversion = /\bconversion\b/i.test(topic);
    if (!conversion && !/\bpolygons?\b/i.test(topic)) return [];
    const rows = textLines(items, height).filter(row => row.y < height - 42).map(row => joinPdfText(row.items));
    if (rows.some(row => /^(?:worked\s+)?(?:examples?|solutions?|answers?|answer key)\b/i.test(row))) return [];
    const name = '(?:triangle|quadrilateral|pentagon|hexagon|heptagon|octagon|nonagon|decagon|hendecagon|dodecagon)';
    const polygon = new RegExp('^(?:(?:What do we call|What is the name of|How do we call) an? \\d{1,2}-sided polygon\\?|How many sides does an? '+name+' have\\?|(?:Calculate|What is) the sum of the interior angles of an? '+name+'[.?]|The sum of the interior angles of a polygon is \\d+ degrees\\. (?:How many sides does it have\\?|Name the polygon\\.))$', 'i');
    const unit = '(?:km|m|metres?|kilometres?|L|mL|litres?|millilitres?|minutes?|seconds?|hours?|km/h|m/s)';
    const convert = new RegExp('^Convert \\d+(?:,\\d{3})*(?:\\.\\d+)? '+unit+' into '+unit+'\\.$', 'i');
    const questions = [];
    let current = null;
    function finish() {
        if (current && (conversion ? convert : polygon).test(current.text)) questions.push(current);
        current = null;
    }
    for (const row of rows) {
        // A row can contain one complete question in each printed column.
        const parts = row.split(/(?=\b\d{1,2}\.\s+(?:Convert|What |How |Calculate |The sum ))/i);
        for (const part of parts) {
            const marker = part.trim().match(/^(\d{1,2})\.\s+(.+)$/);
            if (marker) {
                finish();
                current = { label: marker[1]+'.', instructions: '', text: marker[2] };
            } else if (current && /^(?:How many sides does it have\?|Name the polygon\.)$/i.test(part.trim())) {
                current.text += ' '+part.trim();
            } else if (part.trim()) {
                finish();
            }
        }
    }
    finish();
    return questions.sort((a, b) => parseInt(a.label) - parseInt(b.label));
}

export function recoverPracticeText(items, height, subject, topic) {
    if (/^(?:mathematics|maths)$/i.test(subject || '') && /coordinates geometry|trigonometry/i.test(topic)) {
        const questions = recoverStandaloneGeometryText(items, height, topic);
        if (questions.length) return questions;
    }
    const prose = /^(?:accounts|accounting|biology)$/i.test(subject || '');
    const probability = /\bprobability\b/i.test(topic);
    if (!prose && !probability) return [];
    if (/^(?:accounts|accounting)$/i.test(subject || '') && /double entry/i.test(topic)) {
        const transactions = recoverDoubleEntryTransactions(items, height);
        if (transactions.length) return transactions;
    }
    if (/^(?:accounts|accounting)$/i.test(subject || '') && /trial balance|cash book|income statement|financial position|adjustments/i.test(topic)) {
        const structured = recoverAccountingQuestion(items, height, topic);
        if (structured.length) return structured;
    }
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

function recoverStandaloneGeometryText(items, height, topic) {
    const rows = textLines(items, height).filter(row=>row.y<height-42).map(row=>joinPdfText(row.items));
    if (rows.some(row=>/^\s*(?:worked examples?|solutions?|answers?)\b/i.test(row))) return [];
    const marker = rows.findIndex(row=>/^Question\s+\d+\s*\.?$/i.test(row));
    if (marker<0 || rows.slice(marker+1).some(row=>/^Question\s+\d+/i.test(row))) return [];
    const text=rows.slice(marker+1).join(' ').trim();
    if (!/\.$/.test(text) || /\b(?:diagram|figure|shown|below|above|table)\b|_{2,}|\.{3,}/i.test(text)) return [];
    const coordinates=/coordinates geometry/i.test(topic) && /^(?:Points?\s+[A-Z]|A straight line|A line)\b/.test(text)
        && /\(-?\d+(?:\.\d+)?,\s*-?\d+(?:\.\d+)?\)/.test(text) && /\b(?:Find|Calculate)\b/.test(text);
    const sineRule=/trigonometry/i.test(topic) && /^In triangle [A-Z]{3}, side [A-Z]{2} = \d+(?:\.\d+)? cm, side [A-Z]{2} = \d+(?:\.\d+)? cm and angle [A-Z]{3} = \d+(?:\.\d+)? degrees\. Angle [A-Z]{3} is acute\. Find angle [A-Z]{3} using the sine rule\. Give your answer to one decimal place\.$/.test(text);
    return coordinates || sineRule ? [{label:rows[marker].match(/\d+/)[0],instructions:'',text}] : [];
}

export function recoverAccountingQuestion(items, height, topic) {
    const rows = textLines(items, height).filter(row => row.y < height - 42)
        .map(row => ({ ...row, text: joinPdfText(row.items) }));
    const marker = rows.findIndex(row => /^Question\s+\d{1,2}\s*\.?$/i.test(row.text)
        || (/adjustments/i.test(topic) && /^\d{1,2}\s*\.\s*\S/.test(row.text)));
    if (marker < 0 || rows.slice(0, marker).some(row => /example|solution|answer|important notes/i.test(row.text))) return [];
    const block = rows.slice(marker);
    if (block.slice(1).some(row => /^Question\s+\d/i.test(row.text))) return [];
    const answer = block.findIndex(row => /^\s*(?:answers?|solutions?)\s*:/i.test(row.text));
    const questionRows = answer < 0 ? block : block.slice(0, answer);
    const text = questionRows.map(row => row.text).join(' ');
    const instruction = /trial balance/i.test(topic) ? /\bprepare (?:a|the) (?:corrected )?trial balance\b/i
        : /cash book/i.test(topic) ? /\b(?:record|prepare|complete)\b.{0,160}\b(?:cash book|cash account|bank account)\b/i
        : /income statement/i.test(topic) ? /\bprepare\b.{0,140}\bincome statement\b/i
        : /financial position/i.test(topic) ? /\bprepare\b.{0,140}\b(?:balance sheet|statement of financial position)\b/i
        : /\bcalculate\b.{0,120}\bdepreciation\b/i;
    if (!instruction.test(text) || !/\$/.test(text) || (text.match(/\d+/g) || []).length < 6 || /\b(?:worked example|solution)\b/i.test(text)) return [];
    const glyphs = questionRows.flatMap(row => row.items.map(item => ({ ...item, y: row.y })));
    const left = Math.max(0, Math.min(...glyphs.map(item => item.x)) - 6);
    const top = Math.max(0, Math.min(...glyphs.map(item => item.y - item.height)) - 4);
    const right = Math.max(...glyphs.map(item => item.x + item.width)) + 6;
    const bottom = Math.min(answer < 0 ? height - 40 : block[answer].y - block[answer].items[0].height - 2, questionRows.at(-1).y + 6);
    if (bottom <= top || right <= left) return [];
    return [{ label: block[0].text.match(/\d+/)[0], instructions: '', text: 'Answer the attached question.',
        crop: { x: left, y: top, width: right - left, height: bottom - top } }];
}

function recoverDoubleEntryTransactions(items, height) {
    const rows = textLines(items, height).filter(row => row.y < height - 42)
        .map(row => ({ ...row, text: joinPdfText(row.items) }));
    const prompt = rows.findIndex(row => /^(?:\(a\)\s*)?Complete the table below by writing the accounts? to be debited and credited for each transaction\.$/i.test(row.text));
    if (prompt < 0) return [];
    const heading = rows.slice(prompt + 1).findIndex(row => /^Account to be debited\s+Account to be credited$/i.test(row.text));
    if (heading < 0 || heading > 2) return [];
    const header = rows[prompt + heading + 1];
    const question = rows.slice(0, prompt).reverse().find(row => /^Question\s+\d+$/i.test(row.text));
    if (!question) return [];
    const label = question.text.match(/\d+/)[0];
    const candidates = [];
    let date = '';
    for (const row of rows.slice(prompt + heading + 2)) {
        if (/^[A-Z][a-z]{2,8}\s+\d{4}$/.test(row.text)) {
            date = row.text;
            continue;
        }
        if (/^\([a-z]\)|^Question\s+\d+|^Website\b/i.test(row.text)) break;
        // A filled debit or credit column is an answer, not an unanswered transaction.
        if (row.items.some(item => item.x + item.width > header.items[0].x)) break;
        if (!/^(?:\d{1,2}\s+)?(?:Started|Purchased|Bought|Sold|Paid|Received|[A-Z][a-z]+ returned)\b[^$]*\$\s*[\d,]+(?:\.\d{2})?(?:\s+from [\p{L}\d .'-]+)?\.?$/iu.test(row.text)) break;
        candidates.push({ label: `${label}(a)-${candidates.length + 1}`, instructions: 'Write the accounts to be debited and credited for this transaction.',
            text: [date, row.text].filter(Boolean).join(' ') });
    }
    return candidates.length >= 2 ? candidates : [];
}
