<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход действия cardTable.
 */
final class ResetCardTableHandInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Стол.
     * @param int $handZoneId Рука.
     * @param int $graveyardZoneId Кладбище.
     * @param int $expectedVersion Ожидаемая версия.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly int $handZoneId,
        public readonly int $graveyardZoneId,
        public readonly int $expectedVersion,
    ) {
    }
}
