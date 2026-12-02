<?php

namespace App\Domain\Exception;

use App\Domain\ValueObject\Id;

class AccountNotFoundException extends \Exception
{
    public static function ownedBy(string $email): self
    {
        return new self('account not found owned by ' . $email);
    }

    public static function withId(Id $id): self
    {
        return new self('account not found with id ' . $id);
    }
}
