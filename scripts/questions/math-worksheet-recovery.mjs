import { joinPdfText, textLines } from './pdf-question-core.mjs';
import { transcribeMath } from './structured-maths.mjs';

const arithmeticInstruction = /\b(simplify|expand|evaluate|calculate|work out)\b/i;
const excludedHeading = /^(?:worked\s+)?(?:examples?|solutions?|answers?)\b/i;
const inlineAnswer = /\s*\[?\s*\bans(?:wer)?\s*:/i;
const numbered = /^(?:Question\s+(\d{1,3})\b[.:]?|(\d{1,3})[.)](?=\s|$))/i;
const labelAtStart = /^(\(\d{1,3}\)|\([a-z]{1,3}\)|[a-z]\))\s*/i;

export function recoverVariationWorksheet(items, height, context) {
    const rows = textLines(items, height).filter(row => row.y < height - 42)
        .map(row => ({ ...row, text: joinPdfText(row.items).normalize('NFKC') }));
    const previous = context.variation;
    delete context.variation;
    if (rows.some(row => /\b(?:example|solution|revision)s?\b/i.test(row.text))) return [];
    const heading = rows.find(row => /^(?:Rewrite the following statements using|Find the constant of proportionality|Find the equation connecting the two given variables)/i.test(row.text));
    if (!heading && !previous) return [];
    const candidates = rows.flatMap(row => {
        const match = row.text.match(/^(\d{1,2})\.\s+([a-z]\s+(?:varies\s+(?:directly|inversely)\s+as|is\s+(?:directly|inversely)\s+proportional\s+to)\s+.+\.)$/i);
        if (!match || (heading && row.y <= heading.y) || /[^\p{L}\d\s.,=+−–-]/u.test(match[2])) return [];
        if (rows.some(other => other !== row && Math.abs(other.y - row.y) < 10)) return [];
        return [{ label: match[1], instructions: heading?.text || previous.prompt, text: match[2] }];
    });
    if (!candidates.length || (!heading && Number(candidates[0].label) !== previous.lastLabel + 1)) return [];
    context.variation = { prompt: candidates[0].instructions, lastLabel: Number(candidates.at(-1).label) };
    return candidates;
}

export function recoverPercentageWorksheet(items, width, height) {
    const rows = textLines(items, height).filter(row => row.y < height - 42)
        .map(row => ({ ...row, text: joinPdfText(row.items).normalize('NFKC') }));
    if (!rows.some(row => /exercise.+percentage increase and decrease/i.test(row.text))) return [];
    let instruction = '', group = '';
    const candidates = [];
    for (const row of rows) {
        const header = row.text.match(/^(\d+)\.\s*(Increase|Decrease)\s*:/i);
        if (header) { group = header[1]; instruction = header[2] + ':'; continue; }
        if (!instruction) continue;
        if (/^\d+\.\s+(?!Increase|Decrease)/i.test(row.text)) break;
        const labels = columnLabels(row, width);
        for (const [i, marker] of labels.entries()) {
            const text = joinPdfText(row.items.slice(marker.index+(marker.split ? 3 : 0), labels[i+1]?.index))
                .normalize('NFKC').replace(marker.split ? /^\s*/ : labelAtStart, '').trim();
            if (/^(?:Rs\s+)?\d+(?:[ ,]\d{3})*(?:\.\d+)?(?:\s+(?:kg|g|m|cm|km|ml|L))?\s+by\s+\d+(?:\.\d+)?\s*%$/i.test(text)) {
                candidates.push({ label: group+marker.label, instructions: instruction, text });
            }
        }
    }
    return candidates.length >= 2 ? candidates : [];
}

