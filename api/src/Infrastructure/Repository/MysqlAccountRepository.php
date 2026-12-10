<?php

namespace App\Infrastructure\Repository;

use App\Domain\Entities\Account;
use App\Domain\Exception\AccountNotFoundException;
use App\Domain\Repository\AccountRepositoryInterface;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Iban;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\Language;

class MysqlAccountRepository implements AccountRepositoryInterface
{
    public function __construct(private readonly \PDO $PDO)
    {
    }

    public function save(Account $account): void
    {
        if (null === $account->id->getInt()) {
            $stmt = $this->PDO->prepare(
                'INSERT INTO account (main_user_id, iban, business_id, default_language) ' .
                'VALUES (:user_id, :iban, :business_id, :default_language)'
            );
        } else {
            $stmt = $this->PDO->prepare(
                'UPDATE account SET main_user_id = :user_id, iban = :iban, business_id = :business_id, ' .
                'default_language = :default_language WHERE id = :id'
            );
            $stmt->bindValue(':id', $account->id->getInt());
        }
        $stmt->bindValue(':user_id', $account->mainUserId->getInt());
        $stmt->bindValue(':iban', $account->iban?->value);
        $stmt->bindValue(':business_id', $account->businessId?->getInt());
        $stmt->bindValue(':default_language', $account->defaultLanguage->value);
        $stmt->execute();
    }

    public function getByIdOrFail(Id $id): Account
    {
        $stmt = $this->PDO->prepare(
            'SELECT id as account_id, main_user_id as user_id, iban, business_id, default_language ' .
            'FROM account WHERE id = :id'
        );
        $stmt->bindValue(':id', $id->getInt());
        $stmt->execute();
        $result = $stmt->fetch();

        if (false === $result) {
            throw AccountNotFoundException::withId($id);
        }

        return $this->toAccount($result);
    }

    public function getByOwnerEmailOrFail(Email $email): Account
    {
        $stmt = $this->PDO->prepare(
            'SELECT a.id as account_id, u.id as user_id, a.iban, a.business_id, a.default_language FROM account a ' .
            'LEFT JOIN user u ON a.main_user_id = u.id ' .
            'WHERE u.email = :email'
        );
        $stringEmail = $email->toString();
        $stmt->bindParam(':email', $stringEmail);

        $stmt->execute();
        $result = $stmt->fetch();

        if (false === $result) {
            throw AccountNotFoundException::ownedBy($stringEmail);
        }

        return $this->toAccount($result);
    }

    private function toAccount(array $row): Account
    {
        return new Account(
            new Id($row['account_id']),
            new Id($row['user_id']),
            null === $row['iban'] ? null : new Iban($row['iban']),
            null === $row['business_id'] ? null : new Id($row['business_id']),
            Language::from($row['default_language']),
        );
    }
}
