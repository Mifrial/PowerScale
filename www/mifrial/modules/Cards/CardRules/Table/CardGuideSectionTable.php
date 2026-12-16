<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Table;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\BoolField;
use Mifrial\Core\SmartTable\Field\DateTimeField;
use Mifrial\Core\SmartTable\Field\HtmlField;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\IntField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Core\SmartTable\Value\DateTimeNow;

/**
 * Карта таблицы разделов правил игр `card_guide_section`.
 */
final class CardGuideSectionTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'card_guide_section';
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
            new StringField('ruleset', FieldSettings::fromOptions(['required' => true, 'indexed' => true]), 64),
            new IntField('position', FieldSettings::fromOptions(['required' => true, 'default' => 0]), 0, 1000000),
            new StringField('title', FieldSettings::fromOptions(['required' => true])),
            new HtmlField('html', FieldSettings::fromOptions(['required' => true])),
            new BoolField(
                'active',
                FieldSettings::fromOptions(['required' => true, 'default' => true, 'indexed' => true]),
            ),
            new DateTimeField('created_at', FieldSettings::fromOptions([
                'required' => true,
                'default' => DateTimeNow::instance(),
            ])),
            new DateTimeField('updated_at', FieldSettings::fromOptions([
                'required' => true,
                'default' => DateTimeNow::instance(),
            ])),
        ];
    }
}
