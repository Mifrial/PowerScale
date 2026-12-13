<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Setup;

use Mifrial\Core\Kernel\Interface\Service\ISetupStep;
use Mifrial\Library\Asset\Exception\AssetInvalidException;
use Mifrial\Library\Asset\Interface\Service\IAssetCollections;
use Mifrial\Roleplay\Standee\Value\StandeeAssetCollections;

/**
 * Заводит коллекцию кадров моделек в библиотеке ассетов.
 */
final class SeedStandeeAssetCollectionsStep implements ISetupStep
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
        return 'Roleplay/Standee:seed.asset-collections';
    }

    /**
     * Создаёт коллекцию, если её ещё нет.
     *
     * @return void
     *
     * @throws AssetInvalidException Если код или подпись коллекции недопустимы.
     */
    public function run(): void
    {
        $this->assetCollections->ensure(
            StandeeAssetCollections::MODULE,
            StandeeAssetCollections::FRAMES,
            StandeeAssetCollections::FRAMES_TITLE,
        );
    }
}
