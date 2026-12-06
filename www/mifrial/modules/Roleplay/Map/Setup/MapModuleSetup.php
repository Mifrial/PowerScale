<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Setup;

use Mifrial\Core\Kernel\Interface\Service\IModuleSetup;
use Mifrial\Core\Kernel\Interface\Service\ISetupStep;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Library\Asset\Interface\Service\IAssetCollections;
use Mifrial\Library\Asset\Interface\Service\IAssetLookup;
use Mifrial\Roleplay\Map\Schema\MapSchema;

/**
 * Таблицы карт для CLI setup.
 */
final class MapModuleSetup implements IModuleSetup
{
    /**
     * Создаёт setup.
     *
     * @param ISmartTableGateway $smartTableGateway Шлюз таблиц.
     * @param IAssetCollections $assetCollections Коллекции ассетов.
     * @param IAssetLookup $assetLookup Ассеты библиотеки.
     *
     * @return void
     */
    public function __construct(
        private readonly ISmartTableGateway $smartTableGateway,
        private readonly IAssetCollections $assetCollections,
        private readonly IAssetLookup $assetLookup,
    ) {
    }

    /**
     * Возвращает карты модуля.
     *
     * @return array<int, class-string<SmartTableDefinition>> Карты.
     */
    public function getTableClasses(): array
    {
        return MapSchema::getTableClasses();
    }

    /**
     * Возвращает шаги данных.
     *
     * @return array<int, ISetupStep> Шаги.
     */
    public function getDataSteps(): array
    {
        return [
            new BackfillMapLibrariesStep($this->smartTableGateway),
            new BackfillMapSymbolNodesStep($this->smartTableGateway, $this->assetLookup),
            new SeedMapAssetCollectionsStep($this->assetCollections),
        ];
    }
}
