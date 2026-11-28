<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Table;

use Mifrial\Core\File\Field\FileReferenceField;
use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\DateTimeField;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\IntField;
use Mifrial\Core\SmartTable\Field\ReferenceField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Core\SmartTable\Value\DateTimeNow;

/**
 * Карта `game_scene_board`: одно 2D-поле внутри игровой сцены.
 */
final class GameSceneBoardTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'game_scene_board';
    }

    /**
     * Перечисляет поля определения.
     *
     * @return array Список полей.
     */
    protected function defineFields(): array
    {
        $now = FieldSettings::fromOptions(['required' => true, 'default' => DateTimeNow::instance()]);

        return array_merge(
            $this->layoutFields(),
            $this->cellFields(),
            [new DateTimeField('created_at', $now)],
        );
    }

    /**
     * Имя поля уникально внутри сцены.
     *
     * @return array<int, array<int, string>> Кортежи.
     */
    protected function defineUniqueKeys(): array
    {
        return [
            ['scene_id', 'name'],
        ];
    }

    /**
     * Поля подложки и логических границ.
     *
     * @return array Список полей.
     */
    private function layoutFields(): array
    {
        $required = FieldSettings::fromOptions(['required' => true]);

        return [
            new IdField(),
            new ReferenceField(
                'scene_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                GameSceneTable::class,
                'cascade',
            ),
            new IntField('source_board_id', FieldSettings::fromOptions(['indexed' => true]), 1, null),
            new StringField('name', $required, 255),
            new IntField('sort_order', FieldSettings::fromOptions(['required' => true, 'default' => 0]), 0, 1000000),
            new FileReferenceField('base_file_id', FieldSettings::fromOptions([]), 'setNull'),
            new IntField('base_file_width', FieldSettings::fromOptions([]), 1, 50000),
            new IntField('base_file_height', FieldSettings::fromOptions([]), 1, 50000),
            new IntField('bound_width', $required, 1, 1000000),
            new IntField('bound_height', $required, 1, 1000000),
        ];
    }

    /**
     * Поля шага сетки и квантов.
     *
     * @return array Список полей.
     */
    private function cellFields(): array
    {
        return [
            new IntField(
                'occupancy_cell',
                FieldSettings::fromOptions(['required' => true, 'default' => 16]),
                1,
                1000000,
            ),
            new IntField(
                'z_quantum',
                FieldSettings::fromOptions(['required' => true, 'default' => 16]),
                1,
                1000000,
            ),
            new IntField('grid_step', FieldSettings::fromOptions(['required' => true, 'default' => 0]), 0, 1000000),
        ];
    }
}
