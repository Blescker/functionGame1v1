<?php

namespace App\Support\MathExpr;

class Lexer
{
    public const MAX_LENGTH = 120;

    private int $pos = 0;

    private int $length;

    public function __construct(private readonly string $input)
    {
        if (mb_strlen($input) > self::MAX_LENGTH) {
            throw new MathExpressionException('La expresión es demasiado larga.');
        }

        $this->length = mb_strlen($input);
    }

    /**
     * @return array<int, array{type: string, value: string}>
     */
    public function tokenize(): array
    {
        $tokens = [];

        while ($this->pos < $this->length) {
            $char = mb_substr($this->input, $this->pos, 1);

            if (ctype_space($char)) {
                $this->pos++;

                continue;
            }

            if (ctype_digit($char) || $char === '.') {
                $tokens[] = $this->readNumber();

                continue;
            }

            if (ctype_alpha($char)) {
                $tokens[] = $this->readIdentifier();

                continue;
            }

            $simple = match ($char) {
                '+' => 'PLUS',
                '-' => 'MINUS',
                '*' => 'STAR',
                '/' => 'SLASH',
                '^' => 'CARET',
                '(' => 'LPAREN',
                ')' => 'RPAREN',
                default => null,
            };

            if ($simple === null) {
                throw new MathExpressionException("Carácter no permitido: '{$char}'.");
            }

            // Support "**" as an alias for "^".
            if ($simple === 'STAR' && mb_substr($this->input, $this->pos + 1, 1) === '*') {
                $tokens[] = ['type' => 'CARET', 'value' => '**'];
                $this->pos += 2;

                continue;
            }

            $tokens[] = ['type' => $simple, 'value' => $char];
            $this->pos++;
        }

        $tokens[] = ['type' => 'EOF', 'value' => ''];

        return $tokens;
    }

    private function readNumber(): array
    {
        $start = $this->pos;
        $sawDot = false;

        while ($this->pos < $this->length) {
            $char = mb_substr($this->input, $this->pos, 1);

            if (ctype_digit($char)) {
                $this->pos++;

                continue;
            }

            if ($char === '.' && ! $sawDot) {
                $sawDot = true;
                $this->pos++;

                continue;
            }

            break;
        }

        $value = mb_substr($this->input, $start, $this->pos - $start);

        if ($value === '.' || $value === '') {
            throw new MathExpressionException('Número inválido en la expresión.');
        }

        return ['type' => 'NUMBER', 'value' => $value];
    }

    private function readIdentifier(): array
    {
        $start = $this->pos;

        while ($this->pos < $this->length && ctype_alpha(mb_substr($this->input, $this->pos, 1))) {
            $this->pos++;
        }

        $value = mb_substr($this->input, $start, $this->pos - $start);

        return ['type' => 'IDENT', 'value' => mb_strtolower($value)];
    }
}
