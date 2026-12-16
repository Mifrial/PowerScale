<?php

declare(strict_types=1);

namespace Mifrial\Core\SmartTable\Tests\Fixture;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\BoolField;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;

/**
 * Bool-поля с явным SQL DEFAULT для обязательных колонок.
 */
final class BoolDefaultProbeTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'st_bool_default';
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
            new StringField('title', FieldSettings::fromOptions(['required' => true])),
            new BoolField(
                'active',
                FieldSettings::fromOptions(['required' => true, 'default' => true, 'indexed' => true]),
            ),
            new BoolField(
                'disabled',
                FieldSettings::fromOptions(['required' => true, 'default' => false]),
            ),
        ];
    }
}
