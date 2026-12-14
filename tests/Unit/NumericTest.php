<?php

namespace Tests\Unit;

use App\Support\Money;
use App\Support\Numeric;
use Tests\TestCase;

class NumericTest extends TestCase
{
    public function test_bn_digits_and_money(): void
    {
        app()->setLocale('bn');
        $this->assertSame('১২৩৪', Numeric::format(1234));
        $this->assertSame('৳ ১,২৩৪.৫০', Money::format(1234.5));
        $this->assertStringContainsString('২০২৬', Numeric::format('2026-12-14', 'date'));
    }

    public function test_en_digits(): void
    {
        app()->setLocale('en');
        $this->assertSame('৳ 1,234.50', Money::format('1234.5'));
        $this->assertSame('14 Dec 2026', Numeric::format('2026-12-14', 'date'));
        $this->assertSame('14 Dec 2026, 09:05', Numeric::format('2026-12-14 09:05:00', 'datetime'));
    }
}
