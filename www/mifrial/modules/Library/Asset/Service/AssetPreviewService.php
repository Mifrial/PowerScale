<?php

declare(strict_types=1);

namespace Mifrial\Library\Asset\Service;

use Mifrial\Core\File\Dto\FileRecord;
use Mifrial\Core\File\Interface\Service\IFileDerivedStore;
use Mifrial\Core\File\Interface\Service\IFiles;
use Mifrial\Core\Image\Dto\ImageTransformSpec;
use Mifrial\Core\Image\Enum\FitMode;
use Mifrial\Core\Image\Enum\OutputFormat;
use Mifrial\Core\Image\Interface\Service\IImageTransform;
use Mifrial\Core\Kernel\Exception\MifrialException;
use Mifrial\Core\Kernel\Interface\Service\ILogger;

/**
 * Строит уменьшенную производную ассета через Core/Image.
 *
 * Сбой превью не валит создание ассета: менеджер возвращает null, а фронт
 * грузит оригинал. Для setup-шага есть вход без актора.
 */
final class AssetPreviewService
{
    private const MAX_SIDE = 320;

    private const QUALITY = 85;

    private const DERIVED_NAME = 'preview.webp';

    /**
     * Создаёт сервис.
     *
     * @param IFiles $files Файлы текущего актора.
     * @param IFileDerivedStore $derivedStore Файлы без актора для setup.
     * @param IImageTransform $imageTransform Производные картинки.
     * @param ILogger $logger Журнал.
     *
     * @return void
     */
    public function __construct(
        private readonly IFiles $files,
        private readonly IFileDerivedStore $derivedStore,
        private readonly IImageTransform $imageTransform,
        private readonly ILogger $logger,
    ) {
    }

    /**
     * Превью от имени текущего актора.
     *
     * @param FileRecord $source Исходная картинка.
     *
     * @return FileRecord|null Производная или null.
     */
    public function derive(FileRecord $source): ?FileRecord
    {
        return $this->build($source, null);
    }

    /**
     * Превью от имени явно заданного владельца.
     *
     * @param FileRecord $source Исходная картинка.
     * @param int $ownerId Владелец исходника и производной.
     *
     * @return FileRecord|null Производная или null.
     */
    public function deriveForOwner(FileRecord $source, int $ownerId): ?FileRecord
    {
        return $this->build($source, $ownerId);
    }

    /**
     * Копирует, уменьшает и кладёт производную.
     *
     * @param FileRecord $source Исходник.
     * @param int|null $ownerId Владелец или null для текущего актора.
     *
     * @return FileRecord|null Производная или null.
     */
    private function build(FileRecord $source, ?int $ownerId): ?FileRecord
    {
        $copyPath = null;
        $derivedPath = null;

        try {
            $spec = $this->previewSpec($source);
            if (!$spec instanceof ImageTransformSpec) {
                return null;
            }

            $copyPath = $this->temporaryPath();
            if ($copyPath === null) {
                $this->warn($source, 'Asset preview temp file is not created');

                return null;
            }

            if ($ownerId === null) {
                $this->files->copyOwnedTo($source->getPublicId(), $copyPath);
            } else {
                $this->derivedStore->copyForOwner($ownerId, $source->getPublicId(), $copyPath);
            }

            $imageResult = $this->imageTransform->transform($copyPath, $spec);
            $derivedPath = $imageResult->getPath();

            if ($ownerId === null) {
                return $this->files->storeDerived($source->getPublicId(), $derivedPath, self::DERIVED_NAME);
            }

            return $this->derivedStore->storeDerivedForOwner(
                $ownerId,
                $source->getPublicId(),
                $derivedPath,
                self::DERIVED_NAME,
            );
        } catch (MifrialException $failure) {
            $this->warn($source, $failure->getMessage());

            return null;
        } finally {
            if ($copyPath !== null) {
                $this->removeFile($copyPath);
            }

            if ($derivedPath !== null) {
                $this->removeFile($derivedPath);
            }
        }
    }

    /**
     * Рамка превью: длинная сторона 320, пропорции исходника.
     *
     * Пропорции рамки повторяют исходник с точностью до округления, поэтому
     * Cover почти не режет картинку. Маленькие исходники не апскейлятся.
     *
     * @param FileRecord $source Исходник.
     *
     * @return ImageTransformSpec|null Спецификация или null.
     */
    private function previewSpec(FileRecord $source): ?ImageTransformSpec
    {
        $width = $source->getWidth();
        $height = $source->getHeight();
        if ($width === null || $height === null) {
            return null;
        }

        $longSide = max($width, $height);
        if ($longSide <= self::MAX_SIDE) {
            return null;
        }

        if ($width >= $height) {
            $targetWidth = self::MAX_SIDE;
            $targetHeight = $this->scale($height, $longSide);
        } else {
            $targetWidth = $this->scale($width, $longSide);
            $targetHeight = self::MAX_SIDE;
        }

        return new ImageTransformSpec(
            $targetWidth,
            $targetHeight,
            FitMode::Cover,
            OutputFormat::Webp,
            self::QUALITY,
        );
    }

    /**
     * Вторая сторона с сохранением пропорций.
     *
     * Округление у крайних пропорций может дать 0, а рамка требует минимум 1.
     *
     * @param int $side Короткая сторона.
     * @param int $longSide Длинная сторона.
     *
     * @return int Целевая сторона, минимум 1.
     */
    private function scale(int $side, int $longSide): int
    {
        return max(1, (int) round($side * self::MAX_SIDE / $longSide));
    }

    /**
     * Создаёт пустой временный файл.
     *
     * @return string|null Абсолютный путь или null.
     */
    private function temporaryPath(): ?string
    {
        $path = tempnam(sys_get_temp_dir(), 'mifrial-asset-preview-');

        return $path === false ? null : $path;
    }

    /**
     * Удаляет временный файл, если он есть.
     *
     * @param string $path Абсолютный путь.
     *
     * @return void
     */
    private function removeFile(string $path): void
    {
        if (is_file($path)) {
            unlink($path);
        }
    }

    /**
     * Пишет предупреждение о сбое превью.
     *
     * @param FileRecord $source Исходник.
     * @param string $message Причина.
     *
     * @return void
     */
    private function warn(FileRecord $source, string $message): void
    {
        $this->logger->warning('Asset preview is not built', [
            'file' => $source->getPublicId(),
            'reason' => $message,
        ]);
    }
}
