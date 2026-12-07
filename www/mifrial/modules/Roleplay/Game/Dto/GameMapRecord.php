<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods
// Геттеры строки набора карт, не порты DI.

namespace Mifrial\Roleplay\Game\Dto;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;

/**
 * Прочитанная строка `game_map`.
 */
final class GameMapRecord
{
    private const INVALID = 'Game map row is invalid';

    /**
     * Собирает запись.
     *
     * @param int $id Id.
     * @param int $gameId Игра.
     * @param int $mapId Авторская карта.
     * @param string $visibility Видимость: all или gm.
     * @param bool $isCurrent Текущая карта игры.
     * @param int $sortOrder Порядок в наборе.
     * @param string $folderCode Папка набора или '' для корня.
     * @param DateTime $createdAt Создана.
     * @param DateTime $updatedAt Обновлена.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $gameId,
        private readonly int $mapId,
        private readonly string $visibility,
        private readonly bool $isCurrent,
        private readonly int $sortOrder,
        private readonly string $folderCode,
        private readonly DateTime $createdAt,
        private readonly DateTime $updatedAt,
    ) {
    }

    /**
     * Собирает запись из строки SmartTable.
     *
     * @param array<string, mixed> $fields Колонки.
     *
     * @return self Запись.
     *
     * @throws GameInvalidException Если строка битая.
     */
    public static function fromNormalized(array $fields): self
    {
        return new self(
            GameRowFields::int($fields, 'id', self::INVALID),
            GameRowFields::int($fields, 'game_id', self::INVALID),
            GameRowFields::int($fields, 'map_id', self::INVALID),
            GameRowFields::string($fields, 'visibility', self::INVALID),
            GameRowFields::bool($fields, 'is_current', self::INVALID),
            GameRowFields::int($fields, 'sort_order', self::INVALID),
            GameRowFields::string($fields, 'folder_code', self::INVALID),
            GameRowFields::dateTime($fields, 'created_at', self::INVALID),
            GameRowFields::dateTime($fields, 'updated_at', self::INVALID),
        );
    }

    /**
     * Идентификатор.
     *
     * @return int Id.
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * Игра.
     *
     * @return int Id игры.
     */
    public function getGameId(): int
    {
        return $this->gameId;
    }

    /**
     * Авторская карта.
     *
     * @return int Id карты.
     */
    public function getMapId(): int
    {
        return $this->mapId;
    }

    /**
     * Видимость для участников.
     *
     * @return string all или gm.
     */
    public function getVisibility(): string
    {
        return $this->visibility;
    }

    /**
     * Текущая ли карта игры.
     *
     * @return bool Флаг.
     */
    public function isCurrent(): bool
    {
        return $this->isCurrent;
    }

    /**
     * Порядок в наборе.
     *
     * @return int Порядок.
     */
    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    /**
     * Папка набора или '' для корня.
     *
     * @return string Код папки.
     */
    public function getFolderCode(): string
    {
        return $this->folderCode;
    }

    /**
     * Создана.
     *
     * @return DateTime Дата.
     */
    public function getCreatedAt(): DateTime
    {
        return $this->createdAt;
    }

    /**
     * Обновлена.
     *
     * @return DateTime Дата.
     */
    public function getUpdatedAt(): DateTime
    {
        return $this->updatedAt;
    }
}
