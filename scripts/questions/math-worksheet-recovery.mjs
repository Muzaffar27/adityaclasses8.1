import { joinPdfText, textLines } from './pdf-question-core.mjs';
import { transcribeMath } from './structured-maths.mjs';

const arithmeticInstruction = /\b(simplify|expand|evaluate|calculate|work out)\b/i;
const excludedHeading = /^(?:worked\s+)?(?:examples?|solutions?|answers?)\b/i;
const inlineAnswer = /\s*\[?\s*\bans(?:wer)?\s*:/i;
const numbered = /^(?:Question\s+(\d{1,3})\b[.:]?|(\d{1,3})[.)](?=\s|$))/i;
const labelAtStart = /^(\(\d{1,3}\)|\([a-z]{1,3}\)|[a-z]\))\s*/i;

export function recoverMathWorksheet(items, width, height, topic) {
    const rows = textLines(items, height).filter(row => row.y > 54 && row.y < height - 42)
        .map(row => ({ ...row, text: joinPdfText(row.items).normalize('NFKC').split(inlineAnswer, 1)[0].trim() }));
    const blocks = [];
    for (const [index, row] of rows.entries()) {
        const heading = row.text.match(numbered);
        if (heading && row.items[0].x < width * .30) blocks.push({ index, row, label: heading[1] || heading[2], prompt: row.text.slice(heading[0].length).trim() });
    }

    const algebra = recoverLabeledAlgebra(rows, width, topic);
    if (algebra.length) return algebra;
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
