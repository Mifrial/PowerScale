<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Setup;

use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\Card\Schema\CardSchema;
use Mifrial\Core\Kernel\Interface\Service\IModuleSetup;
use Mifrial\Core\Kernel\Interface\Service\ISetupStep;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;

/**
 * Карта Card для CLI setup.
 */
final class CardModuleSetup implements IModuleSetup
{
    /**
     * Создаёт setup.
     *
     * @param IRuleSetManifests $ruleSetManifests Порт манифестов для seed-шага.
     *
     * @return void
     */
    public function __construct(
        private readonly IRuleSetManifests $ruleSetManifests,
    ) {
    }

    /**
     * Возвращает карты модуля.
     *
     * @return array<int, class-string<SmartTableDefinition>> Карты.
     */
    public function getTableClasses(): array
    {
        return CardSchema::getTableClasses();
    }

    /**
     * Возвращает data-шаг seed DKI.
     *
     * @return array<int, ISetupStep> Шаги.
     */
    public function getDataSteps(): array
    {
        return [new SeedDkiManifestStep($this->ruleSetManifests)];
    }
}
