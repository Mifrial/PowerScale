<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Service;

use Mifrial\Roleplay\Rule\Dto\Spec\CheckSpec;
use Mifrial\Roleplay\Rule\Exception\RuleInvalidException;

/**
 * Группа упадка: коды исходов increase-проверки и их ранг из роли.
 *
 * Роль задаёт ранг, а не позиция исхода: weakness — 1, disabled — 2,
 * unconscious — 3. Один код не может иметь две разные роли.
 */
final class StateDeclineGroup
{
    /**
     * Ранг роли.
     */
    private const ROLES = [
        'weakness' => 1,
        'disabled' => 2,
        'unconscious' => 3,
    ];

    /**
     * Создаёт группу.
     *
     * @param array<string, int> $ranks Код состояния → ранг.
     *
     * @return void
     */
    private function __construct(private readonly array $ranks)
    {
    }

    /**
     * Группа по списку проверок ревизии.
     *
     * @param array<int, CheckSpec> $checks Проверки.
     *
     * @return self Группа.
     *
     * @throws RuleInvalidException Если исход с ролью битый.
     */
    public static function index(array $checks): self
    {
        $ranks = [];
        foreach ($checks as $check) {
            foreach ($check->getOutcomes() as $outcome) {
                $role = $outcome->getRole();
                if ($role === null) {
                    continue;
                }

                $code = $outcome->getStateRuleCode();
                $rank = self::ROLES[$role] ?? null;
                if ($code === null || $code === '' || $rank === null) {
                    throw new RuleInvalidException('Исход упадка без кода или с чужой ролью');
                }

                if (isset($ranks[$code]) && $ranks[$code] !== $rank) {
                    throw new RuleInvalidException('Код упадка имеет две роли');
                }

                $ranks[$code] = $rank;
            }
        }

        return new self($ranks);
    }

    /**
     * Ранг состояния или null, если это не упадок.
     *
     * @param string $code Код состояния.
     *
     * @return int|null Ранг 1–3.
     */
    public function rankOfState(string $code): ?int
    {
        return $this->ranks[$code] ?? null;
    }

    /**
     * Код входит в группу упадка.
     *
     * @param string $code Код.
     *
     * @return bool Значение.
     */
    public function has(string $code): bool
    {
        return isset($this->ranks[$code]);
    }

    /**
     * Коды группы.
     *
     * @return array<int, string> Коды.
     */
    public function codes(): array
    {
        return array_keys($this->ranks);
    }

    /**
     * Код верхнего исхода группы.
     *
     * @return string|null Код или null, если группа пуста.
     */
    public function top(): ?string
    {
        $code = null;
        $rank = 0;
        foreach ($this->ranks as $candidate => $candidateRank) {
            if ($candidateRank > $rank) {
                $code = (string) $candidate;
                $rank = $candidateRank;
            }
        }

        return $code;
    }

    /**
     * Верхний ранг группы.
     *
     * @return int Ранг или 0, если группа пуста.
     */
    public function topRank(): int
    {
        return $this->ranks === [] ? 0 : max($this->ranks);
    }
}
