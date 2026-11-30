<?php

namespace App\Infrastructure\Command;

use App\Infrastructure\Service\RedisEventQueue;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class RetryFailedEventsCommand extends Command
{
    public function __construct(private readonly RedisEventQueue $queue)
    {
        parent::__construct('events:retry-failed');
    }

    protected function configure()
    {
        $this->setDescription('Queues the failed events again, with their attempts reset');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $retried = $this->queue->retryFailed();
        $left = $this->queue->size(RedisEventQueue::FAILED);

        $output->writeln("Queued $retried failed events again, $left left that cannot be processed");

        return Command::SUCCESS;
    }
}
