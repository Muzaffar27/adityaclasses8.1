const key = (symbol, name, value = symbol, label = '') => ({ symbol, name, value, label });
const operation = (symbol, label, value = symbol) => key(symbol, label + ': ' + symbol, value, label);
const variable = letter => key(letter, 'Variable: ' + letter);
const theta = key('θ', 'Theta', '\\theta');
const digits = [...'7894561230'].map(digit => key(digit, digit));
export const mathsKeys = [
    operation('+', 'Add'), operation('−', 'Subtract'), operation('×', 'Multiply'),
    operation('÷', 'Divide'), operation('=', 'Equals'), operation('%', 'Percent'),
    operation('/', 'Fraction'), key('mixed', 'Mixed number', 'mixed', 'Mixed number'), key('^', 'Power: x superscript', '^', 'Power'), operation('√', 'Root', '√('),
    key('( )', 'Round brackets', 'round'), key('[ ]', 'Square brackets', 'square'), key('{ }', 'Braces', 'braces'),
];
export const quickMathsKeys = mathsKeys.filter(item => ['+', '×', '÷', '=', '/', 'mixed'].includes(item.value));
const variables = [
    ...[...'xyabc'].map(variable), theta, key('α', 'Alpha', '\\alpha'),
    key('π', 'Pi: π'), variable('e'), key('°', 'Degrees: °'), variable('n'), key('ABC', 'More letters', 'letters'),
];
const trig = [
    key('sin', 'Sine'), key('cos', 'Cosine'), key('tan', 'Tangent'), key('cot', 'Cotangent'), key('sec', 'Secant'),
    key('sin⁻¹', 'Inverse sine'), key('cos⁻¹', 'Inverse cosine'), key('tan⁻¹', 'Inverse tangent'), key('cosec', 'Cosecant'), theta,
];
const more = [
    key('ln', 'Natural logarithm'), key('lg', 'Common logarithm'), key('logₐ b', 'Logarithm with base', 'log'),
    key('eˣ', 'Exponential'), key('∫', 'Integral'), key('dy/dx', 'Derivative'), key('nCr', 'Combination'), key('nPr', 'Permutation'),
];
export const keyGroups = {
    '123': [...digits, key('.', 'Decimal point'), key('−', 'Minus')],
    Maths: mathsKeys, Vars: variables, Trig: trig, More: more,
    ABC: [...[...'abcdefghijklmnopqrstuvwxyz'].map(variable), key(',', 'Comma'),
        ...[...'()[]{}'].map(char => key(char, 'Insert ' + char, char === '{' || char === '}' ? '\\' + char : char))],
};

// MathLive replaces #0 with the selection (or a slot), and #? with a fresh slot.
export const templates = {
    mixed: '#?\\frac{#?}{#?}',
    round: '\\left(#0\\right)', square: '\\left[#0\\right]', braces: '\\left\\{#0\\right\\}',
    sin: '\\sin\\left(#0\\right)', cos: '\\cos\\left(#0\\right)', tan: '\\tan\\left(#0\\right)',
    cot: '\\cot\\left(#0\\right)', sec: '\\sec\\left(#0\\right)', cosec: '\\operatorname{cosec}\\left(#0\\right)',
    'sin⁻¹': '\\sin^{-1}\\left(#0\\right)', 'cos⁻¹': '\\cos^{-1}\\left(#0\\right)', 'tan⁻¹': '\\tan^{-1}\\left(#0\\right)',
    ln: '\\ln\\left(#0\\right)', lg: '\\lg\\left(#0\\right)', log: '\\log_{#?}\\left(#0\\right)',
    'eˣ': 'e^{#0}', '∫': '\\int #0\\,\\mathrm{d}x', 'dy/dx': '\\frac{\\mathrm{d}y}{\\mathrm{d}x}',
    nCr: '{}^{#0}\\mathrm{C}_{#?}', nPr: '{}^{#0}\\mathrm{P}_{#?}',
};

export function completeFinalAnswer(value = '') {
    if (value.startsWith('G1|')) {
        const parts = value.split('|');
        return parts.length >= 3 && parts[1].split(';').some(stroke => /^c(?:[0-9a-z]{4}){2,180}$/.test(stroke));
    }
    const compact = value.trim().replace(/^\\\((.*)\\\)$/s, '$1')
        .replace(/\\(?:left|right|[ ;,!])|\s/g, '');
    return !!compact && !/\\placeholder\b|\(\)|\[\]|\\\{\\\}|\\(?:frac|dfrac|tfrac|sqrt)\{\}|\\(?:frac|dfrac|tfrac)(?:\{[^{}]+\}|\d)\{\}|[_^]\{\}|^\{\}$/.test(compact);
}

export function editMathsEntry(value, start, end, key, maximum = 1000) {
    start = Math.max(0, Math.min(value.length, start ?? value.length));
    end = Math.max(start, Math.min(value.length, end ?? start));
    if (key === 'backspace' && start === end && start > 0) start -= [...value.slice(0, start)].at(-1).length;
    const insertion = key === 'backspace' ? '' : key;
    const next = value.slice(0, start) + insertion + value.slice(end);
    return next.length <= maximum ? { value: next, caret: start + insertion.length } : { value, caret: end, limitReached: true };
}