export function recoverLabelledMathCropWorksheet(items, width, height, topic, context) {
    const rows = textLines(items, height).filter(row => row.y < height - 42)
        .map(row => ({ ...row, text: joinPdfText(row.items).normalize('NFKC') }));
    const numberLine = /inequalit/i.test(topic);
    const previous = context.labelledMath;
    delete context.labelledMath;
    if (rows.some(row => /\b(?:examples?|solutions?|revision)\b/i.test(row.text))) return [];
    const heading = rows.find(row => numberLine
        ? /^(?:\d+\.\s*)?(?:(?:illustrate|represent) the following inequalities on the given number line\s*:|write the following inequalities represented on the number line\s*[.:])/i.test(row.text)
        : /^(?:Question\s+\d+\.?\s*)?Solve the following equations\s*:/i.test(row.text));
    if (!heading && (!previous || numberLine)) return [];
    const markers = rows.flatMap((row, index) => {
        const match = row.text.match(/^(\([a-z]\))/i);
        return match && row.items[0].x < width * .2 && (!heading || row.y > heading.y) ? [{ row, index, label: match[1] }] : [];
    });
    if (!markers.length || (!heading && markers[0].label.charCodeAt(1) !== previous.lastLabel.charCodeAt(1) + 1)) return [];
    const candidates = [];
    for (const [i, marker] of markers.entries()) {
        const upcoming = markers[i+1]?.row.y ?? height - 42;
        const nearby = rows.filter(row => row.y >= marker.row.y - 25 && row.y < Math.min(upcoming - 25, marker.row.y + 36));
        const content = nearby.map(row => row.text).join(' ');
        const representation = numberLine && /^(?:\d+\.\s*)?write the following inequalities represented/i.test(heading?.text);
        if (numberLine ? !(representation ? /\.{3,}/.test(content) : /[<>≤≥]/.test(content)) || !/\bx\b/i.test(content)
            : !/=/.test(content) || !/[a-z]/i.test(content.replace(marker.label, ''))) continue;
        if (nearby.some(row => /^\s*(?:Ans(?:wer)?\s*:|\.{3,}|_{3,})/i.test(row.text))) continue;
        const glyphs = nearby.flatMap(row => row.items.map(item => ({...item, y:row.y})));
        const left = Math.max(0, Math.min(...glyphs.map(item=>item.x))-8);
        const right = Math.min(width, Math.max(...glyphs.map(item=>item.x+item.width))+8);
        const top = Math.max(0, Math.min(...glyphs.map(item=>item.y-item.height))-6);
        const bottom = Math.min(upcoming-25, Math.max(...glyphs.map(item=>item.y))+8);
        if (bottom <= top || right <= left) continue;
        const prompt = heading?.text.replace(/^(?:Question\s+\d+\.?|\d+\.)\s*/i,'') || previous.prompt;
        candidates.push({label:marker.label,instructions:prompt,text:'Answer the attached question.',crop:{x:left,y:top,width:right-left,height:bottom-top}});
    }
    if (candidates.length) context.labelledMath = {prompt:candidates[0].instructions,lastLabel:markers.at(-1).label};
    return candidates;
}

