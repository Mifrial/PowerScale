<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Service;

use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Map\Dto\MapFolderRecord;
use Mifrial\Roleplay\Map\Exception\MapInvalidException;
use Mifrial\Roleplay\Map\Repository\MapFolderRepository;

/**
 * Дерево папок библиотеки: чтение, валидация и атомарная замена.
 */
final class MapFolders
{
    /**
     * Создаёт сценарий.
     *
     * @param MapFolderRepository $folders Папки.
     * @param MapFolderTreeValidator $validator Валидатор дерева.
     * @param MapFolderNormalizer $normalizer Нормализация кодов.
     * @param ISmartTableGateway $gateway Транзакции.
     * @param MapLibraryService $libraryService Библиотеки.
     *
     * @return void
     */
    public function __construct(
        private readonly MapFolderRepository $folders,
        private readonly MapFolderTreeValidator $validator,
        private readonly MapFolderNormalizer $normalizer,
        private readonly ISmartTableGateway $gateway,
        private readonly MapLibraryService $libraryService,
    ) {
    }

    /**
     * Папки библиотеки.
     *
     * @param int $ownerId Владелец.
     *
     * @return array<int, MapFolderRecord> Папки.
     *
     * @throws MapInvalidException Если строка битая.
     */
    public function getList(int $ownerId): array
    {
        return $this->folders->getListByOwner($ownerId);
    }

    /**
     * Атомарно заменяет дерево папок.
     *
     * @param int $ownerId Владелец.
     * @param array<mixed> $rawFolders Узлы входа.
     *
     * @return void
     *
     * @throws MapInvalidException Если дерево некорректно или запись не удалась.
     */
    public function save(int $ownerId, array $rawFolders): void
    {
        $this->libraryService->ensureForOwner($ownerId);
        $values = $this->validator->validate($rawFolders);
        $this->gateway->transaction(function () use ($ownerId, $values): void {
            $this->folders->replaceTree($ownerId, $values);
        });
    }

    /**
     * Нормализует код папки и проверяет его существование ('' — корень).
     *
     * @param int $ownerId Владелец.
     * @param string $rawCode Код из входа.
     *
     * @return string Нормализованный код.
     *
     * @throws MapInvalidException Если код неизвестен или битый.
     */
    public function assertCode(int $ownerId, string $rawCode): string
    {
        $this->libraryService->ensureForOwner($ownerId);
        if ($rawCode === '') {
            return '';
        }

        $code = $this->normalizer->normalizeCode($rawCode);
        $this->folders->assertCodes($ownerId, [$code]);

        return $code;
    }
}
