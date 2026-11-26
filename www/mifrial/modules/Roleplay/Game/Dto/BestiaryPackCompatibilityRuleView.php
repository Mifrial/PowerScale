<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto;

/**
 * Правило, отличающееся между срезами вариации и игры.
 */
final class BestiaryPackCompatibilityRuleView
{
    /**
     * Собирает вид.
     *
     * @param string $code Код правила.
     * @param string $name Подпись правила.
     * @param string $status Признак: changed, added или removed.
     * @param string $sourceName Подпись в исходном срезе.
     * @param string $targetName Подпись в целевом срезе.
     *
     * @return void
     */
    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public readonly string $status,
        public readonly string $sourceName,
        public readonly string $targetName,
    ) {
    }

    /**
     * JSON-вид правила.
     *
     * @return array<string, mixed> JSON.
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'status' => $this->status,
            'sourceName' => $this->sourceName,
            'targetName' => $this->targetName,
        ];
    }
}
