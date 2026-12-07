<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// Плоская строка: каждое поле — отдельная колонка, а не зависимость.

namespace Mifrial\Roleplay\Game\Dto;

use Mifrial\Roleplay\Game\Exception\GameInvalidException;

/**
 * Прочитанная строка папки набора карт.
 */
final class GameMapFolderRecord
{
    private const INVALID = 'Map folder row is invalid';

    /**
     * Собирает строку.
     *
     * @param int $id Id.
     * @param int $gameId Игра.
     * @param string $code Код.
     * @param string $name Название.
     * @param string $description Описание.
     * @param string $parentCode Родитель или '' для корня.
     * @param int $sortOrder Порядок.
     * @param string $icon Иконка.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $gameId,
        private readonly string $code,
        private readonly string $name,
        private readonly string $description,
        private readonly string $parentCode,
        private readonly int $sortOrder,
        private readonly string $icon,
    ) {
    }

    /**
     * Строка из нормализованных полей таблицы.
     *
     * @param array<string, mixed> $fields Колонки.
     *
     * @return self Строка.
     *
     * @throws GameInvalidException Если поле битое.
     */
    public static function fromNormalized(array $fields): self
    {
        return new self(
            GameRowFields::int($fields, 'id', self::INVALID),
            GameRowFields::int($fields, 'game_id', self::INVALID),
            GameRowFields::nonEmptyString($fields, 'code', self::INVALID),
            GameRowFields::nonEmptyString($fields, 'name', self::INVALID),
            GameRowFields::string($fields, 'description', self::INVALID),
            GameRowFields::string($fields, 'parent_code', self::INVALID),
            GameRowFields::int($fields, 'sort_order', self::INVALID),
            GameRowFields::string($fields, 'icon', self::INVALID),
        );
    }

    /**
     * Id строки папки.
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
     * Код папки.
     *
     * @return string Код.
     */
    public function getCode(): string
    {
        return $this->code;
    }

    /**
     * Название папки.
     *
     * @return string Название.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Описание папки.
     *
     * @return string Описание.
     */
    public function getDescription(): string
    {
        return $this->description;
    }

    /**
     * Код родителя или '' для корня.
     *
     * @return string Код родителя.
     */
    public function getParentCode(): string
    {
        return $this->parentCode;
    }

    /**
     * Порядок среди соседей.
     *
     * @return int Порядок.
     */
    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    /**
     * Иконка папки.
     *
     * @return string Иконка.
     */
    public function getIcon(): string
    {
        return $this->icon;
    }
}
