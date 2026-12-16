<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Setup;

use Mifrial\Cards\CardDeck\Schema\CardDeckSchema;
use Mifrial\Core\Kernel\Interface\Service\IModuleSetup;
use Mifrial\Core\Kernel\Interface\Service\ISetupStep;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;

/**
 * Карта CardDeck для CLI setup.
 */
final class CardDeckModuleSetup implements IModuleSetup
{
    /**
     * Возвращает карты модуля.
     *
     * @return array<int, class-string<SmartTableDefinition>> Карты.
     */
    public function getTableClasses(): array
    {
        return CardDeckSchema::getTableClasses();
    }

    /**
     * Data-шагов нет.
     *
     * @return array<int, ISetupStep> Пустой список.
     */
    public function getDataSteps(): array
    {
        return [];
    }
}
