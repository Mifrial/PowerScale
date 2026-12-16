<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Schema;

use Mifrial\Cards\CardSet\Table\CardDefinitionTable;
use Mifrial\Cards\CardSet\Table\CardSetTable;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;

/**
 * Карты модуля Cards/CardSet для CLI setup и тестов.
 */
final class CardSetSchema
{
    /**
     * Возвращает class-string карт модуля в порядке зависимостей.
     *
     * @return array<int, class-string<SmartTableDefinition>> Карты.
     */
    public static function getTableClasses(): array
    {
        return [
            CardSetTable::class,
            CardDefinitionTable::class,
        ];
    }
}
