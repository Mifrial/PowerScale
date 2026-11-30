<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Table;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\IntField;
use Mifrial\Core\SmartTable\Field\ReferenceField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Field\TextField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;

/**
 * Папка сцен уровня игры: дерево по parent_code.
 */
final class GameSceneFolderTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'game_scene_folder';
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
            new ReferenceField(
                'game_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                GameTable::class,
                'cascade',
            ),
            new StringField('code', FieldSettings::fromOptions(['required' => true]), 64),
            new StringField('name', FieldSettings::fromOptions(['required' => true]), 255),
            new TextField('description', FieldSettings::fromOptions(['required' => true, 'default' => ''])),
            new StringField(
                'parent_code',
                FieldSettings::fromOptions(['required' => true, 'default' => '', 'indexed' => true]),
                64,
            ),
            new IntField('sort_order', FieldSettings::fromOptions(['required' => true, 'default' => 0]), 0, null),
            new StringField('icon', FieldSettings::fromOptions(['required' => true, 'default' => '']), 64),
        ];
    }

    /**
     * Код папки уникален внутри игры.
     *
     * @return array<int, array<int, string>> Кортежи.
     */
    protected function defineUniqueKeys(): array
    {
        return [
            ['game_id', 'code'],
        ];
    }
}
