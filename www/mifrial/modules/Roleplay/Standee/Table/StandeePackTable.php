<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Table;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\BoolField;
use Mifrial\Core\SmartTable\Field\DateTimeField;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\IntField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Core\SmartTable\Value\DateTimeNow;
use Mifrial\Core\User\Field\UserReferenceField;
use Mifrial\Roleplay\Standee\Value\StandeeDefaults;

/**
 * Карта набора кадров моделек `standee_pack`.
 */
final class StandeePackTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'standee_pack';
    }

    /**
     * Перечисляет поля определения.
     *
     * @return array Список полей.
     */
    protected function defineFields(): array
    {
        $required = FieldSettings::fromOptions(['required' => true]);

        return [
            new IdField(),
            new StringField('code', FieldSettings::fromOptions(['required' => true, 'unique' => true]), 64),
            new StringField('title', $required, 120),
            new IntField('sort_order', FieldSettings::fromOptions(['required' => true, 'default' => 0]), 0, 1000000),
            new BoolField('is_active', FieldSettings::fromOptions(['required' => true, 'default' => false])),
            new BoolField('is_listed', FieldSettings::fromOptions(['required' => true, 'default' => false])),
            new IntField(
                'canvas_width',
                FieldSettings::fromOptions(['required' => true, 'default' => StandeeDefaults::CANVAS_WIDTH]),
                1,
                4096,
            ),
            new IntField(
                'canvas_height',
                FieldSettings::fromOptions(['required' => true, 'default' => StandeeDefaults::CANVAS_HEIGHT]),
                1,
                4096,
            ),
            new IntField(
                'anchor_x',
                FieldSettings::fromOptions(['required' => true, 'default' => StandeeDefaults::ANCHOR_X]),
                0,
                4096,
            ),
            new IntField(
                'anchor_y',
                FieldSettings::fromOptions(['required' => true, 'default' => StandeeDefaults::ANCHOR_Y]),
                0,
                4096,
            ),
            new IntField(
                'design_height',
                FieldSettings::fromOptions(['required' => true, 'default' => StandeeDefaults::DESIGN_HEIGHT]),
                1,
                4096,
            ),
            new IntField(
                'offset_x',
                FieldSettings::fromOptions(['required' => true, 'default' => StandeeDefaults::OFFSET_X]),
                -64,
                64,
            ),
            new IntField(
                'offset_y',
                FieldSettings::fromOptions(['required' => true, 'default' => StandeeDefaults::OFFSET_Y]),
                -64,
                64,
            ),
            new IntField(
                'scale',
                FieldSettings::fromOptions(['required' => true, 'default' => StandeeDefaults::SCALE]),
                25,
                400,
            ),
            new DateTimeField('created_at', FieldSettings::fromOptions([
                'required' => true,
                'default' => DateTimeNow::instance(),
            ])),
            new DateTimeField('updated_at', FieldSettings::fromOptions([
                'required' => true,
                'default' => DateTimeNow::instance(),
            ])),
            new UserReferenceField('updated_by', FieldSettings::fromOptions([]), 'setNull'),
        ];
    }
}
