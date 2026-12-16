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
 * Карта таблицы связей экземпляров `card_link`.
 */
final class CardLinkTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'card_link';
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
                'parent_instance_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                CardInstanceTable::class,
                'cascade',
            ),
            new ReferenceField(
                'child_instance_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                CardInstanceTable::class,
                'cascade',
            ),
            new StringField('kind', FieldSettings::fromOptions(['required' => true, 'indexed' => true]), 32),
            new IntField('position', FieldSettings::fromOptions(['required' => true, 'default' => 0]), 0, 1000000),
        ];
    }

    /**
     * Связь одного вида между парой уникальна в столе.
     *
     * @return array<int, array<int, string>> Кортежи.
     */
    protected function defineUniqueKeys(): array
    {
        return [
            ['table_id', 'parent_instance_id', 'child_instance_id', 'kind'],
        ];
    }
}
