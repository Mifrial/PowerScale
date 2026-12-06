<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto;

/**
 * Подготовленный контекст боя и сцены для дистанции удара.
 *
 * Бой, сцена, поля, фигуры и элементы читаются один раз на объявление удара:
 * широкая атака не должна делать N+1 запросов на каждую цель. Элементы берутся
 * со всех полей сцены — иначе не найти парный проём между корнями.
 */
final class GameStrikeSceneContext
{
    /**
     * Создаёт контекст.
     *
     * @param GameSceneRecord|null $scene Сцена боя или null.
     * @param array<int, GamePieceRecord> $pieces Фигуры сцены.
     * @param array<int, GameSceneElementRecord> $elements Элементы полей сцены.
     * @param array<int, GameSceneBoardRecord> $boards Поля сцены.
     * @param array<int, GameSceneEnclosureRecord> $enclosures Вложения полей.
     * @param string|null $reason Причина, по которой дистанция недоступна.
     *
     * @return void
     */
    public function __construct(
        private readonly ?GameSceneRecord $scene,
        private readonly array $pieces,
        private readonly array $elements,
        private readonly array $boards,
        private readonly array $enclosures,
        private readonly ?string $reason,
    ) {
    }

    /**
     * Контекст без доступной сцены.
     *
     * @param string $reason Причина отказа.
     *
     * @return self Контекст.
     */
    public static function unavailable(string $reason): self
    {
        return new self(null, [], [], [], [], $reason);
    }

    /**
     * Сцена боя.
     *
     * @return GameSceneRecord|null Сцена или null.
     */
    public function getScene(): ?GameSceneRecord
    {
        return $this->scene;
    }

    /**
     * Фигуры сцены.
     *
     * @return array<int, GamePieceRecord> Фигуры.
     */
    public function getPieces(): array
    {
        return $this->pieces;
    }

    /**
     * Элементы полей сцены.
     *
     * @return array<int, GameSceneElementRecord> Элементы.
     */
    public function getElements(): array
    {
        return $this->elements;
    }

    /**
     * Поля сцены.
     *
     * @return array<int, GameSceneBoardRecord> Поля.
     */
    public function getBoards(): array
    {
        return $this->boards;
    }

    /**
     * Вложения полей.
     *
     * @return array<int, GameSceneEnclosureRecord> Вложения.
     */
    public function getEnclosures(): array
    {
        return $this->enclosures;
    }

    /**
     * Причина, по которой дистанция недоступна.
     *
     * @return string|null Код причины или null.
     */
    public function getReason(): ?string
    {
        return $this->reason;
    }
}
