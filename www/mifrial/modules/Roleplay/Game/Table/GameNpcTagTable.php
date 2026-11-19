<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Table;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\ReferenceField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;

/**
 * Описательные теги NPC: нормализованный code и отображаемый label.
 */
final class GameNpcTagTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'game_npc_tag';
    }

    /**
     * Перечисляет поля определения.
     *
     * @return array<int, \Mifrial\Core\SmartTable\Field\BaseField> Список полей.
     */
    protected function defineFields(): array
    {
        return [
            new IdField(),
            new ReferenceField(
                'npc_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                GameNpcTable::class,
                'cascade',
            ),
            new ReferenceField(
                'game_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                GameTable::class,
            ),
            new StringField('code', FieldSettings::fromOptions(['required' => true, 'indexed' => true]), 255),
            new StringField('label', FieldSettings::fromOptions(['required' => true]), 255),
        ];
    }

    /**
     * Один тег на NPC: повторная запись не дублирует code.
     *
     * @return array<int, array<int, string>> Кортежи.
     */
    protected function defineUniqueKeys(): array
    {
        return [
            ['npc_id', 'code'],
        ];
    }
}
