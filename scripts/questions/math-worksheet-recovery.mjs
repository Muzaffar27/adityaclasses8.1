import { joinPdfText, textLines } from './pdf-question-core.mjs';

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
