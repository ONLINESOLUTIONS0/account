<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Support\Money;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_exact_minor_conversion_and_rounding(): void
    {
        $this->assertSame(123456, Money::toMinor('1234.56'));
        $this->assertSame(10000, Money::toMinor('99.995'));
        $this->assertSame('1234.56', Money::fromMinor(123456));
        $this->assertSame('1234.560', Money::fromMinor(1234560, 1000));
    }

    public function test_rejects_malformed_monetary_input(): void
    {
        $this->expectException(AccountingValidationException::class);
        Money::toMinor('12.34abc');
    }

    public function test_indian_formatting_and_fx_conversion(): void
    {
        $this->assertSame('₹12,34,567.89', Money::formatIndian(123456789));
        $this->assertSame('-₹500.25', Money::formatIndian(-50025));

        $rate = Money::normalizeFxRate('84.50');
        $this->assertSame('84.500000', $rate);
        $this->assertSame(845000, Money::convertToBaseMinor(10000, $rate));
    }
}
