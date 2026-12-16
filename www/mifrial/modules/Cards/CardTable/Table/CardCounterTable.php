<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Table;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\IntField;
use Mifrial\Core\SmartTable\Field\ReferenceField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;

/**
 * Карта таблицы жетонов/счётчиков `card_counter`.
 */
final class CardCounterTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'card_counter';
    }

    /**
     * Перечисляет поля определения.
     *
     * @return array Список полей.
     */
    protected function defineFields(): array
    {
        return [
            new IdField(),
            new ReferenceField(
                'table_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                CardTableTable::class,
                'cascade',
            ),
            new StringField(
                'target_type',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                16,
            ),
            new IntField(
                'target_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                1,
                null,
            ),
            new StringField('type', FieldSettings::fromOptions(['required' => true]), 64),
            new IntField('count', FieldSettings::fromOptions(['required' => true, 'default' => 0]), 0, null),
        ];
    }

    /**
     * Один счётчик данного типа на цель.
     *
     * @return array<int, array<int, string>> Кортежи.
     */
    protected function defineUniqueKeys(): array
    {
        return [
            ['table_id', 'target_type', 'target_id', 'type'],
        ];
    }
}
