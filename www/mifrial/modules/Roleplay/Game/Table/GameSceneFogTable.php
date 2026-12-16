<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Table;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\DateTimeField;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\IntField;
use Mifrial\Core\SmartTable\Field\JsonField;
use Mifrial\Core\SmartTable\Field\ReferenceField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Core\SmartTable\Value\DateTimeNow;

/**
 * Карта `game_scene_fog`: разведанное и воспоминания одного получателя.
 */
final class GameSceneFogTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'game_scene_fog';
    }

    /**
     * Перечисляет поля определения.
     *
     * @return array<int, \Mifrial\Core\SmartTable\Field\BaseField> Поля.
     */
    protected function defineFields(): array
    {
        return [
            new IdField(),
            new ReferenceField(
                'scene_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                GameSceneTable::class,
                'cascade',
            ),
            new IntField('user_id', FieldSettings::fromOptions(['required' => true, 'indexed' => true]), 1, null),
            new JsonField('explored', FieldSettings::fromOptions(['required' => true, 'default' => []])),
            new JsonField('memories', FieldSettings::fromOptions(['required' => true, 'default' => []])),
            new DateTimeField(
                'updated_at',
                FieldSettings::fromOptions(['required' => true, 'default' => DateTimeNow::instance()]),
            ),
        ];
    }

    /**
     * Один снимок тумана на сцену и получателя.
     *
     * @return array<int, array<int, string>> Кортежи.
     */
    protected function defineUniqueKeys(): array
    {
        return [
            ['scene_id', 'user_id'],
        ];
    }
}
