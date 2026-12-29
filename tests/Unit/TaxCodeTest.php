<?php

namespace Tests\Unit;

use App\Support\TaxCode;
use PHPUnit\Framework\TestCase;

class TaxCodeTest extends TestCase
{
    public function test_vat_numbers_are_checked_with_their_last_digit()
    {
        foreach (['12345678903', '01234567897'] as $good) {
            $this->assertTrue(TaxCode::isVatNumber($good), $good);
        }
        foreach (['12345678901', '12345678930', '00000000000', '1234567890', '123456789033', 'A2345678903', ''] as $bad) {
            $this->assertFalse(TaxCode::isVatNumber($bad), $bad);
        }
    }

    public function test_personal_codes_are_checked_with_their_last_letter()
    {
        $this->assertTrue(TaxCode::isPersonal('RSSMRA85T10A562S'));
        // Lo stesso con una cifra sostituita da una lettera, per omocodia.
        $this->assertTrue(TaxCode::isPersonal('RSSMRA85T10A56NH'));

        foreach (['RSSMRA85T10A562T', 'RSSMRA85T10A526S', 'RSSMRA85Z10A562S', 'RSSMRA85T10A562', '1234567890123456', ''] as $bad) {
            $this->assertFalse(TaxCode::isPersonal($bad), $bad);
        }
    }
}
