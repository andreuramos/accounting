<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddLanguageToBusiness extends AbstractMigration
{
    public function change(): void
    {
        $this->table('business')
            ->addColumn('language', 'string', ['limit' => 2, 'null' => true])
            ->update();
    }
}
