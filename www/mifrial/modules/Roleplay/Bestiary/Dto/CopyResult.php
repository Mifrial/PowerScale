<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto;

/**
 * Итог переноса существа: готовая копия или conflicts для ручной правки.
 */
final class CopyResult
{
    /**
     * Собирает итог.
     *
     * @param BestiaryCreatureRecord|null $creature Созданная копия или null.
     * @param array<int, BestiaryConflict> $conflicts Конфликты remap'а.
     * @param array<string, mixed> $choices Перемапленные choices для повтора.
     *
     * @return void
     */
    private function __construct(
        public readonly ?BestiaryCreatureRecord $creature,
        public readonly array $conflicts,
        public readonly array $choices,
    ) {
    }

    /**
     * Успешный перенос.
     *
     * @param BestiaryCreatureRecord $creature Копия.
     * @param array<string, mixed> $choices Choices копии.
     *
     * @return self Итог.
     */
    public static function done(BestiaryCreatureRecord $creature, array $choices): self
    {
        return new self($creature, [], $choices);
    }

    /**
     * Перенос остановлен конфликтами remap'а.
     *
     * @param array<string, mixed> $choices Перемапленные choices.
     * @param array<int, BestiaryConflict> $conflicts Конфликты.
     *
     * @return self Итог.
     */
    public static function conflicted(array $choices, array $conflicts): self
    {
        return new self(null, $conflicts, $choices);
    }

    /**
     * Есть ли конфликты.
     *
     * @return bool true, если записи не было.
     */
    public function isConflicted(): bool
    {
        return $this->conflicts !== [];
    }
}
