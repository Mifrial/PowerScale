<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Roleplay\Map\Dto\Action\FindMapLibrariesInput;
use Mifrial\Roleplay\Map\Dto\Action\GetMapLibraryInput;
use Mifrial\Roleplay\Map\Dto\Action\MoveMapToFolderInput;
use Mifrial\Roleplay\Map\Dto\Action\SaveMapFoldersInput;
use Mifrial\Roleplay\Map\Dto\Action\SaveMapLibraryInput;
use Mifrial\Roleplay\Map\Dto\MapFolderRecord;
use Mifrial\Roleplay\Map\Dto\MapLibraryRecord;
use Mifrial\Roleplay\Map\Repository\MapRepository;

/**
 * HTTP-сценарии библиотеки карт: дерево папок, настройки, каталог и перенос.
 */
final class MapLibraryHttp
{
    /**
     * Создаёт сценарий.
     *
     * @param MapAccessService $accessService Доступ к картам.
     * @param MapLibraryAccess $libraryAccess Доступ к библиотекам.
     * @param MapLibraryService $libraryService Библиотеки.
     * @param MapFolders $folders Папки.
     * @param MapRepository $maps Карты.
     * @param MapViewAssembler $viewAssembler JSON.
     *
     * @return void
     */
    public function __construct(
        private readonly MapAccessService $accessService,
        private readonly MapLibraryAccess $libraryAccess,
        private readonly MapLibraryService $libraryService,
        private readonly MapFolders $folders,
        private readonly MapRepository $maps,
        private readonly MapViewAssembler $viewAssembler,
    ) {
    }

    /**
     * Библиотека с деревом папок и счётчиками.
     *
     * @param GetMapLibraryInput $input JSON.
     *
     * @return array<string, mixed> Библиотека и папки.
     */
    public function getLibrary(GetMapLibraryInput $input): array
    {
        $actor = $this->accessService->requireActor();
        $ownerId = $input->ownerId->isPresent() ? $input->ownerId->getValue() : $actor->getUserId();
        $library = $this->libraryService->getForView($actor, $ownerId);
        $fullAccess = $this->isFullAccess($actor, $library);
        $allowedCodes = $this->libraryAccess->visibleFolderCodes($actor, $library);
        $query = $input->q->isPresent() ? $input->q->getValue() : '';
        $query = trim($query);
        $counts = $this->maps->countByFolder(
            $library->getOwnerId(),
            $query === '' ? null : $query,
            $input->isArchived->isPresent() && $input->isArchived->getValue() === true,
            !$fullAccess,
            $allowedCodes,
        );
        $folders = $this->foldersJson($this->folders->getList($library->getOwnerId()), $counts, $allowedCodes);

        return [
            'library' => $this->viewAssembler->assembleLibrary(
                $library,
                $actor->getUserId(),
                $this->libraryAccess->canEditLibrary($actor, $library),
            ),
            'folders' => $folders,
            'totalMaps' => array_sum($counts),
        ];
    }

    /**
     * Сохраняет настройки библиотеки.
     *
     * @param SaveMapLibraryInput $input JSON.
     *
     * @return array<string, mixed> Библиотека.
     */
    public function saveLibrary(SaveMapLibraryInput $input): array
    {
        $actor = $this->accessService->requireActor();
        $ownerId = $input->ownerId->isPresent() ? $input->ownerId->getValue() : $actor->getUserId();
        $library = $this->libraryService->save(
            $actor,
            $ownerId,
            $input->name,
            $input->description,
            $input->visibility,
        );

        return $this->viewAssembler->assembleLibrary(
            $library,
            $actor->getUserId(),
            $this->libraryAccess->canEditLibrary($actor, $library),
        );
    }

    /**
     * Каталог публичных библиотек.
     *
     * @param FindMapLibrariesInput $input JSON.
     *
     * @return array<string, mixed> Страница.
     */
    public function findLibraries(FindMapLibrariesInput $input): array
    {
        $this->accessService->requireActor();
        $page = $this->libraryService->findPublicPage(
            $input->limit,
            $input->offset,
            $input->q->isPresent() ? $input->q->getValue() : null,
        );
        $items = [];
        foreach ($page->getItems() as $item) {
            $items[] = $this->viewAssembler->assembleLibraryCatalogItem($item);
        }

        return ['items' => $items, 'total' => $page->getTotal()];
    }

    /**
     * Заменяет дерево папок библиотеки.
     *
     * @param SaveMapFoldersInput $input JSON.
     *
     * @return array<string, mixed> Пустой результат.
     */
    public function saveFolders(SaveMapFoldersInput $input): array
    {
        $actor = $this->accessService->requireActor();
        $ownerId = $input->ownerId->isPresent() ? $input->ownerId->getValue() : $actor->getUserId();
        if ($ownerId === $actor->getUserId()) {
            $this->libraryService->ensureForOwner($ownerId);
        }

        $this->libraryAccess->requireLibraryForEdit($actor, $ownerId);
        $this->folders->save($ownerId, $input->folders);

        return [];
    }

    /**
     * Переносит карту в папку библиотеки.
     *
     * @param MoveMapToFolderInput $input JSON.
     *
     * @return array<string, mixed> id и folderCode.
     */
    public function moveToFolder(MoveMapToFolderInput $input): array
    {
        $actor = $this->accessService->requireActor();
        $map = $this->accessService->requireMapForEdit($actor, $input->id);
        $folderCode = $this->folders->assertCode($map->getOwnerId(), $input->folderCode);
        if ($map->getFolderCode() !== $folderCode) {
            $this->maps->setFolder($map->getId(), $folderCode);
        }

        return ['id' => $map->getId(), 'folderCode' => $folderCode];
    }

    /**
     * Полный доступ к библиотеке.
     *
     * @param RequestActor $actor Актор.
     * @param MapLibraryRecord $library Библиотека.
     *
     * @return bool Флаг.
     */
    private function isFullAccess(RequestActor $actor, MapLibraryRecord $library): bool
    {
        return $this->accessService->canViewAll($actor) || $library->getOwnerId() === $actor->getUserId();
    }

    /**
     * JSON папок с фильтром видимости.
     *
     * @param array<int, MapFolderRecord> $folders Папки.
     * @param array<string, int> $counts Счётчики.
     * @param array<int, string>|null $allowedCodes Доступные коды или null.
     *
     * @return array<int, array<string, mixed>> JSON.
     */
    private function foldersJson(array $folders, array $counts, ?array $allowedCodes): array
    {
        $items = [];
        foreach ($folders as $folder) {
            if ($allowedCodes !== null && !in_array($folder->getCode(), $allowedCodes, true)) {
                continue;
            }

            $items[] = $this->viewAssembler->assembleFolder($folder, $counts[$folder->getCode()] ?? 0);
        }

        return $items;
    }
}
