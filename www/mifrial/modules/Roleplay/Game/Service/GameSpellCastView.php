<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\GameActiveEffectRecord;
use Mifrial\Roleplay\Game\Dto\GameSpellCastPrepared;
use Mifrial\Roleplay\Game\Dto\GameSpellCastSaturationPlan;
use Mifrial\Roleplay\Game\Dto\GameSpellCastSaturationResult;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SceneVfxCue;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Ответ каста (game.runAction kind spell; game.castSpell — алиас).
 */
final class GameSpellCastView
{
    /**
     * Собирает итог каста.
     *
     * @param GameSpellCastPrepared $prepared Подготовка.
     * @param array<string, mixed> $check Проверка.
     * @param array<string, mixed> $damage Урон.
     * @param array{casterVersion: int, targetVersion: int|null} $versions Версии.
     * @param string $phase Фаза check или resolve.
     * @param string|null $castId Ключ каста.
     * @param GameSpellCastSaturationPlan|null $plan Выбор насыщения.
     * @param GameSpellCastSaturationResult|null $saturation Итог насыщения.
     * @param array<int, array<string, mixed>> $nextCast Поставленные хвосты.
     * @param array<string, mixed>|null $deviation Отклонение.
     * @param array<string, int> $targetVersions Версии целей площади.
     * @param list<GameActiveEffectRecord> $activeEffects Наложенные эффекты.
     *
     * @return array<string, mixed> Итог.
     */
    public function build(
        GameSpellCastPrepared $prepared,
        array $check,
        array $damage,
        array $versions,
        string $phase = 'resolve',
        ?string $castId = null,
        ?GameSpellCastSaturationPlan $plan = null,
        ?GameSpellCastSaturationResult $saturation = null,
        array $nextCast = [],
        ?array $deviation = null,
        array $targetVersions = [],
        array $activeEffects = [],
    ): array {
        $target = $prepared->damageTarget ?? $prepared->target;

        return [
            'phase' => $phase,
            'castId' => $castId,
            'cast' => [
                'difficulty' => $check['difficulty'],
                'needsCheck' => $check['needsCheck'],
                'roll' => $check['roll'],
                'castOk' => $check['castOk'],
                'upgrades' => $this->upgrades($prepared),
                'instrument' => $this->instrument($prepared),
                'usedPower' => $this->pair($prepared->usedPower),
                'usedPowerAtStart' => $this->pair($prepared->usedPowerAtStart),
            ],
            'saturation' => $this->saturationOf($plan, $saturation),
            'deviation' => $deviation,
            'nextCast' => $nextCast,
            'spent' => $prepared->spent,
            'mana' => $prepared->manaSpend,
            'borrow' => $prepared->borrowSpends,
            'caster' => [
                'type' => $prepared->casterKind,
                'id' => $prepared->casterId,
                'sheetVersion' => $versions['casterVersion'],
            ],
            'target' => $target === null
                ? null
                : [
                    'type' => $target['type'],
                    'id' => $target['id'],
                    'sheetVersion' => $versions['targetVersion'] ?? $target['version'],
                ],
            'targets' => $this->targets($prepared, $targetVersions),
            'activeEffects' => $this->activeEffects($activeEffects),
            'sceneEffects' => $this->sceneEffects($prepared),
            'autoFail' => false,
            'spellSr' => $damage['spellSr'],
            'spellDamage' => $this->pair($damage['spellDamage']),
            'injury' => $this->pair($damage['injury']),
            'consequence' => $damage['consequence'],
        ];
    }

    /**
     * Эффекты сцены из спеки заклинания.
     *
     * Отдаём форму, а не готовые координаты: клиент уже знает точки фигур из
     * результата, поэтому сервер не дублирует геометрию сцены.
     *
     * @param GameSpellCastPrepared $prepared Подготовка.
     *
     * @return array<int, array<string, mixed>> Эффекты.
     */
    private function sceneEffects(GameSpellCastPrepared $prepared): array
    {
        return array_map(
            static fn (SceneVfxCue $cue): array => $cue->toArray(),
            $prepared->spell->getBase()->getVfx(),
        );
    }

