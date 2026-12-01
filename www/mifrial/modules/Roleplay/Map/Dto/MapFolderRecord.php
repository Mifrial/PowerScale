<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Dto;

use Mifrial\Roleplay\Map\Exception\MapInvalidException;

/**
 * Прочитанная строка папки библиотеки карт.
 */
final class MapFolderRecord
{
    /**
     * Собирает запись.
     *
     * @param int $id Id.
     * @param int $ownerId Владелец библиотеки.
     * @param string $code Код папки.
     * @param string $parentCode Родитель или '' для корня.
     * @param string $name Название.
     * @param string $description Описание.
     * @param string $visibility Видимость: public или private.
     * @param int $sortOrder Порядок среди соседей.
     * @param string $icon Иконка.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $ownerId,
        private readonly string $code,
        private readonly string $parentCode,
        private readonly string $name,
        private readonly string $description,
        private readonly string $visibility,
        private readonly int $sortOrder,
        private readonly string $icon,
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
            MapValues::requireString($fields, 'code'),
            MapValues::requireString($fields, 'parent_code'),
            MapValues::requireString($fields, 'name'),
            MapValues::requireString($fields, 'description'),
            MapValues::requireString($fields, 'visibility'),
            MapValues::requireInt($fields, 'sort_order'),
            MapValues::requireString($fields, 'icon'),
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
     * Владелец библиотеки.
     *
     * @return int Id учётки.
     */
    public function getOwnerId(): int
    {
        return $this->ownerId;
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
     * Код родителя.
     *
     * @return string Код или '' для корня.
     */
    public function getParentCode(): string
    {
        return $this->parentCode;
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
     * Видимость папки.
     *
     * @return string public|private.
     */
    public function getVisibility(): string
    {
        return $this->visibility;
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
     * Иконка.
     *
     * @return string mdi-имя или ''.
     */
    public function getIcon(): string
    {
        return $this->icon;
    }
}
