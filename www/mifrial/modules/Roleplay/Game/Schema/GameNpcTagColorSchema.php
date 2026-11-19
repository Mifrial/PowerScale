<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Schema;

use Mifrial\Core\SmartTable\Interface\Service\IOpenedSchema;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Roleplay\Game\Table\GameNpcTagColorTable;

/**
 * Словарь цветов тегов NPC: DDL своей таблицы.
 */
final class GameNpcTagColorSchema
{
    /**
     * Создаёт установщик.
     *
     * @param IOpenedSchema $colorSchema DDL цветов.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedSchema $colorSchema,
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
            GameNpcTagColorTable::class,
        ];
    }

    /**
     * Приводит таблицу к текущей карте.
     *
     * @return void
     */
    public function install(): void
    {
        if ($this->colorSchema->exists()) {
            $this->colorSchema->updateTable();

            return;
        }

        $this->colorSchema->createTable();
    }
}
