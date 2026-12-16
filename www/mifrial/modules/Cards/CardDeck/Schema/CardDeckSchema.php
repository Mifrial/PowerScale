<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Schema;

use Mifrial\Cards\CardDeck\Table\CardDeckEntryTable;
use Mifrial\Cards\CardDeck\Table\CardDeckTable;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;

/**
 * Карты модуля Cards/CardDeck для CLI setup и тестов.
 */
final class CardDeckSchema
{
    /**
     * Возвращает class-string карт модуля в порядке зависимостей.
     *
     * @return array<int, class-string<SmartTableDefinition>> Карты.
     */
    public static function getTableClasses(): array
    {
        return [
            CardDeckTable::class,
            CardDeckEntryTable::class,
        ];
    }
}
