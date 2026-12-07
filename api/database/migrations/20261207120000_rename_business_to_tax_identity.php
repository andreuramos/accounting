<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class RenameBusinessToTaxIdentity extends AbstractMigration
{
    public function change(): void
    {
        $this->table('business')
            ->renameColumn('tax_id', 'tax_number')
            ->rename('tax_identity')
            ->update();

        $this->table('user')
            ->renameColumn('business_id', 'tax_identity_id')
            ->update();
    }
}
