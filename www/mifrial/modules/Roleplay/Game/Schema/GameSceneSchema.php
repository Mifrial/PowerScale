<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Schema;

use Mifrial\Core\SmartTable\Interface\Service\IOpenedSchema;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Roleplay\Game\Table\GamePieceTable;
use Mifrial\Roleplay\Game\Table\GameSceneBoardTable;
use Mifrial\Roleplay\Game\Table\GameSceneElementTable;
use Mifrial\Roleplay\Game\Table\GameSceneEnclosureTable;
use Mifrial\Roleplay\Game\Table\GameSceneFogTable;
use Mifrial\Roleplay\Game\Table\GameSceneTable;

/**
 * Карты игровой сцены и фигур.
 */
final class GameSceneSchema
{
    /**
     * Создаёт установщик.
     *
     * @param IOpenedSchema $sceneSchema DDL сцены.
     * @param IOpenedSchema $boardSchema DDL полей.
     * @param IOpenedSchema $elementSchema DDL элементов.
     * @param IOpenedSchema $enclosureSchema DDL вложений.
     * @param IOpenedSchema $pieceSchema DDL фигур.
     * @param IOpenedSchema $fogSchema DDL тумана.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedSchema $sceneSchema,
        private readonly IOpenedSchema $boardSchema,
        private readonly IOpenedSchema $elementSchema,
        private readonly IOpenedSchema $enclosureSchema,
        private readonly IOpenedSchema $pieceSchema,
        private readonly IOpenedSchema $fogSchema,
    ) {
    }

    /**
     * Возвращает class-string карт в порядке зависимостей.
     *
     * @return array<int, class-string<SmartTableDefinition>> Карты.
     */
    public static function getTableClasses(): array
    {
        return [
            GameSceneTable::class,
            GameSceneBoardTable::class,
            GameSceneElementTable::class,
            GameSceneEnclosureTable::class,
            GamePieceTable::class,
            GameSceneFogTable::class,
        ];
    }

    /**
     * Приводит таблицы к текущей карте.
     *
     * @return void
     */
    public function install(): void
    {
        $this->installOne($this->sceneSchema);
        $this->installOne($this->boardSchema);
        $this->installOne($this->elementSchema);
        $this->installOne($this->enclosureSchema);
        $this->installOne($this->pieceSchema);
        $this->installOne($this->fogSchema);
    }

    /**
     * Создаёт или обновляет одну таблицу.
     *
     * @param IOpenedSchema $schema DDL.
     *
     * @return void
     */
    private function installOne(IOpenedSchema $schema): void
    {
        if ($schema->exists()) {
            $schema->updateTable();

            return;
        }

        $schema->createTable();
    }
}
