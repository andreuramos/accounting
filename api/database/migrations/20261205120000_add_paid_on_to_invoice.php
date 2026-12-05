<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddPaidOnToInvoice extends AbstractMigration
{
    public function change(): void
    {
        $this->table('invoice')
            ->addColumn('paid_on', 'date', ['null' => true])
            ->update();
    }
}
