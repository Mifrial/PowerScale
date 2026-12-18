<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Interface\Service;

use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardTable\Exception\CardTableDeniedException;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Публичный контракт доставки изменений стола: вход, хвост и проверка доступа.
 */
interface ICardTableDelivery
{
    /**
     * Проверяет доступ и отдаёт курсор/версию для hello.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int|null $seatId Активный стул.
     *
     * @return array{cursor: int, version: int} Максимум и версия.
     *
     * @throws CardNotFoundException Если стол отсутствует или скрыт.
     * @throws CardTableDeniedException Если актор не участник.
     */
    public function open(RequestActor $actor, int $tableId, ?int $seatId = null): array;

    /**
     * Хвост строк строго после курсора, спроецированный под актора.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $lastCursor Курсор клиента.
     * @param int|null $seatId Активный стул.
     *
     * @return array{cursor: int, version: int, keys: array<int, array{type: string, id: int}>}|null Кадр или null.
     *
     * @throws CardNotFoundException Если стол пропал или скрыт.
     * @throws CardTableDeniedException Если актор потерял роль участника.
     */
    public function tail(RequestActor $actor, int $tableId, int $lastCursor, ?int $seatId = null): ?array;

    /**
     * Узко проверяет существование стола и роль участника.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int|null $seatId Активный стул.
     *
     * @return void
     *
     * @throws CardNotFoundException Если стол отсутствует или скрыт.
     * @throws CardTableDeniedException Если роль не host|seat|reserved.
     */
    public function assertStreamAccess(RequestActor $actor, int $tableId, ?int $seatId = null): void;
}
