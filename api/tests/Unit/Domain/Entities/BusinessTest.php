<?php

namespace Test\Unit\Domain\Entities;

use App\Domain\Entities\Business;
use App\Domain\Entities\TaxIdentity;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;
use PHPUnit\Framework\TestCase;

class BusinessTest extends TestCase
{
    public function test_its_tax_identity_is_a_new_one_with_the_business_data(): void
    {
        $business = new Business(
            new Id(5),
            new Id(2),
            "Bar Moix",
            "Moix SL",
            "B07123456",
            new Address("C Major 1", "07001"),
        );

        $this->assertEquals(
            new TaxIdentity(new Id(null), "Bar Moix", "Moix SL", "B07123456", new Address("C Major 1", "07001")),
            $business->taxIdentity(),
        );
    }
}