export function recoverMathWorksheet(items, width, height, topic, context = {}) {
    const rows = textLines(items, height).filter(row => row.y > 54 && row.y < height - 42)
        .map(row => ({ ...row, text: joinPdfText(row.items).normalize('NFKC').split(inlineAnswer, 1)[0].trim() }));
    if (/\bsurds\b/i.test(topic)) {
        const surds = recoverSurdExpressions(rows, width, context);
        if (surds.length) return surds;
    }
    if (/standard form/i.test(topic)) {
        const standardForm = recoverStandardForm(rows, context);
        if (standardForm.length) return standardForm;
    }
    if (/binomial theorem/i.test(topic)) {
        const binomials = recoverBinomialWorksheet(rows, context);
        if (binomials.length) return binomials;
    }
    if (/\b(?:equations|indices)\b/i.test(topic)) {
        const columns = recoverTwoColumnMath(rows, width);
        if (columns.length) return columns;
    }
    if (/quadratic curve sketching|nature of roots|long division|cubic equations/i.test(topic)) {
        const prompts = recoverStandaloneMathPrompts(rows, width, height, topic);
        if (prompts.length) return prompts;
    }
    const blocks = [];
    for (const [index, row] of rows.entries()) {
        const heading = row.text.match(numbered);
        if (heading && row.items[0].x < width * .30) blocks.push({ index, row, label: heading[1] || heading[2], prompt: row.text.slice(heading[0].length).trim() });
    }

    const algebra = recoverLabeledAlgebra(rows, width, topic);
    if (algebra.length) return algebra;
    if (/subject of formula/i.test(topic)) {
        const formulas = recoverStandaloneMathPrompts(rows, width, height, topic);
        if (formulas.length) return formulas;
    }
    const shortPractice = recoverShortPractice(rows, width, topic);
    if (shortPractice.length) return shortPractice;

    const candidates = [];
    let instructions = '';
    for (const row of rows) {
        if (excludedHeading.test(row.text) || /^important notes?\b/i.test(row.text)) instructions = '';
        if (arithmeticInstruction.test(row.text) && !row.text.includes('=')) {
            instructions = row.text.replace(numbered, '').trim();
        }
        const markers = row.items.flatMap((item, index) => {
            if (item.x >= width * .78 || (index > 0 && !row.items[index - 1].text.trim().endsWith('='))) return [];
            const split = item.text.trim() === '(' && row.items[index + 2]?.text.trim() === ')';
            const prefix = split ? row.items.slice(index, index + 3).map(part => part.text.trim()).join('') : item.text.trim();
            const label = prefix.match(labelAtStart)?.[1];
            return label ? [{ index, start: index + (split ? 3 : 0), label }] : [];
        });
        for (const [n, marker] of markers.entries()) {
            const body = joinPdfText(row.items.slice(marker.start, markers[n + 1]?.index)).replace(labelAtStart, '').trim();
            if (!/^[\d\s()+−–×÷*\-a-z.]+\s*=$/i.test(body) || !/[+−–×÷*\-]/.test(body) || /[a-z]{3}/i.test(body)) continue;
            const numericLabel = /^\(\d/.test(marker.label);
            if (!numericLabel && !instructions) continue;
            candidates.push({ label: marker.label, instructions: instructions || 'Evaluate the following:', text: body });
        }
    }
    if (candidates.length >= 2) return candidates;

    return blocks.flatMap((block, index) => {
        const nextBlock = blocks[index + 1]?.row.y ?? height - 42;
        const excluded = rows.slice(block.index + 1).find(row => row.y < nextBlock && excludedHeading.test(row.text));
        const following = excluded?.y ?? nextBlock;
        const body = rows.slice(block.index + 1).filter(row => row.y < following
            && !/^website\b/i.test(row.text));
        const crop = () => {
            const bottom = Math.min(following - 4, (body.at(-1)?.y || block.row.y) + 12);
            return { x: 20, y: block.row.y - 14, width: width - 40, height: bottom - block.row.y + 14 };
        };
        if (/simultaneous equations/i.test(block.prompt)) {
            const equations = body.map(row => row.text).filter(line =>
                /^[\d\s()+−–×÷*\-a-z.]+\s*=\s*[\d\s()+−–\-a-z.]+$/i.test(line));
            if (equations.length === 2) {
                return [{ label: block.label, instructions: block.prompt, text: equations.join('\n') }];
            }
        }
        if (/statistics/i.test(topic) && [block.prompt, ...body.map(row => row.text)].some(text => /\b(table|distribution)\b/i.test(text))
            && body.some(row => /\bfrequency\b/i.test(row.text))
            && body.some(row => /^\([a-z]\)\s*(?:state|find|calculate|estimate|determine)/i.test(row.text))
            && ![block.prompt, ...body.map(row => row.text)].some(text => /\b(histogram|diagram|graph)\b/i.test(text))
            && ![block.row, ...body].some(row => inlineAnswer.test(joinPdfText(row.items).normalize('NFKC')))) {
            return [{ label: block.label, instructions: '', text: 'Use the attached table to answer the question.',
                crop: crop() }];
        }
        if (/completing the squares?/i.test(topic) && !block.prompt
            && body.some(row => /^write\s+y\s*=.*\bin the form\s+y\s*=/i.test(row.text))
            && !body.some(row => inlineAnswer.test(joinPdfText(row.items).normalize('NFKC')))) {
            return [{ label: block.label, instructions: '', text: 'Rewrite the quadratic in the form shown.',
                crop: crop() }];
        }
        return [];
    });
}

function recoverTwoColumnMath(rows, width) {
    if (rows.some(row => /\b(?:examples?|solutions?|answers?)\b/i.test(row.text))) return [];
    const heading = rows.find(row => /^(?:solve the following equations|simplify and evaluate where possible)\s*[.:]?$/i.test(row.text));
    if (!heading) return [];
    const equation = /^solve/i.test(heading.text);
    const candidates = [];
    for (const row of rows) {
        if (row.y <= heading.y) continue;
        const labels = row.items.flatMap((item, index) => {
            const text = item.text.normalize('NFKC').trim();
            if (index && item.x-row.items[index-1].x-row.items[index-1].width < width*.12) return [];
            const label = text.match(/^\d{1,2}[.)]$/)?.[0] || (/^\d{1,2}$/.test(text) && /^[.)]$/.test(row.items[index+1]?.text.trim() || '') ? text+row.items[index+1].text.trim() : null);
            return label ? [{label,x:item.x,index}] : [];
        });
        if (labels.length !== 2) continue;
        for (const [i, marker] of labels.entries()) {
            const boundary = labels[i+1]?.x ?? width;
            const glyphs = rows.filter(other => Math.abs(other.y-row.y) <= 18)
                .flatMap(other => other.items.filter(item=>item.x>=marker.x-2 && item.x+item.width<=boundary-12).map(item=>({...item,y:other.y})));
            const expression = glyphs.map(item=>item.text).join('');
            if (equation ? !expression.includes('=') : !glyphs.some(item=>item.y<row.y-2)) continue;
            if (/[a-z]{3,}|\.{3,}/i.test(expression)) continue;
            const left = Math.max(0,Math.min(...glyphs.map(item=>item.x))-5), top = Math.min(...glyphs.map(item=>item.y-item.height))-4;
            const right = Math.min(boundary-3,Math.max(...glyphs.map(item=>item.x+item.width))+5), bottom = Math.max(...glyphs.map(item=>item.y))+5;
            if (right<=left || bottom<=top) continue;
            candidates.push({label:marker.label,instructions:heading.text,text:'Answer the attached question.',crop:{x:left,y:top,width:right-left,height:bottom-top}});
        }
    }
    return candidates;
}

