<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Table;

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
 * Карта таблицы показанных из руки карт `card_table_offer`.
 */
final class CardTableOfferTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'card_table_offer';
    }

    /**
     * Перечисляет поля определения.
     *
     * @return array Список полей.
     */
    protected function defineFields(): array
    {
        $optional = FieldSettings::fromOptions(['required' => false, 'indexed' => true]);
        $now = FieldSettings::fromOptions(['required' => true, 'default' => DateTimeNow::instance()]);

        return [
            new IdField(),
            new ReferenceField(
                'table_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                CardTableTable::class,
                'cascade',
            ),
            new ReferenceField(
                'instance_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                CardInstanceTable::class,
                'cascade',
            ),
            new IntField('from_seat_id', FieldSettings::fromOptions(['required' => true, 'indexed' => true]), 1, null),
            new IntField('target_seat_id', $optional, 1, null),
            new BoolField('face_up', FieldSettings::fromOptions(['required' => true, 'default' => false])),
            new IntField('claim_seat_id', $optional, 1, null),
            new StringField('claim_kind', FieldSettings::fromOptions(['required' => false]), 16),
            new DateTimeField('created_at', $now),
            new DateTimeField('updated_at', $now),
        ];
    }

    /**
     * Одна показанная карта на экземпляр.
     *
     * @return array<int, array<int, string>> Кортежи.
     */
    protected function defineUniqueKeys(): array
    {
        return [
            ['table_id', 'instance_id'],
        ];
    }
}
