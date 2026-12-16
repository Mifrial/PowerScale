<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto;

use Mifrial\Roleplay\Game\Exception\GameInvalidException;

/**
 * Прочитанная строка `game_scene_fog`.
 */
final class GameSceneFogRecord
{
    private const INVALID = 'Game scene fog row is invalid';

    /**
     * Собирает запись.
     *
     * @param int $id Id.
     * @param int $sceneId Сцена.
     * @param int $userId Получатель.
     * @param array<string, mixed> $explored Разведанное по полям.
     * @param array<int, array<string, mixed>> $memories Воспоминания.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $sceneId,
        private readonly int $userId,
        private readonly array $explored,
        private readonly array $memories,
    ) {
    }

    /**
     * Строка из нормализованных полей таблицы.
     *
     * @param array<string, mixed> $fields Колонки.
     *
     * @return self Запись.
     *
     * @throws GameInvalidException Если строка битая.
     */
    public static function fromNormalized(array $fields): self
    {
        $explored = $fields['explored'] ?? null;
        $memories = $fields['memories'] ?? null;
        if (!is_array($explored) || !is_array($memories)) {
            throw new GameInvalidException(self::INVALID);
        }

        return new self(
            GameRowFields::int($fields, 'id', self::INVALID),
            GameRowFields::int($fields, 'scene_id', self::INVALID),
            GameRowFields::int($fields, 'user_id', self::INVALID),
            $explored,
            array_values(array_filter($memories, 'is_array')),
        );
    }

    /**
     * Id строки.
     *
     * @return int Id.
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * Сцена.
     *
     * @return int Id.
     */
    public function getSceneId(): int
    {
        return $this->sceneId;
    }

    /**
     * Получатель.
     *
     * @return int Id пользователя.
     */
    public function getUserId(): int
    {
        return $this->userId;
    }

    /**
     * Разведанные маски по полям.
     *
     * @return array<string, mixed> Маски.
     */
    public function getExplored(): array
    {
        return $this->explored;
    }

    /**
     * Воспоминания о последних увиденных фигурах.
     *
     * @return array<int, array<string, mixed>> Снимки.
     */
    public function getMemories(): array
    {
        return $this->memories;
    }
}
