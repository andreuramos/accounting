<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class MergeIncomeAndExpenseIntoTransaction extends AbstractMigration
{
    public function up(): void
    {
        // no foreign keys: existing rows point to deleted invoices and accounts
        $this->table('transaction')
            ->addColumn('account_id', 'integer', ['signed' => false])
            ->addColumn('direction', 'enum', ['values' => ['income', 'expense']])
            ->addColumn('amount', 'integer')
            ->addColumn('description', 'string')
            ->addColumn('date', 'date')
            ->addColumn('invoice_id', 'integer', ['signed' => false, 'null' => true])
            ->addIndex(['account_id', 'direction', 'date'], ['name' => 'transaction_account_direction_date'])
            ->addIndex(['invoice_id'], ['name' => 'transaction_invoice'])
            ->create();

        foreach (['income', 'expense'] as $direction) {
            $this->execute(
                'INSERT INTO transaction (account_id, direction, amount, description, date, invoice_id) ' .
                "SELECT account_id, '$direction', amount, description, DATE(date), invoice_id " .
                "FROM $direction ORDER BY id"
            );
        }

        $this->table('income')->drop()->save();
        $this->table('expense')->drop()->save();
    }

    public function down(): void
    {
        foreach (['income', 'expense'] as $direction) {
            $this->table($direction)
                ->addColumn('amount', 'integer', ['null' => true])
                ->addColumn('description', 'string', ['null' => true])
                ->addColumn('date', 'datetime', ['null' => true])
                ->addColumn('account_id', 'integer', ['null' => true])
                ->addColumn('invoice_id', 'integer', ['null' => true])
                ->addIndex(['account_id'])
                ->create();
            $this->execute(
                "INSERT INTO $direction (amount, description, date, account_id, invoice_id) " .
                'SELECT amount, description, date, account_id, invoice_id ' .
                "FROM transaction WHERE direction = '$direction' ORDER BY id"
            );
        }

        $this->table('transaction')->drop()->save();
    }
}
