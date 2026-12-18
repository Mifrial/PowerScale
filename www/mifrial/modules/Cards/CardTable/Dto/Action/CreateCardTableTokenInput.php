<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход действия cardTable.
 */
final class CreateCardTableTokenInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Стол.
     * @param int $targetZoneId Целевая зона.
     * @param int $expectedVersion Ожидаемая версия.
     * @param ?int $definitionId Определение.
     * @param ?int $sourceInstanceId Исходный экземпляр.
     * @param mixed $overrides Сырой список оверрайдов.
     * @param int|null $seatId Активный стул.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly int $targetZoneId,
        public readonly int $expectedVersion,
        public readonly ?int $definitionId = null,
        public readonly ?int $sourceInstanceId = null,
        public readonly mixed $overrides = [],
        public readonly ?int $seatId = null,
    ) {
    }
}
