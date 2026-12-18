<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Interface\Service;

use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Порт фишек и копий экземпляров.
 */
interface ICardTableTokens
{
    /**
     * Создаёт фишку из определения или копию исходного экземпляра.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int|null $definitionId Определение.
     * @param int|null $sourceInstanceId Исходный экземпляр.
     * @param int $targetZoneId Целевая зона.
     * @param mixed $overrides Сырой список оверрайдов.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function createToken(
        RequestActor $actor,
        int $tableId,
        ?int $definitionId,
        ?int $sourceInstanceId,
        int $targetZoneId,
        mixed $overrides,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta;

    /**
     * Удаляет фишку с чисткой связей, оверрайдов и счётчиков.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $cardId Фишка.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function deleteToken(
        RequestActor $actor,
        int $tableId,
        int $cardId,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta;

    /**
     * Превращает фишку в обычную карту.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $cardId Фишка.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function convertToken(
        RequestActor $actor,
        int $tableId,
        int $cardId,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta;
}
