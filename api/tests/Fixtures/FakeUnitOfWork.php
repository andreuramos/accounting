<?php

namespace Test\Fixtures;

use App\Application\Service\UnitOfWorkInterface;

class FakeUnitOfWork implements UnitOfWorkInterface
{
    public int $timesRun = 0;
    public bool $isRunning = false;

    public function run(callable $work): mixed
    {
        $this->timesRun++;
        $this->isRunning = true;
        try {
            return $work();
        } finally {
            $this->isRunning = false;
        }
    }
}
