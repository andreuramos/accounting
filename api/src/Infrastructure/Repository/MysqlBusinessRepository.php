<?php

namespace App\Infrastructure\Repository;

use App\Domain\Entities\Business;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Repository\BusinessRepositoryInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\Language;
use PDO;

class MysqlBusinessRepository implements BusinessRepositoryInterface
{
    private const SELECT_WITH_CURRENT_TAX_IDENTITY =
        'SELECT business.id, business.account_id, business.name, business.language, ' .
        'tax_identity.id AS tax_identity_id, ' .
        'tax_identity.tax_name, tax_identity.tax_number, tax_identity.tax_address, tax_identity.tax_zip_code ' .
        'FROM business ' .
        'JOIN tax_identity ON tax_identity.id = ' .
        '(SELECT MAX(latest.id) FROM tax_identity AS latest WHERE latest.business_id = business.id) ';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function findById(Id $accountId, Id $id): ?Business
    {
        $stmt = $this->pdo->prepare(
            self::SELECT_WITH_CURRENT_TAX_IDENTITY .
            'WHERE business.account_id = :account_id AND business.id = :id'
        );
        $stmt->bindValue(':account_id', $accountId->getInt());
        $stmt->bindValue(':id', $id->getInt());
        $stmt->execute();
        $row = $stmt->fetch();

        return false === $row ? null : $this->toBusiness($row);
    }

    public function findByTaxNumber(Id $accountId, string $taxNumber): ?Business
    {
        $stmt = $this->pdo->prepare(
            self::SELECT_WITH_CURRENT_TAX_IDENTITY .
            'WHERE business.account_id = :account_id AND tax_identity.tax_number = :tax_number ' .
            'ORDER BY business.id LIMIT 1'
        );
        $stmt->bindValue(':account_id', $accountId->getInt());
        $stmt->bindValue(':tax_number', $taxNumber);
        $stmt->execute();
        $row = $stmt->fetch();

        return false === $row ? null : $this->toBusiness($row);
    }

    public function findByTaxIdentityId(Id $accountId, Id $taxIdentityId): ?Business
    {
        $stmt = $this->pdo->prepare(
            self::SELECT_WITH_CURRENT_TAX_IDENTITY .
            'WHERE business.account_id = :account_id ' .
            'AND business.id = (SELECT business_id FROM tax_identity WHERE id = :tax_identity_id)'
        );
        $stmt->bindValue(':account_id', $accountId->getInt());
        $stmt->bindValue(':tax_identity_id', $taxIdentityId->getInt());
        $stmt->execute();
        $row = $stmt->fetch();

        return false === $row ? null : $this->toBusiness($row);
    }

    public function findByTaxIdentityIds(Id $accountId, array $taxIdentityIds): array
    {
        if ([] === $taxIdentityIds) {
            return [];
        }
        $ids = array_map(fn (Id $id) => $id->getInt(), $taxIdentityIds);
        $stmt = $this->pdo->prepare(
            'SELECT requested.id AS requested_id, business.id, business.account_id, business.name, ' .
            'business.language, tax_identity.id AS tax_identity_id, ' .
            'tax_identity.tax_name, tax_identity.tax_number, tax_identity.tax_address, tax_identity.tax_zip_code ' .
            'FROM tax_identity AS requested ' .
            'JOIN business ON business.id = requested.business_id ' .
            'JOIN tax_identity ON tax_identity.id = ' .
            '(SELECT MAX(latest.id) FROM tax_identity AS latest WHERE latest.business_id = business.id) ' .
            'WHERE business.account_id = ? AND requested.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')'
        );
        $stmt->execute([$accountId->getInt(), ...$ids]);

        $businesses = [];
        foreach ($stmt->fetchAll() as $row) {
            $businesses[(int) $row['requested_id']] = $this->toBusiness($row);
        }

        return $businesses;
    }

    public function findOwn(Id $accountId): ?Business
    {
        $stmt = $this->pdo->prepare(
            self::SELECT_WITH_CURRENT_TAX_IDENTITY .
            'JOIN account ON account.business_id = business.id ' .
            'WHERE account.id = :account_id'
        );
        $stmt->bindValue(':account_id', $accountId->getInt());
        $stmt->execute();
        $row = $stmt->fetch();

        return false === $row ? null : $this->toBusiness($row);
    }

    public function findCustomersAndSuppliers(Id $accountId): array
    {
        $stmt = $this->pdo->prepare(
            self::SELECT_WITH_CURRENT_TAX_IDENTITY .
            'JOIN account ON account.id = business.account_id ' .
            'WHERE business.account_id = :account_id ' .
            'AND (account.business_id IS NULL OR business.id <> account.business_id) ' .
            'ORDER BY business.name, business.id'
        );
        $stmt->bindValue(':account_id', $accountId->getInt());
        $stmt->execute();

        return array_map($this->toBusiness(...), $stmt->fetchAll());
    }

    public function save(Business $business): void
    {
        $businessId = null === $business->id->getInt() ? $this->insert($business) : $this->update($business);

        if (null === $business->taxIdentity->id->getInt()) {
            $this->insertTaxIdentity($businessId, $business->taxIdentity);
        }
    }

    private function insert(Business $business): Id
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO business (account_id, name, language) VALUES (:account_id, :name, :language)'
        );
        $stmt->bindValue(':account_id', $business->accountId->getInt());
        $stmt->bindValue(':name', $business->name);
        $stmt->bindValue(':language', $business->language?->value);
        $stmt->execute();

        return new Id($this->pdo->lastInsertId());
    }

    private function update(Business $business): Id
    {
        $stmt = $this->pdo->prepare('UPDATE business SET name = :name, language = :language WHERE id = :id');
        $stmt->bindValue(':name', $business->name);
        $stmt->bindValue(':language', $business->language?->value);
        $stmt->bindValue(':id', $business->id->getInt());
        $stmt->execute();

        return $business->id;
    }

    private function insertTaxIdentity(Id $businessId, TaxIdentity $taxIdentity): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO tax_identity (business_id, tax_name, tax_number, tax_address, tax_zip_code) ' .
            'VALUES (:business_id, :tax_name, :tax_number, :tax_address, :tax_zip_code)'
        );
        $stmt->bindValue(':business_id', $businessId->getInt());
        $stmt->bindValue(':tax_name', $taxIdentity->taxName);
        $stmt->bindValue(':tax_number', $taxIdentity->taxNumber);
        $stmt->bindValue(':tax_address', $taxIdentity->taxAddress->street);
        $stmt->bindValue(':tax_zip_code', $taxIdentity->taxAddress->zip);
        $stmt->execute();
    }

    private function toBusiness(array $row): Business
    {
        return new Business(
            new Id($row['id']),
            new Id($row['account_id']),
            $row['name'],
            new TaxIdentity(
                new Id($row['tax_identity_id']),
                $row['tax_name'],
                $row['tax_number'],
                new Address($row['tax_address'], $row['tax_zip_code']),
            ),
            null === $row['language'] ? null : Language::from($row['language']),
        );
    }
}
