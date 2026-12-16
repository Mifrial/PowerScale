<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Table;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\BoolField;
use Mifrial\Core\SmartTable\Field\DateTimeField;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\IntField;
use Mifrial\Core\SmartTable\Field\ReferenceField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Field\TextField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Core\SmartTable\Value\DateTimeNow;

/**
 * Карта `game_scene`: сцена игры, скопированная из локации или созданная в игре.
 */
final class GameSceneTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'game_scene';
    }

    /**
     * Перечисляет поля определения.
     *
     * @return array Список полей.
     */
    protected function defineFields(): array
    {
        $now = FieldSettings::fromOptions(['required' => true, 'default' => DateTimeNow::instance()]);

        return array_merge(
            $this->sourceFields(),
            $this->descriptionFields(),
            $this->stateFields(),
            $this->versionFields(),
            [
                new DateTimeField('created_at', $now),
                new DateTimeField('updated_at', $now),
            ],
        );
    }

    /**
     * Игра, источник и имя.
     *
     * @return array Поля.
     */
    private function sourceFields(): array
    {
        return [
            new IdField(),
            new ReferenceField(
                'game_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                GameTable::class,
                'cascade',
            ),
            new IntField('source_location_id', FieldSettings::fromOptions([]), 1, null),
            new IntField('source_version', FieldSettings::fromOptions([]), 1, null),
            new StringField('name', FieldSettings::fromOptions(['required' => true]), 255),
            new StringField(
                'folder_code',
                FieldSettings::fromOptions(['required' => true, 'default' => '', 'indexed' => true]),
                64,
            ),
        ];
    }

    /**
     * Фаза, политика, режим сетки и текущесть.
     *
     * @return array Поля.
     */
    private function stateFields(): array
    {
        return [
            new StringField(
                'status',
                FieldSettings::fromOptions(['required' => true, 'default' => 'draft', 'indexed' => true]),
                16,
            ),
            new StringField(
                'battleground_policy',
                FieldSettings::fromOptions(['required' => true, 'default' => 'freeform']),
                16,
            ),
            new BoolField('is_current', FieldSettings::fromOptions([
                'required' => true,
                'default' => false,
                'indexed' => true,
            ])),
            new BoolField('is_enabled', FieldSettings::fromOptions(['required' => true, 'default' => true])),
            new BoolField('show_grid', FieldSettings::fromOptions(['required' => true, 'default' => false])),
            new BoolField('snap_to_grid', FieldSettings::fromOptions(['required' => true, 'default' => false])),
            new BoolField('fog_enabled', FieldSettings::fromOptions(['required' => true, 'default' => false])),
            new BoolField('fog_unknown_zone', FieldSettings::fromOptions(['required' => true, 'default' => true])),
        ];
    }

    /**
     * Описание и оформление.
     *
     * @return array Поля.
     */
    private function descriptionFields(): array
    {
        return [
            new TextField('description', FieldSettings::fromOptions(['required' => true, 'default' => ''])),
            new IntField('resolution', FieldSettings::fromOptions(['required' => true, 'default' => 64]), 1, 1024),
            new IntField('schema_version', FieldSettings::fromOptions(['required' => true, 'default' => 1]), 1, 1000),
            new StringField('lighting', FieldSettings::fromOptions(['required' => true, 'default' => 'day']), 16),
            new StringField('weather', FieldSettings::fromOptions(['required' => true, 'default' => 'none']), 16),
            new BoolField('allow_blocked_placement', FieldSettings::fromOptions([
                'required' => true,
                'default' => false,
            ])),
        ];
    }

    /**
     * Версии геометрии и состояния.
     *
     * @return array Поля.
     */
    private function versionFields(): array
    {
        return [
            new IntField('geometry_version', FieldSettings::fromOptions(['required' => true, 'default' => 1]), 1, null),
            new IntField('state_version', FieldSettings::fromOptions(['required' => true, 'default' => 1]), 1, null),
        ];
    }
}
