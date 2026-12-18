<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Interface\Service;

use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Порт связей карт attach/embed.
 */
interface ICardTableLinks
{
    /**
     * Создаёт связь карт.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $parentInstanceId Родитель.
     * @param int $childInstanceId Потомок.
     * @param string $kind Вид связи.
     * @param int|null $position Позиция или null.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function linkCard(
        RequestActor $actor,
        int $tableId,
        int $parentInstanceId,
        int $childInstanceId,
        string $kind,
        ?int $position,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta;

    /**
     * Удаляет связь карт.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $linkId Связь.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function unlinkCard(
        RequestActor $actor,
        int $tableId,
        int $linkId,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta;
}
