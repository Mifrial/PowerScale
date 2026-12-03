<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterRaceAbilityCodes;
use Mifrial\Roleplay\Game\Dto\GameBattleRecord;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Repository\GameBattleRepository;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\AbilityActionSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Effect\ApplyStateEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateParameter;
use Mifrial\Roleplay\Rule\Dto\Spec\StateSpec;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;

/**
 * Рантайм сопутствующих действий: объявление, кредит ОД, завершение и снятие.
 *
 * Механика читает только спеку карточки и карту прогресса боя, кодов правил не знает.
 */
final class GameConcomitantActions
{
    private readonly GameConcomitant $rules;

    private readonly CharacterRaceAbilityCodes $raceAbilities;

    /**
     * Создаёт рантайм.
     *
     * @param GameStrikeRules $gameRules Срез ревизии игры.
     * @param GameStrikeSheets $sheets Снимки листов.
     * @param GameStrikeSheetWrites $sheetWrites Запись листов.
     * @param GameBattleRepository $battles Строки боя.
     *
     * @return void
     */
    public function __construct(
        private readonly GameStrikeRules $gameRules,
        private readonly GameStrikeSheets $sheets,
        private readonly GameStrikeSheetWrites $sheetWrites,
        private readonly GameBattleRepository $battles,
    ) {
        $this->rules = new GameConcomitant();
        $this->raceAbilities = new CharacterRaceAbilityCodes();
    }

    /**
     * Карточка объявлена сопутствующей.
     *
     * @param GameRecord $game Игра.
     * @param string $actionCode Карточка.
     *
     * @return bool true, если concomitant.
     */
    public function isConcomitant(GameRecord $game, string $actionCode): bool
    {
        $slice = $this->sliceOf($game, $game->getRulesRevision());
        $spec = $slice->findLive($actionCode)?->getSpec();

        return $spec instanceof AbilityActionSpec && $spec->getBase()->isConcomitant();
    }

    /**
     * Объявляет сопутствующее действие.
     *
     * @param GameRecord $game Игра.
     * @param GameBattleRecord $battle Бой.
     * @param string $kind Вид актора.
     * @param int $id Актор.
     * @param AbilityActionSpec $spec Спека действия.
     * @param string $actionCode Карточка.
     * @param array<string, mixed> $stateParameters Выбор кодов.
     *
     * @return array<string, mixed> Сводка объявления.
     *
     * @throws GameInvalidException Если объявление отвергнуто.
     */
    public function declare(
        GameRecord $game,
        GameBattleRecord $battle,
        string $kind,
        int $id,
        AbilityActionSpec $spec,
        string $actionCode,
        array $stateParameters,
    ): array {
        $key = $kind . ':' . $id;
        $current = $this->rules->riders($battle->getActionProgress(), $key);
        if (isset($current[$actionCode])) {
            throw new GameInvalidException('Game concomitant action is already declared');
        }

        $snapshot = $this->sheets->snapshot($game, $kind, $id);
        $slice = $this->sheets->ownerSlice($game, $snapshot);
        $parameters = $this->purchaseParameters($slice, $snapshot, $spec, $actionCode);
        $this->assertStateParameters($slice, $spec, $parameters, $stateParameters);
        $target = $this->rules->targetOf($spec);
        $turnCode = (new GameActionFloor())->turnResourceCode($slice);
        if ($turnCode === null || $target['resource_code'] !== $turnCode) {
            throw new GameInvalidException('Game concomitant action resource is invalid');
        }

        $rider = [
            'action_code' => $actionCode,
            'target' => $target,
            'progress' => 0,
            'parameters' => $parameters,
            'state_parameters' => $stateParameters,
            'round' => $battle->getRound(),
        ];
        $progress = $this->rules->declare($battle->getActionProgress(), $key, $rider);
        $this->battles->replaceActionProgress($battle->getId(), $progress);

        return $this->rules->summary($rider, $this->limitOf($slice, $snapshot['sheet']['sheet'] ?? [], $rider));
    }

