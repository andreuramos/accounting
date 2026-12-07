<?php

namespace App\Infrastructure\Repository;

use App\Domain\Entities\TaxIdentity;
use App\Domain\Exception\TaxIdentityNotFoundException;
use App\Domain\Repository\TaxIdentityRepositoryInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;
use PDO;

class MysqlTaxIdentityRepository implements TaxIdentityRepositoryInterface
{
    public function __construct(private readonly PDO $PDO)
    {
    }

    public function getByTaxNumber(string $taxNumber): ?TaxIdentity
    {
        $stmt = $this->PDO->prepare(
            'SELECT * FROM tax_identity ' .
            'WHERE tax_number = :tax_number'
        );
        $stmt->bindParam(':tax_number', $taxNumber);
        $stmt->execute();

        $result = $stmt->fetch();
        if (false === $result) {
            return null;
        }

        $taxIdentity = new TaxIdentity(
            new Id($result['id']),
            $result['name'],
            $result['tax_name'],
            $result['tax_number'],
            new Address($result['tax_address'], $result['tax_zip_code'])
        );

        return $taxIdentity;
    }

    public function save(TaxIdentity $taxIdentity): void
    {
        $stmt = $this->PDO->prepare(
            'INSERT INTO tax_identity ' .
            '(name, tax_name, tax_number, tax_address, tax_zip_code) ' .
            'VALUES (:name, :tax_name, :tax_number, :address, :zip_code)'
        );
        $name = $taxIdentity->name;
        $stmt->bindParam(':name', $name);
        $taxName = $taxIdentity->taxName;
        $stmt->bindParam(':tax_name', $taxName);
        $taxNumber = $taxIdentity->taxNumber;
        $stmt->bindParam(':tax_number', $taxNumber);
        $address = $taxIdentity->taxAddress->street;
        $stmt->bindParam(':address', $address);
        $zip = $taxIdentity->taxAddress->zip;
        $stmt->bindParam(':zip_code', $zip);

        $stmt->execute();
    }

    public function getByUserIdOrFail(Id $userId): TaxIdentity
    {
        $stmt = $this->PDO->prepare(
            'SELECT b.id as tax_identity_id, b.* ' .
            'FROM tax_identity b ' .
            'LEFT JOIN user u ON u.tax_identity_id = b.id ' .
            'WHERE u.id = :user_id'
        );
        $id = $userId->getInt();
        $stmt->bindParam(':user_id', $id);
        $stmt->execute();

        $result = $stmt->fetch();
        if (false === $result) {
            throw new TaxIdentityNotFoundException();
        }

        return new TaxIdentity(
            new Id($result['id']),
            $result['name'],
            $result['tax_name'],
            $result['tax_number'],
            new Address($result['tax_address'], $result['tax_zip_code'])
        );
    }
}
