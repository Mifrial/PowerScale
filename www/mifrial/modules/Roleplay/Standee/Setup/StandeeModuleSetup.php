<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Setup;

use Mifrial\Core\Kernel\Interface\Service\IModuleSetup;
use Mifrial\Core\Kernel\Interface\Service\ISetupStep;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Library\Asset\Interface\Service\IAssetCollections;
use Mifrial\Roleplay\Standee\Schema\StandeeSchema;

/**
 * Таблицы Standee для CLI setup.
 */
final class StandeeModuleSetup implements IModuleSetup
{
    /**
     * Создаёт setup.
     *
     * @param IAssetCollections $assetCollections Коллекции ассетов.
     *
     * @return void
     */
    public function __construct(
        private readonly IAssetCollections $assetCollections,
    ) {
    }

    /**
     * Возвращает карты модуля.
     *
     * @return array<int, class-string<SmartTableDefinition>> Карты.
     */
    public function getTableClasses(): array
    {
        return StandeeSchema::getTableClasses();
    }

    /**
     * Возвращает шаги данных.
     *
     * @return array<int, ISetupStep> Шаги.
     */
    public function getDataSteps(): array
    {
        return [
            new SeedStandeeAssetCollectionsStep($this->assetCollections),
        ];
    }
}
