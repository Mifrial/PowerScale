<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Dto;

/**
 * Доступные коды родословной и правки её параметров из грантов расы.
 */
final class CharacterLineageAccess
{
    /**
     * Создаёт доступ и правки.
     *
     * @param array<int, string>|null $codes Доступные коды или null, если доступен весь каталог.
     * @param int|null $x Число выбираемых эффектов или null.
     * @param int|null $n Длительность в ходах или null.
     * @param int|null $t Откат в ходах или null.
     * @param int|null $xAdd Суммарная прибавка к числу эффектов или null.
     * @param int|null $nFactor Произведение множителей длительности или null.
     *
     * @return void
     */
    public function __construct(
        private readonly ?array $codes,
        private readonly ?int $x,
        private readonly ?int $n,
        private readonly ?int $t,
        private readonly ?int $xAdd = null,
        private readonly ?int $nFactor = null,
    ) {
    }

    /**
     * Доступные коды. null — грантов доступа не было, доступен весь каталог.
     *
     * @return array<int, string>|null Коды или null.
     */
    public function getCodes(): ?array
    {
        return $this->codes;
    }

    /**
     * Число выбираемых эффектов.
     *
     * @return int|null Значение или null.
     */
    public function getX(): ?int
    {
        return $this->x;
    }

    /**
     * Длительность в ходах.
     *
     * @return int|null Значение или null.
     */
    public function getN(): ?int
    {
        return $this->n;
    }

    /**
     * Откат в ходах.
     *
     * @return int|null Значение или null.
     */
    public function getT(): ?int
    {
        return $this->t;
    }

    /**
     * Суммарная прибавка к числу эффектов.
     *
     * @return int|null Значение или null.
     */
    public function getXAdd(): ?int
    {
        return $this->xAdd;
    }

    /**
     * Произведение множителей длительности.
     *
     * @return int|null Значение или null.
     */
    public function getNFactor(): ?int
    {
        return $this->nFactor;
    }
}
