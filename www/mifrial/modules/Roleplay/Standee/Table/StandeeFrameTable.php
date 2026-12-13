<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Table;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\IntField;
use Mifrial\Core\SmartTable\Field\JsonField;
use Mifrial\Core\SmartTable\Field\ReferenceField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;

/**
 * Карта кадра набора `standee_pack_frame`.
 */
final class StandeeFrameTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'standee_pack_frame';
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
            new ReferenceField(
                'pack_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                StandeePackTable::class,
                'cascade',
            ),
            new StringField('view', FieldSettings::fromOptions(['required' => true]), 16),
            // Id `asset_item` из Library/Asset; FK нет, чтобы Standee не тянул
            // схему библиотеки. Ссылка проверяется сервисом ассетов.
            new IntField('asset_id', FieldSettings::fromOptions(['required' => true, 'indexed' => true]), 1),
            new IntField('offset_x', FieldSettings::fromOptions([]), -64, 64),
            new IntField('offset_y', FieldSettings::fromOptions([]), -64, 64),
            new IntField('scale', FieldSettings::fromOptions([]), 25, 400),
            new JsonField('meta', FieldSettings::fromOptions([])),
        ];
    }

    /**
     * Один кадр на вид в наборе.
     *
     * @return array<int, array<int, string>> Кортежи.
     */
    protected function defineUniqueKeys(): array
    {
        return [
            ['pack_id', 'view'],
        ];
    }
}
