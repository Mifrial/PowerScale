<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Schema;

use Mifrial\Core\SmartTable\Interface\Service\IOpenedSchema;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Roleplay\Game\Table\GameNpcTagTable;

/**
 * Карта тегов NPC: DDL своей таблицы.
 */
final class GameNpcTagSchema
{
    /**
     * Создаёт установщик.
     *
     * @param IOpenedSchema $tagSchema DDL тегов.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedSchema $tagSchema,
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
            GameNpcTagTable::class,
        ];
    }

    /**
     * Приводит таблицу к текущей карте.
     *
     * @return void
     */
    public function install(): void
    {
        if ($this->tagSchema->exists()) {
            $this->tagSchema->updateTable();

            return;
        }

        $this->tagSchema->createTable();
    }
}
