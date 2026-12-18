<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardTable\Dto\CardTableSyncQuery;
use Mifrial\Cards\CardTable\Exception\CardTableDeniedException;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableDelivery;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableSyncClock;
use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Http\SseEmitter;
use Mifrial\Core\Kernel\Interface\Http\IHttpRequest;
use Mifrial\Core\User\Interface\Service\IUserAccess;

/**
 * Держит /api/cards/sync: hello, курсорный хвост, ping, потолок и потерю доступа.
 */
final class CardTableDeliverySync
{
    private const TICK_SECONDS = 1;

    private const COMMENT_TICKS = 15;

    private const ACCESS_CHECK_TICKS = 5;

    private const MAX_LIFETIME_SECONDS = 30;

    private const LIFETIME_JITTER_SECONDS = 5;

    /**
     * Создаёт цикл потока.
     *
     * @param IUserAccess $userAccess Актор запроса.
     * @param ICardTableDelivery $delivery Доставка стола.
     * @param ICardTableSyncClock $clock Часы и обрыв.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly ICardTableDelivery $delivery,
        private readonly ICardTableSyncClock $clock,
    ) {
    }

    /**
     * Открывает поток после проверки query и доступа, затем крутит тики.
     *
     * @param IHttpRequest $httpRequest GET-запрос.
     * @param SseEmitter $sseEmitter Приёмник байтов.
     *
     * @return void
     *
     * @throws ActionException AUTH_REQUIRED, INVALID_PARAMS, CARD_NOT_FOUND или CARD_TABLE_DENIED до потока.
     */
    public function run(IHttpRequest $httpRequest, SseEmitter $sseEmitter): void
    {
        $actor = $this->userAccess->requireActor();
        $query = CardTableSyncQuery::fromRequest($httpRequest);
        $seatId = $query->getSeatId();
        $opened = $this->delivery->open($actor, $query->getTableId(), $seatId);
        $deadline = $this->clock->now()
            + self::MAX_LIFETIME_SECONDS
            + random_int(0, self::LIFETIME_JITTER_SECONDS);
        $sseEmitter->start();
        try {
            $cursor = $this->writeInitial($sseEmitter, $actor, $query, $opened);
            $this->loop($sseEmitter, $actor, $query->getTableId(), $seatId, $cursor, $deadline);
        } catch (CardNotFoundException | CardTableDeniedException) {
            return;
        }
    }

    /**
     * Hello или немедленный хвост reconnect после старта потока.
     *
     * @param SseEmitter $sseEmitter Поток.
     * @param RequestActor $actor Актор.
     * @param CardTableSyncQuery $query Query.
     * @param array{cursor: int, version: int} $opened Максимум и версия.
     *
     * @return int Курсор после начального кадра.
     *
     * @throws CardNotFoundException Если стол пропал во время открытия.
     * @throws CardTableDeniedException Если доступ потерян во время открытия.
     */
    private function writeInitial(
        SseEmitter $sseEmitter,
        RequestActor $actor,
        CardTableSyncQuery $query,
        array $opened,
    ): int {
        $tableId = $query->getTableId();
        $lastCursor = $query->getLastCursor();
        $seatId = $query->getSeatId();
        if ($lastCursor === null || $lastCursor > $opened['cursor']) {
            $this->writeFrame($sseEmitter, $tableId, [
                'cursor' => $opened['cursor'],
                'version' => $opened['version'],
                'keys' => [],
            ]);

            return $opened['cursor'];
        }

        $frame = $this->delivery->tail($actor, $tableId, $lastCursor, $seatId);
        if ($frame === null) {
            return $lastCursor;
        }

        $this->writeFrame($sseEmitter, $tableId, $frame);

        return $frame['cursor'];
    }

    /**
     * Тики до обрыва или потолка жизни.
     *
     * @param SseEmitter $sseEmitter Поток.
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int|null $seatId Активный стул.
     * @param int $cursor Исходный курсор.
     * @param int $deadline Unix-секунды потолка.
     *
     * @return void
     *
     * @throws CardNotFoundException При пропаже стола.
     * @throws CardTableDeniedException При потере роли.
     */
    private function loop(
        SseEmitter $sseEmitter,
        RequestActor $actor,
        int $tableId,
        ?int $seatId,
        int $cursor,
        int $deadline,
    ): void {
        $quiet = 0;
        $tick = 0;
        while (!$this->clock->isAborted() && $this->clock->now() < $deadline) {
            $tick++;
            $frame = $this->delivery->tail($actor, $tableId, $cursor, $seatId);
            $cursor = $this->writeTick(
                $sseEmitter,
                $actor,
                $tableId,
                $seatId,
                $cursor,
                $frame,
                $tick,
                $quiet,
            );
            $this->clock->sleep(self::TICK_SECONDS);
        }
    }

    /**
     * Один тик: кадр, проверка доступа или ping.
     *
     * @param SseEmitter $sseEmitter Поток.
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int|null $seatId Активный стул.
     * @param int $cursor Текущий курсор.
     * @param array{cursor: int, version: int, keys: array<int, array{type: string, id: int}>}|null $frame Кадр.
     * @param int $tick Номер тика.
     * @param int $quiet Тихих тиков подряд.
     *
     * @return int Обновлённый курсор.
     *
     * @throws CardNotFoundException При пропаже стола.
     * @throws CardTableDeniedException При потере роли.
     */
    private function writeTick(
        SseEmitter $sseEmitter,
        RequestActor $actor,
        int $tableId,
        ?int $seatId,
        int $cursor,
        ?array $frame,
        int $tick,
        int &$quiet,
    ): int {
        if ($frame !== null) {
            $this->writeFrame($sseEmitter, $tableId, $frame);
            $quiet = 0;

            return $frame['cursor'];
        }

        if ($tick % self::ACCESS_CHECK_TICKS === 0) {
            $this->delivery->assertStreamAccess($actor, $tableId, $seatId);
        }

        $quiet++;
        if ($quiet >= self::COMMENT_TICKS) {
            $sseEmitter->writeComment('ping');
            $quiet = 0;
        }

        return $cursor;
    }

    /**
     * Пишет кадр sync с eventId tableId.cursor.
     *
     * @param SseEmitter $sseEmitter Поток.
     * @param int $tableId Стол.
     * @param array{cursor: int, version: int, keys: array<int, array{type: string, id: int}>} $frame Кадр.
     *
     * @return void
     */
    private function writeFrame(SseEmitter $sseEmitter, int $tableId, array $frame): void
    {
        $sseEmitter->writeEvent('sync', $frame, $tableId . '.' . $frame['cursor']);
    }
}
