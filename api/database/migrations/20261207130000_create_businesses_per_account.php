<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateBusinessesPerAccount extends AbstractMigration
{
    public function up(): void
    {
        $this->table('business')
            ->addColumn('account_id', 'integer', ['signed' => false])
            ->addColumn('name', 'string')
            ->addColumn('tax_name', 'string')
            ->addColumn('tax_number', 'string')
            ->addColumn('tax_address', 'string')
            ->addColumn('tax_zip_code', 'string')
            ->addIndex(['account_id', 'tax_number'], ['unique' => true, 'name' => 'business_account_tax_number'])
            ->addForeignKey('account_id', 'account', 'id', ['delete' => 'CASCADE'])
            ->create();

        // customers from emitted invoices, suppliers from received ones; the newest invoice goes
        // first, so a business invoiced with different data over time keeps the latest, and
        // INSERT IGNORE skips the older ones
        $this->execute(
            'INSERT IGNORE INTO business (account_id, name, tax_name, tax_number, tax_address, tax_zip_code) ' .
            'SELECT account_id, name, tax_name, tax_number, tax_address, tax_zip_code FROM (' .
            '  SELECT user.account_id, counterparty.*, invoice.date AS invoice_date, invoice.id AS invoice_id ' .
            '  FROM invoice ' .
            '  JOIN user ON user.tax_identity_id = invoice.emitter_id ' .
            '  JOIN tax_identity AS counterparty ON counterparty.id = invoice.receiver_id ' .
            '  UNION ALL ' .
            '  SELECT user.account_id, counterparty.*, invoice.date AS invoice_date, invoice.id AS invoice_id ' .
            '  FROM invoice ' .
            '  JOIN user ON user.tax_identity_id = invoice.receiver_id ' .
            '  JOIN tax_identity AS counterparty ON counterparty.id = invoice.emitter_id ' .
            ') AS counterparties ' .
            'ORDER BY invoice_date DESC, invoice_id DESC'
        );
    }

    public function down(): void
    {
        $this->table('business')->drop()->save();
    }
}
