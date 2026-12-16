<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;

/**
 * Контекст заклинания в game.runAction.
 */
final class GameRunActionSpellBody
{
    /**
     * Создаёт разбор контекста.
     *
     * @param GameRunActionFields $fields Общие проверки.
     *
     * @return void
     */
    public function __construct(private readonly GameRunActionFields $fields)
    {
    }

    /**
     * Контекст каста.
     *
     * @param array<string, mixed> $context Контекст.
     *
     * @return array<string, mixed> Контекст.
     *
     * @throws ActionException INVALID_PARAMS.
     */
    public function parse(array $context): array
    {
        $this->fields->assertKeys($context, $this->keys($context), 'spell context');

        $expectedSheetVersion = $context['expectedSheetVersion'] ?? null;
        $pathCode = $context['pathCode'] ?? null;
        $parameters = $context['parameters'] ?? null;
        $usedPower = $context['usedPower'] ?? null;
        if (!is_int($expectedSheetVersion) || $expectedSheetVersion < 0) {
            throw $this->invalid();
        }

        if (!is_string($pathCode) || $pathCode === '') {
            throw $this->invalid();
        }

        if (!is_array($parameters) || ($parameters !== [] && array_is_list($parameters))) {
            throw $this->invalid();
        }

        if (!is_array($usedPower) || array_is_list($usedPower)) {
            throw $this->invalid();
        }

        $target = array_key_exists('target', $context) && $context['target'] !== null
            ? $this->fields->side($context['target'])
            : null;
        $expectedTargetVersion = $context['expectedTargetVersion'] ?? null;
        $targets = $this->targets($context['targets'] ?? null);
        if ($targets !== [] && ($target !== null || $expectedTargetVersion !== null)) {
            throw $this->invalid();
        }

        if ($targets === [] && ($target !== null) !== ($expectedTargetVersion !== null)) {
            throw $this->invalid();
        }

        if ($expectedTargetVersion !== null && (!is_int($expectedTargetVersion) || $expectedTargetVersion < 0)) {
            throw $this->invalid();
        }

        $distanceIpari = $this->distanceIpari($context);
        $distance = $context['distance'] ?? null;

        $chargeSpellId = $context['chargeSpellId'] ?? null;
        if ($chargeSpellId !== null) {
            if (is_int($chargeSpellId) && $chargeSpellId >= 1) {
                $chargeSpellId = (string) $chargeSpellId;
            }

            if (!is_string($chargeSpellId) || preg_match('/^\d+$/', $chargeSpellId) !== 1) {
                throw $this->invalid();
            }
        }

        $recordSourceKey = $context['recordSourceKey'] ?? null;
        if ($recordSourceKey !== null) {
            if (!is_string($recordSourceKey) || preg_match('/^inventory:([1-9]\d*)$/', $recordSourceKey, $matches) !== 1) {
                throw $this->invalid();
            }

            $recordSourceKey = 'inventory:' . (int) $matches[1];
        }

        $instrumentInventoryId = $context['instrumentInventoryId'] ?? null;
        if ($instrumentInventoryId !== null && (!is_int($instrumentInventoryId) || $instrumentInventoryId < 1)) {
            throw $this->invalid();
        }

        $areaDirection = $context['areaDirection'] ?? null;
        if ($areaDirection !== null && (!is_int($areaDirection) || $areaDirection < 0 || $areaDirection > 359)) {
            throw $this->invalid();
        }

        return [
            'expectedSheetVersion' => $expectedSheetVersion,
            'pathCode' => $pathCode,
            'parameters' => $parameters,
            'usedPower' => $usedPower,
            'target' => $target,
            'targets' => $targets,
            'expectedTargetVersion' => $expectedTargetVersion,
            'distanceIpari' => $distanceIpari,
            'distance' => $distance,
            'upgrades' => (new GameSpellCastUpgradeBody())->parse($context['upgrades'] ?? null),
            'chargeSpellId' => $chargeSpellId,
            'recordSourceKey' => $recordSourceKey,
            'instrumentInventoryId' => $instrumentInventoryId,
            'areaDirection' => $areaDirection,
        ];
    }

