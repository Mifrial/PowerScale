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
     *     meta: array<string, mixed>,
     *     isShared: bool,
     *     ownerId: int|null,
     *     isArchived: bool
     * }> id → данные ассета.
     */
    public function findByIds(array $assetIds): array;
}
