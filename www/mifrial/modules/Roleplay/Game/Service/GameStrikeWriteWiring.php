<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;
use Mifrial\Roleplay\Character\Service\Read\CharacterSectionMask;
use Mifrial\Roleplay\Character\Service\Sheet\CharacterRequirementFacts;
use Mifrial\Roleplay\Game\Repository\GameActionRepository;
use Mifrial\Roleplay\Game\Repository\GameActiveSpellRepository;
use Mifrial\Roleplay\Game\Repository\GameBattleRepository;
use Mifrial\Roleplay\Game\Repository\GameCharacterRepository;
use Mifrial\Roleplay\Game\Repository\GameMemberRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;
use Mifrial\Roleplay\Game\Repository\GameProcessRepository;
use Mifrial\Roleplay\Rule\Service\AbilityRequirementCheck;

/**
 * Сборка листов, процессов и записи открытого удара.
 */
final class GameStrikeWriteWiring
{
    private readonly GameStrikePorts $ports;

    private readonly GameStrikeCharacterPorts $characters;

    private readonly GameStrikeRuleWiring $rules;

    /**
     * Создаёт сборку сервисов записи.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return void
     */
    public function __construct(IServiceLocator $serviceLocator)
    {
        $this->ports = new GameStrikePorts($serviceLocator);
        $this->characters = new GameStrikeCharacterPorts($serviceLocator);
        $this->rules = new GameStrikeRuleWiring($serviceLocator);
    }

    /**
     * Рантайм сопутствующих действий.
     *
     * @param GameStrikeRules $rules Правила.
     *
     * @return GameConcomitantActions Рантайм.
     */
    public function concomitant(GameStrikeRules $rules): GameConcomitantActions
    {
        return new GameConcomitantActions(
            $rules,
            $this->sheets($rules),
            $this->writes(),
            new GameBattleRepository($this->ports->gateway()),
        );
    }

    /**
     * Запись листа.
     *
     * @return GameStrikeSheetWrites Запись.
     */
    public function writes(): GameStrikeSheetWrites
    {
        return new GameStrikeSheetWrites($this->ports->mutations(), $this->npcs());
    }

    /**
     * Снимки листов удара.
     *
     * @param GameStrikeRules $rules Правила.
     *
     * @return GameStrikeSheets Снимки.
     */
    public function sheets(GameStrikeRules $rules): GameStrikeSheets
    {
        $gateway = $this->ports->gateway();

        return new GameStrikeSheets(
            $rules,
            $this->npcs(),
            new GameCharacterRepository($gateway),
            new GameMemberRepository($gateway),
            $this->projection(),
            $rules->states,
            new GameActiveSpellRepository($gateway),
            new GameSpellEffect(),
        );
    }

    /**
     * Гейт принадлежности и требований карточки действия.
     *
     * @param GameStrikeRules $rules Правила.
     * @param GameActionBatch|null $batch Состояние пачки движения или null.
     *
     * @return GameCardAvailability Сервис.
     */
    public function availability(GameStrikeRules $rules, ?GameActionBatch $batch = null): GameCardAvailability
    {
        return new GameCardAvailability(
            $rules,
            $this->sheets($rules),
            $this->characters->characterSheets(),
            new CharacterRequirementFacts(),
            new AbilityRequirementCheck(),
            $batch,
        );
    }

    /**
     * Сессия процесса.
     *
     * @param GameStrikeRules $rules Правила.
     * @param GameActionBatch|null $batch Состояние пачки движения или null.
     *
     * @return GameProcessFlow Сценарий.
     */
    public function processes(GameStrikeRules $rules, ?GameActionBatch $batch = null): GameProcessFlow
    {
        return new GameProcessFlow(
            new GameProcessRepository($this->ports->gateway()),
            new GameProcessRules(),
            $rules,
            $this->availability($rules, $batch),
            new GamePendingActionCosts(),
            $this->cleanup(),
            $this->sheets($rules),
        );
    }

    /**
     * Снятие `close_state_codes` при закрытии процесса.
     *
     * @return GameProcessCleanup Снятие.
     */
    public function cleanup(): GameProcessCleanup
    {
        return new GameProcessCleanup(
            $this->characters->ruleSlices(),
            $this->characters->characters(),
            $this->ports->mutations(),
            $this->npcs(),
            new GameProcessRules(),
        );
    }

    /**
     * Открытие удара.
     *
     * @param GameStrikeRules $rules Правила.
     *
     * @return GameStrikeOpen Сервис открытия.
     */
    public function open(GameStrikeRules $rules): GameStrikeOpen
    {
        $gateway = $this->ports->gateway();
        $writes = $this->writes();

        return (new GameStrikeOpenFactory())->create(
            $rules,
            new GameBattleRepository($gateway),
            new GameActionRepository($gateway),
            new GameStrikeSpend($rules, $writes, $this->concomitant($rules)),
            $this->sheets($rules),
            $writes,
            $this->processes($rules),
        );
    }

    /**
     * Исполнение карточки действия.
     *
     * @param GameStrikeRules $rules Правила.
     * @param GameActionBatch|null $batch Состояние пачки движения или null.
     *
     * @return GameActionPerform Исполнение.
     */
    public function perform(GameStrikeRules $rules, ?GameActionBatch $batch = null): GameActionPerform
    {
        $ports = new GameActionPerformPorts(
            $rules,
            $this->npcs(),
            $this->writes(),
            new GameActionCards(),
            new GamePendingActionCosts(),
            $this->availability($rules, $batch),
            $this->rules->checks(),
            new GameActionHands($rules, new GameCharacterRepository($this->ports->gateway()), $this->npcs()),
        );

        return new GameActionPerform(
            $rules,
            $ports->cards,
            $ports->sheetWrites,
            new GameActionPerformSteps(
                $ports,
                new GameActionPerformDocument($ports),
                new GameActionPerformPrice($ports),
                $batch,
            ),
            $batch,
        );
    }

    /**
     * Строки NPC.
     *
     * @return GameNpcRepository Репозиторий.
     */
    private function npcs(): GameNpcRepository
    {
        return new GameNpcRepository($this->ports->gateway());
    }

    /**
     * Проекция листа конфликта.
     *
     * @return ConflictSheetProjection Проекция.
     */
    private function projection(): ConflictSheetProjection
    {
        return new ConflictSheetProjection(
            new CharacterSectionMask(),
            new GameCharacterProjectionMask(),
            new GameNpcVisibility(),
        );
    }
}
