<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Table;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\DateTimeField;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\IntField;
use Mifrial\Core\SmartTable\Field\JsonField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Core\SmartTable\Value\DateTimeNow;
use Mifrial\Core\User\Field\UserReferenceField;

/**
 * Существо бестиария: материализованный лист и происхождение.
 */
final class BestiaryCreatureTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'bestiary_creature';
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
            new StringField('name', FieldSettings::fromOptions(['required' => true]), 120),
            new StringField('scope', FieldSettings::fromOptions(['required' => true, 'indexed' => true]), 16),
            new UserReferenceField('owner_id', FieldSettings::fromOptions(['indexed' => true]), 'setNull'),
            new IntField('game_id', FieldSettings::fromOptions(['indexed' => true]), 1, null),
            new StringField('base_race_code', FieldSettings::fromOptions([]), 64),
            new IntField('source_creature_id', FieldSettings::fromOptions(['indexed' => true]), 1, null),
            new JsonField('version', FieldSettings::fromOptions(['required' => true])),
            new IntField(
                'actual_version',
                FieldSettings::fromOptions(['required' => true, 'default' => 1]),
                1,
                null,
            ),
            new JsonField('meta', FieldSettings::fromOptions([])),
            new DateTimeField('created_at', FieldSettings::fromOptions([
                'required' => true,
                'default' => DateTimeNow::instance(),
            ])),
        ];
    }
}
