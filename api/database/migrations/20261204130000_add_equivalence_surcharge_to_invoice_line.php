<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddEquivalenceSurchargeToInvoiceLine extends AbstractMigration
{
    public function change(): void
    {
        $this->table('invoice_line')
            ->addColumn('equivalence_surcharge_percent', 'decimal', [
                'precision' => 5,
                'scale' => 2,
                'default' => 0,
                'null' => false,
            ])
            ->update();
    }
}
