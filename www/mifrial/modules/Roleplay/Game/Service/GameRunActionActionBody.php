<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Exception\ActionException;

/**
 * Контекст карточки действия и реакции.
 */
final class GameRunActionActionBody
{
    /**
     * Создаёт разбор карточки.
     *
     * @param GameRunActionFields $fields Общие проверки.
     *
     * @return void
     */
    public function __construct(private readonly GameRunActionFields $fields)
    {
    }

    /**
     * Контекст карточки действия.
     *
     * @param array<string, mixed> $context Контекст.
     *
     * @return array<string, mixed> Контекст.
     *
     * @throws ActionException INVALID_PARAMS.
     */
    public function parse(array $context): array
    {
        $this->fields->assertKeys($context, $this->keys($context), 'action context');
        $expected = $context['expectedSheetVersion'] ?? null;
        $followUp = $context['followUpTargetKey'] ?? null;
        $chosen = $context['chosenAmounts'] ?? [];
        $stateParameters = $context['stateParameters'] ?? null;
        $process = $this->fields->process($context);
        $movement = $this->movement($context['movement'] ?? null);
        $movementBatch = $this->movementBatch($context['movementBatch'] ?? null);
        $turn = $this->turn($context['turn'] ?? null);
        $closeProcess = $context['closeProcess'] ?? false;
        if (!is_bool($closeProcess)) {
            throw new ActionException('INVALID_PARAMS', 'Invalid parameter: action context');
        }

        if ($movement !== null && $turn !== null) {
            throw new ActionException('INVALID_PARAMS', 'Invalid parameter: action context');
        }

        if ($movementBatch !== null && ($movement !== null || $turn !== null)) {
            throw new ActionException('INVALID_PARAMS', 'Invalid parameter: action context');
        }

        if (!is_int($expected)) {
            throw new ActionException('INVALID_PARAMS', 'Invalid parameter: action context');
        }

        if ($followUp !== null && !is_string($followUp)) {
            throw new ActionException('INVALID_PARAMS', 'Invalid parameter: action context');
        }

        if (!is_array($chosen)) {
            throw new ActionException('INVALID_PARAMS', 'Invalid parameter: action context');
        }

        if ($stateParameters !== null && !is_array($stateParameters)) {
            throw new ActionException('INVALID_PARAMS', 'Invalid parameter: action context');
        }

        return [
            'expectedSheetVersion' => $expected,
            'followUpTargetKey' => $followUp,
            'chosenAmounts' => $chosen,
            'stateParameters' => $stateParameters,
            'processRuleCode' => $process['processRuleCode'],
            'processStepCode' => $process['processStepCode'],
            'movement' => $movement,
            'movementBatch' => $movementBatch,
            'turn' => $turn,
            'closeProcess' => $closeProcess,
        ];
    }

    /**
     * Контекст движения.
     *
     * @param mixed $value Значение из JSON.
     * @param bool $requireVersion Требовать версию фигуры (первый шаг пачки).
     *
     * @return array<string, mixed>|null Контекст или null.
     *
     * @throws ActionException INVALID_PARAMS.
     */
    private function movement(mixed $value, bool $requireVersion = true): ?array
    {
        if ($value === null) {
            return null;
        }

        if (!is_array($value)) {
            throw new ActionException('INVALID_PARAMS', 'Invalid parameter: action context');
        }

        $to = $value['to'] ?? null;
        $pieceId = $value['pieceId'] ?? null;
        $expected = $value['expectedPieceVersion'] ?? null;
        $facing = $value['facingAfter'] ?? null;
        $hasExpected = is_int($expected) && $expected >= 1;
        if (
            !is_int($pieceId) || $pieceId < 1
            || (!$hasExpected && ($requireVersion || $expected !== null))
            || !is_array($to)
            || !is_int($to['boardId'] ?? null) || $to['boardId'] < 1
            || !is_int($to['x'] ?? null) || !is_int($to['y'] ?? null)
            || !is_int($to['surfaceLevel'] ?? null)
            || ($facing !== null && !is_int($facing))
        ) {
            throw new ActionException('INVALID_PARAMS', 'Invalid parameter: action context');
        }

        $path = $this->movementPath($value['path'] ?? null);

        return [
            'pieceId' => $pieceId,
            'expectedPieceVersion' => $hasExpected ? $expected : null,
            'to' => [
                'boardId' => $to['boardId'],
                'x' => $to['x'],
                'y' => $to['y'],
                'surfaceLevel' => $to['surfaceLevel'],
            ],
            'path' => $path,
            'facingAfter' => $facing,
        ];
    }

    /**
     * Промежуточные точки шага движения.
     *
     * @param mixed $value Значение из JSON.
     *
     * @return list<array{x: int, y: int, surfaceLevel: int, facing: int}>
     *
     * @throws ActionException INVALID_PARAMS.
     */
    private function movementPath(mixed $value): array
    {
        if ($value === null) {
            return [];
        }

        if (!is_array($value) || !array_is_list($value) || count($value) > 256) {
            throw new ActionException('INVALID_PARAMS', 'Invalid parameter: action context');
        }

        $points = [];
        foreach ($value as $point) {
            if (
                !is_array($point)
                || !is_int($point['x'] ?? null)
                || !is_int($point['y'] ?? null)
                || !is_int($point['surfaceLevel'] ?? null)
                || !is_int($point['facing'] ?? null)
            ) {
                throw new ActionException('INVALID_PARAMS', 'Invalid parameter: action context');
            }

            $points[] = [
                'x' => $point['x'],
                'y' => $point['y'],
                'surfaceLevel' => $point['surfaceLevel'],
                'facing' => $point['facing'],
            ];
        }

        return $points;
    }

