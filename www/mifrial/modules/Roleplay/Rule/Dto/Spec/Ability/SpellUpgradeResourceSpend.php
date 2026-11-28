<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Ability;

/**
 * Заём ресурса при касте: трата маны предмета за шаг улучшения.
 */
final class SpellUpgradeResourceSpend
{
    /**
     * Создаёт форму заёма.
     *
     * @param string $resourceKind Вид ресурса.
     * @param int $powerPerSpend Пунктов используемой мощи за шаг.
     * @param int $controlPerSpend Пунктов доступного контроля за шаг.
     *
     * @return void
     */
    public function __construct(
        private readonly string $resourceKind,
        private readonly int $powerPerSpend,
        private readonly int $controlPerSpend,
    ) {
    }

    /**
     * Вид ресурса.
     *
     * @return string Код.
     */
    public function getResourceKind(): string
    {
        return $this->resourceKind;
    }

    /**
     * Пунктов мощи за шаг.
     *
     * @return int Число.
     */
    public function getPowerPerSpend(): int
    {
        return $this->powerPerSpend;
    }

    /**
     * Пунктов контроля за шаг.
     *
     * @return int Число.
     */
    public function getControlPerSpend(): int
    {
        return $this->controlPerSpend;
    }
}
