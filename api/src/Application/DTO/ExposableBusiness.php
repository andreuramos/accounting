<?php

namespace App\Application\DTO;

use App\Domain\Entities\Business;

class ExposableBusiness
{
    public static function from(Business $business): array
    {
        return [
            'id' => $business->id->getInt(),
            'name' => $business->name,
            'tax_name' => $business->taxIdentity->taxName,
            'tax_number' => $business->taxIdentity->taxNumber,
            'tax_address' => $business->taxIdentity->taxAddress->street,
            'tax_zip_code' => $business->taxIdentity->taxAddress->zip,
            'language' => $business->language?->value,
        ];
    }
}