    /**
     * Кредитует потраченные ОД и завершает достигнутые действия.
     *
     * @param GameRecord $game Игра.
     * @param GameBattleRecord $battle Бой.
     * @param string $kind Вид актора.
     * @param int $id Актор.
     * @param int $spent Потрачено ОД.
     * @param int $sheetVersion Версия листа после списания.
     *
     * @return array{sheetVersion: int, summaries: array<int, array<string, mixed>>, completed: array<int, string>} Итог.
     *
     * @throws GameInvalidException Если прогресс или лист битые.
     */
    public function credit(
        GameRecord $game,
        GameBattleRecord $battle,
        string $kind,
        int $id,
        int $spent,
        int $sheetVersion,
    ): array {
        $key = $kind . ':' . $id;
        $progress = $this->rules->credit($battle->getActionProgress(), $key, $spent);
        if ($progress === $battle->getActionProgress()) {
            return ['sheetVersion' => $sheetVersion, 'summaries' => [], 'completed' => []];
        }

        $snapshot = $this->sheets->snapshot($game, $kind, $id);
        $slice = $this->sheets->ownerSlice($game, $snapshot);
        $sheet = $snapshot['sheet']['sheet'] ?? [];
        $riders = $this->rules->riders($progress, $key);
        $limit = $this->limitOfAny($slice, $sheet, $riders);
        $completed = $this->rules->completed($riders, $limit);
        if ($completed !== []) {
            $operations = $this->operationsOf($slice, $riders, $completed);
            if ($operations !== []) {
                $sheetVersion = $this->sheetWrites->write($game, $kind, $id, $sheetVersion, $operations);
            }

            $progress = $this->rules->remove($progress, $key, $completed);
        }

        $this->battles->replaceActionProgress($battle->getId(), $progress);

        $summaries = [];
        foreach ($this->rules->riders($progress, $key) as $rider) {
            $summaries[] = $this->rules->summary($rider, $limit);
        }

        return ['sheetVersion' => $sheetVersion, 'summaries' => $summaries, 'completed' => $completed];
    }

    /**
     * Перепроверяет завершения по живому лимиту: конец хода.
     *
     * @param GameRecord $game Игра.
     * @param GameBattleRecord $battle Бой.
     *
     * @return array{progress: array<string, mixed>, versions: array<string, int>} Прогресс и версии листов.
     *
     * @throws GameInvalidException Если запись или лист битые.
     */
    public function recheck(GameRecord $game, GameBattleRecord $battle): array
    {
        $progress = $battle->getActionProgress();
        $versions = [];
        foreach ($progress as $key => $entry) {
            if (!is_array($entry) || !is_array($entry['riders'] ?? null)) {
                continue;
            }

            [$kind, $id] = $this->splitKey($key);
            $snapshot = $this->sheets->snapshot($game, $kind, $id);
            $slice = $this->sheets->ownerSlice($game, $snapshot);
            $sheet = $snapshot['sheet']['sheet'] ?? [];
            $riders = $this->rules->riders($progress, $key);
            $limit = $this->limitOfAny($slice, $sheet, $riders);
            $completed = $this->rules->completed($riders, $limit);
            if ($completed === []) {
                continue;
            }

            $operations = $this->operationsOf($slice, $riders, $completed);
            if ($operations !== []) {
                $versions[$key] = $this->sheetWrites->write(
                    $game,
                    $kind,
                    $id,
                    $snapshot['actualVersion'],
                    $operations,
                );
            }

            $progress = $this->rules->remove($progress, $key, $completed);
        }

        if ($progress !== $battle->getActionProgress()) {
            $this->battles->replaceActionProgress($battle->getId(), $progress);
        }

        return ['progress' => $progress, 'versions' => $versions];
    }

    /**
     * Снимает попутчиков актора.
     *
     * @param GameBattleRecord $battle Бой.
     * @param string $kind Вид.
     * @param int $id Актор.
     *
     * @return void
     */
    public function release(GameBattleRecord $battle, string $kind, int $id): void
    {
        $progress = $this->rules->clearActor($battle->getActionProgress(), $kind . ':' . $id);
        if ($progress !== $battle->getActionProgress()) {
            $this->battles->replaceActionProgress($battle->getId(), $progress);
        }
    }

