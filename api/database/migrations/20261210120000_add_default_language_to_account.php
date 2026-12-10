<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddDefaultLanguageToAccount extends AbstractMigration
{
    public function change(): void
    {
        $this->table('account')
            ->addColumn('default_language', 'string', ['limit' => 2, 'null' => false, 'default' => 'es'])
            ->update();
    }
}
