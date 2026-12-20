<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\RuleSpace\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;
use Mifrial\Core\Kernel\Value\Optional\OptionalInt;
use Mifrial\Core\Kernel\Value\Optional\OptionalString;

/**
 * Вход правки мета мира.
 */
final class UpdateSpaceInput implements IActionInput
{
    /**
     * Собирает вход update.
     *
     * @param int $id Мир.
     * @param OptionalString $name Подпись.
     * @param OptionalString $description Текст.
     * @param OptionalString $publishedRead Кто читает срез: owner или all.
     * @param OptionalInt $osPointsLimit Дефолт потолка ОС.
     * @param OptionalInt $orPointsLimit Дефолт потолка ОР.
     * @param OptionalInt $moneyLimit Дефолт потолка денег.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly OptionalString $name,
        public readonly OptionalString $description,
        public readonly OptionalString $publishedRead,
        public readonly OptionalInt $osPointsLimit,
        public readonly OptionalInt $orPointsLimit,
        public readonly OptionalInt $moneyLimit,
    ) {
    }
}
