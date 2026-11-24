<?php

declare(strict_types=1);

namespace Mifrial\Library\Asset\Tests;

use Mifrial\Core\File\Dto\FileRecord;
use Mifrial\Core\Image\Enum\FitMode;
use Mifrial\Core\Image\Enum\OutputFormat;
use Mifrial\Core\Image\Exception\ImageTransformException;
use Mifrial\Library\Asset\Service\AssetPreviewService;
use Mifrial\Library\Asset\Tests\Fixture\FileRecordFactory;
use Mifrial\Library\Asset\Tests\Fixture\PreviewDerivedStore;
use Mifrial\Library\Asset\Tests\Fixture\PreviewFiles;
use Mifrial\Library\Asset\Tests\Fixture\PreviewImageTransform;
use Mifrial\Library\Asset\Tests\Fixture\PreviewLogger;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class AssetPreviewServiceTest extends TestCase
{
    /**
     * Альбомная картинка сжимается по длинной стороне.
     *
     * @return void
     */
    public function testLandscapeIsScaledToLongSide(): void
    {
        $source = FileRecordFactory::image(1, 7, 640, 480);
        $derived = FileRecordFactory::image(2, 7, 320, 240, false, true);
        $files = new PreviewFiles($source, $derived);
        $transform = new PreviewImageTransform();
        $logger = new PreviewLogger();
        $service = $this->service($files, new PreviewDerivedStore($source, $derived), $transform, $logger);

        $result = $service->derive($source);

        self::assertSame($derived, $result);
        self::assertSame(1, $transform->calls);
        self::assertNotNull($transform->spec);
        self::assertSame(320, $transform->spec->getWidth());
        self::assertSame(240, $transform->spec->getHeight());
        self::assertSame(FitMode::Cover, $transform->spec->getMode());
        self::assertSame(OutputFormat::Webp, $transform->spec->getFormat());
        self::assertSame(85, $transform->spec->getQuality());
        self::assertSame('preview.webp', $files->storedName);
        self::assertSame([], $logger->entries);
    }

    /**
     * Портрет меняет стороны местами.
     *
     * @return void
     */
    public function testPortraitIsScaledToLongSide(): void
    {
        $source = FileRecordFactory::image(1, 7, 480, 640);
        $derived = FileRecordFactory::image(2, 7, 240, 320, false, true);
        $transform = new PreviewImageTransform();
        $service = $this->service(
            new PreviewFiles($source, $derived),
            new PreviewDerivedStore($source, $derived),
            $transform,
            new PreviewLogger(),
        );

        self::assertSame($derived, $service->derive($source));
        self::assertNotNull($transform->spec);
        self::assertSame(240, $transform->spec->getWidth());
        self::assertSame(320, $transform->spec->getHeight());
    }

    /**
     * Маленький исходник не апскейлится и не идёт в драйвер.
     *
     * @return void
     */
    public function testSmallImageIsNotUpscaled(): void
    {
        $source = FileRecordFactory::image(1, 7, 200, 120);
        $derived = FileRecordFactory::image(2, 7, 200, 120, false, true);
        $transform = new PreviewImageTransform();
        $logger = new PreviewLogger();
        $service = $this->service(
            new PreviewFiles($source, $derived),
            new PreviewDerivedStore($source, $derived),
            $transform,
            $logger,
        );

        self::assertNull($service->derive($source));
        self::assertSame(0, $transform->calls);
        self::assertSame([], $logger->entries);
    }

    /**
     * Сбой драйвера даёт null, предупреждение и убирает временный файл.
     *
     * @return void
     */
    public function testImageFailureIsQuietAndCleansTemporaryFile(): void
    {
        $source = FileRecordFactory::image(1, 7, 640, 480);
        $derived = FileRecordFactory::image(2, 7, 320, 240, false, true);
        $files = new PreviewFiles($source, $derived);
        $transform = new PreviewImageTransform(new ImageTransformException('driver failed'));
        $logger = new PreviewLogger();
        $service = $this->service($files, new PreviewDerivedStore($source, $derived), $transform, $logger);

        self::assertNull($service->derive($source));
        self::assertCount(1, $logger->entries);
        self::assertSame('warning', $logger->entries[0]['level']);
        self::assertNotNull($files->copiedTo);
        self::assertFileDoesNotExist($files->copiedTo);
    }

    /**
     * Сбой хранилища (не FileException) тоже soft-fail.
     *
     * @return void
     */
    public function testStorageFailureIsQuiet(): void
    {
        $source = FileRecordFactory::image(1, 7, 640, 480);
        $derived = FileRecordFactory::image(2, 7, 320, 240, false, true);
        $files = new PreviewFiles($source, $derived, true);
        $logger = new PreviewLogger();
        $service = $this->service(
            $files,
            new PreviewDerivedStore($source, $derived),
            new PreviewImageTransform(),
            $logger,
        );

        self::assertNull($service->derive($source));
        self::assertCount(1, $logger->entries);
        self::assertSame('warning', $logger->entries[0]['level']);
    }

    /**
     * Ошибка кода не превращается в «нет превью».
     *
     * @return void
     */
    public function testNonMifrialFailureIsNotSwallowed(): void
    {
        $source = FileRecordFactory::image(1, 7, 640, 480);
        $derived = FileRecordFactory::image(2, 7, 320, 240, false, true);
        $transform = new PreviewImageTransform(new RuntimeException('bug'));
        $service = $this->service(
            new PreviewFiles($source, $derived),
            new PreviewDerivedStore($source, $derived),
            $transform,
            new PreviewLogger(),
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('bug');
        $service->derive($source);
    }

    /**
     * Backfill идёт через системный порт с явным владельцем.
     *
     * @return void
     */
    public function testDeriveForOwnerUsesSystemStore(): void
    {
        $source = FileRecordFactory::image(1, 7, 640, 480);
        $derived = FileRecordFactory::image(2, 7, 320, 240, false, true);
        $files = new PreviewFiles($source, $derived);
        $store = new PreviewDerivedStore($source, $derived);
        $service = $this->service($files, $store, new PreviewImageTransform(), new PreviewLogger());

        self::assertSame($derived, $service->deriveForOwner($source, 7));
        self::assertNull($files->copiedTo);
        self::assertSame(7, $store->ownerId);
    }

    /**
     * Собирает сервис превью.
     *
     * @param PreviewFiles $files Файлы актора.
     * @param PreviewDerivedStore $store Системный вход.
     * @param PreviewImageTransform $transform Порт Image.
     * @param PreviewLogger $logger Журнал.
     *
     * @return AssetPreviewService Сервис.
     */
    private function service(
        PreviewFiles $files,
        PreviewDerivedStore $store,
        PreviewImageTransform $transform,
        PreviewLogger $logger,
    ): AssetPreviewService {
        return new AssetPreviewService($files, $store, $transform, $logger);
    }
}
