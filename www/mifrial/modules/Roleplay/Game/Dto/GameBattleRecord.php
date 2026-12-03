<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods
// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// Геттеры — публичный смысл строки боя; параметры ctor — колонки, не порты.

namespace Mifrial\Roleplay\Game\Dto;

use Mifrial\Roleplay\Game\Exception\GameInvalidException;

/**
 * Открытый бой.
 */
final class GameBattleRecord
{
    private const INVALID = 'Game battle row is invalid';

    /**
     * Создаёт запись.
     *
     * @param int $id Id боя.
     * @param int $sessionId Сессия.
     * @param int $stateVersion Версия CAS.
     * @param array<int, array<string, mixed>>|null $turnOrder Порядок или null.
     * @param array<string, mixed> $pendingActionEffects Карта ожидания.
     * @param int $activeIndex Индекс текущего в turn_order.
     * @param int $round Номер раунда. 0 — курсор ещё не поставлен.
     * @param array<string, mixed> $actionDebt Карта долга ОД.
     * @param array<string, mixed> $actionProgress Карта прогресса сопутствующих действий.
     * @param array<string, mixed> $concentrationCycle Карта цикла концентрации.
     * @param array<int, array<string, mixed>> $marks Метки боя.
     * @param array<string, mixed>|null $pendingSpellCast Отложенный каст или null.
     * @param int|null $sceneId Привязанная сцена или null.
     * @param array<string, mixed> $currentSpeed Карта скоростей по ключу актора.
     *
     * @return void
     */
    public function __construct(
        private readonly int $id,
        private readonly int $sessionId,
        private readonly int $stateVersion,
        private readonly ?array $turnOrder,
        private readonly array $pendingActionEffects = [],
        private readonly int $activeIndex = 0,
        private readonly int $round = 0,
        private readonly array $actionDebt = [],
        private readonly array $actionProgress = [],
        private readonly array $concentrationCycle = [],
        private readonly array $marks = [],
        private readonly ?array $pendingSpellCast = null,
        private readonly ?int $sceneId = null,
        private readonly array $currentSpeed = [],
    ) {
    }

    /**
     * Запись из строки таблицы.
     *
     * @param array<string, mixed> $fields Колонки.
     *
     * @return self Строка.
     *
     * @throws GameInvalidException Если поле битое.
     */
    public static function fromNormalized(array $fields): self
    {
        return new self(
            GameRowFields::int($fields, 'id', self::INVALID),
            GameRowFields::int($fields, 'session_id', self::INVALID),
            GameRowFields::int($fields, 'state_version', self::INVALID),
            self::turnOrder($fields['turn_order'] ?? null),
            self::map($fields, 'pending_action_effects'),
            self::optionalInt($fields, 'active_index'),
            self::optionalInt($fields, 'round'),
            self::map($fields, 'action_debt'),
            self::map($fields, 'action_progress'),
            self::map($fields, 'concentration_cycle'),
            self::marks($fields['marks'] ?? []),
            self::nullableMap($fields, 'pending_spell_cast'),
            GameRowFields::nullableInt($fields, 'scene_id', self::INVALID),
            self::map($fields, 'current_speed'),
        );
    }

    /**
     * Привязанная сцена или null.
     *
     * @return int|null Id сцены.
     */
    public function getSceneId(): ?int
    {
        return $this->sceneId;
    }

    /**
     * Id боя.
     *
     * @return int Id.
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * Сессия боя.
     *
     * @return int Id сессии.
     */
    public function getSessionId(): int
    {
        return $this->sessionId;
    }

    /**
     * Версия CAS.
     *
     * @return int Счётчик.
     */
    public function getStateVersion(): int
    {
        return $this->stateVersion;
    }

    /**
     * Порядок хода или null, пока команда его не записала.
     *
     * @return array<int, array<string, mixed>>|null Список.
     */
    public function getTurnOrder(): ?array
    {
        return $this->turnOrder;
    }

    /**
     * Карта ожидания. Ключ — character:id или npc:id.
     *
     * @return array<string, mixed> Объект.
     */
    public function getPendingActionEffects(): array
    {
        return $this->pendingActionEffects;
    }

    /**
     * Отложенный каст между броском и выбором насыщения.
     *
     * @return array<string, mixed>|null Объект или null.
     */
    public function getPendingSpellCast(): ?array
    {
        return $this->pendingSpellCast;
    }

    /**
     * Карта цикла концентрации. Ключ — character:id или npc:id.
     *
     * @return array<string, mixed> Объект.
     */
    public function getConcentrationCycle(): array
    {
        return $this->concentrationCycle;
    }

    /**
     * Индекс текущего в turn_order.
     *
     * @return int Смещение.
     */
    public function getActiveIndex(): int
    {
        return $this->activeIndex;
    }

    /**
     * Номер раунда. 0 — инициатива ещё не ставила курсор.
     *
     * @return int Номер.
     */
    public function getRound(): int
    {
        return $this->round;
    }

