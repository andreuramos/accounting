<?php

namespace App\Infrastructure\Repository;

use App\Domain\Entities\Attachment;
use App\Domain\Repository\AttachmentRepositoryInterface;
use App\Domain\ValueObject\AttachmentType;
use App\Domain\ValueObject\Id;
use PDO;

class MysqlAttachmentRepository implements AttachmentRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function save(Attachment $attachment): Id
    {
        $this->pdo->prepare(
            'INSERT INTO attachment (account_id, transaction_id, filename, mime_type, size_bytes) ' .
            'VALUES (:account_id, :transaction_id, :filename, :mime_type, :size_bytes)'
        )->execute([
            'account_id' => $attachment->accountId->getInt(),
            'transaction_id' => $attachment->transactionId->getInt(),
            'filename' => $attachment->filename,
            'mime_type' => $attachment->type->value,
            'size_bytes' => $attachment->sizeBytes,
        ]);

        return new Id((int) $this->pdo->lastInsertId());
    }

    public function findById(Id $accountId, Id $transactionId, Id $attachmentId): ?Attachment
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM attachment WHERE account_id = :account_id AND transaction_id = :transaction_id ' .
            'AND id = :id'
        );
        $stmt->execute([
            'account_id' => $accountId->getInt(),
            'transaction_id' => $transactionId->getInt(),
            'id' => $attachmentId->getInt(),
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return false === $row ? null : $this->toAttachment($row);
    }

    public function findByTransaction(Id $accountId, Id $transactionId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM attachment WHERE account_id = :account_id AND transaction_id = :transaction_id ' .
            'ORDER BY id'
        );
        $stmt->execute(['account_id' => $accountId->getInt(), 'transaction_id' => $transactionId->getInt()]);

        return array_map($this->toAttachment(...), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function countByTransactions(Id $accountId, array $transactionIds): array
    {
        if ([] === $transactionIds) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($transactionIds), '?'));
        $stmt = $this->pdo->prepare(
            'SELECT transaction_id, COUNT(*) FROM attachment WHERE account_id = ? ' .
            "AND transaction_id IN ($placeholders) GROUP BY transaction_id"
        );
        $stmt->execute([$accountId->getInt(), ...array_map(fn (Id $id) => $id->getInt(), $transactionIds)]);

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    public function delete(Attachment $attachment): void
    {
        $this->pdo->prepare('DELETE FROM attachment WHERE account_id = :account_id AND id = :id')->execute([
            'account_id' => $attachment->accountId->getInt(),
            'id' => $attachment->id->getInt(),
        ]);
    }

    private function toAttachment(array $row): Attachment
    {
        return new Attachment(
            new Id((int) $row['id']),
            new Id((int) $row['account_id']),
            new Id((int) $row['transaction_id']),
            $row['filename'],
            AttachmentType::from($row['mime_type']),
            (int) $row['size_bytes'],
        );
    }
}
