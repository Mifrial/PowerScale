<?php

declare(strict_types=1);

namespace Mifrial\Core\SmartTable\Tests\Fixture;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;

/**
 * VARCHAR с binary-коллацией рядом с обычной ci-колонкой.
 */
final class CollationProbeTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'st_collation_probe';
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
            new StringField(
                'page_key',
                FieldSettings::fromOptions([
                    'required' => true,
                    'unique' => true,
                    'collation' => 'utf8mb4_bin',
                ]),
                64,
            ),
            new StringField(
                'label',
                FieldSettings::fromOptions(['required' => true, 'unique' => true]),
                64,
            ),
        ];
    }
}
