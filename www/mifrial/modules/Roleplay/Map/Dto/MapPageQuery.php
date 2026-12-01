<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Dto;

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies

/**
 * Проверенный запрос страницы карт.
 */
final class MapPageQuery
{
    /**
     * Собирает запрос.
     *
     * @param int $viewerId Зритель.
     * @param bool $canViewAll Видит все карты.
     * @param int $limit Размер страницы.
     * @param int $offset Сдвиг.
     * @param string|null $searchQuery Подстрока имени.
     * @param int|null $ownerId Фильтр владельца.
     * @param string|null $folderCode Папка или null без фильтра; '' — корень.
     * @param array<int, string>|null $allowedFolderCodes Доступные папки или null без ограничения.
     * @param bool $isArchived Архивные.
     *
     * @return void
     */
    public function __construct(
        private readonly int $viewerId,
        private readonly bool $canViewAll,
        private readonly int $limit,
        private readonly int $offset,
        private readonly ?string $searchQuery,
        private readonly ?int $ownerId,
        private readonly ?string $folderCode,
        private readonly ?array $allowedFolderCodes,
        private readonly bool $isArchived,
    ) {
    }

    /**
     * Зритель.
     *
     * @return int Id.
     */
    public function getViewerId(): int
    {
        return $this->viewerId;
    }

    /**
     * Видит все.
     *
     * @return bool Флаг.
     */
    public function canViewAll(): bool
    {
        return $this->canViewAll;
    }

    /**
     * Размер страницы.
     *
     * @return int Limit.
     */
    public function getLimit(): int
    {
        return $this->limit;
    }

    /**
     * Сдвиг.
     *
     * @return int Offset.
     */
    public function getOffset(): int
    {
        return $this->offset;
    }

    /**
     * Подстрока.
     *
     * @return string|null Подстрока или null.
     */
    public function getSearchQuery(): ?string
    {
        return $this->searchQuery;
    }

    /**
     * Владелец.
     *
     * @return int|null Id или null.
     */
    public function getOwnerId(): ?int
    {
        return $this->ownerId;
    }

    /**
     * Папка.
     *
     * @return string|null Код папки, '' для корня или null без фильтра.
     */
    public function getFolderCode(): ?string
    {
        return $this->folderCode;
    }

    /**
     * Доступные папки.
     *
     * @return array<int, string>|null Коды или null без ограничения.
     */
    public function getAllowedFolderCodes(): ?array
    {
        return $this->allowedFolderCodes;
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
}
