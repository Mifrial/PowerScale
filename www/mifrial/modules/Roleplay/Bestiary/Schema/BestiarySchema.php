<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Schema;

use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Roleplay\Bestiary\Table\BestiaryCreatureTable;
use Mifrial\Roleplay\Bestiary\Table\BestiaryCreatureTagTable;
use Mifrial\Roleplay\Bestiary\Table\BestiaryPackCreatureTable;
use Mifrial\Roleplay\Bestiary\Table\BestiaryPackSectionTable;
use Mifrial\Roleplay\Bestiary\Table\BestiaryPackTable;
use Mifrial\Roleplay\Bestiary\Table\BestiaryPackVariationTable;

/**
 * Карты модуля Roleplay/Bestiary для CLI setup и тестов.
 */
final class BestiarySchema
{
    /**
     * Возвращает class-string карт модуля в порядке зависимостей.
     *
     * @return array<int, class-string<SmartTableDefinition>> Карты.
     */
    public static function getTableClasses(): array
    {
        return [
            BestiaryCreatureTable::class,
            BestiaryCreatureTagTable::class,
            BestiaryPackTable::class,
            BestiaryPackSectionTable::class,
            BestiaryPackVariationTable::class,
            BestiaryPackCreatureTable::class,
        ];
    }
}