    /**
     * Блок насыщения для ответа.
     *
     * @param GameSpellCastSaturationPlan|null $plan Выбор.
     * @param GameSpellCastSaturationResult|null $result Итог.
     *
     * @return array<string, mixed>|null Блок или null.
     */
    private function saturationOf(
        ?GameSpellCastSaturationPlan $plan,
        ?GameSpellCastSaturationResult $result,
    ): ?array {
        if ($plan !== null && !$plan->hasChoice()) {
            return null;
        }

        if ($result !== null) {
            $source = $result->getSource();
            if ($source === null) {
                return null;
            }

            return [
                'sourceCode' => $source->getRuleCode(),
                'steps' => $result->getSteps(),
                'ratingSpent' => $result->getRatingSpent(),
                'powerDelta' => $result->getPowerDelta(),
                'remainingRating' => $result->getRemainingRating(),
            ];
        }

        if ($plan === null) {
            return null;
        }

        return $plan->toArray();
    }

    /**
     * Применённые улучшения для ответа.
     *
     * @param GameSpellCastPrepared $prepared Подготовка.
     *
     * @return list<array{
     *     code: string,
     *     name: string,
     *     value: int,
     *     actionPointDelta: int,
     *     checkAdvantage: int,
     *     resistancePenetration: int,
     *     requiredPowerDelta: int,
     *     sourceKey: string|null
     * }> Улучшения.
     */
    private function upgrades(GameSpellCastPrepared $prepared): array
    {
        $rows = [];
        foreach ($prepared->upgrades->getApplied() as $upgrade) {
            $rows[] = [
                'code' => $upgrade->getRuleCode(),
                'name' => $upgrade->getName(),
                'value' => $upgrade->getValue(),
                'actionPointDelta' => $upgrade->getActionPointDelta(),
                'checkAdvantage' => $upgrade->getCheckAdvantage(),
                'resistancePenetration' => $upgrade->getResistancePenetration(),
                'requiredPowerDelta' => $upgrade->getRequiredPowerDelta(),
                'sourceKey' => $upgrade->getSourceKey(),
            ];
        }

        return $rows;
    }

    /**
     * Выбранный инструмент каста.
     *
     * @param GameSpellCastPrepared $prepared Подготовка.
     *
     * @return array{inventoryId: int, code: string, name: string}|null Инструмент или null.
     */
    private function instrument(GameSpellCastPrepared $prepared): ?array
    {
        $instrument = $prepared->upgrades->getInstrument();
        if ($instrument === null) {
            return null;
        }

        return [
            'inventoryId' => $instrument->getInventoryId(),
            'code' => $instrument->getCode(),
            'name' => $instrument->getName(),
        ];
    }

    /**
     * Цели площади с версиями листов.
     *
     * @param GameSpellCastPrepared $prepared Подготовка.
     * @param array<string, int> $versions Версии после записи.
     *
     * @return list<array{type: string, id: int, sheetVersion: int}> Цели.
     */
    private function targets(GameSpellCastPrepared $prepared, array $versions): array
    {
        $rows = [];
        foreach ($prepared->targets as $target) {
            $key = $target['type'] . ':' . $target['id'];
            $rows[] = [
                'type' => $target['type'],
                'id' => $target['id'],
                'sheetVersion' => $versions[$key] ?? $target['version'],
            ];
        }

        return $rows;
    }

    /**
     * Наложенные длительные эффекты.
     *
     * @param list<GameActiveEffectRecord> $effects Строки.
     *
     * @return list<array<string, mixed>> Представления.
     */
    private function activeEffects(array $effects): array
    {
        $rows = [];
        foreach ($effects as $effect) {
            $rows[] = (new GameActiveEffectView())->build($effect);
        }

        return $rows;
    }

    /**
     * Размерная пара или null.
     *
     * @param DimensionalNumber|null $number Число.
     *
     * @return array{base: int, size: int}|null Пара.
     */
    private function pair(?DimensionalNumber $number): ?array
    {
        if (!$number instanceof DimensionalNumber) {
            return null;
        }

        return ['base' => $number->getBase(), 'size' => $number->getSize()];
    }
}
