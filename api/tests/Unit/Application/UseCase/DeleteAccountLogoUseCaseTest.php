<?php

namespace Test\Unit\Application\UseCase;

use App\Application\UseCase\DeleteAccountLogo\DeleteAccountLogoCommand;
use App\Application\UseCase\DeleteAccountLogo\DeleteAccountLogoUseCase;
use App\Domain\Service\FileDeleterInterface;
use App\Domain\ValueObject\Id;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;

class DeleteAccountLogoUseCaseTest extends TestCase
{
    use ProphecyTrait;

    public function test_deletes_the_logo_of_the_account(): void
    {
        $fileDeleter = $this->prophesize(FileDeleterInterface::class);

        $fileDeleter->__invoke('3-logo')->shouldBeCalled();

        (new DeleteAccountLogoUseCase($fileDeleter->reveal()))(new DeleteAccountLogoCommand(new Id(3)));
    }
}
