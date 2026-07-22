<?php

namespace App\Support\MathExpr;

/**
 * Recursive-descent parser that turns a whitelisted math grammar into an AST
 * of plain arrays. Never uses eval()/create_function() — every token that
 * reaches the evaluator has been explicitly recognised here.
 *
 * Grammar (highest to lowest precedence):
 *   primary    := NUMBER | IDENT | IDENT '(' expression ')' | '(' expression ')'
 *   power      := primary ('^' unary)?              // right-associative
 *   unary      := ('+' | '-') unary | power
 *   term       := unary (('*' | '/') unary | implicit-factor)*
 *   expression := term (('+' | '-') term)*
 */
class Parser
{
    public const MAX_DEPTH = 30;

    public const FUNCTIONS = [
        'sin', 'sen', 'cos', 'tan', 'asin', 'acos', 'atan', 'sqrt', 'abs', 'ln', 'log', 'exp',
    ];

    // 'sen' is the Spanish name for sine, accepted as an alias of 'sin'.
    // 'e' called as a function (e.g. "e(x)") is an alias of 'exp'.
    private const ALIASES = ['sen' => 'sin', 'e' => 'exp'];

    /** @var array<int, array{type: string, value: string}> */
    private array $tokens;

    private int $pos = 0;

    public function __construct(string $expression)
    {
        $this->tokens = (new Lexer($expression))->tokenize();
    }

    /**
     * @return array<string, mixed>
     */
    public function parse(): array
    {
        $node = $this->parseExpression(0);

        if ($this->current()['type'] !== 'EOF') {
            throw new MathExpressionException('Expresión inválida: sobran caracteres.');
        }

        return $node;
    }

    private function parseExpression(int $depth): array
    {
        $this->guardDepth($depth);

        $node = $this->parseTerm($depth + 1);

        while (in_array($this->current()['type'], ['PLUS', 'MINUS'], true)) {
            $op = $this->advance()['type'] === 'PLUS' ? '+' : '-';
            $right = $this->parseTerm($depth + 1);
            $node = ['type' => 'binary', 'op' => $op, 'left' => $node, 'right' => $right];
        }

        return $node;
    }

    private function parseTerm(int $depth): array
    {
        $this->guardDepth($depth);

        $node = $this->parseUnary($depth + 1);

        while (true) {
            $type = $this->current()['type'];

            if ($type === 'STAR' || $type === 'SLASH') {
                $op = $this->advance()['type'] === 'STAR' ? '*' : '/';
                $right = $this->parseUnary($depth + 1);
                $node = ['type' => 'binary', 'op' => $op, 'left' => $node, 'right' => $right];

                continue;
            }

            // Implicit multiplication, e.g. "2x", "2(x+1)", "3sin(x)".
            if (in_array($type, ['NUMBER', 'IDENT', 'LPAREN'], true)) {
                $right = $this->parseUnary($depth + 1);
                $node = ['type' => 'binary', 'op' => '*', 'left' => $node, 'right' => $right];

                continue;
            }

            break;
        }

        return $node;
    }

    private function parseUnary(int $depth): array
    {
        $this->guardDepth($depth);

        if (in_array($this->current()['type'], ['PLUS', 'MINUS'], true)) {
            $op = $this->advance()['type'] === 'PLUS' ? '+' : '-';
            $operand = $this->parseUnary($depth + 1);

            return ['type' => 'unary', 'op' => $op, 'operand' => $operand];
        }

        return $this->parsePower($depth + 1);
    }

    private function parsePower(int $depth): array
    {
        $this->guardDepth($depth);

        $base = $this->parsePrimary($depth + 1);

        if ($this->current()['type'] === 'CARET') {
            $this->advance();
            $exponent = $this->parseUnary($depth + 1);

            return ['type' => 'binary', 'op' => '^', 'left' => $base, 'right' => $exponent];
        }

        return $base;
    }

    private function parsePrimary(int $depth): array
    {
        $this->guardDepth($depth);

        $token = $this->current();

        if ($token['type'] === 'NUMBER') {
            $this->advance();

            return ['type' => 'number', 'value' => (float) $token['value']];
        }

        if ($token['type'] === 'LPAREN') {
            $this->advance();
            $node = $this->parseExpression($depth + 1);
            $this->expect('RPAREN');

            return $node;
        }

        if ($token['type'] === 'IDENT') {
            $this->advance();
            $name = $token['value'];

            if ($name === 'x') {
                return ['type' => 'variable'];
            }

            if ($name === 'pi') {
                return ['type' => 'number', 'value' => M_PI];
            }

            // 'e' is Euler's number as a bare constant (e.g. "e^x"), but
            // "e(x)" is treated as the exponential function — otherwise it
            // silently parses as implicit multiplication (e * x) instead.
            if ($name === 'e' && $this->current()['type'] !== 'LPAREN') {
                return ['type' => 'number', 'value' => M_E];
            }

            if (in_array($name, self::FUNCTIONS, true) || $name === 'e') {
                $this->expect('LPAREN');
                $arg = $this->parseExpression($depth + 1);
                $this->expect('RPAREN');

                return ['type' => 'call', 'name' => self::ALIASES[$name] ?? $name, 'arg' => $arg];
            }

            throw new MathExpressionException("Identificador desconocido: '{$name}'. Usa 'x' o funciones como sin, cos, sqrt...");
        }

        throw new MathExpressionException('Expresión matemática inválida.');
    }

    private function current(): array
    {
        return $this->tokens[$this->pos];
    }

    private function advance(): array
    {
        return $this->tokens[$this->pos++];
    }

    private function expect(string $type): array
    {
        if ($this->current()['type'] !== $type) {
            throw new MathExpressionException('Expresión inválida: falta un paréntesis o carácter.');
        }

        return $this->advance();
    }

    private function guardDepth(int $depth): void
    {
        if ($depth > self::MAX_DEPTH) {
            throw new MathExpressionException('La expresión es demasiado compleja.');
        }
    }
}
