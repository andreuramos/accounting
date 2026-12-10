<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class DropNameFromTaxIdentity extends AbstractMigration
{
    public function up(): void
    {
        $this->table('tax_identity')->removeColumn('name')->update();
    }

    public function down(): void
    {
        $this->table('tax_identity')->addColumn('name', 'string', ['null' => true, 'after' => 'business_id'])->update();
        $this->execute(
            'UPDATE tax_identity JOIN business ON business.id = tax_identity.business_id ' .
            'SET tax_identity.name = business.name'
        );
    }
}
