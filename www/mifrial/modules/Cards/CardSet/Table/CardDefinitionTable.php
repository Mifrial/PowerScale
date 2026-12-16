<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Table;

use Mifrial\Cards\CardSet\Field\CardFieldsHydrator;
use Mifrial\Core\File\Field\FileReferenceField;
use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\BoolField;
use Mifrial\Core\SmartTable\Field\DateTimeField;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\JsonField;
use Mifrial\Core\SmartTable\Field\ReferenceField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Core\SmartTable\Value\DateTimeNow;

/**
 * Карта таблицы определений карт `card_definition` (multi-types).
 */
final class CardDefinitionTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'card_definition';
    }

    /**
     * Перечисляет поля определения.
     *
     * @return array Список полей.
     */
    protected function defineFields(): array
    {
        return array_merge($this->identityFields(), $this->contentFields(), $this->statusFields());
    }

    /**
     * Идентичность и форма определения.
     *
     * @return array Список полей.
     */
    private function identityFields(): array
    {
        return [
            new IdField(),
            new ReferenceField(
                'set_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                CardSetTable::class,
                'cascade',
            ),
            new StringField(
                'form',
                FieldSettings::fromOptions(['required' => true, 'default' => 'typed', 'indexed' => true]),
                16,
            ),
            new JsonField('types', FieldSettings::fromOptions(['required' => true, 'default' => []])),
            new StringField('name', FieldSettings::fromOptions(['required' => true])),
        ];
    }

    /**
     * Поля содержимого и изображения.
     *
     * @return array Список полей.
     */
    private function contentFields(): array
    {
        return [
            new JsonField(
                'fields',
                FieldSettings::fromOptions(['required' => true]),
                new CardFieldsHydrator(),
                true,
            ),
            new FileReferenceField(
                'image_id',
                FieldSettings::fromOptions(['required' => false, 'indexed' => true]),
                'setNull',
            ),
            new JsonField('image_display', FieldSettings::fromOptions(['required' => true, 'default' => []])),
            new JsonField('starting_cards', FieldSettings::fromOptions(['required' => true, 'default' => []])),
            new JsonField('starting_counters', FieldSettings::fromOptions(['required' => true, 'default' => []])),
            new JsonField('required_cards', FieldSettings::fromOptions(['required' => true, 'default' => []])),
            new BoolField('deckable', FieldSettings::fromOptions(['required' => true, 'default' => true])),
        ];
    }

    /**
     * Флаг активности и даты.
     *
     * @return array Список полей.
     */
    private function statusFields(): array
    {
        return [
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
