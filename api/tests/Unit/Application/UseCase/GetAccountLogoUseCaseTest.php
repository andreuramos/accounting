<?php

namespace Test\Unit\Application\UseCase;

use App\Application\UseCase\GetAccountLogo\GetAccountLogoCommand;
use App\Application\UseCase\GetAccountLogo\GetAccountLogoUseCase;
use App\Domain\Service\FileReaderInterface;
use App\Domain\ValueObject\Id;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use Test\Fixtures\Image;

class GetAccountLogoUseCaseTest extends TestCase
{
    use ProphecyTrait;

    public function test_returns_the_logo_of_the_account(): void
    {
        $fileReader = $this->prophesize(FileReaderInterface::class);
        $jpeg = Image::jpeg();
        $fileReader->__invoke('3-logo')->willReturn($jpeg);

        $logo = (new GetAccountLogoUseCase($fileReader->reveal()))(new GetAccountLogoCommand(new Id(3)));

        $this->assertSame($jpeg, $logo->content);
        $this->assertSame('image/jpeg', $logo->mimeType);
    }

    public function test_returns_null_when_the_account_has_no_logo(): void
    {
        $fileReader = $this->prophesize(FileReaderInterface::class);
        $fileReader->__invoke('3-logo')->willReturn(null);

        $logo = (new GetAccountLogoUseCase($fileReader->reveal()))(new GetAccountLogoCommand(new Id(3)));

        $this->assertNull($logo);
    }
}
