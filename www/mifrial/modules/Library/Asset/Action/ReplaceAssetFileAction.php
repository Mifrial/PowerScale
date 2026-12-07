<?php

declare(strict_types=1);

namespace Mifrial\Library\Asset\Action;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Library\Asset\Dto\Action\ReplaceAssetFileInput;
use Mifrial\Library\Asset\Service\AssetHttpService;

/**
 * HTTP-обработчик подмены картинки ассета.
 */
final class ReplaceAssetFileAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param AssetHttpService $service Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly AssetHttpService $service,
    ) {
    }

    /**
     * Выполняет сценарий.
     *
     * @param ReplaceAssetFileInput $input JSON.
     *
     * @return array<string, mixed> Обновлённый ассет.
     *
     * @throws ActionException Если актора нет, правка запрещена или файл недопустим.
     */
    public function handle(ReplaceAssetFileInput $input): array
    {
        return $this->service->replaceFile($input);
    }
}
