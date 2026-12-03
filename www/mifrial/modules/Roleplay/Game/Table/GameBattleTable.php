<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Table;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\IntField;
use Mifrial\Core\SmartTable\Field\JsonField;
use Mifrial\Core\SmartTable\Field\ReferenceField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;

/**
 * Открытый бой текущей сессии. Unique по сессии нет.
 */
final class GameBattleTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'game_battle';
    }

    /**
     * Перечисляет поля определения.
     *
     * @return array Список полей.
     */
    protected function defineFields(): array
    {
        return array_merge(
            $this->identityFields(),
            $this->turnFields(),
            $this->stateFields(),
        );
    }

    /**
     * Сессия, сцена и текущий ход.
     *
     * @return array Поля.
     */
    private function identityFields(): array
    {
        return [
            new IdField(),
            new ReferenceField(
                'session_id',
                FieldSettings::fromOptions(['required' => true]),
                GameSessionTable::class,
            ),
            new ReferenceField(
                'scene_id',
                FieldSettings::fromOptions(['indexed' => true]),
                GameSceneTable::class,
                'setNull',
            ),
        ];
    }

    /**
     * Версия, очередь и счётчики.
     *
     * @return array Поля.
     */
    private function turnFields(): array
    {
        return [
            new IntField(
                'state_version',
                FieldSettings::fromOptions(['required' => true, 'default' => 1]),
                1,
                null,
            ),
            new JsonField('turn_order', FieldSettings::fromOptions([])),
            new JsonField('pending_action_effects', FieldSettings::fromOptions([])),
            new JsonField('pending_spell_cast', FieldSettings::fromOptions([])),
            new IntField('active_index', FieldSettings::fromOptions(['required' => true, 'default' => 0]), 0, null),
            new IntField('round', FieldSettings::fromOptions(['required' => true, 'default' => 0]), 0, null),
        ];
    }

    /**
     * Накопленные боевые пометки.
     *
     * @return array Поля.
     */
    private function stateFields(): array
    {
        return [
            new JsonField('action_debt', FieldSettings::fromOptions([])),
            new JsonField('action_progress', FieldSettings::fromOptions([])),
            new JsonField('current_speed', FieldSettings::fromOptions([])),
            new JsonField('concentration_cycle', FieldSettings::fromOptions([])),
            new JsonField('marks', FieldSettings::fromOptions([])),
        ];
    }
}
