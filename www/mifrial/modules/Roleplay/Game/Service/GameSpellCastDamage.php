<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Character\Service\Sheet\CharacterKeywordExperience;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Dto\GameSpellCastPrepared;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Hit\AutoHit;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellDamage;
use Mifrial\Roleplay\Rule\Dto\Spec\DamageTypeSpec;
use Mifrial\Roleplay\Rule\Value\CharacteristicNumber;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Урон заклинания: опыт, ступень, falloff, сопротивление и последствия.
 */
final class GameSpellCastDamage
{
    /**
     * Создаёт расчёт урона.
     *
     * @param GameStrikeRules $rules Срез и данные.
     * @param CharacterKeywordExperience $experience Опыт признака.
     * @param GameStrikeAmounts $amounts Арифметика урона.
     * @param GameSpellMagicResistance $magicResistance Сопротивление магии.
     * @param GameStrikeConsequences $consequences Последствия.
     * @param GameSpellFalloff $falloff Снижение по дистанции.
     *
     * @return void
     */
    public function __construct(
        private readonly GameStrikeRules $rules,
        private readonly CharacterKeywordExperience $experience,
        private readonly GameStrikeAmounts $amounts,
        private readonly GameSpellMagicResistance $magicResistance,
        private readonly GameStrikeConsequences $consequences,
        private readonly GameSpellFalloff $falloff = new GameSpellFalloff(),
    ) {
    }

    /**
     * Считает урон и операции листа цели.
     *
     * @param GameRecord $game Игра.
     * @param GameSpellCastPrepared $prepared Подготовка.
     * @param bool $castOk Проверка сотворения пройдена.
     * @param int|null $deliverySr Успех атаки касания; null — автопопадание.
     * @param int $powerDelta Прирост Мощи от насыщения.
     *
     * @return array{
     *     spellSr: int|null,
     *     spellDamage: DimensionalNumber|null,
     *     damage: DimensionalNumber|null,
     *     resistance: DimensionalNumber,
     *     endurance: DimensionalNumber|null,
     *     defenseIgnored: bool,
     *     damageName: string,
     *     successRating: int|null,
     *     injury: DimensionalNumber|null,
     *     distance: array{base: int, size: int},
     *     falloff: array{freeIpari: int, sizePerExtraIpari: int, min: array{base: int, size: int}|null}|null,
     *     operations: list<array<string, mixed>>,
     *     consequence: array<string, mixed>
     * } Итог урона.
     *
     * @throws GameInvalidException Если тип, срез или лист битые.
     */
    public function apply(
        GameRecord $game,
        GameSpellCastPrepared $prepared,
        bool $castOk,
        ?int $deliverySr = null,
        int $powerDelta = 0,
    ): array {
        return $this->applyTo($game, $prepared, $prepared->damageTarget, $castOk, $deliverySr, $powerDelta);
    }

    /**
     * Считает урон и операции листа конкретной цели.
     *
     * @param GameRecord $game Игра.
     * @param GameSpellCastPrepared $prepared Подготовка.
     * @param array{type:string,id:int,choices:array<string,mixed>,sheet:array<string,mixed>,version:int,owner:\Mifrial\Roleplay\Character\Dto\CharacterRuleSlice}|null $target
     *     Цель или null.
     * @param bool $castOk Проверка сотворения пройдена.
     * @param int|null $deliverySr Успех атаки касания; null — автопопадание.
     * @param int $powerDelta Прирост Мощи от насыщения.
     *
     * @return array{
     *     spellSr: int|null,
     *     spellDamage: DimensionalNumber|null,
     *     damage: DimensionalNumber|null,
     *     resistance: DimensionalNumber,
     *     endurance: DimensionalNumber|null,
     *     defenseIgnored: bool,
     *     damageName: string,
     *     successRating: int|null,
     *     injury: DimensionalNumber|null,
     *     distance: array{base: int, size: int},
     *     falloff: array{freeIpari: int, sizePerExtraIpari: int, min: array{base: int, size: int}|null}|null,
     *     operations: list<array<string, mixed>>,
     *     consequence: array<string, mixed>
     * } Итог урона.
     *
     * @throws GameInvalidException Если тип, срез или лист битые.
     */
    public function applyTo(
        GameRecord $game,
        GameSpellCastPrepared $prepared,
        ?array $target,
        bool $castOk,
        ?int $deliverySr = null,
        int $powerDelta = 0,
    ): array {
        $damage = $prepared->spell->getSpell()->getDamage();
        $resolution = $prepared->spell->getBase()->getHitResolution();
        $rating = $deliverySr ?? ($resolution instanceof AutoHit ? $resolution->getRating() : null);
        $cap = $damage === null
            ? null
            : $this->rules->outcome->successRatingCap(
                $game->getSpaceId(),
                $game->getRulesRevision(),
                $damage->getDamageTypeCode(),
            );
        $spellSr = $castOk && $rating !== null && $rating > 0 ? $this->amounts->appliedSr($rating, $cap) : null;
        $empty = [
            'spellSr' => $spellSr,
            'spellDamage' => null,
            'damage' => null,
            'resistance' => $this->amounts->zero(),
            'endurance' => null,
            'defenseIgnored' => false,
            'damageName' => '',
            'successRating' => null,
            'injury' => null,
            'distance' => $this->distanceView($prepared),
            'falloff' => $this->falloffView($damage),
            'operations' => [],
            'consequence' => [],
        ];
        if ($damage === null || $target === null || $spellSr === null) {
            return $empty;
        }

        $amount = $this->amount($prepared, $damage, $powerDelta);
        if (!$amount instanceof DimensionalNumber) {
            return $empty;
        }

        $owner = $target['owner'];
        $resistance = $this->rules->defense->resistanceByType(
            $game,
            $damage->getDamageTypeCode(),
            $target['sheet'],
            $target['choices'],
        );
        $penetration = $prepared->upgrades->getResistancePenetration();
        if (
            $penetration > 0
            && $this->magicResistance->isMagicType($prepared->slice, $damage->getDamageTypeCode())
        ) {
            $resistance = $this->amounts->effectiveDefense(
                $resistance,
                new DimensionalNumber($penetration, 0),
            );
        }

        $injury = $this->amounts->injury($amount, $resistance, $spellSr, null);
        $split = $this->rules->outcome->splitInjury(
            $game->getSpaceId(),
            $game->getRulesRevision(),
            $target['type'],
            $target['id'],
            $target['type'] === 'npc' ? $target['sheet'] : null,
            $injury,
            $target['type'] === 'npc' ? $target['choices'] : null,
            $target['type'] === 'npc' ? $target['version'] : null,
            $owner,
            $damage->getDamageTypeCode(),
        );
        $endurance = $this->rules->data->enduranceOf(
            $game->getSpaceId(),
            $game->getRulesRevision(),
            $target['type'],
            $target['id'],
            $target['type'] === 'npc' ? $target['sheet'] : null,
            $target['type'] === 'npc' ? $target['choices'] : null,
            $target['type'] === 'npc' ? $target['version'] : null,
            $owner,
            $damage->getDamageTypeCode(),
        );
        $type = $prepared->slice->findLive($damage->getDamageTypeCode())?->getSpec();
        $damageName = $type instanceof DamageTypeSpec ? $type->getGenitive() : '';
        $defenseIgnored = $type instanceof DamageTypeSpec && $type->isDefenseIgnored();
        $effects = $this->consequences->effects(
            $game,
            $target['sheet'],
            $injury,
            $spellSr,
            $split,
            $damage->getDamageTypeCode(),
            true,
            $endurance,
            false,
            $owner,
        );

        return [
            'spellSr' => $spellSr,
            'spellDamage' => $amount,
            'damage' => $amount,
            'resistance' => $resistance,
            'endurance' => $endurance,
            'defenseIgnored' => $defenseIgnored,
            'damageName' => $damageName,
            'successRating' => $spellSr,
            'injury' => $injury,
            'distance' => $this->distanceView($prepared),
            'falloff' => $this->falloffView($damage),
            'operations' => $effects['operations'],
            'consequence' => $effects['consequence'],
        ];
    }

