<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Schema;

use Mifrial\Cards\CardTable\Table\CardCounterTable;
use Mifrial\Cards\CardTable\Table\CardInstanceTable;
use Mifrial\Cards\CardTable\Table\CardLinkTable;
use Mifrial\Cards\CardTable\Table\CardOverrideTable;
use Mifrial\Cards\CardTable\Table\CardTableDeliveryTable;
use Mifrial\Cards\CardTable\Table\CardTableOfferTable;
use Mifrial\Cards\CardTable\Table\CardTableSeatTable;
use Mifrial\Cards\CardTable\Table\CardTableSetupTable;
use Mifrial\Cards\CardTable\Table\CardTableTable;
use Mifrial\Cards\CardTable\Table\CardZoneTable;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;

/**
 * Карты модуля Cards/CardTable для CLI setup и тестов.
 */
final class CardTableSchema
{
    /**
     * Возвращает class-string карт модуля в порядке зависимостей.
     *
     * @return array<int, class-string<SmartTableDefinition>> Карты.
     */
    public static function getTableClasses(): array
    {
        return [
            CardTableTable::class,
            CardTableSeatTable::class,
            CardTableSetupTable::class,
            CardZoneTable::class,
            CardInstanceTable::class,
            CardCounterTable::class,
            CardOverrideTable::class,
            CardLinkTable::class,
            CardTableOfferTable::class,
            CardTableDeliveryTable::class,
        ];
    }
}
