<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods
// Геттеры строки сцены, не порты DI.

namespace Mifrial\Roleplay\Game\Dto;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;

/**
 * Прочитанная строка `game_scene`.
 */
final class GameSceneRecord
{
    private const INVALID = 'Game scene row is invalid';

    /**
     * Собирает запись.
     *
     * @param int $id Id.
     * @param int $gameId Игра.
     * @param int|null $sourceLocationId Исходная локация.
     * @param int|null $sourceVersion Версия исходной локации.
     * @param string $name Имя.
     * @param string $folderCode Код папки сцены.
     * @param string $description Описание.
     * @param int $resolution Единиц сцены на ипари.
     * @param int $schemaVersion Версия формы снимка.
     * @param string $lighting Освещение.
     * @param string $weather Погода.
     * @param bool $allowBlockedPlacement Разрешить стены.
     * @param string $status Фаза.
     * @param string $battlegroundPolicy Политика.
     * @param bool $isCurrent Текущая сцена.
     * @param bool $isEnabled Включена.
     * @param bool $showGrid Показывать сетку.
     * @param bool $snapToGrid Привязка фигур к сетке.
     * @param bool $fogEnabled Включён ли туман войны.
     * @param bool $fogUnknownZone Есть ли неизвестная зона карты.
     * @param int $geometryVersion Версия геометрии.
     * @param int $stateVersion Версия состояния.
     * @param DateTime $createdAt Создана.
     * @param DateTime $updatedAt Обновлена.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $gameId,
        private readonly ?int $sourceLocationId,
        private readonly ?int $sourceVersion,
        private readonly string $name,
        private readonly string $folderCode,
        private readonly string $description,
        private readonly int $resolution,
        private readonly int $schemaVersion,
        private readonly string $lighting,
        private readonly string $weather,
        private readonly bool $allowBlockedPlacement,
        private readonly string $status,
        private readonly string $battlegroundPolicy,
        private readonly bool $isCurrent,
        private readonly bool $isEnabled,
        private readonly bool $showGrid,
        private readonly bool $snapToGrid,
        private readonly bool $fogEnabled,
        private readonly bool $fogUnknownZone,
        private readonly int $geometryVersion,
        private readonly int $stateVersion,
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
            GameRowFields::nullableInt($fields, 'source_location_id', self::INVALID),
            GameRowFields::nullableInt($fields, 'source_version', self::INVALID),
            GameRowFields::string($fields, 'name', self::INVALID),
            GameRowFields::string($fields, 'folder_code', self::INVALID),
            GameRowFields::text($fields, 'description', self::INVALID),
            GameRowFields::int($fields, 'resolution', self::INVALID),
            GameRowFields::int($fields, 'schema_version', self::INVALID),
            GameRowFields::string($fields, 'lighting', self::INVALID),
            GameRowFields::string($fields, 'weather', self::INVALID),
            GameRowFields::bool($fields, 'allow_blocked_placement', self::INVALID),
            GameRowFields::string($fields, 'status', self::INVALID),
            GameRowFields::string($fields, 'battleground_policy', self::INVALID),
            GameRowFields::bool($fields, 'is_current', self::INVALID),
            GameRowFields::bool($fields, 'is_enabled', self::INVALID),
            GameRowFields::bool($fields, 'show_grid', self::INVALID),
            GameRowFields::bool($fields, 'snap_to_grid', self::INVALID),
            GameRowFields::bool($fields, 'fog_enabled', self::INVALID),
            GameRowFields::bool($fields, 'fog_unknown_zone', self::INVALID),
            GameRowFields::int($fields, 'geometry_version', self::INVALID),
            GameRowFields::int($fields, 'state_version', self::INVALID),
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
     * Исходная локация.
     *
     * @return int|null Id или null.
     */
    public function getSourceLocationId(): ?int
    {
        return $this->sourceLocationId;
    }

    /**
     * Версия исходной локации.
     *
     * @return int|null Версия или null.
     */
    public function getSourceVersion(): ?int
    {
        return $this->sourceVersion;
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
     * Код папки сцены.
     *
     * @return string Код или '' для корня.
     */
    public function getFolderCode(): string
    {
        return $this->folderCode;
    }

    /**
     * Описание.
     *
     * @return string Текст.
     */
    public function getDescription(): string
    {
        return $this->description;
    }

    /**
     * Разрешение.
     *
     * @return int Единиц на ипари.
     */
    public function getResolution(): int
    {
        return $this->resolution;
    }

    /**
     * Версия формы снимка.
     *
     * @return int Версия.
     */
    public function getSchemaVersion(): int
    {
        return $this->schemaVersion;
    }

    /**
     * Освещение.
     *
     * @return string Код освещения.
     */
    public function getLighting(): string
    {
        return $this->lighting;
    }

    /**
     * Погода.
     *
     * @return string Код погоды.
     */
    public function getWeather(): string
    {
        return $this->weather;
    }

    /**
     * Разрешать ли постановку в стены.
     *
     * @return bool Флаг.
     */
    public function isAllowBlockedPlacement(): bool
    {
        return $this->allowBlockedPlacement;
    }

    /**
     * Фаза сцены.
     *
     * @return string Код фазы.
     */
    public function getStatus(): string
    {
        return $this->status;
    }

    /**
     * Политика battleground.
     *
     * @return string Код политики.
     */
    public function getBattlegroundPolicy(): string
    {
        return $this->battlegroundPolicy;
    }

    /**
     * Текущая ли сцена.
     *
     * @return bool Флаг.
     */
    public function isCurrent(): bool
    {
        return $this->isCurrent;
    }

    /**
     * Включена ли сцена.
     *
     * @return bool Флаг.
     */
    public function isEnabled(): bool
    {
        return $this->isEnabled;
    }

    /**
     * Показывать ли сетку поверх сцены.
     *
     * @return bool Флаг.
     */
    public function isShowGrid(): bool
    {
        return $this->showGrid;
    }

    /**
     * Привязывать ли постановку и перемещение фигур к сетке.
     *
     * @return bool Флаг.
     */
    public function isSnapToGrid(): bool
    {
        return $this->snapToGrid;
    }

    /**
     * Включён ли туман войны.
     *
     * @return bool Флаг.
     */
    public function isFogEnabled(): bool
    {
        return $this->fogEnabled;
    }

    /**
     * Есть ли на карте неизвестная зона.
     *
     * @return bool Флаг.
     */
    public function isFogUnknownZone(): bool
    {
        return $this->fogUnknownZone;
    }

    /**
     * Версия геометрии.
     *
     * @return int Версия.
     */
    public function getGeometryVersion(): int
    {
        return $this->geometryVersion;
    }

    /**
     * Версия состояния.
     *
     * @return int Версия.
     */
    public function getStateVersion(): int
    {
        return $this->stateVersion;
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
