<?php

namespace App\Support\MathExpr;

/**
 * Evaluates the AST produced by Parser for a given x.
 * Returns null for any domain error (division by zero, sqrt/log of a
 * non-positive number, non-finite results) instead of throwing, so callers
 * can simply skip that point when sampling a curve.
 */
class Evaluator
{
    /**
     * @param  array<string, mixed>  $node
     */
    public static function evaluate(array $node, float $x): ?float
    {
        $result = self::evalNode($node, $x);

        if ($result === null || ! is_finite($result)) {
            return null;
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private static function evalNode(array $node, float $x): ?float
    {
        return match ($node['type']) {
            'number' => $node['value'],
            'variable' => $x,
            'unary' => self::evalUnary($node, $x),
            'binary' => self::evalBinary($node, $x),
            'call' => self::evalCall($node, $x),
            default => null,
        };
    }

    private static function evalUnary(array $node, float $x): ?float
    {
        $operand = self::evalNode($node['operand'], $x);

        if ($operand === null) {
            return null;
        }

        return $node['op'] === '-' ? -$operand : $operand;
    }

    private static function evalBinary(array $node, float $x): ?float
    {
        $left = self::evalNode($node['left'], $x);
        $right = self::evalNode($node['right'], $x);

        if ($left === null || $right === null) {
            return null;
        }

        return match ($node['op']) {
            '+' => $left + $right,
            '-' => $left - $right,
            '*' => $left * $right,
            '/' => $right == 0.0 ? null : $left / $right,
            '^' => self::evalPower($left, $right),
            default => null,
        };
    }

    private static function evalPower(float $base, float $exponent): ?float
    {
        if ($base < 0 && floor($exponent) != $exponent) {
            // Negative base with a non-integer exponent -> complex result, not supported.
            return null;
        }

        $result = $base ** $exponent;

        return is_nan($result) ? null : $result;
    }

    private static function evalCall(array $node, float $x): ?float
    {
        $arg = self::evalNode($node['arg'], $x);

        if ($arg === null) {
            return null;
        }

        return match ($node['name']) {
            'sin' => sin($arg),
            'cos' => cos($arg),
            'tan' => tan($arg),
            'asin' => $arg >= -1 && $arg <= 1 ? asin($arg) : null,
            'acos' => $arg >= -1 && $arg <= 1 ? acos($arg) : null,
            'atan' => atan($arg),
            'sqrt' => $arg >= 0 ? sqrt($arg) : null,
            'abs' => abs($arg),
            'ln' => $arg > 0 ? log($arg) : null,
            'log' => $arg > 0 ? log10($arg) : null,
            'exp' => exp($arg),
            default => null,
        };
    }
}