    /**
     * Карта долга. Ключ — character:id или npc:id.
     *
     * @return array<string, mixed> Объект.
     */
    public function getActionDebt(): array
    {
        return $this->actionDebt;
    }

    /**
     * Карта прогресса сопутствующих действий. Ключ — character:id или npc:id.
     *
     * @return array<string, mixed> Объект.
     */
    public function getActionProgress(): array
    {
        return $this->actionProgress;
    }

    /**
     * Сырая карта скоростей.
     *
     * @return array<string, mixed> Объект.
     */
    public function getRawCurrentSpeed(): array
    {
        return $this->currentSpeed;
    }

    /**
     * Производная карта скоростей: направление и шаги за ОД.
     *
     * @return array<string, array<string, array{direction: string|null, stepsPerActionPoint: int}>> Карта.
     */
    public function getCurrentSpeed(): array
    {
        $derived = [];
        foreach ($this->currentSpeed as $key => $axes) {
            if (!is_array($axes)) {
                continue;
            }

            $derived[$key] = self::derivedAxes($axes);
        }

        return $derived;
    }

    /**
     * Производная скорость одного актора.
     *
     * @param string $actorKey Ключ актора `type:id`.
     *
     * @return array<string, array{direction: string|null, stepsPerActionPoint: int}>|null Карта осей или null.
     */
    public function getCurrentSpeedFor(string $actorKey): ?array
    {
        return $this->getCurrentSpeed()[$actorKey] ?? null;
    }

    /**
     * Метки боя.
     *
     * @return array<int, array<string, mixed>> Список меток.
     */
    public function getMarks(): array
    {
        return $this->marks;
    }

    /**
     * Производные компоненты осей.
     *
     * @param array<string|int, mixed> $axes Сырые оси.
     *
     * @return array<string, array{direction: string|null, stepsPerActionPoint: int}> Оси.
     */
    private static function derivedAxes(array $axes): array
    {
        $derived = [];
        foreach ($axes as $axis => $component) {
            if (!is_string($axis) || !is_array($component)) {
                continue;
            }

            $direction = $component['direction'] ?? null;
            $steps = $component['stepsPerActionPoint'] ?? 0;
            if (($direction !== null && !is_string($direction)) || !is_int($steps)) {
                continue;
            }

            $derived[$axis] = ['direction' => $direction, 'stepsPerActionPoint' => $steps];
        }

        return $derived;
    }

    /**
     * Пустое поле или список записей.
     *
     * @param mixed $turnOrder Колонка.
     *
     * @return array<int, array<string, mixed>>|null Список.
     *
     * @throws GameInvalidException Если форма чужая.
     */
    private static function turnOrder(mixed $turnOrder): ?array
    {
        if ($turnOrder === null) {
            return null;
        }

        if (!is_array($turnOrder) || !array_is_list($turnOrder)) {
            throw new GameInvalidException(self::INVALID);
        }

        foreach ($turnOrder as $entry) {
            if (!is_array($entry)) {
                throw new GameInvalidException(self::INVALID);
            }
        }

        return $turnOrder;
    }

    /**
     * Необязательная целочисленная колонка.
     *
     * @param array<string, mixed> $fields Колонки.
     * @param string $key Колонка.
     *
     * @return int Значение или 0.
     *
     * @throws GameInvalidException Если значение не int.
     */
    private static function optionalInt(array $fields, string $key): int
    {
        $value = $fields[$key] ?? 0;
        if (!is_int($value)) {
            throw new GameInvalidException(self::INVALID);
        }

        return $value;
    }

    /**
     * Карта колонки или пустая карта.
     *
     * @param array<string, mixed> $fields Колонки.
     * @param string $key Колонка.
     *
     * @return array<string, mixed> Карта.
     *
     * @throws GameInvalidException Если значение не массив.
     */
    private static function map(array $fields, string $key): array
    {
        $value = $fields[$key] ?? [];
        if (!is_array($value)) {
            throw new GameInvalidException(self::INVALID);
        }

        return $value;
    }

    /**
     * Необязательная карта колонки.
     *
     * @param array<string, mixed> $fields Колонки.
     * @param string $key Колонка.
     *
     * @return array<string, mixed>|null Карта или null.
     *
     * @throws GameInvalidException Если значение не массив.
     */
    private static function nullableMap(array $fields, string $key): ?array
    {
        $value = $fields[$key] ?? null;
        if ($value === null) {
            return null;
        }

        if (!is_array($value) || array_is_list($value)) {
            throw new GameInvalidException(self::INVALID);
        }

        return $value;
    }

    /**
     * Список меток боя.
     *
     * @param mixed $marks Колонка.
     *
     * @return array<int, array<string, mixed>> Метки.
     *
     * @throws GameInvalidException Если форма чужая.
     */
    private static function marks(mixed $marks): array
    {
        if (!is_array($marks) || !array_is_list($marks)) {
            throw new GameInvalidException(self::INVALID);
        }

        foreach ($marks as $mark) {
            if (!is_array($mark)) {
                throw new GameInvalidException(self::INVALID);
            }
        }

        return $marks;
    }
}
