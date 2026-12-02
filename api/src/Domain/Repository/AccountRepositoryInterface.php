<?php

namespace App\Domain\Repository;

use App\Domain\Entities\Account;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Id;

interface AccountRepositoryInterface
{
    public function save(Account $account): void;
    public function getByIdOrFail(Id $id): Account;
    public function getByOwnerEmailOrFail(Email $email): Account;
}
