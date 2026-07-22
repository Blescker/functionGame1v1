<?php

namespace App\Support\MathExpr;

/**
 * Public entry point for parsing and evaluating a player-submitted function.
 * This is the only class the rest of the app should talk to.
 */
class MathExpression
{
    public const MAX_SAMPLE_POINTS = 2000;

    /** @var array<string, mixed> */
    private array $ast;

    /**
     * @throws MathExpressionException
     */
    public function __construct(string $expression)
    {
        $expression = trim($expression);

        if ($expression === '') {
            throw new MathExpressionException('Escribe una función, por ejemplo: x^2 + 3');
        }

        $this->ast = (new Parser($expression))->parse();
    }

    public function evaluate(float $x): ?float
    {
        return Evaluator::evaluate($this->ast, $x);
    }

    /**
     * Samples f(x) across [$from, $to] in $step increments.
     *
     * @return array<int, array{x: float, y: float}> Only defined points are included.
     */
    public function sample(float $from, float $to, float $step): array
    {
        $count = (int) ceil(($to - $from) / $step) + 1;

        if ($count > self::MAX_SAMPLE_POINTS) {
            throw new MathExpressionException('Rango de muestreo demasiado grande.');
        }

        $points = [];

        for ($i = 0; $i < $count; $i++) {
            $x = $from + $i * $step;
            $y = $this->evaluate($x);

            if ($y !== null) {
                $points[] = ['x' => round($x, 4), 'y' => round($y, 4)];
            }
        }

        return $points;
    }
}
