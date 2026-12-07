<?php

namespace App\Infrastructure\Repository;

use App\Domain\Entities\Business;
use App\Domain\Repository\BusinessRepositoryInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;
use PDO;

class MysqlBusinessRepository implements BusinessRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function findByTaxNumber(Id $accountId, string $taxNumber): ?Business
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM business WHERE account_id = :account_id AND tax_number = :tax_number'
        );
        $stmt->bindValue(':account_id', $accountId->getInt());
        $stmt->bindValue(':tax_number', $taxNumber);
        $stmt->execute();
        $row = $stmt->fetch();

        return false === $row ? null : $this->toBusiness($row);
    }

    public function findByAccount(Id $accountId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM business WHERE account_id = :account_id ORDER BY name, id');
        $stmt->bindValue(':account_id', $accountId->getInt());
        $stmt->execute();

        return array_map($this->toBusiness(...), $stmt->fetchAll());
    }

    public function save(Business $business): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO business (account_id, name, tax_name, tax_number, tax_address, tax_zip_code) ' .
            'VALUES (:account_id, :name, :tax_name, :tax_number, :tax_address, :tax_zip_code)'
        );
        $stmt->bindValue(':account_id', $business->accountId->getInt());
        $stmt->bindValue(':name', $business->name);
        $stmt->bindValue(':tax_name', $business->taxName);
        $stmt->bindValue(':tax_number', $business->taxNumber);
        $stmt->bindValue(':tax_address', $business->taxAddress->street);
        $stmt->bindValue(':tax_zip_code', $business->taxAddress->zip);
        $stmt->execute();
    }

    private function toBusiness(array $row): Business
    {
        return new Business(
            new Id($row['id']),
            new Id($row['account_id']),
            $row['name'],
            $row['tax_name'],
            $row['tax_number'],
            new Address($row['tax_address'], $row['tax_zip_code']),
        );
    }
}
