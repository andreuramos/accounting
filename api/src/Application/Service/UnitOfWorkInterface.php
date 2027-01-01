<?php

namespace App\Application\Service;

interface UnitOfWorkInterface
{
    /**
     * Everything the work writes is saved together, or nothing is when it throws.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function run(callable $work): mixed;
}