    /**
     * Контекст фазы resolve, chain, chainStop или abort.
     *
     * @param array<string, mixed> $context Контекст.
     * @param string $phase Фаза.
     *
     * @return array{castId: string, saturationSteps?: int, burstTargets?: mixed, chainTarget?: array{type: string, id: int, distanceIpari: int, distance?: array<string, mixed>}} Контекст.
     *
     * @throws \Mifrial\Core\Kernel\Exception\ActionException INVALID_PARAMS.
     */
    public function phase(array $context, string $phase): array
    {
        $allowed = match ($phase) {
            'resolve' => ['castId', 'saturationSteps'],
            'chain' => ['castId', 'chainTarget'],
            default => ['castId'],
        };
        if ($phase === 'resolve' && array_key_exists('burstTargets', $context)) {
            $allowed[] = 'burstTargets';
        }

        $this->fields->assertKeys($context, $allowed, 'spell phase');
        $castId = $context['castId'] ?? null;
        if (!is_string($castId) || $castId === '') {
            throw $this->invalid();
        }

        if ($phase === 'resolve') {
            return [
                'castId' => $castId,
                'saturationSteps' => (new GameSpellCastSaturationSteps())->parse($context['saturationSteps'] ?? null),
                'burstTargets' => $context['burstTargets'] ?? null,
            ];
        }

        if ($phase === 'chain') {
            return [
                'castId' => $castId,
                'chainTarget' => $this->chainTarget($context['chainTarget'] ?? null),
            ];
        }

        return ['castId' => $castId];
    }

    /**
     * Цель прыжка цепи.
     *
     * @param mixed $value Значение.
     *
     * @return array{type: string, id: int, distanceIpari: int, distance?: array<string, mixed>} Цель.
     *
     * @throws ActionException INVALID_PARAMS.
     */
    private function chainTarget(mixed $value): array
    {
        if (!is_array($value)) {
            throw $this->invalid();
        }

        $allowed = ['type', 'id'];
        foreach (['distanceIpari', 'distance'] as $key) {
            if (array_key_exists($key, $value)) {
                $allowed[] = $key;
            }
        }

        $this->fields->assertKeys($value, $allowed, 'chain target');
        $type = $value['type'] ?? null;
        $id = $value['id'] ?? null;
        $distanceIpari = $this->distanceIpari($value);
        $distance = $value['distance'] ?? null;
        if (
            !in_array($type, ['character', 'npc'], true)
            || !is_int($id)
            || $id < 1
        ) {
            throw $this->invalid();
        }

        return [
            'type' => $type,
            'id' => $id,
            'distanceIpari' => $distanceIpari,
            ...($distance === null ? [] : ['distance' => $distance]),
        ];
    }

    /**
     * Разрешённые ключи контекста.
     *
     * @param array<string, mixed> $context Контекст.
     *
     * @return list<string> Ключи.
     */
    private function keys(array $context): array
    {
        $allowed = ['expectedSheetVersion', 'pathCode', 'parameters', 'usedPower'];
        foreach (
            [
                'target',
                'targets',
                'expectedTargetVersion',
                'distanceIpari',
                'distance',
                'upgrades',
                'chargeSpellId',
                'recordSourceKey',
                'instrumentInventoryId',
                'areaDirection',
            ] as $key
        ) {
            if (array_key_exists($key, $context)) {
                $allowed[] = $key;
            }
        }

        return $allowed;
    }

    /**
     * Цели площадного заклинания.
     *
     * @param mixed $value Список целей.
     *
     * @return list<array{type: string, id: int, expectedVersion: int}> Цели.
     *
     * @throws ActionException INVALID_PARAMS.
     */
    private function targets(mixed $value): array
    {
        if ($value === null) {
            return [];
        }

        if (!is_array($value) || $value === [] || !array_is_list($value)) {
            throw $this->invalid();
        }

        $targets = [];
        $seen = [];
        foreach ($value as $target) {
            if (!is_array($target) || array_is_list($target)) {
                throw $this->invalid();
            }

            $keys = array_keys($target);
            sort($keys);
            if ($keys !== ['expectedVersion', 'id', 'type']) {
                throw $this->invalid();
            }

            $side = $this->fields->side(['type' => $target['type'], 'id' => $target['id']]);
            $expected = $target['expectedVersion'];
            if (!is_int($expected) || $expected < 0) {
                throw $this->invalid();
            }

            $key = $side['type'] . ':' . $side['id'];
            if (isset($seen[$key])) {
                throw $this->invalid();
            }

            $seen[$key] = true;
            $targets[] = [
                'type' => $side['type'],
                'id' => $side['id'],
                'expectedVersion' => $expected,
            ];
        }

        return $targets;
    }

    /**
     * Точная дистанция в ипари: размерная форма или старое целое.
     *
     * @param array<string, mixed> $holder Контекст каста или цель прыжка.
     *
     * @return int Ипари.
     *
     * @throws ActionException INVALID_PARAMS.
     */
    private function distanceIpari(array $holder): int
    {
        try {
            return (new GameSpellCastDistance())->ipari($holder);
        } catch (GameInvalidException $exception) {
            throw new ActionException('INVALID_PARAMS', 'Invalid parameter: spell distance', $exception);
        }
    }

    /**
     * Ошибка формы.
     *
     * @return ActionException Исключение.
     */
    private function invalid(): ActionException
    {
        return new ActionException('INVALID_PARAMS', 'Invalid parameter: spell context');
    }
}
