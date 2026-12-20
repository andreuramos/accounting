<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddCategoryToTransaction extends AbstractMigration
{
    public function change(): void
    {
        // null: an income, or an expense recorded before categories
        $this->table('transaction')
            ->addColumn('category', 'enum', [
                'values' => ['production', 'fixed', 'material', 'research_innovation'],
                'null' => true,
                'after' => 'invoice_id',
            ])
            ->update();
    }
}
