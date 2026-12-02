<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Dto;

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods

use Mifrial\Core\Kernel\Value\DateTime;

/**
 * Прочитанная строка `map`.
 */
final class MapRecord
{
    /**
     * Собирает запись.
     *
     * @param int $id Id.
     * @param int $ownerId Владелец.
     * @param string $name Имя.
     * @param string $description Описание.
     * @param string $visibility Видимость: public или private.
     * @param string $kind Вид карты: art или region.
     * @param int $fillOpacity Плотность заливки объектов, 0–100.
     * @param string $folderCode Папка или '' для корня.
     * @param bool $isArchived Архив.
     * @param int $version Версия публикации.
     * @param int|null $updatedBy Кто опубликовал.
     * @param DateTime $createdAt Создана.
     * @param DateTime $updatedAt Обновлена.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $ownerId,
        private readonly string $name,
        private readonly string $description,
        private readonly string $visibility,
        private readonly string $kind,
        private readonly int $fillOpacity,
        private readonly string $folderCode,
        private readonly bool $isArchived,
        private readonly int $version,
        private readonly ?int $updatedBy,
        private readonly DateTime $createdAt,
        private readonly DateTime $updatedAt,
    ) {
    }

    /**
     * Строка из гидрата SmartTable.
     *
     * @param array<string, mixed> $fields Строка.
     *
     * @return self Запись.
     */
    public static function fromNormalized(array $fields): self
    {
        // ALTER добавляет колонку без умолчания: у старых строк вид пустой.
        $kind = (string) (MapValues::optionalString($fields, 'kind') ?? '');

        return new self(
            MapValues::requireInt($fields, 'id'),
            MapValues::requireInt($fields, 'owner_id'),
            MapValues::requireString($fields, 'name'),
            MapValues::requireString($fields, 'description'),
            MapValues::requireString($fields, 'visibility'),
            $kind === '' ? 'art' : $kind,
            MapValues::optionalInt($fields, 'fill_opacity') ?? 55,
            MapValues::optionalString($fields, 'folder_code') ?? '',
            MapValues::requireBool($fields, 'is_archived'),
            MapValues::requireInt($fields, 'version'),
            MapValues::optionalInt($fields, 'updated_by'),
            MapValues::requireDateTime($fields, 'created_at'),
            MapValues::requireDateTime($fields, 'updated_at'),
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
     * Владелец.
     *
     * @return int Id учётки.
     */
    public function getOwnerId(): int
    {
        return $this->ownerId;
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
     * Описание.
     *
     * @return string Текст.
     */
    public function getDescription(): string
    {
        return $this->description;
    }

    /**
     * Видимость.
     *
     * @return string public|private.
     */
    public function getVisibility(): string
    {
        return $this->visibility;
    }

    /**
     * Вид карты.
     *
     * @return string art|region.
     */
    public function getKind(): string
    {
        return $this->kind;
    }

    /**
     * Плотность заливки объектов.
     *
     * @return int Процент, 0–100.
     */
    public function getFillOpacity(): int
    {
        return $this->fillOpacity;
    }

    /**
     * Папка карты.
     *
     * @return string Код папки или '' для корня.
     */
    public function getFolderCode(): string
    {
        return $this->folderCode;
    }

    /**
     * Архив.
     *
     * @return bool Флаг.
     */
    public function isArchived(): bool
    {
        return $this->isArchived;
    }

    /**
     * Версия.
     *
     * @return int Версия.
     */
    public function getVersion(): int
    {
        return $this->version;
    }

    /**
     * Кто опубликовал.
     *
     * @return int|null Id учётки или null.
     */
    public function getUpdatedBy(): ?int
    {
        return $this->updatedBy;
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
