<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Schema;

use Mifrial\Core\SmartTable\Interface\Service\IOpenedSchema;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Roleplay\Game\Table\GameBestiaryPackTable;

/**
 * Карта подключённых паков бестиария: DDL своей таблицы.
 */
final class GameBestiaryPackSchema
{
    /**
     * Создаёт установщик.
     *
     * @param IOpenedSchema $schema DDL таблицы.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedSchema $schema,
    ) {
    }

    /**
     * Возвращает class-string карт.
     *
     * @return array<int, class-string<SmartTableDefinition>> Карты.
     */
    public static function getTableClasses(): array
    {
        return [
            GameBestiaryPackTable::class,
        ];
    }

    /**
     * Приводит таблицу к текущей карте.
     *
     * @return void
     */
    public function install(): void
    {
        if ($this->schema->exists()) {
            $this->schema->updateTable();

            return;
        }

        $this->schema->createTable();
    }
}
