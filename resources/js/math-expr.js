// Client-side mirror of app/Support/MathExpr/{Lexer,Parser,Evaluator}.php.
// Used ONLY for the live curve preview while a player is typing — the
// authoritative evaluation that actually resolves hits/damage always
// happens on the server. Never uses eval()/Function().

const FUNCTIONS = ['sin', 'sen', 'cos', 'tan', 'asin', 'acos', 'atan', 'sqrt', 'abs', 'ln', 'log', 'exp'];
// 'sen' is the Spanish name for sine, accepted as an alias of 'sin'.
// 'e' called as a function (e.g. "e(x)") is an alias of 'exp'.
const ALIASES = { sen: 'sin', e: 'exp' };
const MAX_LENGTH = 120;
const MAX_DEPTH = 30;

class MathExpressionError extends Error {}

function tokenize(input) {
    if (input.length > MAX_LENGTH) {
        throw new MathExpressionError('La expresión es demasiado larga.');
    }

    const tokens = [];
    let pos = 0;

    while (pos < input.length) {
        const char = input[pos];

        if (/\s/.test(char)) {
            pos++;
            continue;
        }

        if (/[0-9.]/.test(char)) {
            let start = pos;
            let sawDot = false;

            while (pos < input.length && /[0-9.]/.test(input[pos])) {
                if (input[pos] === '.') {
                    if (sawDot) break;
                    sawDot = true;
                }
                pos++;
            }

            const value = input.slice(start, pos);

            if (value === '' || value === '.') {
                throw new MathExpressionError('Número inválido en la expresión.');
            }

            tokens.push({ type: 'NUMBER', value: parseFloat(value) });
            continue;
        }

        if (/[a-zA-Z]/.test(char)) {
            let start = pos;

            while (pos < input.length && /[a-zA-Z]/.test(input[pos])) {
                pos++;
            }

            tokens.push({ type: 'IDENT', value: input.slice(start, pos).toLowerCase() });
            continue;
        }

        if (char === '*' && input[pos + 1] === '*') {
            tokens.push({ type: 'CARET', value: '**' });
            pos += 2;
            continue;
        }

        const simple = { '+': 'PLUS', '-': 'MINUS', '*': 'STAR', '/': 'SLASH', '^': 'CARET', '(': 'LPAREN', ')': 'RPAREN' }[char];

        if (!simple) {
            throw new MathExpressionError(`Carácter no permitido: '${char}'.`);
        }

        tokens.push({ type: simple, value: char });
        pos++;
    }

    tokens.push({ type: 'EOF', value: '' });

    return tokens;
}

class Parser {
    constructor(tokens) {
        this.tokens = tokens;
        this.pos = 0;
    }

    parse() {
        const node = this.parseExpression(0);

        if (this.current().type !== 'EOF') {
            throw new MathExpressionError('Expresión inválida: sobran caracteres.');
        }

        return node;
    }

    guardDepth(depth) {
        if (depth > MAX_DEPTH) {
            throw new MathExpressionError('La expresión es demasiado compleja.');
        }
    }

    current() {
        return this.tokens[this.pos];
    }

    advance() {
        return this.tokens[this.pos++];
    }

    expect(type) {
        if (this.current().type !== type) {
            throw new MathExpressionError('Expresión inválida: falta un paréntesis o carácter.');
        }
        return this.advance();
    }

    parseExpression(depth) {
        this.guardDepth(depth);
        let node = this.parseTerm(depth + 1);

        while (this.current().type === 'PLUS' || this.current().type === 'MINUS') {
            const op = this.advance().type === 'PLUS' ? '+' : '-';
            const right = this.parseTerm(depth + 1);
            node = { type: 'binary', op, left: node, right };
        }

        return node;
    }

    parseTerm(depth) {
        this.guardDepth(depth);
        let node = this.parseUnary(depth + 1);

        while (true) {
            const type = this.current().type;

            if (type === 'STAR' || type === 'SLASH') {
                const op = this.advance().type === 'STAR' ? '*' : '/';
                const right = this.parseUnary(depth + 1);
                node = { type: 'binary', op, left: node, right };
                continue;
            }

            if (type === 'NUMBER' || type === 'IDENT' || type === 'LPAREN') {
                const right = this.parseUnary(depth + 1);
                node = { type: 'binary', op: '*', left: node, right };
                continue;
            }

            break;
        }

        return node;
    }

