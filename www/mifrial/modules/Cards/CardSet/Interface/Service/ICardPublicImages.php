<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Interface\Service;

/**
 * Публичная отдача байтов картинок, привязанных к активным картам.
 */
interface ICardPublicImages
{
    /**
     * Отдаёт байты файла картинки карты или голый 404.
     *
     * @param int $fileId Внутренний id файла.
     * @param string|null $ifNoneMatch Заголовок клиента.
     *
     * @return void
     */
    public function emitImage(int $fileId, ?string $ifNoneMatch): void;
}
