<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Dto;

/**
 * Прочитанная строка `card_ruleset` с провалидированным манифестом.
 */
final class RuleSetRecord
{
    /**
     * Создаёт запись системы правил.
     *
     * @param int $id Идентификатор строки.
     * @param string $code Код системы.
     * @param bool $active Система активна.
     * @param RuleSetManifest $manifest Манифест.
     *
     * @return void
     */
    public function __construct(
        private readonly int $id,
        private readonly string $code,
        private readonly bool $active,
        private readonly RuleSetManifest $manifest,
    ) {
    }

    /**
     * Идентификатор строки.
     *
     * @return int Id.
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * Код системы правил.
     *
     * @return string Код.
     */
    public function getCode(): string
    {
        return $this->code;
    }

    /**
     * Система активна.
     *
     * @return bool Признак.
     */
    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * Манифест системы.
     *
     * @return RuleSetManifest Манифест.
     */
    public function getManifest(): RuleSetManifest
    {
        return $this->manifest;
    }
}