    parseUnary(depth) {
        this.guardDepth(depth);

        if (this.current().type === 'PLUS' || this.current().type === 'MINUS') {
            const op = this.advance().type === 'PLUS' ? '+' : '-';
            const operand = this.parseUnary(depth + 1);
            return { type: 'unary', op, operand };
        }

        return this.parsePower(depth + 1);
    }

    parsePower(depth) {
        this.guardDepth(depth);
        const base = this.parsePrimary(depth + 1);

        if (this.current().type === 'CARET') {
            this.advance();
            const exponent = this.parseUnary(depth + 1);
            return { type: 'binary', op: '^', left: base, right: exponent };
        }

        return base;
    }

    parsePrimary(depth) {
        this.guardDepth(depth);
        const token = this.current();

        if (token.type === 'NUMBER') {
            this.advance();
            return { type: 'number', value: token.value };
        }

        if (token.type === 'LPAREN') {
            this.advance();
            const node = this.parseExpression(depth + 1);
            this.expect('RPAREN');
            return node;
        }

        if (token.type === 'IDENT') {
            this.advance();
            const name = token.value;

            if (name === 'x') return { type: 'variable' };
            if (name === 'pi') return { type: 'number', value: Math.PI };

            // 'e' is Euler's number as a bare constant (e.g. "e^x"), but
            // "e(x)" is treated as the exponential function — otherwise it
            // silently parses as implicit multiplication (e * x) instead.
            if (name === 'e' && this.current().type !== 'LPAREN') {
                return { type: 'number', value: Math.E };
            }

            if (FUNCTIONS.includes(name) || name === 'e') {
                this.expect('LPAREN');
                const arg = this.parseExpression(depth + 1);
                this.expect('RPAREN');
                return { type: 'call', name: ALIASES[name] ?? name, arg };
            }

            throw new MathExpressionError(`Identificador desconocido: '${name}'.`);
        }

        throw new MathExpressionError('Expresión matemática inválida.');
    }
}

function evalNode(node, x) {
    switch (node.type) {
        case 'number':
            return node.value;
        case 'variable':
            return x;
        case 'unary': {
            const operand = evalNode(node.operand, x);
            if (operand === null) return null;
            return node.op === '-' ? -operand : operand;
        }
        case 'binary': {
            const left = evalNode(node.left, x);
            const right = evalNode(node.right, x);
            if (left === null || right === null) return null;

            switch (node.op) {
                case '+': return left + right;
                case '-': return left - right;
                case '*': return left * right;
                case '/': return right === 0 ? null : left / right;
                case '^': {
                    if (left < 0 && Math.floor(right) !== right) return null;
                    const result = Math.pow(left, right);
                    return Number.isNaN(result) ? null : result;
                }
            }
            return null;
        }
        case 'call': {
            const arg = evalNode(node.arg, x);
            if (arg === null) return null;

            switch (node.name) {
                case 'sin': return Math.sin(arg);
                case 'cos': return Math.cos(arg);
                case 'tan': return Math.tan(arg);
                case 'asin': return arg >= -1 && arg <= 1 ? Math.asin(arg) : null;
                case 'acos': return arg >= -1 && arg <= 1 ? Math.acos(arg) : null;
                case 'atan': return Math.atan(arg);
                case 'sqrt': return arg >= 0 ? Math.sqrt(arg) : null;
                case 'abs': return Math.abs(arg);
                case 'ln': return arg > 0 ? Math.log(arg) : null;
                case 'log': return arg > 0 ? Math.log10(arg) : null;
                case 'exp': return Math.exp(arg);
            }
            return null;
        }
        default:
            return null;
    }
}

export class MathExpression {
    constructor(expression) {
        const trimmed = expression.trim();

        if (trimmed === '') {
            throw new MathExpressionError('Escribe una función, por ejemplo: x^2 + 3');
        }

        this.ast = new Parser(tokenize(trimmed)).parse();
    }

    evaluate(x) {
        const result = evalNode(this.ast, x);
        return result === null || !Number.isFinite(result) ? null : result;
    }

    sample(from, to, step) {
        const points = [];
        const count = Math.ceil((to - from) / step) + 1;

        for (let i = 0; i < count; i++) {
            const x = from + i * step;
            const y = this.evaluate(x);

            if (y !== null) {
                points.push({ x, y });
            }
        }

        return points;
    }
}

export { MathExpressionError };
