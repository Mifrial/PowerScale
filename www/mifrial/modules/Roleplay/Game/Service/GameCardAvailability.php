<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheets;
use Mifrial\Roleplay\Character\Service\Sheet\CharacterRequirementFacts;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterRaceAbilityCodes;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\AbilityActionSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\AbilityWithBase;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Zone\AutomaticZone;
use Mifrial\Roleplay\Rule\Dto\Spec\StateSpec;
use Mifrial\Roleplay\Rule\Service\AbilityRequirementCheck;

/**
 * Гейт принадлежности карточки действия актору и её требований при объявлении.
 */
final class GameCardAvailability
{
    /**
     * Создаёт гейт.
     *
     * @param GameStrikeRules $rules Срез и снимки.
     * @param GameStrikeSheets $sheets Листы NPC.
     * @param ICharacterSheets $characterSheets Пересчёт листа NPC.
     * @param CharacterRequirementFacts $facts Факты требований.
     * @param AbilityRequirementCheck $check Оценщик требований.
     * @param GameActionBatch|null $batch Состояние пачки движения или null.
     *
     * @return void
     */
    public function __construct(
        private readonly GameStrikeRules $rules,
        private readonly GameStrikeSheets $sheets,
        private readonly ICharacterSheets $characterSheets,
        private readonly CharacterRequirementFacts $facts,
        private readonly AbilityRequirementCheck $check,
        private readonly ?GameActionBatch $batch = null,
    ) {
    }

    /**
     * Проверяет, что карточка есть у актора и её требования выполнены.
     *
     * @param GameRecord $game Игра.
     * @param string $actorKind Вид: character или npc.
     * @param int $actorId Идентификатор актора.
     * @param string $actionRuleCode Карточка действия.
     * @param string|null $domainContext Путь экземпляра для доменных требований или null.
     * @param bool $recorded Карточка приходит из записей источника, а не из изученных.
     * @param bool $processStep Карточка исполняется шагом процесса, а не сама по себе.
     * @param array<string, array{direction: ?string, stepsPerActionPoint: int}>|null $speed Скорость актора или null.
     * @param array{choices: array<string, mixed>, sheet: array<string, mixed>, owner: CharacterRuleSlice}|null $document
     *     Уже посчитанный документ актора или null, если его нужно прочитать здесь.
     *
     * @return AbilityWithBase Спека карточки.
     *
     * @throws GameInvalidException Если карточка недоступна или требования не выполнены.
     */
    public function assertAvailable(
        GameRecord $game,
        string $actorKind,
        int $actorId,
        string $actionRuleCode,
        ?string $domainContext = null,
        bool $recorded = false,
        bool $processStep = false,
        ?array $speed = null,
        ?array $document = null,
    ): AbilityWithBase {
        $cacheKey = $this->cacheKey($actorKind, $actorId, $actionRuleCode, $processStep, $recorded, $speed);
        if ($this->batch !== null && $this->batch->isActive()) {
            $cached = $this->batch->availability($cacheKey);
            if ($cached !== null) {

                return $cached;
            }
        }

        $slice = $this->rules->data->ruleSlice($game->getSpaceId(), $game->getRulesRevision());
        $document ??= $this->document($game, $actorKind, $actorId);
        if ($this->isDead($slice, $document['sheet']) && !$this->isWait($slice, $actionRuleCode)) {
            throw new GameInvalidException('Game action actor is dead');
        }

        $spec = $this->specOf($slice, $actionRuleCode);
        if ($processStep) {
            $this->remember($cacheKey, $spec);

            return $spec;
        }

        $level = $this->levelOf($document['sheet'], $actionRuleCode);
        if ($recorded) {
            $this->remember($cacheKey, $spec);

            return $spec;
        }

        if ($this->isRaceAutomatic($slice, $document['choices'], $actionRuleCode)) {
            $level = max(1, $level);
        }

        if (!$this->isAutomatic($spec) && $level < 1) {
            throw new GameInvalidException('Game action card is not available');
        }

        $this->assertRequirements($document['owner'], $spec, $document, $level, $domainContext, $speed);

        $this->remember($cacheKey, $spec);

        return $spec;
    }

