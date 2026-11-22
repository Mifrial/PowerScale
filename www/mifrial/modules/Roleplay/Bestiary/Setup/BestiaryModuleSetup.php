<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Setup;

use Mifrial\Core\Kernel\Interface\Service\IModuleSetup;
use Mifrial\Core\Kernel\Interface\Service\ISetupStep;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Roleplay\Bestiary\Schema\BestiarySchema;

/**
 * Таблица существ для CLI setup.
 */
final class BestiaryModuleSetup implements IModuleSetup
{
    /**
     * Возвращает карты модуля.
     *
     * @return array<int, class-string<SmartTableDefinition>> Карты.
     */
    public function getTableClasses(): array
    {
        return BestiarySchema::getTableClasses();
    }

    /**
     * Данные существ создаёт автор через редактор, а не установка.
     *
     * @return array<int, ISetupStep> Пустой список.
     */
    public function getDataSteps(): array
    {
        return [];
    }
}
