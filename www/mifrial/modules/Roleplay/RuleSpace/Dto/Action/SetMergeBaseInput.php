<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\RuleSpace\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход записи ревизии основного пространства, принятой за базу мерджа.
 */
final class SetMergeBaseInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $spaceId Игровое пространство.
     * @param int $revision Ревизия источника, использованная при мердже.
     * @param int $expectedMergeBase Ожидаемая текущая база.
     *
     * @return void
     */
    public function __construct(
        public readonly int $spaceId,
        public readonly int $revision,
        public readonly int $expectedMergeBase,
    ) {
    }
}
