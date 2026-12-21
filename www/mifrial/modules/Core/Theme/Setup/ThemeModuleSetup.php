<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Setup;

use Mifrial\Core\Kernel\Interface\Service\IModuleSetup;
use Mifrial\Core\Kernel\Interface\Service\ISetupStep;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Core\Theme\Schema\ThemeSchema;

/**
 * Карты Theme для CLI setup.
 */
final class ThemeModuleSetup implements IModuleSetup
{
    /**
     * Возвращает карты модуля в порядке установки.
     *
     * @return array<int, class-string<SmartTableDefinition>> Карты.
     */
    public function getTableClasses(): array
    {
        return ThemeSchema::getTableClasses();
    }

    /**
     * Seed тем — не этот заход.
     *
     * @return array<int, ISetupStep> Пустой список.
     */
    public function getDataSteps(): array
    {
        return [];
    }
}
