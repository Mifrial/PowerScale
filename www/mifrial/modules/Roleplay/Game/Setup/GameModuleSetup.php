<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Setup;

use Mifrial\Core\Kernel\Interface\Service\IModuleSetup;
use Mifrial\Core\Kernel\Interface\Service\ISetupStep;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Roleplay\Game\Schema\GameActionSchema;
use Mifrial\Roleplay\Game\Schema\GameActiveEffectSchema;
use Mifrial\Roleplay\Game\Schema\GameActiveSpellSchema;
use Mifrial\Roleplay\Game\Schema\GameAdmissionSchema;
use Mifrial\Roleplay\Game\Schema\GameBattleSchema;
use Mifrial\Roleplay\Game\Schema\GameBestiaryPackSchema;
use Mifrial\Roleplay\Game\Schema\GameCheckSchema;
use Mifrial\Roleplay\Game\Schema\GameChronicleSchema;
use Mifrial\Roleplay\Game\Schema\GameCommandSchema;
use Mifrial\Roleplay\Game\Schema\GameDeliverySchema;
use Mifrial\Roleplay\Game\Schema\GameEconomySchema;
use Mifrial\Roleplay\Game\Schema\GameMapFolderSchema;
use Mifrial\Roleplay\Game\Schema\GameMapSchema;
use Mifrial\Roleplay\Game\Schema\GameNpcFolderSchema;
use Mifrial\Roleplay\Game\Schema\GameNpcTagColorSchema;
use Mifrial\Roleplay\Game\Schema\GameNpcTagSchema;
use Mifrial\Roleplay\Game\Schema\GameProcessSchema;
use Mifrial\Roleplay\Game\Schema\GameSceneFolderSchema;
use Mifrial\Roleplay\Game\Schema\GameSceneSchema;
use Mifrial\Roleplay\Game\Schema\GameSchema;

/**
 * Карта Game для CLI setup.
 */
final class GameModuleSetup implements IModuleSetup
{
    /**
     * Создаёт setup.
     *
     * @param ISmartTableGateway $smartTableGateway Шлюз таблиц.
     *
     * @return void
     */
    public function __construct(
        private readonly ISmartTableGateway $smartTableGateway,
    ) {
    }

    /**
     * Возвращает карты модуля.
     *
     * @return array<int, class-string<SmartTableDefinition>> Карты.
     */
    public function getTableClasses(): array
    {
        return array_merge(
            GameSchema::getTableClasses(),
            GameAdmissionSchema::getTableClasses(),
            GameChronicleSchema::getTableClasses(),
            GameEconomySchema::getTableClasses(),
            GameSceneSchema::getTableClasses(),
            GameSceneFolderSchema::getTableClasses(),
            GameMapSchema::getTableClasses(),
            GameMapFolderSchema::getTableClasses(),
            GameBattleSchema::getTableClasses(),
            GameActiveSpellSchema::getTableClasses(),
            GameActiveEffectSchema::getTableClasses(),
            GameProcessSchema::getTableClasses(),
            GameActionSchema::getTableClasses(),
            GameCheckSchema::getTableClasses(),
            GameCommandSchema::getTableClasses(),
            GameDeliverySchema::getTableClasses(),
            GameNpcTagSchema::getTableClasses(),
            GameNpcTagColorSchema::getTableClasses(),
            GameNpcFolderSchema::getTableClasses(),
            GameBestiaryPackSchema::getTableClasses(),
        );
    }

    /**
     * Снимает NPC-состояния без id.
     *
     * @return array<int, ISetupStep> Шаги.
     */
    public function getDataSteps(): array
    {
        return [
            new DropUnidentifiedNpcStatesStep($this->smartTableGateway),
            new AlignGameActionColumnsStep($this->smartTableGateway),
            new AlignGameActionStrikeColumnsStep($this->smartTableGateway),
            new AlignGameSceneColumnsStep($this->smartTableGateway),
            new EnableGridForFreeformScenesStep($this->smartTableGateway),
            new AlignGameBattleColumnsStep($this->smartTableGateway),
            new AlignGameNpcColumnsStep($this->smartTableGateway),
        ];
    }
}
