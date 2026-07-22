<?php

namespace Tests\Unit;

use App\Support\MathExpr\MathExpression;
use App\Support\MathExpr\MathExpressionException;
use PHPUnit\Framework\TestCase;

class MathExpressionTest extends TestCase
{
    public function test_basic_arithmetic(): void
    {
        $this->assertEqualsWithDelta(5.0, (new MathExpression('2 + 3'))->evaluate(0), 1e-9);
        $this->assertEqualsWithDelta(-1.0, (new MathExpression('2 - 3'))->evaluate(0), 1e-9);
        $this->assertEqualsWithDelta(6.0, (new MathExpression('2 * 3'))->evaluate(0), 1e-9);
        $this->assertEqualsWithDelta(2.5, (new MathExpression('5 / 2'))->evaluate(0), 1e-9);
    }

    public function test_operator_precedence(): void
    {
        // 2 + 3 * 4 = 14, not 20.
        $this->assertEqualsWithDelta(14.0, (new MathExpression('2 + 3 * 4'))->evaluate(0), 1e-9);

        // 2 * 3 ^ 2 = 18, not 36 (^ binds tighter than *).
        $this->assertEqualsWithDelta(18.0, (new MathExpression('2 * 3 ^ 2'))->evaluate(0), 1e-9);
    }

    public function test_power_is_right_associative(): void
    {
        // 2 ^ 3 ^ 2 = 2 ^ (3 ^ 2) = 2 ^ 9 = 512, not (2^3)^2 = 64.
        $this->assertEqualsWithDelta(512.0, (new MathExpression('2 ^ 3 ^ 2'))->evaluate(0), 1e-9);
    }

    public function test_unary_minus(): void
    {
        $this->assertEqualsWithDelta(-4.0, (new MathExpression('-x^2'))->evaluate(2), 1e-9);
        $this->assertEqualsWithDelta(4.0, (new MathExpression('(-x)^2'))->evaluate(2), 1e-9);
    }

    public function test_parentheses(): void
    {
        $this->assertEqualsWithDelta(20.0, (new MathExpression('(2 + 3) * 4'))->evaluate(0), 1e-9);
    }

    public function test_implicit_multiplication(): void
    {
        $this->assertEqualsWithDelta(6.0, (new MathExpression('2x'))->evaluate(3), 1e-9);
        $this->assertEqualsWithDelta(10.0, (new MathExpression('2(x+2)'))->evaluate(3), 1e-9);
        $this->assertEqualsWithDelta(2 * sin(1.0), (new MathExpression('2sin(x)'))->evaluate(1), 1e-9);
    }

    public function test_variable_substitution(): void
    {
        $expr = new MathExpression('x^2 + 1');

        $this->assertEqualsWithDelta(1.0, $expr->evaluate(0), 1e-9);
        $this->assertEqualsWithDelta(5.0, $expr->evaluate(2), 1e-9);
        $this->assertEqualsWithDelta(10.0, $expr->evaluate(-3), 1e-9);
    }

    public function test_trig_and_constants(): void
    {
        $this->assertEqualsWithDelta(0.0, (new MathExpression('sin(pi)'))->evaluate(0), 1e-9);
        $this->assertEqualsWithDelta(1.0, (new MathExpression('cos(0)'))->evaluate(0), 1e-9);
        $this->assertEqualsWithDelta(M_E, (new MathExpression('exp(1)'))->evaluate(0), 1e-9);
    }

    public function test_sqrt_and_abs(): void
    {
        $this->assertEqualsWithDelta(3.0, (new MathExpression('sqrt(x)'))->evaluate(9), 1e-9);
        $this->assertEqualsWithDelta(5.0, (new MathExpression('abs(x)'))->evaluate(-5), 1e-9);
    }

    public function test_division_by_zero_returns_null(): void
    {
        $this->assertNull((new MathExpression('1 / x'))->evaluate(0));
    }

    public function test_sqrt_of_negative_returns_null(): void
    {
        $this->assertNull((new MathExpression('sqrt(x)'))->evaluate(-4));
    }

    public function test_log_of_non_positive_returns_null(): void
    {
        $this->assertNull((new MathExpression('ln(x)'))->evaluate(0));
        $this->assertNull((new MathExpression('ln(x)'))->evaluate(-1));
    }

    public function test_negative_base_with_fractional_exponent_returns_null(): void
    {
        $this->assertNull((new MathExpression('x^0.5'))->evaluate(-4));
    }

    public function test_invalid_syntax_throws(): void
    {
        $this->expectException(MathExpressionException::class);

        new MathExpression('2 +');
    }

    public function test_unknown_identifier_throws(): void
    {
        $this->expectException(MathExpressionException::class);

        new MathExpression('foo(x)');
    }

    public function test_unbalanced_parentheses_throws(): void
    {
        $this->expectException(MathExpressionException::class);

        new MathExpression('sin(x');
    }

    public function test_disallowed_character_throws(): void
    {
        $this->expectException(MathExpressionException::class);

        new MathExpression('x; DROP TABLE rooms');
    }

    public function test_empty_expression_throws(): void
    {
        $this->expectException(MathExpressionException::class);

        new MathExpression('   ');
    }

    public function test_expression_too_long_throws(): void
    {
        $this->expectException(MathExpressionException::class);

        new MathExpression(str_repeat('x+', 100));
    }

    public function test_sample_returns_points_across_range(): void
    {
        $points = (new MathExpression('x^2'))->sample(-2, 2, 1);

        $this->assertCount(5, $points);
        $this->assertEqualsWithDelta(4.0, $points[0]['y'], 1e-9);
        $this->assertEqualsWithDelta(0.0, $points[2]['y'], 1e-9);
        $this->assertEqualsWithDelta(4.0, $points[4]['y'], 1e-9);
    }

    public function test_sample_skips_undefined_points(): void
    {
        $points = (new MathExpression('1/x'))->sample(-1, 1, 1);

        // x = -1 -> -1, x = 0 -> undefined (skipped), x = 1 -> 1.
        $this->assertCount(2, $points);
    }
}
