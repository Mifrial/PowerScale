<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods
// Плоская строка: каждое поле — отдельная колонка и отдельный публичный геттер.

namespace Mifrial\Roleplay\Game\Dto;

use Mifrial\Roleplay\Game\Exception\GameInvalidException;

/**
 * Прочитанная строка NPC.
 */
final class GameNpcRecord
{
    private const INVALID = 'NPC row is invalid';

    /**
     * Собирает строку.
     *
     * @param int $id Id.
     * @param int $gameId Игра.
     * @param string $name Имя.
     * @param array<string, mixed> $version Лист.
     * @param int $actualVersion CAS.
     * @param array<string, mixed> $visibility Видимость.
     * @param int|null $creatureId Существо-источник или null.
     * @param int|null $batchId Пачка спавна или null.
     * @param string $folderCode Папка или '' для корня.
     * @param int $sortOrder Порядок в папке.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $gameId,
        private readonly string $name,
        private readonly array $version,
        private readonly int $actualVersion,
        private readonly array $visibility,
        private readonly ?int $creatureId,
        private readonly ?int $batchId,
        private readonly string $folderCode,
        private readonly int $sortOrder,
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
        $version = $fields['version'] ?? null;
        $visibility = $fields['visibility'] ?? null;
        if (!is_array($version) || !is_array($visibility)) {
            throw new GameInvalidException(self::INVALID);
        }

        $sortOrder = $fields['sort_order'] ?? 0;
        if (!is_int($sortOrder)) {
            throw new GameInvalidException(self::INVALID);
        }

        return new self(
            GameRowFields::int($fields, 'id', self::INVALID),
            GameRowFields::int($fields, 'game_id', self::INVALID),
            GameRowFields::nonEmptyString($fields, 'name', self::INVALID),
            $version,
            GameRowFields::int($fields, 'actual_version', self::INVALID),
            $visibility,
            GameRowFields::nullableInt($fields, 'creature_id', self::INVALID),
            GameRowFields::nullableInt($fields, 'batch_id', self::INVALID),
            GameRowFields::text($fields, 'folder_code', self::INVALID),
            $sortOrder,
        );
    }

    /**
     * Id строки NPC.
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
     * Имя.
     *
     * @return string Имя.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Лист npc.version.
     *
     * @return array<string, mixed> JSON.
     */
    public function getVersion(): array
    {
        return $this->version;
    }

    /**
     * Технический CAS.
     *
     * @return int Счётчик.
     */
    public function getActualVersion(): int
    {
        return $this->actualVersion;
    }

    /**
     * Видимость.
     *
     * @return array<string, mixed> Объект.
     */
    public function getVisibility(): array
    {
        return $this->visibility;
    }

    /**
     * Существо-источник экземпляра или null для обычного NPC.
     *
     * @return int|null Id существа.
     */
    public function getCreatureId(): ?int
    {
        return $this->creatureId;
    }

    /**
     * Пачка спавна или null для одиночного NPC.
     *
     * @return int|null Id reservation.
     */
    public function getBatchId(): ?int
    {
        return $this->batchId;
    }

    /**
     * Папка NPC или '' для корня.
     *
     * @return string Код папки.
     */
    public function getFolderCode(): string
    {
        return $this->folderCode;
    }

    /**
     * Порядок NPC внутри папки.
     *
     * @return int Позиция.
     */
    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    /**
     * Мёртв ли NPC по сохранённому листу.
     *
     * @return bool Признак смерти.
     */
    public function isDead(): bool
    {
        $sheet = $this->version['sheet'] ?? null;

        return is_array($sheet) && ($sheet['dead'] ?? false) === true;
    }
}
