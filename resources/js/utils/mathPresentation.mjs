const escape = value => String(value).replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);
const tag = (name, content) => `<${name}>${content}</${name}>`;
const row = (...parts) => tag('mrow', parts.join(''));
const operator = value => tag('mo', escape(value.replace(/[-–]/g, '−')));
const number = value => tag('mn', escape(value));
const identifier = value => `<mi mathvariant="normal">${escape(value)}</mi>`;
const variable = value => tag('mi', escape(value));
const fraction = (top, bottom) => tag('mfrac', top + bottom);
const power = (base, exponent) => tag('msup', base + exponent);
const math = markup => `<span class="inline-math"><math xmlns="http://www.w3.org/1998/Math/MathML">${markup}</math></span>`;

const superscripts = '⁰¹²³⁴⁵⁶⁷⁸⁹⁻';
const normalDigits = '0123456789−';
const words = new Set(['sin', 'cos', 'tan', 'Var', 'dy', 'dx', 'ar', 'opposite', 'hypotenuse', 'adjacent']);
const tokenPattern = /\d+(?:\.\d+)?|[A-Za-z]+|[πθ]|[⁰¹²³⁴⁵⁶⁷⁸⁹⁻]+|[+−–\-×÷=<>≤≥^/!√(),]|\s+|./gu;
const numeric = token => /^\d+(?:\.\d+)?$/.test(token ?? '');
const letters = token => /^(?:[A-Za-z]+|[πθ])$/.test(token ?? '');
const superscript = token => !!token && [...token].every(char => superscripts.includes(char));
const isMathToken = token => /^\s+$/.test(token) || numeric(token) || superscript(token)
    || (letters(token) && (token.length === 1 || words.has(token))) || /^[+−–\-×÷=<>≤≥^/!√(),]$/.test(token);

// Parse only small mathematical runs embedded in prose. Slash binds more tightly than
// explicit multiplication/division, so a/b ÷ c/d retains its two separate fractions.
function parseExpression(source) {
    const tokens = [...source.matchAll(tokenPattern)].map(match => match[0]).filter(token => !/^\s+$/.test(token))
        .flatMap(token => token === 'ar' ? ['a', 'r'] : [token]);
    let position = 0;
    const peek = () => tokens[position];
    const take = () => tokens[position++];
    const expect = token => { if (take() !== token) throw new Error('Incomplete expression'); };
    const plain = html => ({ html, inner: html });
    const startsAtom = token => numeric(token) || letters(token) || token === '(' || token === '√';

    function primary() {
        const token = take();
        if (numeric(token)) return plain(number(token));
        if (token === '(') {
            const inner = relation();
            expect(')');
            return { html: row(operator('('), inner.html, operator(')')), inner: inner.html };
        }
        if (token === '√') return plain(tag('msqrt', primary().inner));
        if (letters(token)) {
            if (token === 'dy' || token === 'dx') return plain(row(variable('d'), variable(token[1])));
            if (token.length === 1) return plain(variable(token));
            if (['sin', 'cos', 'tan', 'Var'].includes(token)) return plain(identifier(token));
            if (['opposite', 'hypotenuse', 'adjacent'].includes(token)) return plain(tag('mtext', escape(token)));
        }
        throw new Error('Unsupported mathematical token');
    }

    function postfix() {
        let value = primary();
        if (peek() === '^') {
            take();
            const exponent = signedAtom();
            value = plain(power(value.html, exponent.inner));
        } else if (superscript(peek())) {
            const exponent = [...take()].map(char => normalDigits[superscripts.indexOf(char)]).join('');
            value = plain(power(value.html, exponent.startsWith('−') ? row(operator('−'), number(exponent.slice(1))) : number(exponent)));
        }
        if (peek() === '!') { take(); value = plain(row(value.html, operator('!'))); }
        return value;
    }

    function signedAtom() {
        if (['+', '-', '−', '–'].includes(peek())) return plain(row(operator(take()), signedAtom().html));
        return postfix();
    }

    function implicitProduct() {
        let value = signedAtom();
        while (startsAtom(peek())) value = plain(row(value.html, signedAtom().html));
        return value;
    }

    function quotient() {
        let value = implicitProduct();
        while (peek() === '/') { take(); value = plain(fraction(value.inner, implicitProduct().inner)); }
        return value;
    }

    function binary(next, operators) {
        let value = next();
        while (operators.includes(peek())) value = plain(row(value.html, operator(take()), next().html));
        return value;
    }
    const product = () => binary(quotient, ['×', '÷']);
    const sum = () => binary(product, ['+', '-', '−', '–']);
    const relation = () => binary(sum, ['=', '<', '>', '≤', '≥', ',']);
    const result = relation();
    if (position !== tokens.length) throw new Error('Unconsumed expression');
    return result.html;
}