    /**
     * Сводки попутчиков актора.
     *
     * @param GameRecord $game Игра.
     * @param GameBattleRecord $battle Бой.
     * @param string $kind Вид.
     * @param int $id Актор.
     *
     * @return array<int, array<string, mixed>> Сводки.
     *
     * @throws GameInvalidException Если лист битый.
     */
    public function summaries(GameRecord $game, GameBattleRecord $battle, string $kind, int $id): array
    {
        $key = $kind . ':' . $id;
        $riders = $this->rules->riders($battle->getActionProgress(), $key);
        if ($riders === []) {
            return [];
        }

        $snapshot = $this->sheets->snapshot($game, $kind, $id);
        $slice = $this->sheets->ownerSlice($game, $snapshot);
        $limit = $this->limitOfAny($slice, $snapshot['sheet']['sheet'] ?? [], $riders);
        $summaries = [];
        foreach ($riders as $rider) {
            $summaries[] = $this->rules->summary($rider, $limit);
        }

        return $summaries;
    }

    /**
     * Параметры покупки карточки: автоматическая ссылка вида и дефолты.
     *
     * @param \Mifrial\Roleplay\Character\Dto\CharacterRuleSlice $slice Срез.
     * @param array<string, mixed> $snapshot Снимок листа.
     * @param AbilityActionSpec $spec Спека.
     * @param string $actionCode Карточка.
     *
     * @return array<string, int> Значения.
     *
     * @throws GameInvalidException Если параметр не скаляр.
     */
    private function purchaseParameters(
        CharacterRuleSlice $slice,
        array $snapshot,
        AbilityActionSpec $spec,
        string $actionCode,
    ): array {
        $choices = is_array($snapshot['sheet']['choices'] ?? null) ? $snapshot['sheet']['choices'] : [];
        $raceCode = is_string($choices['raceCode'] ?? null) ? $choices['raceCode'] : null;
        $values = $this->raceAbilities->getParameters($slice, $raceCode, $actionCode);
        foreach ($spec->getBase()->getParameters() as $parameter) {
            if (isset($values[$parameter->getCode()])) {
                continue;
            }

            $default = $parameter->getDefault();
            if (is_int($default)) {
                $values[$parameter->getCode()] = $default;
            }
        }

        return $values;
    }

    /**
     * Проверяет выбор кодов по каталогу, max_choices и потолку.
     *
     * @param \Mifrial\Roleplay\Character\Dto\CharacterRuleSlice $slice Срез.
     * @param AbilityActionSpec $spec Спека.
     * @param array<string, int> $parameters Разрешённые параметры карточки.
     * @param array<string, mixed> $stateParameters Выбор.
     *
     * @return void
     *
     * @throws GameInvalidException Если состояние, параметр или код чужие.
     */
    private function assertStateParameters(
        CharacterRuleSlice $slice,
        AbilityActionSpec $spec,
        array $parameters,
        array $stateParameters,
    ): void {
        $declared = [];
        foreach ($spec->getBase()->getActionEffects() as $effect) {
            if (!$effect instanceof ApplyStateEffect) {
                continue;
            }

            $stateCode = $effect->getStateCode();
            foreach ($effect->getChoices() as $parameterCode => $capCode) {
                $declared[$stateCode][$parameterCode] = $capCode;
            }
        }

        foreach ($stateParameters as $stateCode => $parametersDeclared) {
            if (!is_array($parametersDeclared) || !isset($declared[$stateCode])) {
                throw new GameInvalidException('Game concomitant state parameters are invalid');
            }

            foreach ($parametersDeclared as $parameterCode => $codes) {
                if (
                    !isset($declared[$stateCode][$parameterCode])
                    || !is_array($codes)
                    || !array_is_list($codes)
                ) {
                    throw new GameInvalidException('Game concomitant state parameters are invalid');
                }

                $capCode = $declared[$stateCode][$parameterCode];
                $cap = is_int($parameters[$capCode] ?? null) ? $parameters[$capCode] : null;
                $this->assertCodes($slice, $stateCode, $parameterCode, $codes, $cap);
            }
        }

        foreach ($declared as $stateCode => $parametersDeclared) {
            foreach ($parametersDeclared as $parameterCode => $capCode) {
                if (!isset($stateParameters[$stateCode][$parameterCode])) {
                    throw new GameInvalidException('Game concomitant choice is required');
                }
            }
        }
    }

