<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Table;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\DateTimeField;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\IntField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Field\TextField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Core\SmartTable\Value\DateTimeNow;
use Mifrial\Core\User\Field\UserReferenceField;

/**
 * Библиотека карт пользователя: одна запись на владельца.
 */
final class MapLibraryTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'map_library';
    }

    /**
     * Перечисляет поля определения.
     *
     * @return array<int, \Mifrial\Core\SmartTable\Field\BaseField> Список полей.
     */
    protected function defineFields(): array
    {
        $now = FieldSettings::fromOptions(['required' => true, 'default' => DateTimeNow::instance()]);

        return [
            new IdField(),
            new UserReferenceField(
                'owner_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
            ),
            new StringField('name', FieldSettings::fromOptions(['required' => true, 'default' => 'Библиотека']), 255),
            new TextField('description', FieldSettings::fromOptions(['required' => true, 'default' => ''])),
            new StringField(
                'visibility',
                FieldSettings::fromOptions(['required' => true, 'default' => 'public']),
                16,
            ),
            new IntField('slot', FieldSettings::fromOptions(['required' => true, 'default' => 1]), 1, null),
            new DateTimeField('created_at', $now),
            new DateTimeField('updated_at', $now),
        ];
    }

    /**
     * Владелец уникален: одна библиотека на пользователя (слот всегда 1).
     *
     * @return array<int, array<int, string>> Кортежи.
     */
    protected function defineUniqueKeys(): array
    {
        return [
            ['owner_id', 'slot'],
        ];
    }
}
