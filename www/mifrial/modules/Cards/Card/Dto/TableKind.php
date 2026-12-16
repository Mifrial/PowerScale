<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Dto;

/**
 * Тип колоды и стола: пара система правил + режим.
 */
final class TableKind
{
    /**
     * Создаёт тип стола.
     *
     * @param string $ruleset Код системы правил.
     * @param string $mode Код режима.
     *
     * @return void
     */
    public function __construct(
        private readonly string $ruleset,
        private readonly string $mode,
    ) {
    }

    /**
     * Код системы правил.
     *
     * @return string Код.
     */
    public function getRuleset(): string
    {
        return $this->ruleset;
    }

    /**
     * Код режима.
     *
     * @return string Код.
     */
    public function getMode(): string
    {
        return $this->mode;
    }
}
