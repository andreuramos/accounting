<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateAttachmentTable extends AbstractMigration
{
    public function change(): void
    {
        $this->table('attachment')
            ->addColumn('account_id', 'integer', ['signed' => false])
            ->addColumn('transaction_id', 'integer', ['signed' => false])
            ->addColumn('filename', 'string', ['limit' => 255])
            ->addColumn('mime_type', 'string', ['limit' => 100])
            ->addColumn('size_bytes', 'integer', ['signed' => false])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('account_id', 'account', 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('transaction_id', 'transaction', 'id', ['delete' => 'CASCADE'])
            ->addIndex(['account_id', 'transaction_id'])
            ->create();
    }
}
