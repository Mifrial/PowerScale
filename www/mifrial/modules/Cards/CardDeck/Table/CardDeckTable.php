<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Table;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\BoolField;
use Mifrial\Core\SmartTable\Field\DateTimeField;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Core\SmartTable\Value\DateTimeNow;
use Mifrial\Core\User\Field\UserReferenceField;

/**
 * Карта таблицы колод `card_deck`.
 */
final class CardDeckTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'card_deck';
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
            new UserReferenceField('owner_id', FieldSettings::fromOptions(['required' => true, 'indexed' => true])),
            new StringField('ruleset', FieldSettings::fromOptions(['required' => true, 'indexed' => true]), 64),
            new StringField('mode', FieldSettings::fromOptions(['required' => true, 'indexed' => true]), 64),
            new StringField('name', FieldSettings::fromOptions(['required' => true])),
            new BoolField(
                'active',
                FieldSettings::fromOptions(['required' => true, 'default' => true, 'indexed' => true]),
            ),
            new DateTimeField('created_at', FieldSettings::fromOptions([
                'required' => true,
                'default' => DateTimeNow::instance(),
            ])),
            new DateTimeField('updated_at', FieldSettings::fromOptions([
                'required' => true,
                'default' => DateTimeNow::instance(),
            ])),
        ];
    }
}