function recoverBinomialWorksheet(rows, context) {
    const previous = context.binomial;
    delete context.binomial;
    if (rows.some(row => /\b(?:examples?|solutions?|answers?)\b/i.test(row.text))) return [];
    const heading = rows.find(row => /^(?:expand each of the followings?|find the first \d+ terms,? in ascending powers of [a-z],? in the following expansions)\s*:/i.test(row.text));
    if (!heading && !previous) return [];
    const candidates = [];
    for (const [index, row] of rows.entries()) {
        const match = row.text.replace(/\s+/g, '').match(/^(\([a-z]\))(\(1[+−–-][\da-z]+\))$/i);
        const raised = rows[index-1];
        if (!match || !raised || row.y - raised.y < 2 || row.y - raised.y > 9 || !/^\d{1,2}$/.test(raised.text)) continue;
        if (heading && row.y <= heading.y) continue;
        const end = Math.max(...row.items.map(item => item.x + item.width));
        if (Math.abs(raised.items[0].x - end) > 10) continue;
        if (!heading && candidates.length === 0 && match[1] <= previous.lastLabel) return [];
        candidates.push({ label: match[1], instructions: heading?.text || previous.prompt, text: `${match[2]}^${raised.text}` });
    }
    if (candidates.length) context.binomial = { prompt: candidates[0].instructions, lastLabel: candidates.at(-1).label };
    return candidates;
}

