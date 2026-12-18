<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\CardTable\Dto\CardTableFrame;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSeatRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSeatResolution;
use Mifrial\Cards\CardTable\Exception\CardTableDeniedException;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableDelivery;
use Mifrial\Cards\CardTable\Repository\CardTableDeliveryRepository;
use Mifrial\Cards\CardTable\Repository\CardTableRepository;
use Mifrial\Cards\CardTable\Repository\CardTableSeatRepository;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Фасад доставки стола: доступ участника, максимум курсора и кадр хвоста.
 */
final class CardTableDelivery implements ICardTableDelivery
{
    private const MEMBER_RELATIONS = ['host', 'seat', 'reserved'];

    /**
     * Создаёт фасад доставки.
     *
     * @param CardTableRepository $tables Столы.
     * @param CardTableSeatRepository $seats Стулья.
     * @param CardTableRules $rules Правила отношений.
     * @param IRuleSetManifests $manifests Манифесты.
     * @param CardTableDeliveryRepository $rows Строки outbox.
     * @param CardTableDeliveryProjector $projector Проекция ключей.
     *
     * @return void
     */
    public function __construct(
        private readonly CardTableRepository $tables,
        private readonly CardTableSeatRepository $seats,
        private readonly CardTableRules $rules,
        private readonly IRuleSetManifests $manifests,
        private readonly CardTableDeliveryRepository $rows,
        private readonly CardTableDeliveryProjector $projector,
    ) {
    }

    /**
     * Проверяет доступ и отдаёт максимум курсора и версию стола.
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
    public function open(RequestActor $actor, int $tableId, ?int $seatId = null): array
    {
        $this->requireMemberTable($actor, $tableId, $seatId);
        // Курсор читается раньше версии: коммит мутации между чтениями даст
        // более новую версию, но не устаревшую версию с уже новым курсором.
        $cursor = $this->rows->getMaxCursor($tableId);
        $table = $this->requireMemberTable($actor, $tableId, $seatId);

        return [
            'cursor' => $cursor,
            'version' => $table->getVersion(),
        ];
    }

    /**
     * Читает хвост; пустой тихий тик не читает стол.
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
    public function tail(RequestActor $actor, int $tableId, int $lastCursor, ?int $seatId = null): ?array
    {
        $stored = $this->rows->getAfter($tableId, $lastCursor);
        if ($stored === []) {
            return null;
        }

        [$table, $seats, $resolution] = $this->requireMemberContext($actor, $tableId, $seatId);
        $manifest = $this->manifests->getByCode($table->getRuleset());
        $mode = $this->rules->findMode($manifest->getManifest(), $table->getMode());
        $last = $stored[array_key_last($stored)];
        $frame = new CardTableFrame(
            $last->getId(),
            $last->getVersion(),
            $this->projector->project($stored, $mode, $resolution->getSeatId()),
        );

        return $frame->toArray();
    }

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
    public function assertStreamAccess(RequestActor $actor, int $tableId, ?int $seatId = null): void
    {
        $this->requireMemberTable($actor, $tableId, $seatId);
    }

    /**
     * Требует стол и роль участника, возвращая запись стола.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableRecord Стол.
     *
     * @throws CardNotFoundException Если стол отсутствует или скрыт.
     * @throws CardTableDeniedException Если роль не участника.
     */
    private function requireMemberTable(RequestActor $actor, int $tableId, ?int $seatId = null): CardTableRecord
    {
        [$table] = $this->requireMemberContext($actor, $tableId, $seatId);

        return $table;
    }

    /**
     * Загружает стол и стулья и проверяет роль участника и активный стул.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int|null $seatId Активный стул.
     *
     * @return array{0: CardTableRecord, 1: array<int, CardTableSeatRecord>, 2: CardTableSeatResolution} Контекст.
     *
     * @throws CardNotFoundException Если стол отсутствует или скрыт.
     * @throws CardTableDeniedException Если роль не участника.
     */
    private function requireMemberContext(RequestActor $actor, int $tableId, ?int $seatId = null): array
    {
        $table = $this->tables->getById($tableId);
        $seats = $this->seats->findByTableId($tableId);
        $relation = $this->rules->getRelation($table, $seats, $actor->getUserId());
        if ($relation === 'none') {
            throw new CardNotFoundException('Card table was not found');
        }

        if (!in_array($relation, self::MEMBER_RELATIONS, true)) {
            throw new CardTableDeniedException();
        }

        $resolution = $this->rules->resolveActiveSeat($table, $seats, $actor, $seatId);

        return [$table, $seats, $resolution];
    }
}
