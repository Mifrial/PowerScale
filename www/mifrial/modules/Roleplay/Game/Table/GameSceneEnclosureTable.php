<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Table;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\DateTimeField;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\IntField;
use Mifrial\Core\SmartTable\Field\JsonField;
use Mifrial\Core\SmartTable\Field\ReferenceField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Core\SmartTable\Value\DateTimeNow;

/**
 * Карта `game_scene_enclosure`: вложение одного поля игровой сцены в другое.
 */
final class GameSceneEnclosureTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'game_scene_enclosure';
    }

    /**
     * Перечисляет поля определения.
     *
     * @return array Список полей.
     */
    protected function defineFields(): array
    {
        return array_merge(
            $this->boardFields(),
            $this->geometryFields(),
        );
    }

    /**
     * Сцена и связка полей.
     *
     * @return array Поля.
     */
    private function boardFields(): array
    {
        return [
            new IdField(),
            new ReferenceField(
                'scene_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                GameSceneTable::class,
                'cascade',
            ),
            new ReferenceField(
                'parent_board_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                GameSceneBoardTable::class,
                'cascade',
            ),
            new ReferenceField(
                'child_board_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true, 'unique' => true]),
                GameSceneBoardTable::class,
                'cascade',
            ),
        ];
    }

    /**
     * Основание, высота и подпись вложения.
     *
     * @return array Поля.
     */
    private function geometryFields(): array
    {
        $now = FieldSettings::fromOptions(['required' => true, 'default' => DateTimeNow::instance()]);

        return [
            new JsonField('footprint', FieldSettings::fromOptions(['required' => true])),
            new IntField(
                'elevation',
                FieldSettings::fromOptions(['required' => true, 'default' => 0]),
                -100000,
                100000,
            ),
            new StringField('label', FieldSettings::fromOptions([]), 255),
            new IntField('sort_order', FieldSettings::fromOptions(['required' => true, 'default' => 0]), 0, 1000000),
            new DateTimeField('created_at', $now),
        ];
    }
}
