<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход действия cardTable.
 */
final class FindCardTablePageInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param bool $includeFinished Показать завершённые.
     * @param int $limit Размер страницы.
     * @param int $offset Сдвиг.
     *
     * @return void
     */
    public function __construct(
        public readonly bool $includeFinished = false,
        public readonly int $limit = 50,
        public readonly int $offset = 0,
    ) {
    }
}