    /**
     * Проверяет один список кодов.
     *
     * @param \Mifrial\Roleplay\Character\Dto\CharacterRuleSlice $slice Срез.
     * @param string $stateCode Состояние.
     * @param string $parameterCode Параметр.
     * @param array<int, mixed> $codes Коды.
     * @param int|null $cap Потолок выбора или null.
     *
     * @return void
     *
     * @throws GameInvalidException Если список чужой.
     */
    private function assertCodes(
        CharacterRuleSlice $slice,
        string $stateCode,
        string $parameterCode,
        array $codes,
        ?int $cap,
    ): void {
        $state = $slice->findLive($stateCode)?->getSpec();
        if (!$state instanceof StateSpec) {
            throw new GameInvalidException('Game concomitant state is invalid');
        }

        $parameter = $this->parameterOf($state, $parameterCode);
        if ($parameter === null || $parameter->getType() !== 'code') {
            throw new GameInvalidException('Game concomitant state parameter is invalid');
        }

        $max = min($parameter->getMaxChoices() ?? count($codes), $cap ?? count($codes));
        if ($codes === [] || count($codes) > $max) {
            throw new GameInvalidException('Game concomitant choice count is invalid');
        }

        $catalog = $state->getEffectsByCode();
        $seen = [];
        foreach ($codes as $code) {
            if (!is_string($code) || !isset($catalog[$code]) || isset($seen[$code])) {
                throw new GameInvalidException('Game concomitant choice is invalid');
            }

            $seen[$code] = true;
        }
    }

    /**
     * Живой лимит ресурса попутчика.
     *
     * @param \Mifrial\Roleplay\Character\Dto\CharacterRuleSlice $slice Срез.
     * @param array<string, mixed> $sheet Лист.
     * @param array<string, mixed> $rider Попутчик.
     *
     * @return int Лимит.
     */
    private function limitOf(
        CharacterRuleSlice $slice,
        array $sheet,
        array $rider,
    ): int {
        $target = is_array($rider['target'] ?? null) ? $rider['target'] : [];
        if (($target['kind'] ?? null) !== 'turn') {
            return 0;
        }

        $code = is_string($target['resource_code'] ?? null) ? $target['resource_code'] : '';

        return (new GameResourceLimit())->of($slice, $sheet, $code);
    }

    /**
     * Лимит для набора попутчиков: достаточно одного ходового.
     *
     * @param \Mifrial\Roleplay\Character\Dto\CharacterRuleSlice $slice Срез.
     * @param array<string, mixed> $sheet Лист.
     * @param array<string, array<string, mixed>> $riders Попутчики.
     *
     * @return int Лимит.
     */
    private function limitOfAny(
        CharacterRuleSlice $slice,
        array $sheet,
        array $riders,
    ): int {
        foreach ($riders as $rider) {
            $target = is_array($rider['target'] ?? null) ? $rider['target'] : [];
            if (($target['kind'] ?? null) === 'turn') {
                return $this->limitOf($slice, $sheet, $rider);
            }
        }

        return 0;
    }

    /**
     * Операции листа для завершённых действий.
     *
     * @param \Mifrial\Roleplay\Character\Dto\CharacterRuleSlice $slice Срез.
     * @param array<string, array<string, mixed>> $riders Попутчики.
     * @param array<int, string> $codes Завершённые коды.
     *
     * @return list<array<string, mixed>> Операции.
     *
     * @throws GameInvalidException Если состояние битое.
     */
    private function operationsOf(
        CharacterRuleSlice $slice,
        array $riders,
        array $codes,
    ): array {
        $operations = [];
        foreach ($codes as $code) {
            $rider = $riders[$code] ?? null;
            $spec = $slice->findLive($code)?->getSpec();
            if (!is_array($rider) || !$spec instanceof AbilityActionSpec) {
                throw new GameInvalidException('Game concomitant action is invalid');
            }

            foreach ($spec->getBase()->getActionEffects() as $effect) {
                if (!$effect instanceof ApplyStateEffect) {
                    continue;
                }

                $operations[] = $this->putState($slice, $effect, $rider);
            }
        }

        return $operations;
    }

