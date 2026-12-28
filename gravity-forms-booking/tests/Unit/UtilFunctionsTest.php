<?php

namespace Tests\Unit;

use function skibacs\lodge\core\to_float;
use function skibacs\lodge\core\format_currency;

/**
 * Unit tests for the utility functions in build/scoped/cls-util.php:
 *  - to_float()       — currency-string → float conversion
 *  - format_currency() — float → formatted display string
 *
 * Both are pure functions with no external dependencies.
 */
class UtilFunctionsTest extends TestCase
{
    // ------------------------------------------------------------------
    // to_float()
    // ------------------------------------------------------------------

    /** @dataProvider toFloatProvider */
    public function test_to_float(string $input, float $expected): void
    {
        $this->assertSame($expected, to_float($input));
    }

    public function toFloatProvider(): array
    {
        return [
            'plain integer'        => ['100',        100.0],
            'with decimals'        => ['1234.56',    1234.56],
            'with dollar sign'     => ['$1,234.56',  1234.56],
            'negative value'       => ['-42.50',     -42.50],
            'only dollar sign'     => ['$0',         0.0],
            'empty string'         => ['',           0.0],
            'commas only'          => ['$1,000,000', 1000000.0],
            'leading spaces'       => ['  $99.99',   99.99],
        ];
    }

    // ------------------------------------------------------------------
    // format_currency()
    // ------------------------------------------------------------------

    /** @dataProvider formatCurrencyProvider */
    public function test_format_currency($input, string $expected): void
    {
        $this->assertSame($expected, format_currency($input));
    }

    public function formatCurrencyProvider(): array
    {
        return [
            'positive float'         => [1234.56,    '$1,234.56'],
            'zero returns dash'      => [0,          '-'],
            'zero float'             => [0.0,        '-'],
            'negative wraps parens'  => [-42.50,     '($42.50)'],
            'string input'           => ['$1,234.56','$1,234.56'],
            'empty string'           => ['',         '-'],
            'null treated as empty'  => [null,       '-'],
            'negative string'        => ['-100',     '($100.00)'],
            'small positive'         => [0.01,       '$0.01'],
        ];
    }
}
