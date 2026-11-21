<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\RuleSpace\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход чтения контекста обновления игрового пространства из основного.
 */
final class GetMergeContextInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $spaceId Игровое пространство.
     *
     * @return void
     */
    public function __construct(
        public readonly int $spaceId,
    ) {
    }
}
