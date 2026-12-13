<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Table;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\BoolField;
use Mifrial\Core\SmartTable\Field\DateTimeField;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\IntField;
use Mifrial\Core\SmartTable\Field\JsonField;
use Mifrial\Core\SmartTable\Field\ReferenceField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Core\SmartTable\Value\DateTimeNow;

/**
 * Карта `game_piece`: персонаж, NPC, объект или декор на игровой сцене.
 */
final class GamePieceTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'game_piece';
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
            $this->identityFields(),
            $this->positionFields(),
            $this->controlFields(),
            $this->versionFields(),
            [
                new DateTimeField('created_at', $now),
                new DateTimeField('updated_at', $now),
            ],
        );
    }

    /**
     * Сцена, вид фигуры и её субъект.
     *
     * @return array Поля.
     */
    private function identityFields(): array
    {
        return [
            new IdField(),
            new ReferenceField(
                'scene_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                GameSceneTable::class,
                'cascade',
            ),
            new StringField(
                'piece_kind',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                16,
            ),
            new StringField('actor_kind', FieldSettings::fromOptions(['indexed' => true]), 16),
            new IntField('actor_id', FieldSettings::fromOptions(['indexed' => true]), 1, null),
            new IntField('object_template_id', FieldSettings::fromOptions([]), 1, null),
            new IntField('object_template_version', FieldSettings::fromOptions([]), 1, null),
            new JsonField('object_props', FieldSettings::fromOptions([])),
            new StringField('label', FieldSettings::fromOptions(['required' => true, 'default' => '']), 255),
        ];
    }

    /**
     * Позиция, размер и видимость.
     *
     * @return array Поля.
     */
    private function positionFields(): array
    {
        return [
            new IntField('board_id', FieldSettings::fromOptions(['indexed' => true]), 1, null),
            new IntField('x', FieldSettings::fromOptions([]), 0, null),
            new IntField('y', FieldSettings::fromOptions([]), 0, null),
            new IntField(
                'surface_level',
                FieldSettings::fromOptions(['required' => true, 'default' => 0]),
                0,
                1000,
            ),
            new IntField('facing', FieldSettings::fromOptions(['required' => true, 'default' => 0]), 0, 359),
            new IntField('radius', FieldSettings::fromOptions(['required' => true, 'default' => 32]), 1, 100000),
            new IntField('height', FieldSettings::fromOptions([]), 0, 100000),
            new JsonField('base', FieldSettings::fromOptions([])),
            new IntField('tint', FieldSettings::fromOptions([]), 0, 16777215),
            new BoolField('is_placed', FieldSettings::fromOptions(['required' => true, 'default' => false])),
            new BoolField('is_hidden', FieldSettings::fromOptions(['required' => true, 'default' => false])),
        ];
    }

    /**
     * Управление объектом и состояние фигуры.
     *
     * @return array Поля.
     */
    private function controlFields(): array
    {
        return [
            new StringField(
                'control_mode',
                FieldSettings::fromOptions(['required' => true, 'default' => 'master']),
                16,
            ),
            new JsonField(
                'control_user_ids',
                FieldSettings::fromOptions(['required' => true, 'default' => []]),
            ),
            new JsonField('piece_state', FieldSettings::fromOptions([])),
        ];
    }

    /**
     * Версия фигуры для CAS.
     *
     * @return array Поля.
     */
    private function versionFields(): array
    {
        return [
            new IntField('version', FieldSettings::fromOptions(['required' => true, 'default' => 1]), 1, null),
        ];
    }
}
