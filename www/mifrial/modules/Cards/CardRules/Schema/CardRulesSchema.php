<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Schema;

use Mifrial\Cards\CardRules\Table\CardGuideSectionTable;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;

/**
 * Карта модуля Cards/CardRules для CLI setup и тестов.
 */
final class CardRulesSchema
{
    /**
     * Возвращает class-string карты модуля.
     *
     * @return array<int, class-string<SmartTableDefinition>> Карты.
     */
    public static function getTableClasses(): array
    {
        return [
            CardGuideSectionTable::class,
        ];
    }
}
