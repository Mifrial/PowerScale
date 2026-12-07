<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Schema;

use Mifrial\Core\SmartTable\Interface\Service\IOpenedSchema;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Roleplay\Game\Table\GameMapTable;

/**
 * Карта набора карт игры: DDL своей таблицы.
 */
final class GameMapSchema
{
    /**
     * Создаёт установщик.
     *
     * @param IOpenedSchema $mapSchema DDL карт игры.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedSchema $mapSchema,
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
            GameMapTable::class,
        ];
    }

    /**
     * Приводит таблицу к текущей карте.
     *
     * @return void
     */
    public function install(): void
    {
        if ($this->mapSchema->exists()) {
            $this->mapSchema->updateTable();

            return;
        }

        $this->mapSchema->createTable();
    }
}
