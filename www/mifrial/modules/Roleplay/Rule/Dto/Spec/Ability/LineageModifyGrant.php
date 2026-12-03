<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Ability;

/**
 * Правка параметров способности родословной и её доступных кодов.
 */
final class LineageModifyGrant implements AbilityGrant
{
    /**
     * Создаёт грант.
     *
     * @param int|null $x Число выбираемых эффектов.
     * @param int|null $n Длительность в ходах.
     * @param int|null $t Откат в ходах.
     * @param array $codes Добавляемые коды.
     * @param bool $permanent Постоянный.
     *
     * @return void
     */
    public function __construct(
        private readonly ?int $x,
        private readonly ?int $n,
        private readonly ?int $t,
        private readonly array $codes,
        private readonly bool $permanent,
    ) {
    }

    /**
     * Тип гранта.
     *
     * @return string Код.
     */
    public function getType(): string
    {
        return 'lineage_modify';
    }

    /**
     * Число выбираемых эффектов.
     *
     * @return int|null Значение.
     */
    public function getX(): ?int
    {
        return $this->x;
    }

    /**
     * Длительность в ходах.
     *
     * @return int|null Значение.
     */
    public function getN(): ?int
    {
        return $this->n;
    }

    /**
     * Откат в ходах.
     *
     * @return int|null Значение.
     */
    public function getT(): ?int
    {
        return $this->t;
    }

    /**
     * Добавляемые коды.
     *
     * @return array Значение.
     */
    public function getCodes(): array
    {
        return $this->codes;
    }

    /**
     * Постоянный грант.
     *
     * @return bool Значение.
     */
    public function isPermanent(): bool
    {
        return $this->permanent;
    }
}
