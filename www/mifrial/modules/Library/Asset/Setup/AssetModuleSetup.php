<?php

declare(strict_types=1);

namespace Mifrial\Library\Asset\Setup;

use Mifrial\Core\File\Interface\Service\IFiles;
use Mifrial\Core\Kernel\Interface\Service\ILogger;
use Mifrial\Core\Kernel\Interface\Service\IModuleSetup;
use Mifrial\Core\Kernel\Interface\Service\ISetupStep;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Library\Asset\Repository\AssetItemRepository;
use Mifrial\Library\Asset\Schema\AssetSchema;
use Mifrial\Library\Asset\Service\AssetPreviewService;

/**
 * Таблицы библиотеки ассетов и досчёт превью для CLI setup.
 */
final class AssetModuleSetup implements IModuleSetup
{
    /**
     * Создаёт setup.
     *
     * @param AssetItemRepository $itemRepository Строки ассетов.
     * @param AssetPreviewService $previewService Превью.
     * @param IFiles $files Файлы.
     * @param ILogger $logger Журнал.
     *
     * @return void
     */
    public function __construct(
        private readonly AssetItemRepository $itemRepository,
        private readonly AssetPreviewService $previewService,
        private readonly IFiles $files,
        private readonly ILogger $logger,
    ) {
    }

    /**
     * Возвращает карты модуля.
     *
     * @return array<int, class-string<SmartTableDefinition>> Карты.
     */
    public function getTableClasses(): array
    {
        return AssetSchema::getTableClasses();
    }

    /**
     * Досчитывает превью старых ассетов.
     *
     * Коллекции создают потребители, а не библиотека.
     *
     * @return array<int, ISetupStep> Шаги.
     */
    public function getDataSteps(): array
    {
        return [
            new BackfillAssetPreviewsStep(
                $this->itemRepository,
                $this->previewService,
                $this->files,
                $this->logger,
            ),
        ];
    }
}
