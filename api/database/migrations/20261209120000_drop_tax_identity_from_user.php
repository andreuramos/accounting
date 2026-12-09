<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class DropTaxIdentityFromUser extends AbstractMigration
{
    public function up(): void
    {
        $this->table('user')->removeColumn('tax_identity_id')->update();
    }

    public function down(): void
    {
        $this->table('user')
            ->addColumn('tax_identity_id', 'integer', ['null' => true, 'after' => 'refresh_token'])
            ->update();
        $this->execute(
            'UPDATE user ' .
            'JOIN account ON account.id = user.account_id ' .
            'JOIN tax_identity AS current ON current.id = ' .
            '(SELECT MAX(latest.id) FROM tax_identity AS latest WHERE latest.business_id = account.business_id) ' .
            'SET user.tax_identity_id = current.id'
        );
    }
}
