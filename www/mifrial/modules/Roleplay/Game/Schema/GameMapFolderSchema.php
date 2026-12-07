<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Schema;

use Mifrial\Core\SmartTable\Interface\Service\IOpenedSchema;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Roleplay\Game\Table\GameMapFolderTable;

/**
 * Таблица папок набора карт игры: DDL своей таблицы.
 */
final class GameMapFolderSchema
{
    /**
     * Создаёт установщик.
     *
     * @param IOpenedSchema $folderSchema DDL папок.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedSchema $folderSchema,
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
            GameMapFolderTable::class,
        ];
    }

    /**
     * Приводит таблицу к текущей карте.
     *
     * @return void
     */
    public function install(): void
    {
        if ($this->folderSchema->exists()) {
            $this->folderSchema->updateTable();

            return;
        }

        $this->folderSchema->createTable();
    }
}
