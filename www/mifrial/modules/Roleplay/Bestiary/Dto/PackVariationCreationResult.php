<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto;

/**
 * Итог создания вариации: готовая вариация или конфликты remap'а.
 */
final class PackVariationCreationResult
{
    /**
     * Собирает итог.
     *
     * @param BestiaryPackVariationRecord|null $variation Вариация или null.
     * @param array<int, BestiaryConflict> $conflicts Конфликты.
     * @param array<string, mixed> $choices Choices для повтора.
     *
     * @return void
     */
    private function __construct(
        public readonly ?BestiaryPackVariationRecord $variation,
        public readonly array $conflicts,
        public readonly array $choices,
    ) {
    }

    /**
     * Успешное создание.
     *
     * @param BestiaryPackVariationRecord $variation Вариация.
     *
     * @return self Итог.
     */
    public static function done(BestiaryPackVariationRecord $variation): self
    {
        return new self($variation, [], []);
    }

    /**
     * Создание остановлено конфликтами.
     *
     * @param array<int, BestiaryConflict> $conflicts Конфликты.
     * @param array<string, mixed> $choices Choices для повтора.
     *
     * @return self Итог.
     */
    public static function conflicted(array $conflicts, array $choices): self
    {
        return new self(null, $conflicts, $choices);
    }

    /**
     * Была ли создана вариация.
     *
     * @return bool true, если запись есть.
     */
    public function isDone(): bool
    {
        return $this->variation !== null;
    }

    /**
     * JSON-вид итога.
     *
     * @return array<string, mixed> JSON.
     */
    public function toArray(): array
    {
        if ($this->variation !== null) {
            return ['variation' => $this->variation->toArray()];
        }

        return [
            'variation' => null,
            'conflicts' => array_map(static fn (BestiaryConflict $c): array => $c->toArray(), $this->conflicts),
            'choices' => $this->choices,
        ];
    }
}
