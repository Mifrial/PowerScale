<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Table;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\IntField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Field\TextField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Core\User\Field\UserReferenceField;

/**
 * Папка библиотеки карт: дерево по parent_code внутри владельца.
 */
final class MapFolderTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'map_folder';
    }

    /**
     * Перечисляет поля определения.
     *
     * @return array<int, \Mifrial\Core\SmartTable\Field\BaseField> Список полей.
     */
    protected function defineFields(): array
    {
        return [
            new IdField(),
            new UserReferenceField(
                'owner_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
            ),
            new StringField('code', FieldSettings::fromOptions(['required' => true]), 64),
            new StringField(
                'parent_code',
                FieldSettings::fromOptions(['required' => true, 'default' => '', 'indexed' => true]),
                64,
            ),
            new StringField('name', FieldSettings::fromOptions(['required' => true]), 255),
            new TextField('description', FieldSettings::fromOptions(['required' => true, 'default' => ''])),
            new StringField(
                'visibility',
                FieldSettings::fromOptions(['required' => true, 'default' => 'public']),
                16,
            ),
            new IntField('sort_order', FieldSettings::fromOptions(['required' => true, 'default' => 0]), 0, null),
            new StringField('icon', FieldSettings::fromOptions(['required' => true, 'default' => '']), 64),
        ];
    }

    /**
     * Код папки уникален внутри библиотеки.
     *
     * @return array<int, array<int, string>> Кортежи.
     */
    protected function defineUniqueKeys(): array
    {
        return [
            ['owner_id', 'code'],
        ];
    }
}
