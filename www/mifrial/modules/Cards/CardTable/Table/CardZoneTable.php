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
 * Карта таблицы материализованных зон стола `card_zone`.
 */
final class CardZoneTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'card_zone';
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
            new ReferenceField(
                'seat_id',
                FieldSettings::fromOptions(['required' => false, 'indexed' => true]),
                CardTableSeatTable::class,
                'cascade',
            ),
            new StringField('scope_key', FieldSettings::fromOptions(['required' => true, 'indexed' => true]), 32),
            new StringField('code', FieldSettings::fromOptions(['required' => true]), 64),
            new IntField('position', FieldSettings::fromOptions(['required' => true, 'default' => 0]), 0, 1000000),
        ];
    }

    /**
     * На стул/стол объявляется одна зона данного кода.
     *
     * @return array<int, array<int, string>> Кортежи.
     */
    protected function defineUniqueKeys(): array
    {
        return [
            ['table_id', 'scope_key', 'code'],
        ];
    }
}
