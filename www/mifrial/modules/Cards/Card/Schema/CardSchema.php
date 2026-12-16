<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Schema;

use Mifrial\Cards\Card\Table\CardRulesetTable;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;

/**
 * Карты модуля Cards/Card для CLI setup и тестов.
 */
final class CardSchema
{
    /**
     * Возвращает class-string карт модуля в порядке зависимостей.
     *
     * @return array<int, class-string<SmartTableDefinition>> Карты.
     */
    public static function getTableClasses(): array
    {
        return [
            CardRulesetTable::class,
        ];
    }
}
