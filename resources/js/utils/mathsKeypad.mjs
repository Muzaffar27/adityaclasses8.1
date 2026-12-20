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

// Use public prompt content only. A question may admit other methods, so the full keypad remains available.
export function suggestedKeyGroups(question) {
    if (!question) return null;
    const text = `${question.instructions ?? ''} ${question.text ?? ''}`;
    const math = JSON.stringify(question.math ?? {});
    const has = pattern => pattern.test(text);
    const fractions = /"type":"fraction"/.test(math) || has(/\bfractions?\b|\bmixed numbers?\b|\d\s*\/\s*\d/i);
    const algebra = /"type":"variable"/.test(math) || has(/\b(solve|algebra|equations?|factoris\w*|factoriz\w*|expand|expressions?|inequalit\w*|formulae?|variables?|function\w*|quadratic\w*|polynomial\w*)\b|\b[a-z]\s*[=+−-]/i);
    const geometry = has(/\b(angles?|triangles?|circles?|radius|diameter|circumference|area|volume|pythagoras|bearing\w*)\b|[°π]/i);
    const trig = has(/\b(trigonometry|trigonometric|sine|cosine|tangent|sin|cos|tan|hypotenuse|opposite|adjacent|bearing\w*)\b/i);
    const powers = /"type":"power"/.test(math) || algebra || geometry || has(/\b(powers?|indices|exponents?|squares?|cubes?|standard form|scientific notation|growth)\b|[²³^]/i);
    const roots = /"type":"root"/.test(math) || geometry || algebra || has(/\b(roots?|surds?|square root)\b|√/i);
    const percent = has(/\b(percent\w*|discount\w*|interest|profit|loss|rate of change)\b|%/i);
    const logarithms = has(/\b(log\w*|exponential\w*)\b/i);
    const calculus = has(/\b(differentiat\w*|derivative\w*|integrat\w*|gradient function|calculus)\b|dy\s*\/\s*dx|∫/i);
    const counting = has(/\b(probabilit\w*|combinations?|permutations?|binomial|arrangements?)\b/i);
    const letters = has(/\b(explain|describe|name|state|identify|justify|write|give a reason)\b/i);
    if (!question.math && !has(/\d|\b(calculate|evaluate|compute|simplify)\b/i)
        && !fractions && !algebra && !geometry && !trig && !powers && !roots && !percent && !logarithms && !calculus && !counting && !letters) return null;

    const common = ['+', '−', '×', '÷', '=', '/', 'round'];
    const maths = mathsKeys.filter(item => common.includes(item.value)
        || (fractions && item.value === 'mixed') || (powers && item.value === '^')
        || (roots && item.value === '√(') || (percent && item.value === '%'));
    const groups = { '123': keyGroups['123'], Maths: maths };
    if (algebra || geometry || trig || logarithms || calculus || counting || letters) {
        groups.Vars = variables.filter(item => ['x', 'y', 'a', 'b', 'c', 'n', 'letters'].includes(item.value)
            || ((geometry || trig) && ['\\theta', '\\alpha', 'π', '°'].includes(item.value))
            || (logarithms && item.value === 'e'));
        groups.ABC = keyGroups.ABC;
    }
    if (trig) groups.Trig = keyGroups.Trig;
    if (logarithms || calculus || counting) {
        groups.More = more.filter(item => (logarithms && ['ln', 'lg', 'log', 'eˣ'].includes(item.value))
            || (calculus && ['∫', 'dy/dx'].includes(item.value)) || (counting && ['nCr', 'nPr'].includes(item.value)));
    }
    return groups;
}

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
