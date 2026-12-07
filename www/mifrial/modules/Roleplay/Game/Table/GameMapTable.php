<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Table;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\BoolField;
use Mifrial\Core\SmartTable\Field\DateTimeField;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\IntField;
use Mifrial\Core\SmartTable\Field\ReferenceField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Core\SmartTable\Value\DateTimeNow;

/**
 * Карта `game_map`: карта игры, ссылающаяся на авторский оригинал.
 */
final class GameMapTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'game_map';
    }

    /**
     * Перечисляет поля определения.
     *
     * @return array Список полей.
     */
    protected function defineFields(): array
    {
        $now = FieldSettings::fromOptions(['required' => true, 'default' => DateTimeNow::instance()]);

        return [
            new IdField(),
            new ReferenceField(
                'game_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                GameTable::class,
                'cascade',
            ),
            new IntField('map_id', FieldSettings::fromOptions(['required' => true, 'indexed' => true]), 1, null),
            new StringField(
                'visibility',
                FieldSettings::fromOptions(['required' => true, 'default' => 'all', 'indexed' => true]),
                16,
            ),
            new BoolField('is_current', FieldSettings::fromOptions([
                'required' => true,
                'default' => false,
                'indexed' => true,
            ])),
            new IntField('sort_order', FieldSettings::fromOptions(['required' => true, 'default' => 0]), 0, null),
            new StringField(
                'folder_code',
                FieldSettings::fromOptions(['required' => true, 'default' => '', 'indexed' => true]),
                64,
            ),
            new DateTimeField('created_at', $now),
            new DateTimeField('updated_at', $now),
        ];
    }

    /**
     * Одна карта добавляется в игру один раз.
     *
     * @return array<int, array<int, string>> Составные unique.
     */
    protected function defineUniqueKeys(): array
    {
        return [
            ['game_id', 'map_id'],
        ];
    }
}
