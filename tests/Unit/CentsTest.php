<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolMessaging\Domain\Finance\Cents;

final class CentsTest extends TestCase
{
    #[Test]
    public function arithmetic_is_exact_on_the_values_a_float_gets_wrong(): void
    {
        // 0.29 * 100 is 28.999… in a float; the integer ledger has no such value.
        $this->assertSame(29, Cents::of(29)->value);
        $this->assertSame(58, Cents::of(29)->add(Cents::of(29))->value);
    }

    #[Test]
    public function sub_and_negative_are_legal(): void
    {
        $solde = Cents::of(100)->sub(Cents::of(250));

        $this->assertSame(-150, $solde->value);
        $this->assertTrue($solde->isNegative());
    }

    #[DataProvider('displays')]
    #[Test]
    public function display_uses_the_legacys_spelling_and_integer_arithmetic(int $cents, string $expected): void
    {
        $this->assertSame($expected, Cents::of($cents)->toDisplay());
    }

    /** @return iterable<string, array{int, string}> */
    public static function displays(): iterable
    {
        yield 'zero'            => [0, '$0.00'];
        yield 'one cent'        => [1, '$0.01'];
        yield 'a dollar'        => [100, '$1.00'];
        yield 'thousands'       => [123456, '$1 234.56'];
        yield 'negative'        => [-5005, '-$50.05'];
    }

    #[Test]
    public function the_constructor_refuses_a_float_under_strict_types(): void
    {
        // The factory takes int. PHP's own type check is the enforcement; this
        // asserts the factory's signature, not a runtime branch.
        $method = new \ReflectionMethod(Cents::class, 'of');
        $this->assertSame('int', (string) $method->getParameters()[0]->getType());
    }
}
