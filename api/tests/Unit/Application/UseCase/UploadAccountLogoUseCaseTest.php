<?php

namespace Test\Unit\Application\UseCase;

use App\Application\UseCase\UploadAccountLogo\UploadAccountLogoCommand;
use App\Application\UseCase\UploadAccountLogo\UploadAccountLogoUseCase;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\Service\FileSaverInterface;
use App\Domain\ValueObject\Id;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Test\Fixtures\Image;

class UploadAccountLogoUseCaseTest extends TestCase
{
    use ProphecyTrait;

    public function test_saves_the_logo_named_after_the_account(): void
    {
        $fileSaver = $this->prophesize(FileSaverInterface::class);
        $png = Image::png();

        $fileSaver->__invoke($png, '3-logo')->shouldBeCalled()->willReturn('tmp/3-logo');

        (new UploadAccountLogoUseCase($fileSaver->reveal()))(new UploadAccountLogoCommand(new Id(3), $png));
    }

    public function test_does_not_save_an_invalid_logo(): void
    {
        $fileSaver = $this->prophesize(FileSaverInterface::class);
        $fileSaver->__invoke(Argument::cetera())->shouldNotBeCalled();

        $this->expectException(InvalidArgumentException::class);

        (new UploadAccountLogoUseCase($fileSaver->reveal()))(new UploadAccountLogoCommand(new Id(3), 'not an image'));
    }
}