function recoverStandaloneMathPrompts(rows, width, height, topic) {
    if (rows.some(row => /\b(?:examples?|solutions?|answers?)\b/i.test(row.text))) return [];
    const markers = rows.flatMap((row, index) => {
        const match = row.text.match(/^Question\s+(\d{1,2})\s*\.?$/i)
            || row.text.match(/^(\d{1,2})\.?\s+(?:find|determine|the line|given|solve|factorise|the remainder|the expressions)/i);
        return match && row.items[0].x < width * .2 ? [{row, index, label: match[1]}] : [];
    });
    const candidates = [];
    for (const [i, marker] of markers.entries()) {
        const previous = rows[marker.index - 1];
        const start = previous && marker.row.y - previous.y < 13 && /^[\d\s\x00-\x1f]+$/.test(previous.text) ? marker.index - 1 : marker.index;
        const end = markers[i+1] ? markers[i+1].row.y - 18 : height - 42;
        const block = rows.slice(start).filter(row => row.y < end);
        const text = block.map(row => row.text).join(' ');
        const prompt = /quadratic curve sketching/i.test(topic) ? /draw the graph of/i
            : /nature of roots/i.test(topic) ? /\b(?:find|determine)\b.{0,160}\b(?:values?|value|set of values)\b/i
            : /long division/i.test(topic) ? /find the remainder when.+divided by/i
            : /subject of formula/i.test(topic) ? /make\s+["'“‘]?[a-z]["'”’]?\s+the subject of (?:the )?formula/i
            : /\b(?:solve|factorise)\b/i;
        if (!prompt.test(text) || !/\bx\b|\d+x/i.test(text)) continue;
        const glyphs = block.flatMap(row => row.items.map(item => ({ ...item, y: row.y })));
        const left = Math.max(0, Math.min(...glyphs.map(item => item.x)) - 6);
        const right = Math.min(width, Math.max(...glyphs.map(item => item.x + item.width)) + 6);
        const top = Math.max(0, Math.min(...glyphs.map(item => item.y - item.height)) - 4);
        const bottom = Math.min(end, block.at(-1).y + 6);
        if (bottom <= top || right <= left || bottom - top > height * .65) continue;
        candidates.push({label: marker.label, instructions: '', text: 'Answer the attached question.',
            crop: {x: left, y: top, width: right - left, height: bottom - top}});
    }
    return candidates;
}

function recoverSurdExpressions(rows, width, context) {
    const previous = context.surdsLastLabel;
    delete context.surdsLastLabel;
    if (rows.some(row => /\b(?:examples?|solutions?|revision)\b/i.test(row.text))) return [];
    const heading = rows.find(row => /^Simplify\s*:\s*$/i.test(row.text));
    const markers = rows.flatMap(row => {
        const label = row.text.match(/^(\d{1,2})\.(?:\s|$)/);
        return label && row.items[0].x < width * .2 ? [{ row, label: label[1] }] : [];
    });
    if (markers.length < 2 || !markers.every((marker, i) => !i || Number(marker.label) === Number(markers[i-1].label) + 1)) return [];
    if (!heading && (!previous || Number(markers[0].label) !== previous + 1)) return [];
    if (heading && markers.some(marker => marker.row.y <= heading.y)) return [];
    const candidates = [];
    for (const {row, label} of markers) {
        const nearby = rows.filter(other => Math.abs(other.y - row.y) <= 20);
        const glyphs = nearby.flatMap(other => other.items.map(item => ({ ...item, y: other.y })));
        const answer = glyphs.find(item => /\[\s*ans(?:wer)?\s*:/i.test(item.text) && item.x > width * .6);
        if (!answer) continue;
        const expression = glyphs.filter(item => item.x + item.width < answer.x - 8);
        if (!expression.some(item => item.text.includes('√')) || expression.some(item => /[a-z]{3,}/i.test(item.text))) continue;
        const left = Math.max(0, Math.min(...expression.map(item => item.x)) - 5);
        const right = Math.max(...expression.map(item => item.x + item.width)) + 5;
        const top = Math.min(...expression.map(item => item.y - item.height)) - 4;
        const bottom = Math.max(...expression.map(item => item.y)) + 5;
        if (right >= answer.x || top < 0 || right - left > width * .6) continue;
        candidates.push({ label, instructions: 'Simplify:', text: 'Simplify the expression shown.',
            crop: { x: left, y: top, width: right - left, height: bottom - top } });
    }
    if (candidates.length) context.surdsLastLabel = Number(markers.at(-1).label);
    return candidates;
}

function recoverStandardForm(rows, context) {
    const previous = context.standardForm;
    delete context.standardForm;
    if (rows.some(row => /\b(?:example|solution|answers?)\b/i.test(row.text) && !/give answers in standard form/i.test(row.text))) return [];
    const instructions = rows.find(row => /evaluate the following using standard form/i.test(row.text));
    const working = rows.find(row => /^\(Do NOT use a calculator and SHOW ALL workings\)$/i.test(row.text));
    if (!instructions && !previous) return [];
    const prompt = instructions ? [instructions.text.replace(numbered, ''), working?.text].filter(Boolean).join(' ') : previous.prompt;
    const candidates = [];
    for (const [index, row] of rows.entries()) {
        const body = row.text.replace(/\s+/g, '');
        const match = body.match(/^(\([a-z]\))\(?[1-9](?:\.\d+)?×10\)?[×÷+−–-]\(?[1-9](?:\.\d+)?×10\)?$/u);
        const raised = rows[index - 1];
        if (!match || !raised || row.y - raised.y < 2 || row.y - raised.y > 9) continue;
        if (instructions && row.y <= instructions.y) continue;
        const expression = body.slice(match[1].length);
        let depth = 0;
        for (const char of expression) {
            if (char === '(') depth++;
            if (char === ')' && --depth < 0) break;
        }
        if (depth !== 0) continue;
        // Raised glyphs must form exactly two signed powers, separately positioned over the two bases.
        const powers = [];
        for (const glyph of raised.items) {
            const previous = powers.at(-1);
            if (!previous || glyph.x - previous.end > 8) powers.push({ text: glyph.text, x: glyph.x, end: glyph.x + glyph.width });
            else { previous.text += glyph.text; previous.end = glyph.x + glyph.width; }
        }
        const bases = row.items.flatMap(glyph => [...glyph.text.normalize('NFKC').matchAll(/10/g)].map(base =>
            glyph.x + glyph.width * (base.index + 2) / glyph.text.length));
        if (powers.length !== 2 || bases.length !== 2 || powers.some((power, i) => Math.abs(power.x - bases[i]) > 10)) continue;
        const exponents = powers.map(power => power.text.normalize('NFKC').replace(/[−–]/g, '-').replace(/\s/g, ''));
        if (!exponents.every(power => /^-?\d{1,2}$/.test(power))) continue;
        let powerIndex = 0;
        const children = [...expression.matchAll(/\d+(?:\.\d+)?|[()×÷+−–-]/g)].map(([token]) => {
            if (token === '10') return { type: 'power', base: { type: 'number', value: '10' }, exponent: { type: 'number', value: exponents[powerIndex++] } };
            if (/^\d/.test(token)) return { type: 'number', value: token };
            return { type: 'operator', value: token.replace(/[−–]/g, '-') };
        });
        if (powerIndex !== 2) continue;
        candidates.push({ label: match[1], instructions: prompt, math: { type: 'expression', children } });
    }
    // A heading-free continuation must contain multiple consecutive labelled exercises.
    if (!instructions && (candidates.length < 2 || candidates[0].label <= previous.lastLabel
        || !candidates.every((q, i) => !i || q.label.charCodeAt(1) === candidates[i-1].label.charCodeAt(1) + 1))) return [];
    if (candidates.length) context.standardForm = { prompt, lastLabel: candidates.at(-1).label };
    return candidates;
}

function columnLabels(row, width) {
    return row.items.flatMap((item, index, items) => {
        if (index && item.x - (items[index - 1].x + items[index - 1].width) < width * .12) return [];
        const split = item.text.trim() === '(' && items[index + 2]?.text.trim() === ')';
        const start = split ? items.slice(index, index + 3).map(part => part.text.trim()).join('') : item.text.normalize('NFKC').trim();
        const label = start.match(/^(?:\d{1,2}[.)]|\([a-z]\))(?=\s|$)/i)?.[0];
        return label ? [{ index, label, x: item.x, split }] : [];
    });
}

function recoverShortPractice(rows, width, topic) {
    if (/quadratic formula/i.test(topic)) {
        return rows.flatMap((row, index) => {
            const first = row.text.match(/^(\d{1,2})\.\s+Solve the equation\s+/i);
            const last = row.text.match(/,\s+giving your answers? correct to (\d+) decimal places\.$/i);
            if (!first || !last) return [];
            const parts = joinPdfText(row.items).normalize('NFKC').slice(first[0].length, -last[0].length);
            const exponent = rows[index - 1];
            if (!/^[\d x()+−–=-]+$/.test(parts)) return [];
            const bases = row.items.filter(item => /x/.test(item.text));
            const inline = /^\s*\d*\s*x\s*2\s*[+−–=-]/.test(parts);
            const digits = inline ? row.items.filter(item => item.text.trim() === '2')
                : exponent && row.y - exponent.y < 9 && exponent.text === '2' ? exponent.items : [];
            const hasExponent = digits.some(digit => bases.some(base => {
                const right = base.x + base.width * (base.text.indexOf('x') + 1) / base.text.length;
                return Math.abs(digit.x - right) < 5 && digit.height < base.height * .9;
            }));
            if (!hasExponent || !/^\s*\d*\s*x\s*(?:2\s*)?[+−–=-]/.test(parts)) return [];
            const text = parts.trim().replace(inline ? /x\s*2/ : /x/, 'x²');
            return [{ label: first[1], instructions: `Solve the equation, giving your answers correct to ${last[1]} decimal places.`, text }];
        });
    }
    const percent = /percentage/i.test(topic);
    const gradient = /coordinate\s*s?\s+geometry/i.test(topic);
    if (!percent && !gradient) return [];
    const heading = rows.findIndex(row => percent
        ? /^Express each of the following percentages as a fraction in its simplest form\s*:/i.test(row.text)
        : /Find the gradient of the line joining each of the following pairs of points\./i.test(row.text));
    if (heading < 0 || !rows.slice(0, heading).some(row => /^exc?ercise\s+\d+/i.test(row.text))) return [];
    const direction = 'State whether the line is inclined upwards, inclined downwards, horizontal or vertical.';
    if (gradient && !/^State,? whether the line is inclined upwards, inclined downwards, horizontal or vertical\.$/i.test(rows[heading + 1]?.text)) return [];
    return rows.slice(heading + 1).flatMap(row => {
        const labels = columnLabels(row, width);
        return labels.flatMap(({ index, label, split }, column) => {
            if (!label.startsWith('(')) return [];
            const cells = row.items.slice(index + (split ? 3 : 0), labels[column + 1]?.index);
            const body = joinPdfText(cells).normalize('NFKC').slice(split ? 0 : label.length).trim();
            if (percent) return /^\d+(?:\.\d+)?\s*%$/.test(body)
                ? [{ label, instructions: 'Express the percentage as a fraction in its simplest form.', text: body.replace(/\s+%/, '%') }] : [];
            const points = body.match(/^([A-Z])\s*\(\s*([−–-]?\d+)\s*,\s*([−–-]?\d+)\s*\) and ([A-Z])\s*\(\s*([−–-]?\d+)\s*,\s*([−–-]?\d+)\s*\)$/);
            if (!points) return [];
            const [, a, ax, ay, b, bx, by] = points;
            const text = `${a} (${ax}, ${ay}) and ${b} (${bx}, ${by})`.replace(/[–−]/g, '-');
            return [{ label, instructions: `Find the gradient of the line joining the two points. ${direction}`, text }];
        });
    });
}

function recoverLabeledAlgebra(rows, width, topic) {
    if (/subject of formula/i.test(topic)) {
        return rows.flatMap((row, index) => {
            const label = rows[index - 1]?.text.match(/^Question\s+(\d{1,3})\s*[.:]?$/i);
            const problem = row.text.match(/^Make\s+["'“‘]?([a-z])["'”’]?\s+the subject of (?:the )?formula,?\s+given that\s+([a-z\d ()+×÷=−–-]+)\.$/i);
            if (!label || !problem || (problem[2].match(/=/g) || []).length !== 1) return [];
            // Raised and lowered glyphs belong to the expression and cannot be flattened here.
            if (rows.some(other => other !== row && Math.abs(other.y - row.y) < 10)) return [];
            return [{ label: label[1], instructions: `Make ${problem[1]} the subject of the formula.`, text: problem[2].trim() }];
        });
    }
    if (!/factorisation|difference of perfect squares|inequalit|binomial/i.test(topic)) return [];
    const heading = rows.find(row => /^(?:Question\s+\d+\s+)?(?:Factorise|Expand and simplify) the followings?\s*:/i.test(row.text)
        || /^Exercise\s+\d+\s*$/i.test(row.text));
    if (!heading) return [];
    const inequalities = /inequalit/i.test(topic);
    const expansion = /^Question\s+\d+\s+Expand/i.test(heading.text);
    if (!inequalities && !expansion && !/factorisation|difference of perfect squares/i.test(topic)) return [];
    const instructions = inequalities ? 'Solve the inequality.' : expansion ? 'Expand and simplify.' : 'Factorise.';
    const candidates = [];
    for (const [index, row] of rows.entries()) {
        if (row.y <= heading.y) continue;
        if (excludedHeading.test(row.text) || /^revision exercise/i.test(row.text)) break;
        const labels = columnLabels(row, width);
        for (const [column, { index: start, label, x, split }] of labels.entries()) {
            const next = labels[column + 1];
            const body = row.items.slice(start + (split ? 3 : 0), next?.index);
            const raised = rows[index - 1];
            const powers = raised && row.y - raised.y < 9 && raised.y > heading.y
                ? raised.items.filter(glyph => glyph.x > x && glyph.x < (next?.x ?? width) && /^\d$/.test(glyph.text.trim())) : [];
            if (inequalities) {
                const expression = joinPdfText(body).normalize('NFKC').slice(split ? 0 : label.length).trim();
                if (!powers.length && /^[\d a-z()+−–-]+[<>≤≥][\d a-z()+−–-]+$/i.test(expression) && /[a-z]/i.test(expression)) {
                    candidates.push({ label, instructions, text: expression });
                }
                continue;
            }
            try {
                const math = transcribeMath([...body.map(glyph => ({ ...glyph, y: row.y })),
                    ...powers.map(glyph => ({ ...glyph, y: raised.y }))], split ? null : label);
                if (math.children.some(node => node.type === 'variable' || node.base?.type === 'variable')
                    && math.children.some(node => node.type === 'power' || node.value === '(')
                    && !math.children.some(node => node.value === '=')) candidates.push({ label, instructions, math });
            } catch {
                // Ambiguous expressions remain in extraction review.
            }
        }
    }
    return candidates;
}
