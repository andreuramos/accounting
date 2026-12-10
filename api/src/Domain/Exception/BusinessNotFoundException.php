<?php

namespace App\Domain\Exception;

use App\Domain\ValueObject\Id;

class BusinessNotFoundException extends \Exception
{
    public function __construct(Id $id)
    {
        parent::__construct("Business $id not found");
    }
}
