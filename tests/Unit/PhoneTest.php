<?php

namespace Tests\Unit;

use App\Services\Phone;
use PHPUnit\Framework\TestCase;

class PhoneTest extends TestCase
{
    public function test_tanzanian_numbers_are_normalized(): void
    {
        foreach (['0712 345 678', '+255712345678', '255712345678', '712345678', '0612-345-678'] as $input) {
            $this->assertMatchesRegularExpression('/^255[67]\d{8}$/', Phone::normalize($input), $input);
        }
        $this->assertSame('255712345678', Phone::normalize('0712 345 678'));
    }

    public function test_other_numbers_are_refused(): void
    {
        foreach (['', '12345', '0812345678', '+254712345678', '07123456789'] as $input) {
            $this->assertNull(Phone::normalize($input), $input);
        }
    }

    public function test_pretty(): void
    {
        $this->assertSame('0712 345 678', Phone::pretty('255712345678'));
    }
}
