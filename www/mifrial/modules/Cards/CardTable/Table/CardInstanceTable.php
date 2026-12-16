<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Table;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\BoolField;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\IntField;
use Mifrial\Core\SmartTable\Field\ReferenceField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;

/**
 * Карта таблицы экземпляров карт и фишек `card_instance`.
 */
final class CardInstanceTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'card_instance';
    }

    /**
     * Перечисляет поля определения.
     *
     * @return array Список полей.
     */
    protected function defineFields(): array
    {
        return array_merge($this->zoneFields(), $this->ownershipFields(), $this->stateFields());
    }

    /**
     * Зона, определение и исходный экземпляр.
     *
     * @return array Список полей.
     */
    private function zoneFields(): array
    {
        return [
            new IdField(),
            new ReferenceField(
                'zone_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                CardZoneTable::class,
                'cascade',
            ),
            ReferenceField::forTable(
                'definition_id',
                FieldSettings::fromOptions(['required' => false, 'indexed' => true]),
                'card_definition',
            ),
            ReferenceField::forTable(
                'source_instance_id',
                FieldSettings::fromOptions(['required' => false, 'indexed' => true]),
                'card_instance',
                'setNull',
            ),
        ];
    }

    /**
     * Владелец и контроллер.
     *
     * @return array Список полей.
     */
    private function ownershipFields(): array
    {
        return [
            new ReferenceField(
                'owner_seat_id',
                FieldSettings::fromOptions(['required' => false, 'indexed' => true]),
                CardTableSeatTable::class,
                'setNull',
            ),
            new ReferenceField(
                'controller_seat_id',
                FieldSettings::fromOptions(['required' => false, 'indexed' => true]),
                CardTableSeatTable::class,
                'setNull',
            ),
        ];
    }

    /**
     * Состояние и позиция экземпляра.
     *
     * @return array Список полей.
     */
    private function stateFields(): array
    {
        return [
            new BoolField('face_up', FieldSettings::fromOptions(['required' => true, 'default' => true])),
            new BoolField('rotated', FieldSettings::fromOptions(['required' => true, 'default' => false])),
            new BoolField(
                'is_token',
                FieldSettings::fromOptions(['required' => true, 'default' => false, 'indexed' => true]),
            ),
            new IntField('position', FieldSettings::fromOptions(['required' => true, 'default' => 0]), 0, 1000000),
        ];
    }
}
