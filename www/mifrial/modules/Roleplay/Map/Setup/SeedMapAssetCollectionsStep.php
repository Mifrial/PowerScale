<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Setup;

use Mifrial\Core\Kernel\Interface\Service\ISetupStep;
use Mifrial\Library\Asset\Exception\AssetInvalidException;
use Mifrial\Library\Asset\Interface\Service\IAssetCollections;
use Mifrial\Roleplay\Map\Value\MapAssetCollections;

/**
 * Заводит коллекцию символов карты в библиотеке ассетов.
 */
final class SeedMapAssetCollectionsStep implements ISetupStep
{
    /**
     * Создаёт шаг.
     *
     * @param IAssetCollections $assetCollections Порт коллекций.
     *
     * @return void
     */
    public function __construct(
        private readonly IAssetCollections $assetCollections,
    ) {
    }

    /**
     * Возвращает стабильный id шага.
     *
     * @return string Ключ шага.
     */
    public function getId(): string
    {
        return 'Roleplay/Map:seed.asset-collections';
    }

    /**
     * Создаёт коллекции, если их ещё нет.
     *
     * @return void
     *
     * @throws AssetInvalidException Если код или подпись коллекции недопустимы.
     */
    public function run(): void
    {
        foreach (MapAssetCollections::getTitles() as $code => $title) {
            $this->assetCollections->ensure(MapAssetCollections::MODULE, $code, $title);
        }
    }
}
