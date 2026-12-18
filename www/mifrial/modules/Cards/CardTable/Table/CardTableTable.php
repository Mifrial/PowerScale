<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Table;

use Mifrial\Cards\CardTable\Enum\TableStatus;
use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\BoolField;
use Mifrial\Core\SmartTable\Field\DateTimeField;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\IntField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Core\SmartTable\Value\DateTimeNow;
use Mifrial\Core\User\Field\UserReferenceField;

/**
 * Карта таблицы карточных столов `card_table`.
 */
final class CardTableTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'card_table';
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
            new UserReferenceField('host_id', FieldSettings::fromOptions(['required' => true, 'indexed' => true])),
            new StringField('ruleset', FieldSettings::fromOptions(['required' => true, 'indexed' => true]), 64),
            new StringField('mode', FieldSettings::fromOptions(['required' => true, 'indexed' => true]), 64),
            new StringField('name', FieldSettings::fromOptions(['required' => true])),
            new StringField(
                'status',
                FieldSettings::fromOptions([
                    'required' => true,
                    'default' => TableStatus::PREPARING->value,
                    'indexed' => true,
                ]),
                32,
            ),
            new IntField('chat_id', $optional, 1, null),
            new IntField('version', FieldSettings::fromOptions(['required' => true, 'default' => 1]), 1, null),
            new IntField('turn_seat_id', $optional, 1, null),
            new IntField('round', FieldSettings::fromOptions(['required' => true, 'default' => 0]), 0, null),
            new StringField('phase', FieldSettings::fromOptions(['required' => true, 'default' => '']), 64),
            new BoolField('hot_seat', FieldSettings::fromOptions(['required' => true, 'default' => false])),
            new DateTimeField('created_at', $now),
            new DateTimeField('updated_at', $now),
        ];
    }
}
