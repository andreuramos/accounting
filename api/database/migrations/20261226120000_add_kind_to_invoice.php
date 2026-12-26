<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddKindToInvoice extends AbstractMigration
{
    public function change(): void
    {
        // a simplified invoice has no receiver and no number: both columns already allow null
        $this->table('invoice')
            ->addColumn('kind', 'enum', [
                'values' => ['full', 'simplified'],
                'default' => 'full',
                'null' => false,
                'after' => 'id',
            ])
            ->update();
    }
}
