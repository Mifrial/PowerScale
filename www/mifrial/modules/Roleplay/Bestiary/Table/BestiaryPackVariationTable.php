<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Table;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\BoolField;
use Mifrial\Core\SmartTable\Field\DateTimeField;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\IntField;
use Mifrial\Core\SmartTable\Field\ReferenceField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Core\SmartTable\Value\DateTimeNow;

/**
 * Вариация пака под конкретную пару мир/ревизия.
 */
final class BestiaryPackVariationTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'bestiary_pack_variation';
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
                'pack_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                BestiaryPackTable::class,
                'cascade',
            ),
            new IntField('space_id', FieldSettings::fromOptions(['required' => true, 'indexed' => true]), 1, null),
            new StringField('space_code', FieldSettings::fromOptions(['required' => true]), 64),
            new IntField('revision', FieldSettings::fromOptions(['required' => true, 'indexed' => true]), 1, null),
            new IntField(
                'source_variation_id',
                FieldSettings::fromOptions(['indexed' => true]),
                1,
                null,
            ),
            new BoolField('active', FieldSettings::fromOptions([
                'required' => true,
                'default' => true,
                'indexed' => true,
            ])),
            new DateTimeField('created_at', FieldSettings::fromOptions([
                'required' => true,
                'default' => DateTimeNow::instance(),
            ])),
        ];
    }

    /**
     * Одна вариация пака на пару мир/ревизия.
     *
     * @return array<int, array<int, string>> Кортежи.
     */
    protected function defineUniqueKeys(): array
    {
        return [
            ['pack_id', 'space_id', 'revision'],
        ];
    }
}
