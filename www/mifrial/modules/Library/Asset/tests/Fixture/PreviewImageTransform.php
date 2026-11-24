<?php

declare(strict_types=1);

namespace Mifrial\Library\Asset\Tests\Fixture;

use Mifrial\Core\Image\Dto\ImageResult;
use Mifrial\Core\Image\Dto\ImageTransformSpec;
use Mifrial\Core\Image\Exception\ImageTransformException;
use Mifrial\Core\Image\Interface\Service\IImageTransform;
use Throwable;

/**
 * Порт Image для тестов: запоминает спеку и отдаёт временный файл.
 */
final class PreviewImageTransform implements IImageTransform
{
    /**
     * Последняя спецификация.
     *
     * @var ImageTransformSpec|null
     */
    public ?ImageTransformSpec $spec = null;

    /**
     * Число вызовов.
     *
     * @var int
     */
    public int $calls = 0;

    /**
     * Создаёт заглушку.
     *
     * @param Throwable|null $failure Сбой драйвера или null.
     *
     * @return void
     */
    public function __construct(
        private readonly ?Throwable $failure = null,
    ) {
    }

    /**
     * Пишет фиктивный результат.
     *
     * @param string $sourcePath Исходник.
     * @param ImageTransformSpec $spec Параметры.
     *
     * @return ImageResult Результат.
     *
     * @throws Throwable Если включён сбой.
     */
    public function transform(string $sourcePath, ImageTransformSpec $spec): ImageResult
    {
        $this->calls++;
        $this->spec = $spec;

        if ($this->failure instanceof Throwable) {
            throw $this->failure;
        }

        $path = tempnam(sys_get_temp_dir(), 'opencode-asset-preview-result-');
        if ($path === false) {
            throw new ImageTransformException('Cannot create a temporary result');
        }

        file_put_contents($path, 'webp');

        return new ImageResult(
            $path,
            'image/webp',
            $spec->getWidth(),
            $spec->getHeight(),
            4,
        );
    }
}
