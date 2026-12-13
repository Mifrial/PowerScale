<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Schema;

use Mifrial\Core\SmartTable\Interface\Service\IOpenedSchema;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Roleplay\Standee\Table\StandeeFrameTable;
use Mifrial\Roleplay\Standee\Table\StandeePackTable;

/**
 * Сверка карт Standee с физикой.
 */
final class StandeeSchema
{
    /**
     * Создаёт установщик схемы.
     *
     * @param IOpenedSchema $packSchema DDL `standee_pack`.
     * @param IOpenedSchema $frameSchema DDL `standee_pack_frame`.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedSchema $packSchema,
        private readonly IOpenedSchema $frameSchema,
    ) {
    }

    /**
     * Возвращает class-string карт модуля.
     *
     * @return array<int, class-string<SmartTableDefinition>> Карты.
     */
    public static function getTableClasses(): array
    {
        return [
            StandeePackTable::class,
            StandeeFrameTable::class,
        ];
    }

    /**
     * Приводит таблицы к текущим картам.
     *
     * @return void
     */
    public function install(): void
    {
        $this->installOne($this->packSchema);
        $this->installOne($this->frameSchema);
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