    /**
     * Карточка завершения хода, доступная мёртвому актору.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param string $code Карточка.
     *
     * @return bool Признак Ожидания.
     */
    private function isWait(CharacterRuleSlice $slice, string $code): bool
    {
        $rule = $slice->findLive($code);
        $spec = $rule === null || $rule->isSpecBroken() ? null : $rule->getSpec();

        return $spec instanceof AbilityActionSpec && $spec->getBase()->getCombatAction() === 'wait';
    }

    /**
     * Мёртв ли актор: по флагу листа или по строке состояния-маркера.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param array<string, mixed> $sheet Лист.
     *
     * @return bool Признак смерти.
     */
    private function isDead(CharacterRuleSlice $slice, array $sheet): bool
    {
        if (($sheet['dead'] ?? false) === true) {
            return true;
        }

        $codes = [];
        foreach ($slice->getLiveRules() as $rule) {
            $spec = $rule->isSpecBroken() ? null : $rule->getSpec();
            if ($spec instanceof StateSpec && $spec->isDeath()) {
                $codes[$rule->getCode()] = true;
            }
        }

        if ($codes === []) {
            return false;
        }

        $states = $sheet['states'] ?? null;
        if (!is_array($states)) {
            return false;
        }

        foreach ($states as $row) {
            $code = is_array($row) ? ($row['stateRuleCode'] ?? null) : null;
            if (is_string($code) && isset($codes[$code])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Живая спека карточки действия.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param string $code Карточка.
     *
     * @return AbilityWithBase Спека.
     *
     * @throws GameInvalidException Если карточка не живая или не действие.
     */
    private function specOf(CharacterRuleSlice $slice, string $code): AbilityWithBase
    {
        $rule = $slice->findLive($code);
        $spec = $rule === null || $rule->isSpecBroken() ? null : $rule->getSpec();
        if (!$spec instanceof AbilityWithBase) {
            throw new GameInvalidException('Game action card is not live');
        }

        return $spec;
    }

    /**
     * Choices и лист актора, посчитанный срезом его владельца.
     *
     * Карточка действия остаётся на ревизии игры, а лист читается правилами
     * своей строки: состояния и `stateFields` считаются своим срезом.
     *
     * @param GameRecord $game Игра.
     * @param string $actorKind Вид: character или npc.
     * @param int $actorId Актор.
     *
     * @return array{
     *     choices: array<string, mixed>,
     *     sheet: array<string, mixed>,
     *     owner: CharacterRuleSlice
     * } Документ.
     *
     * @throws GameInvalidException Если вид актора чужой или лист NPC битый.
     */
    private function document(GameRecord $game, string $actorKind, int $actorId): array
    {
        if ($actorKind !== 'character' && $actorKind !== 'npc') {
            throw new GameInvalidException('Game action actor is invalid');
        }

        $documentKey = $actorKind . ':' . $actorId;
        if ($this->batch !== null && $this->batch->isActive()) {
            $cached = $this->batch->document($documentKey);
            if ($cached !== null) {
                return $cached;
            }
        }

        $snapshot = $actorKind === 'character'
            ? $this->rules->data->characterSnapshot($actorId)
            : $this->sheets->getNpcSnapshot($game->getId(), $actorId);
        $owner = $this->sheets->ownerSlice($game, $snapshot);
        $choices = $actorKind === 'character'
            ? $snapshot['choices']
            : ($snapshot['sheet']['choices'] ?? null);
        $sheet = $actorKind === 'character'
            ? $snapshot['sheet']
            : ($snapshot['sheet']['sheet'] ?? null);
        if (!is_array($choices) || !is_array($sheet)) {
            throw new GameInvalidException('Game action npc sheet is invalid');
        }

        if ($actorKind === 'npc') {
            $sheet = $this->characterSheets->compute($owner, $choices, $sheet);
        }

        $document = ['choices' => $choices, 'sheet' => $sheet, 'owner' => $owner];
        if ($this->batch !== null && $this->batch->isActive()) {
            $this->batch->rememberDocument($documentKey, $document);
        }

        return $document;
    }

    /**
     * Ключ вердикта доступности.
     *
     * @param string $actorKind Вид актора.
     * @param int $actorId Актор.
     * @param string $actionRuleCode Карточка.
     * @param bool $processStep Шаг процесса.
     * @param bool $recorded Карточка из записи источника.
     * @param array<string, array{direction: ?string, stepsPerActionPoint: int}>|null $speed Скорость.
     *
     * @return string Ключ.
     */
    private function cacheKey(
        string $actorKind,
        int $actorId,
        string $actionRuleCode,
        bool $processStep,
        bool $recorded,
        ?array $speed,
    ): string {
        return implode(':', [
            $actorKind,
            (string) $actorId,
            $actionRuleCode,
            $processStep ? '1' : '0',
            $recorded ? '1' : '0',
            $speed === null ? '-' : md5((string) json_encode($speed)),
        ]);
    }

    /**
     * Запоминает вердикт, если идёт пачка.
     *
     * @param string $key Ключ.
     * @param AbilityWithBase $spec Спека.
     *
     * @return void
     */
    private function remember(string $key, AbilityWithBase $spec): void
    {
        if ($this->batch !== null && $this->batch->isActive()) {
            $this->batch->rememberAvailability($key, $spec);
        }
    }

    /**
     * Уровень карточки в листе.
     *
     * @param array<string, mixed> $sheet Лист.
     * @param string $code Карточка.
     *
     * @return int Уровень.
     */
    private function levelOf(array $sheet, string $code): int
    {
        $levels = $sheet['abilityLevels'] ?? null;
        $level = is_array($levels) ? ($levels[$code] ?? 0) : 0;

        return is_int($level) ? $level : 0;
    }

    /**
     * Есть ли у карточки automatic-зона.
     *
     * @param AbilityWithBase $spec Спека.
     *
     * @return bool true, если карточка доступна без уровня.
     */
    private function isAutomatic(AbilityWithBase $spec): bool
    {
        foreach ($spec->getBase()->getZones() as $zone) {
            if ($zone instanceof AutomaticZone) {
                return true;
            }
        }

        return false;
    }

    /**
     * Автоматическая расовая способность выбранной расы.
     *
     * Такие коды не попадают в `abilityLevels`, но ведут себя как уровень 1.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param array<string, mixed> $choices Выборы листа.
     * @param string $code Карточка.
     *
     * @return bool true, если раса выдаёт карточку автоматически.
     */
    private function isRaceAutomatic(CharacterRuleSlice $slice, array $choices, string $code): bool
    {
        $raceCode = $choices['raceCode'] ?? null;
        if (!is_string($raceCode) || $raceCode === '') {
            return false;
        }

        return in_array($code, (new CharacterRaceAbilityCodes())->getAutomaticCodes($slice, $raceCode), true);
    }

    /**
     * Требования блоков до доступного уровня включительно.
     *
     * @param CharacterRuleSlice $slice Срез листа актора.
     * @param AbilityWithBase $spec Спека.
     * @param array{choices: array<string, mixed>, sheet: array<string, mixed>} $document Документ.
     * @param int $level Уровень карточки.
     * @param string|null $domainContext Путь экземпляра или null.
     * @param array<string, array{direction: ?string, stepsPerActionPoint: int}>|null $speed Скорость актора или null.
     *
     * @return void
     *
     * @throws GameInvalidException Если требование не выполнено или данных нет.
     */
    private function assertRequirements(
        CharacterRuleSlice $slice,
        AbilityWithBase $spec,
        array $document,
        int $level,
        ?string $domainContext,
        ?array $speed = null,
    ): void {
        $facts = $this->facts->forDocuments($slice, $document['choices'], $document['sheet'], $speed);
        $maxLevel = max(1, $level);
        foreach ($spec->getBase()->getRequirements() as $block) {
            if ($block['level'] > $maxLevel) {
                continue;
            }

            foreach ($block['requirements'] as $requirement) {
                if ($this->check->check($requirement, $facts, $domainContext) !== true) {
                    throw new GameInvalidException('Game action card requirements are not met');
                }
            }
        }
    }
}
