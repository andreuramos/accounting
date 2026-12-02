<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddIbanToAccount extends AbstractMigration
{
    public function change(): void
    {
        $this->table('account')
            ->addColumn('iban', 'string', ['limit' => 34, 'null' => true])
            ->update();
    }
}
