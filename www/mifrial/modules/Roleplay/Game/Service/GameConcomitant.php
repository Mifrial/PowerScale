<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\AbilityActionSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Component\ResourceComponent;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Component\TurnAmount;

/**
 * Чистая арифметика сопутствующих действий: цель, прогресс, завершение.
 *
 * Механика читает только форму карточки и карту прогресса, кодов правил не знает.
 */
final class GameConcomitant
{
    /**
     * Цель из компонентов ОД карточки.
     *
     * @param AbilityActionSpec $spec Спека действия.
     *
     * @return array{kind: string, amount: int, resource_code: string} Цель.
     *
     * @throws GameInvalidException Если цель не выразима целым числом или ходами.
     */
    public function targetOf(AbilityActionSpec $spec): array
    {
        $points = 0;
        $turns = 0;
        $codes = [];
        foreach ($spec->getComponents() as $component) {
            if (!$component instanceof ResourceComponent) {
                continue;
            }

            $amount = $component->getAmount();
            if (!$amount instanceof TurnAmount && !is_int($amount)) {
                throw new GameInvalidException('Game concomitant action amount is invalid');
            }

            $codes[$component->getResourceCode()] = true;
            if ($amount instanceof TurnAmount) {
                $turns += $amount->getCount();
                continue;
            }

            $points += $amount;
        }

        if (count($codes) !== 1 || ($points < 1 && $turns < 1) || ($points >= 1 && $turns >= 1)) {
            throw new GameInvalidException('Game concomitant action target is invalid');
        }

        $resource = (string) array_key_first($codes);

        return $points >= 1
            ? ['kind' => 'points', 'amount' => $points, 'resource_code' => $resource]
            : ['kind' => 'turn', 'amount' => $turns, 'resource_code' => $resource];
    }

    /**
     * Живые попутчики актора.
     *
     * @param array<string, mixed> $progress Карта прогресса.
     * @param string $key Ключ актора.
     *
     * @return array<string, array<string, mixed>> Попутчики по коду действия.
     */
    public function riders(array $progress, string $key): array
    {
        $entry = $progress[$key] ?? null;
        if (!is_array($entry) || !is_array($entry['riders'] ?? null)) {
            return [];
        }

        $riders = [];
        foreach ($entry['riders'] as $code => $rider) {
            if (is_string($code) && is_array($rider)) {
                $riders[$code] = $rider;
            }
        }

        return $riders;
    }

    /**
     * Добавляет попутчика.
     *
     * @param array<string, mixed> $progress Карта прогресса.
     * @param string $key Ключ актора.
     * @param array<string, mixed> $rider Попутчик.
     *
     * @return array<string, mixed> Карта прогресса.
     *
     * @throws GameInvalidException Если попутчик уже объявлен.
     */
    public function declare(array $progress, string $key, array $rider): array
    {
        $code = $rider['action_code'] ?? null;
        if (!is_string($code) || $code === '') {
            throw new GameInvalidException('Game concomitant action is invalid');
        }

        if (isset($this->riders($progress, $key)[$code])) {
            throw new GameInvalidException('Game concomitant action is already declared');
        }

        $progress[$key]['riders'][$code] = $rider;

        return $progress;
    }

    /**
     * Кредит всем попутчикам актора.
     *
     * @param array<string, mixed> $progress Карта прогресса.
     * @param string $key Ключ актора.
     * @param int $spent Потрачено ОД.
     *
     * @return array<string, mixed> Карта прогресса.
     *
     * @throws GameInvalidException Если сумма отрицательна.
     */
    public function credit(array $progress, string $key, int $spent): array
    {
        if ($spent < 0) {
            throw new GameInvalidException('Game concomitant credit is invalid');
        }

        if ($spent === 0) {
            return $progress;
        }

        foreach ($this->riders($progress, $key) as $code => $rider) {
            $current = $rider['progress'] ?? 0;
            $rider['progress'] = (is_int($current) ? $current : 0) + $spent;
            $progress[$key]['riders'][$code] = $rider;
        }

        return $progress;
    }

    /**
     * Требуется для завершения.
     *
     * @param array<string, mixed> $rider Попутчик.
     * @param int $limit Живой лимит ресурса.
     *
     * @return int Требуется.
     *
     * @throws GameInvalidException Если цель битая.
     */
    public function requiredOf(array $rider, int $limit): int
    {
        $target = $rider['target'] ?? null;
        if (!is_array($target)) {
            throw new GameInvalidException('Game concomitant target is invalid');
        }

        $amount = $target['amount'] ?? null;
        if (!is_int($amount) || $amount < 1) {
            throw new GameInvalidException('Game concomitant target is invalid');
        }

        return ($target['kind'] ?? null) === 'turn' ? $amount * $limit : $amount;
    }

    /**
     * Достигнута ли цель.
     *
     * @param array<string, mixed> $rider Попутчик.
     * @param int $limit Живой лимит ресурса.
     *
     * @return bool true, если можно завершать.
     */
    public function reached(array $rider, int $limit): bool
    {
        $progress = $rider['progress'] ?? 0;

        return (is_int($progress) ? $progress : 0) >= $this->requiredOf($rider, $limit);
    }

    /**
     * Кто достиг цели.
     *
     * @param array<string, array<string, mixed>> $riders Попутчики.
     * @param int $limit Живой лимит ресурса.
     *
     * @return array<int, string> Коды действий.
     */
    public function completed(array $riders, int $limit): array
    {
        $codes = [];
        foreach ($riders as $code => $rider) {
            if ($this->reached($rider, $limit)) {
                $codes[] = $code;
            }
        }

        return $codes;
    }

    /**
     * Удаляет попутчиков актора.
     *
     * @param array<string, mixed> $progress Карта прогресса.
     * @param string $key Ключ актора.
     * @param array<int, string> $codes Коды действий.
     *
     * @return array<string, mixed> Карта прогресса.
     */
    public function remove(array $progress, string $key, array $codes): array
    {
        foreach ($codes as $code) {
            unset($progress[$key]['riders'][$code]);
        }

        if (($progress[$key]['riders'] ?? []) === []) {
            unset($progress[$key]);
        }

        return $progress;
    }

    /**
     * Снимает все попутчики актора.
     *
     * @param array<string, mixed> $progress Карта прогресса.
     * @param string $key Ключ актора.
     *
     * @return array<string, mixed> Карта прогресса.
     */
    public function clearActor(array $progress, string $key): array
    {
        unset($progress[$key]);

        return $progress;
    }

    /**
     * Сводка попутчика для ответа и проекции.
     *
     * @param array<string, mixed> $rider Попутчик.
     * @param int $limit Живой лимит ресурса.
     *
     * @return array<string, mixed> Сводка.
     */
    public function summary(array $rider, int $limit): array
    {
        $target = is_array($rider['target'] ?? null) ? $rider['target'] : [];
        $stateParameters = is_array($rider['state_parameters'] ?? null) ? $rider['state_parameters'] : [];
        $codes = [];
        foreach ($stateParameters as $parameters) {
            if (is_array($parameters) && is_array($parameters['codes'] ?? null)) {
                $codes = [...$codes, ...array_values(array_filter($parameters['codes'], 'is_string'))];
            }
        }

        return [
            'actionCode' => $rider['action_code'] ?? null,
            'progress' => is_int($rider['progress'] ?? null) ? $rider['progress'] : 0,
            'required' => $this->requiredOf($rider, $limit),
            'kind' => $target['kind'] ?? null,
            'codes' => $codes,
        ];
    }
}
