<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Table;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\JsonField;
use Mifrial\Core\SmartTable\Field\ReferenceField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;

/**
 * Карта таблицы оверрайдов полей экземпляров `card_override`.
 */
final class CardOverrideTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'card_override';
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
                'instance_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                CardInstanceTable::class,
                'cascade',
            ),
            new StringField('field', FieldSettings::fromOptions(['required' => true]), 64),
            new JsonField('value', FieldSettings::fromOptions(['required' => true])),
            new StringField('until', FieldSettings::fromOptions(['required' => true])),
        ];
    }

    /**
     * Один оверрайд на поле экземпляра.
     *
     * @return array<int, array<int, string>> Кортежи.
     */
    protected function defineUniqueKeys(): array
    {
        return [
            ['instance_id', 'field'],
        ];
    }
}
