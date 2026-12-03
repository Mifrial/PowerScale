<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Value;

/**
 * Активные состояния листа для проверки требований.
 */
final class RequirementStates
{
    /**
     * Создаёт факты.
     *
     * @param array<int, string> $codes Коды живых состояний.
     *
     * @return void
     */
    public function __construct(public readonly array $codes = [])
    {
    }
}
