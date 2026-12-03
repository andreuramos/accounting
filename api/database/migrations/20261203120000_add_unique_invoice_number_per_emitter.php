<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddUniqueInvoiceNumberPerEmitter extends AbstractMigration
{
    public function change(): void
    {
        $this->table('invoice')
            ->addIndex(['emitter_id', 'number'], ['unique' => true, 'name' => 'invoice_emitter_number'])
            ->update();
    }
}
