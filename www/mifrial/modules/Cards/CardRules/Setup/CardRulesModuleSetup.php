<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Setup;

use Mifrial\Cards\CardRules\Interface\Service\ICardGuideAdmin;
use Mifrial\Cards\CardRules\Schema\CardRulesSchema;
use Mifrial\Core\Kernel\Interface\Service\IModuleSetup;
use Mifrial\Core\Kernel\Interface\Service\ISetupStep;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;

/**
 * Карта CardRules для CLI setup.
 */
final class CardRulesModuleSetup implements IModuleSetup
{
    /**
     * Создаёт setup.
     *
     * @param ICardGuideAdmin $cardGuideAdmin Админский порт правил для seed-шага.
     *
     * @return void
     */
    public function __construct(
        private readonly ICardGuideAdmin $cardGuideAdmin,
    ) {
    }

    /**
     * Возвращает карты модуля.
     *
     * @return array<int, class-string<SmartTableDefinition>> Карты.
     */
    public function getTableClasses(): array
    {
        return CardRulesSchema::getTableClasses();
    }

    /**
     * Возвращает data-шаг seed разделов DKI.
     *
     * @return array<int, ISetupStep> Шаги.
     */
    public function getDataSteps(): array
    {
        return [new SeedDkiGuideStep($this->cardGuideAdmin)];
    }
}
