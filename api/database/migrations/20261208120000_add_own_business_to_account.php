<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddOwnBusinessToAccount extends AbstractMigration
{
    public function up(): void
    {
        $this->abortIfAny(
            'SELECT invoice.id FROM invoice ' .
            'LEFT JOIN user ON user.tax_identity_id IN (invoice.emitter_id, invoice.receiver_id) ' .
            'GROUP BY invoice.id HAVING COUNT(DISTINCT user.account_id) <> 1',
            'invoices that do not belong to exactly one account',
        );
        $this->abortIfAny(
            'SELECT user.id FROM user ' .
            'JOIN account ON account.id = user.account_id ' .
            'JOIN user AS main ON main.id = account.main_user_id ' .
            'WHERE NOT user.tax_identity_id <=> main.tax_identity_id',
            'users whose tax identity is not the one of their account',
        );

        $this->addOwnBusinesses();
        $this->giveEachBusinessItsTaxIdentities();

        // the unique index was also the one of the account_id foreign key
        $this->table('business')->addIndex(['account_id'], ['name' => 'business_account'])->update();
        $this->table('business')
            ->removeIndexByName('business_account_tax_number')
            ->removeColumn('tax_name')
            ->removeColumn('tax_number')
            ->removeColumn('tax_address')
            ->removeColumn('tax_zip_code')
            ->update();
    }

    public function down(): void
    {
        $this->table('business')
            ->addColumn('tax_name', 'string', ['default' => ''])
            ->addColumn('tax_number', 'string', ['default' => ''])
            ->addColumn('tax_address', 'string', ['default' => ''])
            ->addColumn('tax_zip_code', 'string', ['default' => ''])
            ->update();
        $this->execute(
            'UPDATE business ' .
            'JOIN tax_identity AS current ON current.id = ' .
            '(SELECT MAX(latest.id) FROM tax_identity AS latest WHERE latest.business_id = business.id) ' .
            'SET business.tax_name = current.tax_name, business.tax_number = current.tax_number, ' .
            'business.tax_address = current.tax_address, business.tax_zip_code = current.tax_zip_code'
        );

        // the copies of the tax identities stay: invoices and users point to them
        $this->table('tax_identity')->dropForeignKey('business_id')->removeColumn('business_id')->update();
        $this->execute('DELETE business FROM business JOIN account ON account.business_id = business.id');
        $this->table('business')
            ->addIndex(['account_id', 'tax_number'], ['unique' => true, 'name' => 'business_account_tax_number'])
            ->update();
        $this->table('business')->removeIndexByName('business_account')->update();
        $this->table('account')->removeColumn('business_id')->update();
    }

    private function addOwnBusinesses(): void
    {
        // no foreign key: business.account_id already cascades from account, and a key back would
        // keep an account from being deleted
        $this->table('account')
            ->addColumn('business_id', 'integer', ['signed' => false, 'null' => true, 'after' => 'main_user_id'])
            ->update();

        $this->execute(
            'INSERT INTO business (account_id, name, tax_name, tax_number, tax_address, tax_zip_code) ' .
            'SELECT account.id, own.name, own.tax_name, own.tax_number, own.tax_address, own.tax_zip_code ' .
            'FROM account ' .
            'JOIN user ON user.id = account.main_user_id ' .
            'JOIN tax_identity AS own ON own.id = user.tax_identity_id'
        );
        $this->execute(
            'UPDATE account ' .
            'JOIN user ON user.id = account.main_user_id ' .
            'JOIN tax_identity AS own ON own.id = user.tax_identity_id ' .
            'JOIN business ON business.account_id = account.id AND business.tax_number = own.tax_number ' .
            'SET account.business_id = business.id'
        );
    }

    // tax identities were shared by every account that invoiced with the same data: each business
    // gets its own copy of the ones its account used, and its invoices and users are repointed to it
    private function giveEachBusinessItsTaxIdentities(): void
    {
        $this->table('tax_identity')
            ->addColumn('business_id', 'integer', ['signed' => false, 'null' => true, 'after' => 'id'])
            ->addColumn('migrated_from', 'integer', ['null' => true])
            ->addIndex(['migrated_from'])
            ->addIndex(['business_id'])
            ->update();
        $this->execute(
            'CREATE TABLE migration_invoice_account AS ' .
            'SELECT invoice.id AS invoice_id, MIN(user.account_id) AS account_id FROM invoice ' .
            'JOIN user ON user.tax_identity_id IN (invoice.emitter_id, invoice.receiver_id) ' .
            'GROUP BY invoice.id'
        );

        $this->execute(
            'INSERT INTO tax_identity ' .
            '(business_id, migrated_from, name, tax_name, tax_number, tax_address, tax_zip_code) ' .
            'SELECT DISTINCT business.id, used.id, used.name, used.tax_name, used.tax_number, ' .
            'used.tax_address, used.tax_zip_code ' .
            'FROM migration_invoice_account AS owner ' .
            'JOIN invoice ON invoice.id = owner.invoice_id ' .
            'JOIN tax_identity AS used ON used.id IN (invoice.emitter_id, invoice.receiver_id) ' .
            'JOIN business ON business.account_id = owner.account_id AND business.tax_number = used.tax_number ' .
            'ORDER BY business.id, used.id'
        );
        $this->execute(
            'INSERT INTO tax_identity ' .
            '(business_id, migrated_from, name, tax_name, tax_number, tax_address, tax_zip_code) ' .
            'SELECT account.business_id, own.id, own.name, own.tax_name, own.tax_number, ' .
            'own.tax_address, own.tax_zip_code ' .
            'FROM account ' .
            'JOIN user ON user.id = account.main_user_id ' .
            'JOIN tax_identity AS own ON own.id = user.tax_identity_id ' .
            'WHERE NOT EXISTS (SELECT 1 FROM tax_identity AS copy ' .
            'WHERE copy.business_id = account.business_id AND copy.migrated_from = own.id)'
        );
        // the latest tax identity is the current one, and it must hold the data the business shows
        $this->execute(
            'INSERT INTO tax_identity (business_id, name, tax_name, tax_number, tax_address, tax_zip_code) ' .
            'SELECT business.id, business.name, business.tax_name, business.tax_number, ' .
            'business.tax_address, business.tax_zip_code ' .
            'FROM business ' .
            'LEFT JOIN tax_identity AS latest ON latest.id = ' .
            '(SELECT MAX(copy.id) FROM tax_identity AS copy WHERE copy.business_id = business.id) ' .
            'WHERE latest.id IS NULL OR NOT (' .
            'BINARY latest.name <=> BINARY business.name ' .
            'AND BINARY latest.tax_name <=> BINARY business.tax_name ' .
            'AND BINARY latest.tax_number <=> BINARY business.tax_number ' .
            'AND BINARY latest.tax_address <=> BINARY business.tax_address ' .
            'AND BINARY latest.tax_zip_code <=> BINARY business.tax_zip_code)'
        );

        $this->execute(
            'UPDATE invoice ' .
            'JOIN migration_invoice_account AS owner ON owner.invoice_id = invoice.id ' .
            'JOIN business AS emitter_business ON emitter_business.account_id = owner.account_id ' .
            'JOIN tax_identity AS emitter ON emitter.business_id = emitter_business.id ' .
            'AND emitter.migrated_from = invoice.emitter_id ' .
            'JOIN business AS receiver_business ON receiver_business.account_id = owner.account_id ' .
            'JOIN tax_identity AS receiver ON receiver.business_id = receiver_business.id ' .
            'AND receiver.migrated_from = invoice.receiver_id ' .
            'SET invoice.emitter_id = emitter.id, invoice.receiver_id = receiver.id'
        );
        $this->execute(
            'UPDATE user ' .
            'JOIN account ON account.id = user.account_id ' .
            'JOIN tax_identity AS own ON own.business_id = account.business_id ' .
            'AND own.migrated_from = user.tax_identity_id ' .
            'SET user.tax_identity_id = own.id'
        );

        $this->abortIfAny(
            'SELECT invoice.id FROM invoice ' .
            'JOIN tax_identity ON tax_identity.id IN (invoice.emitter_id, invoice.receiver_id) ' .
            'WHERE tax_identity.business_id IS NULL',
            'invoices still pointing to a shared tax identity',
        );
        $this->abortIfAny(
            'SELECT user.id FROM user ' .
            'JOIN tax_identity ON tax_identity.id = user.tax_identity_id ' .
            'WHERE tax_identity.business_id IS NULL',
            'users still pointing to a shared tax identity',
        );
        $this->execute('DELETE FROM tax_identity WHERE business_id IS NULL');
        $this->execute('DROP TABLE migration_invoice_account');

        $this->table('tax_identity')
            ->removeColumn('migrated_from')
            ->changeColumn('business_id', 'integer', ['signed' => false, 'null' => false])
            ->addForeignKey('business_id', 'business', 'id', ['delete' => 'CASCADE'])
            ->update();
    }

    private function abortIfAny(string $query, string $problem): void
    {
        $ids = array_column($this->fetchAll($query), 'id');
        if ([] !== $ids) {
            throw new \RuntimeException("Migrate by hand first: $problem (ids " . implode(', ', $ids) . ')');
        }
    }
}
