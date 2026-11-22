<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Table;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\ReferenceField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;

/**
 * Описательные теги шаблона существа. В лист и CAS не входят.
 */
final class BestiaryCreatureTagTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'bestiary_creature_tag';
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
                'creature_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                BestiaryCreatureTable::class,
                'cascade',
            ),
            new StringField('code', FieldSettings::fromOptions(['required' => true, 'indexed' => true]), 255),
            new StringField('label', FieldSettings::fromOptions(['required' => true]), 255),
        ];
    }

    /**
     * Один тег на существо.
     *
     * @return array<int, array<int, string>> Кортежи.
     */
    protected function defineUniqueKeys(): array
    {
        return [
            ['creature_id', 'code'],
        ];
    }
}
