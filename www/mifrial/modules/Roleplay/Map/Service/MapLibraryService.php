<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\User\Interface\Service\IUserAccounts;
use Mifrial\Roleplay\Map\Dto\MapLibraryCatalogItem;
use Mifrial\Roleplay\Map\Dto\MapLibraryPage;
use Mifrial\Roleplay\Map\Dto\MapLibraryRecord;
use Mifrial\Roleplay\Map\Exception\MapDeniedException;
use Mifrial\Roleplay\Map\Exception\MapInvalidException;
use Mifrial\Roleplay\Map\Exception\MapNotFoundException;
use Mifrial\Roleplay\Map\Repository\MapLibraryRepository;
use Mifrial\Roleplay\Map\Repository\MapRepository;

/**
 * Библиотека карт: ленивое создание, настройки и публичный каталог.
 */
final class MapLibraryService
{
    private const DEFAULT_NAME = 'Библиотека карт';

    private const MAX_NAME_LENGTH = 255;

    private const MAX_DESCRIPTION_LENGTH = 20000;

    /**
     * Создаёт сервис.
     *
     * @param MapLibraryRepository $libraries Библиотеки.
     * @param MapLibraryAccess $access Доступ к библиотекам.
     * @param MapRepository $maps Карты.
     * @param IUserAccounts $userAccounts Профили владельцев.
     *
     * @return void
     */
    public function __construct(
        private readonly MapLibraryRepository $libraries,
        private readonly MapLibraryAccess $access,
        private readonly MapRepository $maps,
        private readonly IUserAccounts $userAccounts,
    ) {
    }

    /**
     * Возвращает библиотеку владельца, создавая её при отсутствии.
     *
     * @param int $ownerId Владелец.
     *
     * @return MapLibraryRecord Библиотека.
     *
     * @throws MapInvalidException Если строку не удалось создать.
     */
    public function ensureForOwner(int $ownerId): MapLibraryRecord
    {
        $library = $this->libraries->getByOwner($ownerId);
        if ($library !== null) {
            return $library;
        }

        try {
            $this->libraries->add($ownerId, self::DEFAULT_NAME, '', 'public');
        } catch (MapInvalidException) {
            $library = $this->libraries->getByOwner($ownerId);
            if ($library !== null) {
                return $library;
            }

            throw new MapInvalidException('Map library creation failed');
        }

        $library = $this->libraries->getByOwner($ownerId);
        if ($library === null) {
            throw new MapInvalidException('Map library was not created');
        }

        return $library;
    }

    /**
     * Библиотека для просмотра; своя создаётся лениво.
     *
     * @param RequestActor $actor Актор.
     * @param int $ownerId Владелец.
     *
     * @return MapLibraryRecord Библиотека.
     *
     * @throws MapNotFoundException Если библиотеки нет.
     * @throws MapDeniedException Если доступа нет.
     */
    public function getForView(RequestActor $actor, int $ownerId): MapLibraryRecord
    {
        if ($ownerId === $actor->getUserId()) {
            $this->ensureForOwner($ownerId);
        }

        return $this->access->requireLibraryForView($actor, $ownerId);
    }

    /**
     * Сохраняет настройки библиотеки.
     *
     * @param RequestActor $actor Актор.
     * @param int $ownerId Владелец.
     * @param string $name Название.
     * @param string $description Описание.
     * @param string $visibility Видимость: public или private.
     *
     * @return MapLibraryRecord Библиотека после записи.
     *
     * @throws MapInvalidException Если поля недопустимы.
     */
    public function save(
        RequestActor $actor,
        int $ownerId,
        string $name,
        string $description,
        string $visibility,
    ): MapLibraryRecord {
        $this->assertFields($name, $description, $visibility);
        $this->ensureForOwner($ownerId);
        $library = $this->access->requireLibraryForEdit($actor, $ownerId);
        $this->libraries->update($library->getId(), [
            'name' => trim($name),
            'description' => $description,
            'visibility' => $visibility,
        ]);

        return $this->access->requireLibraryForView($actor, $ownerId);
    }

    /**
     * Страница публичных библиотек.
     *
     * @param int $limit Размер.
     * @param int $offset Сдвиг.
     * @param string|null $searchQuery Подстрока названия.
     *
     * @return MapLibraryPage Страница.
     *
     * @throws MapInvalidException Если запрос недопустим.
     */
    public function findPublicPage(int $limit, int $offset, ?string $searchQuery): MapLibraryPage
    {
        if ($limit < 1 || $limit > 100 || $offset < 0) {
            throw new MapInvalidException('Map library page bounds are invalid');
        }

        $trimmed = $searchQuery === null ? null : trim($searchQuery);
        $result = $this->libraries->findPublicPage($limit, $offset, $trimmed === '' ? null : $trimmed);
        $libraries = array_map(
            static fn (array $row): MapLibraryRecord => MapLibraryRecord::fromNormalized($row),
            $result->rows(),
        );
        $counts = $this->maps->countPublicByOwners(
            array_map(static fn (MapLibraryRecord $library): int => $library->getOwnerId(), $libraries),
        );
        $names = $this->ownerNames(array_map(
            static fn (MapLibraryRecord $library): int => $library->getOwnerId(),
            $libraries,
        ));
        $items = array_map(
            static fn (MapLibraryRecord $library): MapLibraryCatalogItem => new MapLibraryCatalogItem(
                $library,
                $names[$library->getOwnerId()] ?? ('Пользователь #' . $library->getOwnerId()),
                $counts[$library->getOwnerId()] ?? 0,
            ),
            $libraries,
        );

        return new MapLibraryPage($items, $result->total() ?? 0);
    }

    /**
     * Проверяет поля настроек библиотеки.
     *
     * @param string $name Название.
     * @param string $description Описание.
     * @param string $visibility Видимость: public или private.
     *
     * @return void
     *
     * @throws MapInvalidException Если поле недопустимо.
     */
    private function assertFields(string $name, string $description, string $visibility): void
    {
        $trimmedName = trim($name);
        if ($trimmedName === '' || mb_strlen($trimmedName) > self::MAX_NAME_LENGTH) {
            throw new MapInvalidException('Map library name is invalid');
        }

        if (mb_strlen($description) > self::MAX_DESCRIPTION_LENGTH) {
            throw new MapInvalidException('Map library description is too long');
        }

        if (!in_array($visibility, ['public', 'private'], true)) {
            throw new MapInvalidException('Map library visibility is invalid');
        }
    }

    /**
     * Подписи владельцев.
     *
     * @param array<int, int> $ownerIds Владельцы.
     *
     * @return array<int, string> Id => подпись.
     */
    private function ownerNames(array $ownerIds): array
    {
        if ($ownerIds === []) {
            return [];
        }

        $names = [];
        foreach ($this->userAccounts->getByIds(array_values(array_unique($ownerIds))) as $user) {
            $nickname = $user->getNickname();
            $names[$user->getId()] = $nickname !== null && $nickname !== '' ? $nickname : $user->getName();
        }

        return $names;
    }
}
