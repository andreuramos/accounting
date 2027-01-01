<?php

namespace App\Infrastructure\Service;

use App\Application\Service\UnitOfWorkInterface;

class MysqlUnitOfWork implements UnitOfWorkInterface
{
    public function __construct(
        private readonly \PDO $pdo,
    ) {
    }

    public function run(callable $work): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $work();
            $this->pdo->commit();

            return $result;
        } catch (\Throwable $throwable) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $throwable;
        }
    }
}
