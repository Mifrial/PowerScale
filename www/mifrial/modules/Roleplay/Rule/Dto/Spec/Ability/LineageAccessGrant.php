<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Ability;

/**
 * Доступ к кодам каталога родословной.
 */
final class LineageAccessGrant implements AbilityGrant
{
    /**
     * Создаёт грант.
     *
     * @param array $codes Коды эффектов.
     * @param bool $permanent Постоянный.
     *
     * @return void
     */
    public function __construct(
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
        return 'lineage_access';
    }

    /**
     * Коды эффектов.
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