    /**
     * Дистанция для payload расчёта: пара база/размер.
     *
     * @param GameSpellCastPrepared $prepared Подготовка.
     *
     * @return array{base: int, size: int} Пара.
     */
    private function distanceView(GameSpellCastPrepared $prepared): array
    {
        return [
            'base' => $prepared->distance->getBase(),
            'size' => $prepared->distance->getSize(),
        ];
    }

    /**
     * Правило falloff для payload расчёта; null — снижения нет.
     *
     * @param SpellDamage|null $damage Карточка урона.
     *
     * @return array{freeIpari: int, sizePerExtraIpari: int, min: array{base: int, size: int}|null}|null Правило.
     */
    private function falloffView(?SpellDamage $damage): ?array
    {
        $free = $damage?->getFreeIpari();
        $perExtra = $damage?->getSizePerExtraIpari();
        if ($free === null || $perExtra === null) {
            return null;
        }

        $min = $damage->getMin();

        return [
            'freeIpari' => $free,
            'sizePerExtraIpari' => $perExtra,
            'min' => $min instanceof DimensionalNumber
                ? ['base' => $min->getBase(), 'size' => $min->getSize()]
                : null,
        ];
    }

    /**
     * Урон от мощи, ступени опыта и falloff.
     *
     * @param GameSpellCastPrepared $prepared Подготовка.
     * @param SpellDamage $damage Урон карточки.
     * @param int $powerDelta Прирост Мощи.
     *
     * @return DimensionalNumber|null Урон или null.
     *
     * @throws GameInvalidException Если опыт или мощь битые.
     */
    private function amount(
        GameSpellCastPrepared $prepared,
        SpellDamage $damage,
        int $powerDelta = 0,
    ): ?DimensionalNumber {
        $levels = $prepared->casterSheet['abilityLevels'] ?? [];
        $known = [];
        foreach (is_array($levels) ? $levels : [] as $code => $level) {
            if (is_string($code) && is_int($level)) {
                $known[$code] = $level;
            }
        }

        $experience = $this->experience->experience(
            $prepared->slice,
            $prepared->casterModel,
            $damage->getExperienceKeywordCode(),
            $known,
        );
        $modify = $this->modify($damage, $experience);
        $amount = (new CharacteristicNumber(
            $prepared->spellPower->getBase(),
            $prepared->spellPower->getSize(),
        ))->modify($modify + $powerDelta);

        return $this->falloff->apply($amount, $damage, $prepared->distance);
    }

    /**
     * Модификатор ступени по опыту.
     *
     * @param SpellDamage $damage Урон карточки.
     * @param int $experience Опыт.
     *
     * @return int Модификатор.
     */
    private function modify(SpellDamage $damage, int $experience): int
    {
        $steps = $damage->getSteps();
        $chosen = null;
        foreach ($steps as $step) {
            if ($step->getMinExperience() > $experience) {
                continue;
            }

            if ($chosen === null || $step->getMinExperience() > $chosen->getMinExperience()) {
                $chosen = $step;
            }
        }

        if ($chosen !== null) {
            return $chosen->getModify();
        }

        return $steps === [] ? 0 : $steps[0]->getModify();
    }
}
