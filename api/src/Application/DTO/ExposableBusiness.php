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
            'tax_name' => $business->taxName,
            'tax_number' => $business->taxNumber,
            'tax_address' => $business->taxAddress->street,
            'tax_zip_code' => $business->taxAddress->zip,
        ];
    }
}
