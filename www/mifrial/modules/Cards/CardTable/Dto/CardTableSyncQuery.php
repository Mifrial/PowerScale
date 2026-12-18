<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Interface\Http\IHttpRequest;

/**
 * Строгий query SSE-потока стола: tableId, необязательные lastCursor и seatId.
 */
final class CardTableSyncQuery
{
    private const ALLOWED = ['tableId', 'lastCursor', 'seatId'];

    /**
     * Создаёт разобранный query.
     *
     * @param int $tableId Стол.
     * @param int|null $lastCursor Курсор или null для hello.
     * @param int|null $seatId Активный стул или null.
     *
     * @return void
     */
    private function __construct(
        private readonly int $tableId,
        private readonly ?int $lastCursor,
        private readonly ?int $seatId,
    ) {
    }

    /**
     * Разбирает query строго до старта потока.
     *
     * @param IHttpRequest $httpRequest Снимок запроса.
     *
     * @return self Query.
     *
     * @throws ActionException INVALID_PARAMS при лишнем ключе или кривом значении.
     */
    public static function fromRequest(IHttpRequest $httpRequest): self
    {
        $query = $httpRequest->getQueryMap();
        foreach (array_keys($query) as $name) {
            if (!in_array($name, self::ALLOWED, true)) {
                throw new ActionException('INVALID_PARAMS', 'Unknown sync query parameter');
            }
        }

        $tableIdRaw = $query['tableId'] ?? null;
        if (!is_string($tableIdRaw) || preg_match('/^[1-9][0-9]*$/D', $tableIdRaw) !== 1) {
            throw new ActionException('INVALID_PARAMS', 'tableId is invalid');
        }

        return new self((int) $tableIdRaw, self::readCursor($query), self::readSeatId($query));
    }

    /**
     * Стол.
     *
     * @return int Id стола.
     */
    public function getTableId(): int
    {
        return $this->tableId;
    }

    /**
     * Курсор reconnect или null.
     *
     * @return int|null Курсор.
     */
    public function getLastCursor(): ?int
    {
        return $this->lastCursor;
    }

    /**
     * Активный стул или null.
     *
     * @return int|null Id стула.
     */
    public function getSeatId(): ?int
    {
        return $this->seatId;
    }

    /**
     * Читает lastCursor: отсутствие — null, иначе 0 или положительное без ведущих нулей.
     *
     * @param array<string, mixed> $query Карта query.
     *
     * @return int|null Курсор.
     *
     * @throws ActionException INVALID_PARAMS.
     */
    private static function readCursor(array $query): ?int
    {
        if (!array_key_exists('lastCursor', $query)) {
            return null;
        }

        $raw = $query['lastCursor'];
        if (!is_string($raw) || preg_match('/^(0|[1-9][0-9]*)$/D', $raw) !== 1) {
            throw new ActionException('INVALID_PARAMS', 'lastCursor is invalid');
        }

        return (int) $raw;
    }

    /**
     * Читает seatId: отсутствие — null, иначе положительное целое без ведущих нулей.
     *
     * @param array<string, mixed> $query Карта query.
     *
     * @return int|null Id стула.
     *
     * @throws ActionException INVALID_PARAMS.
     */
    private static function readSeatId(array $query): ?int
    {
        if (!array_key_exists('seatId', $query)) {
            return null;
        }

        $raw = $query['seatId'];
        if (!is_string($raw) || preg_match('/^[1-9][0-9]*$/D', $raw) !== 1) {
            throw new ActionException('INVALID_PARAMS', 'seatId is invalid');
        }

        return (int) $raw;
    }
}
