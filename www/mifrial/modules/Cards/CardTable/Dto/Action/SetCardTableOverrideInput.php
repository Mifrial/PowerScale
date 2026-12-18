<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход действия cardTable.
 */
final class SetCardTableOverrideInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Стол.
     * @param int $cardId Экземпляр.
     * @param string $field Код поля.
     * @param mixed $value Значение.
     * @param string $until Подпись срока.
     * @param int $expectedVersion Ожидаемая версия.
     * @param int|null $seatId Активный стул.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly int $cardId,
        public readonly string $field,
        public readonly mixed $value,
        public readonly string $until,
        public readonly int $expectedVersion,
        public readonly ?int $seatId = null,
    ) {
    }
}
