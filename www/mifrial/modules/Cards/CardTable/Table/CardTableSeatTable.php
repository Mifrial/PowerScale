<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Table;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\IntField;
use Mifrial\Core\SmartTable\Field\ReferenceField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Core\User\Field\UserReferenceField;

/**
 * Карта таблицы стульев карточного стола `card_table_seat`.
 *
 * Уникальный ключ `(table_id, user_id)` сохраняется для обычных столов;
 * в хот-сит-столе только стул position 1 хранит `user_id = host_id`, остальные
 * стулья имеют `user_id = NULL` и `reserved_user_id = NULL`, а домен считает их
 * занятыми через `CardTableSeatResolver::isSeatOccupied`.
 */
final class CardTableSeatTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'card_table_seat';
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
            new UserReferenceField(
                'user_id',
                FieldSettings::fromOptions(['required' => false, 'indexed' => true]),
                'setNull',
            ),
            new UserReferenceField(
                'reserved_user_id',
                FieldSettings::fromOptions(['required' => false, 'indexed' => true]),
                'setNull',
            ),
            new IntField('position', FieldSettings::fromOptions(['required' => true]), 1, 6),
            new IntField('turn_order', FieldSettings::fromOptions(['required' => false]), 0, 6),
            ReferenceField::forTable(
                'deck_id',
                FieldSettings::fromOptions(['required' => false, 'indexed' => true]),
                'card_deck',
                'setNull',
            ),
        ];
    }

    /**
     * Позиция, занявший и зарезервированный пользователь уникальны в столе.
     *
     * @return array<int, array<int, string>> Кортежи.
     */
    protected function defineUniqueKeys(): array
    {
        return [
            ['table_id', 'position'],
            ['table_id', 'user_id'],
            ['table_id', 'reserved_user_id'],
        ];
    }
}
