<?php

namespace App\Application\Listeners;

use App\Domain\Events\Event;

interface EventListenerInterface
{
    public function __invoke(Event $event): void;
}