function formatRun(run) {
    // Preserve units such as m/s² and unmodified prose. Only notation needing
    // typesetting is passed through the expression parser.
    if (!/\^|\bdy\s*\/\s*dx\b|\d\s*\/\s*(?:\d|√|\(|[a-z](?![a-z]))|[a-z)]\s*\/\s*\(|\)\s*\/\s*\d|\bopposite\s*\/\s*(?:hypotenuse|adjacent)/i.test(run)) return escape(run);
    const leading = run.match(/^\s*(?:[=<>≤≥]\s*)?/)[0];
    const trailing = run.match(/[,\s]*$/)[0];
    const expression = run.slice(leading.length, run.length - trailing.length);
    try { return escape(leading) + math(parseExpression(expression)) + escape(trailing); }
    catch { return escape(run); }
}

function formatRuns(text) {
    let result = '', run = '';
    for (const match of text.matchAll(tokenPattern)) {
        const token = match[0];
        if (isMathToken(token)) run += token;
        else { result += formatRun(run) + escape(token); run = ''; }
    }
    return result + formatRun(run);
}

function logarithm(base, value) {
    return row(tag('msub', identifier('log') + number(base)), operator('('), number(value), operator(')'));
}

/** Safe presentation only. The stored prompt and answer remain unchanged. */
export function formatMathText(text = '') {
    const normalized = String(text).replace(/\bf inverse(?=\()/gi, 'f^(-1)')
        .replace(/(?<![\w.])1(?=[xyXY](?:\b|[²³^]))/g, '')
        .replace(/\+\s*[-−](?=\d)/g, '− ').replace(/[-−]\s*[-−](?=\d)/g, '+ ');
    const logPattern = /\blog base (\d+(?:\.\d+)?) of (\d+(?:\.\d+)?)(?: (plus|minus) log base (\d+(?:\.\d+)?) of (\d+(?:\.\d+)?))?/gi;
    let result = '', start = 0;
    for (const match of normalized.matchAll(logPattern)) {
        result += formatRuns(normalized.slice(start, match.index));
        const [, base, value, sign, nextBase, nextValue] = match;
        const markup = logarithm(base, value);
        result += math(sign ? row(markup, operator(sign === 'plus' ? '+' : '−'), logarithm(nextBase, nextValue)) : markup);
        start = match.index + match[0].length;
    }
    return result + formatRuns(normalized.slice(start));
}

export function splitQuestionChoices(text = '') {
    const match = text.match(/^(.*?Enter the (?:correct option number|number of the correct option)\.)\s+(1\)[\s\S]*)$/is);
    if (!match) return { prompt: text, choices: [] };
    const choices = match[2].split(/\s*\|\s*/).map(item => item.match(/^(\d+)\)\s+(.+)$/s));
    if (choices.length < 2 || choices.some((choice, index) => !choice || Number(choice[1]) !== index + 1)) return { prompt: text, choices: [] };
    return { prompt: match[1], choices: choices.map(choice => choice[2]) };
}

export function practiceWorking(question, steps = []) {
    if (!Array.isArray(steps)) return [];
    if (!/Calculate cost of sales in dollars\./i.test(question?.text ?? '')) return steps;
    return steps.map(step => String(step).split(/\s+Gross profit\s*=/i)[0].trim()).filter(Boolean);
}
