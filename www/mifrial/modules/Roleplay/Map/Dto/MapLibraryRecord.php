<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Dto;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Map\Exception\MapInvalidException;

/**
 * Прочитанная строка `map_library`.
 */
final class MapLibraryRecord
{
    /**
     * Собирает запись.
     *
     * @param int $id Id.
     * @param int $ownerId Владелец библиотеки.
     * @param string $name Название.
     * @param string $description Описание.
     * @param string $visibility Видимость: public или private.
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
     *
     * @throws MapInvalidException Если поле битое.
     */
    public static function fromNormalized(array $fields): self
    {
        return new self(
            MapValues::requireInt($fields, 'id'),
            MapValues::requireInt($fields, 'owner_id'),
            MapValues::requireString($fields, 'name'),
            MapValues::requireString($fields, 'description'),
            MapValues::requireString($fields, 'visibility'),
            MapValues::requireDateTime($fields, 'created_at'),
            MapValues::requireDateTime($fields, 'updated_at'),
        );
    }

    /**
     * Id.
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
     * Название.
     *
     * @return string Название.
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
