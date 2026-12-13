<?php

declare(strict_types=1);

namespace Mifrial\Library\Asset\Interface\Service;

/**
 * Чтение ассетов потребителем: что за файл и какие данные он несёт.
 *
 * Нужен редакторам, которые хранят у себя id ассета и при отдаче снимка
 * должны получить адрес картинки и `meta`, не повторяя разбор библиотеки.
 */
interface IAssetLookup
{
    /**
     * Ассеты по внутренним id.
     *
     * Отсутствующие и архивные строки в ответ не попадают: потребитель
     * решает сам, считать это ошибкой или пропустить.
     *
     * @param array<int, int> $assetIds Внутренние id.
     *
     * @return array<int, array{
     *     id: int,
     *     collectionModule: string,
     *     collectionCode: string,
     *     filePublicId: string|null,
     *     previewPublicId: string|null,
     *     width: int|null,
     *     height: int|null,
     *     meta: array<string, mixed>,
     *     isShared: bool,
     *     ownerId: int|null,
     *     isArchived: bool
     * }> id → данные ассета.
     */
    public function findByIds(array $assetIds): array;

    /**
     * Ассеты коллекции с указанными `meta.code`.
     *
     * Читает только строки нужной коллекции, не архивированные, и оставляет
     * запрошенные коды. При совпадении кода личный ассет владельца важнее
     * общего: карта рисует именно свою библиотеку.
     *
     * @param string $collectionModule Владелец коллекции.
     * @param string $collectionCode Код коллекции.
     * @param array<int, string> $codes Коды ассетов.
     * @param int|null $ownerId Владелец личной части или null — только общие.
     *
     * @return array<int, array{
     *     id: int,
     *     code: string,
     *     name: string,
     *     collectionModule: string,
     *     collectionCode: string,
     *     filePublicId: string|null,
     *     previewPublicId: string|null,
     *     width: int|null,
     *     height: int|null,
     *     meta: array<string, mixed>,
     *     isShared: bool,
     *     ownerId: int|null,
     *     isArchived: bool
     * }> Список ассетов.
     */
    public function findByCodes(
        string $collectionModule,
        string $collectionCode,
        array $codes,
        ?int $ownerId = null,
    ): array;
}
