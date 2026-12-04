<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class DropRetailSurchargeFromInvoice extends AbstractMigration
{
    public function up(): void
    {
        $this->table('invoice')
            ->removeColumn('retail_surcharge')
            ->update();
    }

    public function down(): void
    {
        $this->table('invoice')
            ->addColumn('retail_surcharge', 'float', ['default' => 0.0])
            ->update();
    }
}
