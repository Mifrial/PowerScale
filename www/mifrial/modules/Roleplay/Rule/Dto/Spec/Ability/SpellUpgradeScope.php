<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Ability;

/**
 * Область применимости улучшения каста.
 */
final class SpellUpgradeScope
{
    /**
     * Создаёт область.
     *
     * @param string $spell Any, parent или code.
     * @param string|null $code Конкретное заклинание при spell = code.
     * @param string $path Any или own.
     * @param array<int, string> $keywords Обязательные признаки заклинания.
     *
     * @return void
     */
    public function __construct(
        private readonly string $spell = 'any',
        private readonly ?string $code = null,
        private readonly string $path = 'own',
        private readonly array $keywords = [],
    ) {
    }

    /**
     * Проверка заклинания.
     *
     * @return string any, parent или code.
     */
    public function getSpell(): string
    {
        return $this->spell;
    }

    /**
     * Код заклинания.
     *
     * @return string|null Код или null.
     */
    public function getCode(): ?string
    {
        return $this->code;
    }

    /**
     * Проверка пути.
     *
     * @return string any или own.
     */
    public function getPath(): string
    {
        return $this->path;
    }

    /**
     * Обязательные признаки.
     *
     * @return array<int, string> Коды.
     */
    public function getKeywords(): array
    {
        return $this->keywords;
    }
}