    /**
     * Операция putState с параметрами состояния.
     *
     * @param \Mifrial\Roleplay\Character\Dto\CharacterRuleSlice $slice Срез.
     * @param ApplyStateEffect $effect Эффект.
     * @param array<string, mixed> $rider Попутчик.
     *
     * @return array<string, mixed> Операция.
     *
     * @throws GameInvalidException Если состояние или параметр битые.
     */
    private function putState(
        CharacterRuleSlice $slice,
        ApplyStateEffect $effect,
        array $rider,
    ): array {
        $code = $effect->getStateCode();
        $state = $slice->findLive($code)?->getSpec();
        if (!$state instanceof StateSpec) {
            throw new GameInvalidException('Game concomitant state is invalid');
        }

        $operation = ['kind' => 'putState', 'stateRuleCode' => $code];
        $amount = $effect->getAmount();
        if ($amount instanceof DimensionalNumber) {
            $operation['value'] = ['base' => $amount->getBase(), 'size' => $amount->getSize()];
        } elseif (is_int($amount)) {
            $operation['value'] = $amount;
        }

        $parameters = $this->stateParametersOf($effect, $rider);
        if ($parameters !== []) {
            $operation['parameters'] = $parameters;
        }

        return $operation;
    }

    /**
     * Параметры состояния: статические, из способности и выбранные коды.
     *
     * @param ApplyStateEffect $effect Эффект.
     * @param array<string, mixed> $rider Попутчик.
     *
     * @return array<string, mixed> Параметры.
     */
    private function stateParametersOf(ApplyStateEffect $effect, array $rider): array
    {
        $parameters = $effect->getParameters();
        $values = is_array($rider['parameters'] ?? null) ? $rider['parameters'] : [];
        foreach ($effect->getParameterMap() as $parameterCode => $sourceCode) {
            if (is_int($values[$sourceCode] ?? null)) {
                $parameters[$parameterCode] = $values[$sourceCode];
            }
        }

        $chosen = is_array($rider['state_parameters'] ?? null) ? $rider['state_parameters'] : [];
        $byState = is_array($chosen[$effect->getStateCode()] ?? null) ? $chosen[$effect->getStateCode()] : [];
        foreach ($effect->getChoices() as $parameterCode => $capCode) {
            if (is_array($byState[$parameterCode] ?? null)) {
                $parameters[$parameterCode] = $byState[$parameterCode];
            }
        }

        return $parameters;
    }

    /**
     * Параметр состояния по коду.
     *
     * @param StateSpec $state Спека.
     * @param string $code Код.
     *
     * @return StateParameter|null Параметр или null.
     */
    private function parameterOf(StateSpec $state, string $code): ?StateParameter
    {
        foreach ($state->getParameters() as $parameter) {
            if ($parameter->getCode() === $code) {
                return $parameter;
            }
        }

        return null;
    }

    /**
     * Срез ревизии.
     *
     * @param GameRecord $game Игра.
     * @param int $revision Ревизия.
     *
     * @return \Mifrial\Roleplay\Character\Dto\CharacterRuleSlice Срез.
     *
     * @throws GameInvalidException Если ревизии нет.
     */
    private function sliceOf(GameRecord $game, int $revision): CharacterRuleSlice
    {
        return $this->gameRules->data->ruleSlice($game->getSpaceId(), $revision);
    }

    /**
     * Ключ актора.
     *
     * @param string $key Ключ.
     *
     * @return array{0: string, 1: int} Вид и id.
     *
     * @throws GameInvalidException Если ключ битый.
     */
    private function splitKey(string $key): array
    {
        $parts = explode(':', $key, 2);
        if (count($parts) !== 2 || !ctype_digit($parts[1])) {
            throw new GameInvalidException('Game concomitant actor is invalid');
        }

        return [$parts[0], (int) $parts[1]];
    }
}
