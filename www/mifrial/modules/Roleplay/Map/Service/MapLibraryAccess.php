<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Roleplay\Map\Dto\MapFolderRecord;
use Mifrial\Roleplay\Map\Dto\MapLibraryRecord;
use Mifrial\Roleplay\Map\Exception\MapDeniedException;
use Mifrial\Roleplay\Map\Exception\MapInvalidException;
use Mifrial\Roleplay\Map\Exception\MapNotFoundException;
use Mifrial\Roleplay\Map\Repository\MapFolderRepository;
use Mifrial\Roleplay\Map\Repository\MapLibraryRepository;

/**
 * Доступ к библиотеке и цепочке её папок.
 */
final class MapLibraryAccess
{
    /**
     * Создаёт guard.
     *
     * @param MapLibraryRepository $libraryRepository Библиотеки.
     * @param MapFolderRepository $folderRepository Папки.
     *
     * @return void
     */
    public function __construct(
        private readonly MapLibraryRepository $libraryRepository,
        private readonly MapFolderRepository $folderRepository,
    ) {
    }

    /**
     * Видит все библиотеки и приватные папки.
     *
     * @param RequestActor $actor Актор.
     *
     * @return bool Флаг.
     */
    public function canViewAll(RequestActor $actor): bool
    {
        return $actor->hasKey(MapPermissionKeys::VIEW_ALL) || $actor->hasKey(MapPermissionKeys::EDIT_ALL);
    }

    /**
     * Может смотреть библиотеку.
     *
     * @param RequestActor $actor Актор.
     * @param MapLibraryRecord|null $library Библиотека; null — легаси без строки.
     *
     * @return bool Флаг.
     */
    public function canViewLibrary(RequestActor $actor, ?MapLibraryRecord $library): bool
    {
        if ($library === null) {
            return true;
        }

        return $this->canViewAll($actor)
            || $library->getOwnerId() === $actor->getUserId()
            || $library->getVisibility() === 'public';
    }

    /**
     * Может менять библиотеку и её папки.
     *
     * @param RequestActor $actor Актор.
     * @param MapLibraryRecord $library Библиотека.
     *
     * @return bool Флаг.
     */
    public function canEditLibrary(RequestActor $actor, MapLibraryRecord $library): bool
    {
        return $actor->hasKey(MapPermissionKeys::EDIT_ALL)
            || $library->getOwnerId() === $actor->getUserId();
    }

    /**
     * Библиотека для просмотра или отказ.
     *
     * @param RequestActor $actor Актор.
     * @param int $ownerId Владелец.
     *
     * @return MapLibraryRecord Библиотека.
     *
     * @throws MapNotFoundException Если библиотеки нет.
     * @throws MapDeniedException Если доступа нет.
     */
    public function requireLibraryForView(RequestActor $actor, int $ownerId): MapLibraryRecord
    {
        $library = $this->libraryRepository->getByOwner($ownerId);
        if ($library === null) {
            throw new MapNotFoundException();
        }

        if (!$this->canViewLibrary($actor, $library)) {
            throw new MapDeniedException();
        }

        return $library;
    }

    /**
     * Библиотека для правки или отказ.
     *
     * @param RequestActor $actor Актор.
     * @param int $ownerId Владелец.
     *
     * @return MapLibraryRecord Библиотека.
     *
     * @throws MapNotFoundException Если библиотеки нет.
     * @throws MapDeniedException Если правки нет.
     */
    public function requireLibraryForEdit(RequestActor $actor, int $ownerId): MapLibraryRecord
    {
        $library = $this->libraryRepository->getByOwner($ownerId);
        if ($library === null) {
            throw new MapNotFoundException();
        }

        if (!$this->canEditLibrary($actor, $library)) {
            throw new MapDeniedException();
        }

        return $library;
    }

    /**
     * Доступные папки библиотеки.
     *
     * @param RequestActor $actor Актор.
     * @param MapLibraryRecord $library Библиотека.
     *
     * @return array<int, string>|null Коды или null, если доступны все.
     */
    public function visibleFolderCodes(RequestActor $actor, MapLibraryRecord $library): ?array
    {
        if ($this->canViewAll($actor) || $library->getOwnerId() === $actor->getUserId()) {
            return null;
        }

        $folders = $this->folderRepository->getListByOwner($library->getOwnerId());

        return $this->publicFolderCodes($folders);
    }

    /**
     * Может смотреть карту в указанной папке библиотеки.
     *
     * @param RequestActor $actor Актор.
     * @param int $ownerId Владелец библиотеки.
     * @param string $folderCode Папка карты или '' для корня.
     *
     * @return bool Флаг.
     *
     * @throws MapInvalidException Если строка папки битая.
     */
    public function canViewMapPlacement(RequestActor $actor, int $ownerId, string $folderCode): bool
    {
        $library = $this->libraryRepository->getByOwner($ownerId);
        if (!$this->canViewLibrary($actor, $library)) {
            return false;
        }

        if ($library === null || $this->canViewAll($actor) || $ownerId === $actor->getUserId()) {
            return true;
        }

        if ($folderCode === '') {
            return true;
        }

        $folders = $this->folderRepository->getListByOwner($ownerId);

        return in_array($folderCode, $this->publicFolderCodes($folders), true);
    }

    /**
     * Коды папок с публичной цепочкой предков, включая корень.
     *
     * @param array<int, MapFolderRecord> $folders Папки библиотеки.
     *
     * @return array<int, string> Доступные коды.
     */
    private function publicFolderCodes(array $folders): array
    {
        $visible = ['' => true];
        $changed = true;
        while ($changed) {
            $changed = false;
            foreach ($folders as $folder) {
                if (isset($visible[$folder->getCode()]) || $folder->getVisibility() !== 'public') {
                    continue;
                }

                if (isset($visible[$folder->getParentCode()])) {
                    $visible[$folder->getCode()] = true;
                    $changed = true;
                }
            }
        }

        return array_keys($visible);
    }
}
