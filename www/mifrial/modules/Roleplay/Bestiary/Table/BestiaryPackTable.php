<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Table;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\BoolField;
use Mifrial\Core\SmartTable\Field\DateTimeField;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\IntField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Field\TextField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Core\SmartTable\Value\DateTimeNow;
use Mifrial\Core\User\Field\UserReferenceField;

/**
 * Пак существ: переиспользуемая подборка шаблонов.
 */
final class BestiaryPackTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'bestiary_pack';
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
            new StringField('code', FieldSettings::fromOptions(['required' => true, 'indexed' => true]), 64),
            new StringField('name', FieldSettings::fromOptions(['required' => true]), 255),
            new TextField('description', FieldSettings::fromOptions(['required' => true, 'default' => ''])),
            new StringField('icon', FieldSettings::fromOptions(['required' => true, 'default' => '']), 64),
            new StringField('scope', FieldSettings::fromOptions(['required' => true, 'indexed' => true]), 16),
            new UserReferenceField('owner_id', FieldSettings::fromOptions(['indexed' => true]), 'setNull'),
            new BoolField('active', FieldSettings::fromOptions([
                'required' => true,
                'default' => true,
                'indexed' => true,
            ])),
            new IntField('sort_order', FieldSettings::fromOptions(['required' => true, 'default' => 0]), 0, null),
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
