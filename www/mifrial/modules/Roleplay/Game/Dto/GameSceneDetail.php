<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// Снимок игровой сцены для JSON; поля — данные, не порты.

namespace Mifrial\Roleplay\Game\Dto;

/**
 * Полный снимок игровой сцены для просмотра и редактора.
 */
final class GameSceneDetail
{
    /**
     * Собирает снимок.
     *
     * @param GameSceneRecord $sceneRecord Сцена.
     * @param array<int, GameSceneBoardRecord> $boards Поля.
     * @param array<int, GameSceneElementRecord> $elements Элементы.
     * @param array<int, GameSceneEnclosureRecord> $enclosures Вложения.
     * @param bool $canEdit Можно править.
     *
     * @return void
     */
    public function __construct(
        private readonly GameSceneRecord $sceneRecord,
        private readonly array $boards,
        private readonly array $elements,
        private readonly array $enclosures,
        private readonly bool $canEdit,
    ) {
    }

    /**
     * Сцена.
     *
     * @return GameSceneRecord Сцена.
     */
    public function getScene(): GameSceneRecord
    {
        return $this->sceneRecord;
    }

    /**
     * Поля.
     *
     * @return array<int, GameSceneBoardRecord> Поля.
     */
    public function getBoards(): array
    {
        return $this->boards;
    }

    /**
     * Элементы.
     *
     * @return array<int, GameSceneElementRecord> Элементы.
     */
    public function getElements(): array
    {
        return $this->elements;
    }

    /**
     * Вложения.
     *
     * @return array<int, GameSceneEnclosureRecord> Вложения.
     */
    public function getEnclosures(): array
    {
        return $this->enclosures;
    }

    /**
     * Можно править.
     *
     * @return bool Флаг.
     */
    public function canEdit(): bool
    {
        return $this->canEdit;
    }
}
