<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddDeductibilityToTransaction extends AbstractMigration
{
    public function up(): void
    {
        // null: an income
        $this->table('transaction')
            ->addColumn('deductible', 'boolean', ['null' => true, 'after' => 'category'])
            ->addColumn('non_deductible_reason', 'string', ['limit' => 255, 'null' => true, 'after' => 'deductible'])
            ->update();
        // the same default as new expenses get; these will need a review
        $this->execute(
            "UPDATE transaction SET deductible = (invoice_id IS NOT NULL) WHERE direction = 'expense'"
        );
    }

    public function down(): void
    {
        $this->table('transaction')
            ->removeColumn('non_deductible_reason')
            ->removeColumn('deductible')
            ->update();
    }
}
