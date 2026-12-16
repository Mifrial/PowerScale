<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Table;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\IntField;
use Mifrial\Core\SmartTable\Field\ReferenceField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;

/**
 * Карта таблицы состава колоды `card_deck_entry`.
 */
final class CardDeckEntryTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'card_deck_entry';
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
                'deck_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                CardDeckTable::class,
                'cascade',
            ),
            ReferenceField::forTable(
                'definition_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                'card_definition',
            ),
            new IntField('count', FieldSettings::fromOptions(['required' => true]), 1, null),
            new StringField('section_code', FieldSettings::fromOptions(['required' => false]), 64),
        ];
    }

    /**
     * Одно определение в деке встречается один раз.
     *
     * @return array<int, array<int, string>> Кортежи.
     */
    protected function defineUniqueKeys(): array
    {
        return [
            ['deck_id', 'definition_id'],
        ];
    }
}
