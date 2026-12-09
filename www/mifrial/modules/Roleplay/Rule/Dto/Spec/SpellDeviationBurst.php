<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec;

use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SceneVfxCue;

/**
 * Взрыв при дубле граней отклонения.
 */
final class SpellDeviationBurst
{
    /**
     * Создаёт описание взрыва.
     *
     * @param string $damageTypeCode Тип урона.
     * @param int $successRating Рейтинг урона.
     * @param array<int, SceneVfxCue> $vfx Эффекты сцены взрыва.
     *
     * @return void
     */
    public function __construct(
        private readonly string $damageTypeCode,
        private readonly int $successRating,
        private readonly array $vfx = [],
    ) {
    }

    /**
     * Тип урона.
     *
     * @return string Код.
     */
    public function getDamageTypeCode(): string
    {
        return $this->damageTypeCode;
    }

    /**
     * Рейтинг урона.
     *
     * @return int Число.
     */
    public function getSuccessRating(): int
    {
        return $this->successRating;
    }

    /**
     * Эффекты сцены взрыва.
     *
     * @return array<int, SceneVfxCue> Эффекты.
     */
    public function getVfx(): array
    {
        return $this->vfx;
    }
}