    /**
     * Контекст пачки шагов движения.
     *
     * Версия фигуры обязательна только у первого шага: остальные сервер
     * получает из результата предыдущего шага.
     *
     * @param mixed $value Значение из JSON.
     *
     * @return list<array<string, mixed>>|null Пачка или null.
     *
     * @throws ActionException INVALID_PARAMS.
     */
    private function movementBatch(mixed $value): ?array
    {
        if ($value === null) {
            return null;
        }

        if (!is_array($value) || !array_is_list($value) || $value === []) {
            throw new ActionException('INVALID_PARAMS', 'Invalid parameter: action context');
        }

        $steps = [];
        $index = 0;
        foreach ($value as $step) {
            if (!is_array($step)) {
                throw new ActionException('INVALID_PARAMS', 'Invalid parameter: action context');
            }

            $code = $step['code'] ?? null;
            if (!is_string($code) || $code === '') {
                throw new ActionException('INVALID_PARAMS', 'Invalid parameter: action context');
            }

            $movement = $this->movement($step['movement'] ?? null, $index === 0);
            $turn = $this->turn($step['turn'] ?? null, $index === 0);
            if (($movement === null) === ($turn === null)) {
                throw new ActionException('INVALID_PARAMS', 'Invalid parameter: action context');
            }

            $processRule = $this->processCode($step['processRuleCode'] ?? null);
            $processStep = $this->processCode($step['processStepCode'] ?? null);
            if ($processRule === null && $processStep !== null) {
                throw new ActionException('INVALID_PARAMS', 'Invalid parameter: action context');
            }

            $repeatable = $step['processRepeatable'] ?? false;
            if (!is_bool($repeatable)) {
                throw new ActionException('INVALID_PARAMS', 'Invalid parameter: action context');
            }

            $steps[] = [
                'code' => $code,
                'processRuleCode' => $processRule,
                'processStepCode' => $processStep,
                'processRepeatable' => $repeatable,
                'movement' => $movement,
                'turn' => $turn,
            ];
            $index += 1;
        }

        return $steps;
    }

    /**
     * Код процесса или шага пачки.
     *
     * @param mixed $value Значение из JSON.
     *
     * @return string|null Код или null.
     *
     * @throws ActionException INVALID_PARAMS.
     */
    private function processCode(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (!is_string($value) || $value === '') {
            throw new ActionException('INVALID_PARAMS', 'Invalid parameter: action context');
        }

        return $value;
    }

    /**
     * Контекст поворота.
     *
     * @param mixed $value Значение из JSON.
     * @param bool $requireVersion Требовать версию фигуры (первый шаг пачки).
     *
     * @return array<string, mixed>|null Контекст или null.
     *
     * @throws ActionException INVALID_PARAMS.
     */
    private function turn(mixed $value, bool $requireVersion = true): ?array
    {
        if ($value === null) {
            return null;
        }

        if (!is_array($value)) {
            throw new ActionException('INVALID_PARAMS', 'Invalid parameter: action context');
        }

        $pieceId = $value['pieceId'] ?? null;
        $expected = $value['expectedPieceVersion'] ?? null;
        $facing = $value['facingAfter'] ?? null;
        $hasExpected = is_int($expected) && $expected >= 1;
        if (
            !is_int($pieceId) || $pieceId < 1
            || (!$hasExpected && ($requireVersion || $expected !== null))
            || !is_int($facing)
        ) {
            throw new ActionException('INVALID_PARAMS', 'Invalid parameter: action context');
        }

        return [
            'pieceId' => $pieceId,
            'expectedPieceVersion' => $hasExpected ? $expected : null,
            'facingAfter' => $facing,
        ];
    }

    /**
     * Контекст реакции. Общая часть проверяется здесь, поля эффекта — тем,
     * кто этот эффект исполняет: транспорт не знает конкретных карточек.
     *
     * @param array<string, mixed> $context Контекст.
     *
     * @return array<string, mixed> Контекст.
     *
     * @throws ActionException INVALID_PARAMS.
     */
    public function reaction(array $context): array
    {
        $expected = $context['expectedSheetVersion'] ?? null;
        if (!is_int($expected)) {
            throw new ActionException('INVALID_PARAMS', 'Invalid parameter: reaction context');
        }

        return $context;
    }

    /**
     * Ключи контекста карточки.
     *
     * @param array<string, mixed> $context Контекст.
     *
     * @return list<string> Ключи.
     */
    private function keys(array $context): array
    {
        $allowed = ['expectedSheetVersion', 'followUpTargetKey'];
        foreach (
            [
                'chosenAmounts',
                'stateParameters',
                'processRuleCode',
                'processStepCode',
                'movement',
                'movementBatch',
                'turn',
                'closeProcess',
            ] as $key
        ) {
            if (array_key_exists($key, $context)) {
                $allowed[] = $key;
            }
        }

        return $allowed;
    }
}
