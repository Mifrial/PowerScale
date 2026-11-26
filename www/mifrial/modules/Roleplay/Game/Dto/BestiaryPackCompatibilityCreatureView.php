<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto;

/**
 * Существо вариации в отчёте совместимости.
 */
final class BestiaryPackCompatibilityCreatureView
{
    /**
     * Собирает вид.
     *
     * @param int $creatureId Существо.
     * @param string $creatureName Подпись существа.
     * @param string $status Признак: unchanged, changed или conflicted.
     * @param array<int, string> $changes Объяснения «было → стало».
     * @param array<int, string> $problems Сообщения отказов сборки.
     * @param string|null $warning Предупреждение о расхождении меток существа и вариации.
     *
     * @return void
     */
    public function __construct(
        public readonly int $creatureId,
        public readonly string $creatureName,
        public readonly string $status,
        public readonly array $changes,
        public readonly array $problems,
        public readonly ?string $warning = null,
    ) {
    }

    /**
     * JSON-вид существа.
     *
     * @return array<string, mixed> JSON.
     */
    public function toArray(): array
    {
        return [
            'creatureId' => $this->creatureId,
            'creatureName' => $this->creatureName,
            'status' => $this->status,
            'changes' => $this->changes,
            'problems' => $this->problems,
            'warning' => $this->warning,
        ];
    }
}
