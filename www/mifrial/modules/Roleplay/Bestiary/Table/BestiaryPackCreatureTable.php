<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Table;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\IntField;
use Mifrial\Core\SmartTable\Field\ReferenceField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;

/**
 * Вхождение существа в вариацию пака.
 */
final class BestiaryPackCreatureTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'bestiary_pack_creature';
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
                'variation_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                BestiaryPackVariationTable::class,
                'cascade',
            ),
            new ReferenceField(
                'creature_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                BestiaryCreatureTable::class,
                'cascade',
            ),
            new StringField('section_code', FieldSettings::fromOptions(['indexed' => true]), 64),
            new IntField('sort_order', FieldSettings::fromOptions(['required' => true, 'default' => 0]), 0, null),
        ];
    }

    /**
     * Существо входит в вариацию один раз.
     *
     * @return array<int, array<int, string>> Кортежи.
     */
    protected function defineUniqueKeys(): array
    {
        return [
            ['variation_id', 'creature_id'],
        ];
    }
}
