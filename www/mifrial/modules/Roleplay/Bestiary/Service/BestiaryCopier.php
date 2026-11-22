<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryConflict;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryCreatureNew;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryCreatureRecord;
use Mifrial\Roleplay\Bestiary\Dto\CopyResult;
use Mifrial\Roleplay\Bestiary\Enum\BestiaryScope;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryCreatures;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryGameScope;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheetEngines;

/**
 * Перенос существа между областью, миром и ревизией с авто-remap'ом choices.
 */
final class BestiaryCopier
{
    /**
     * Собирает сценарий переноса.
     *
     * @param IBestiaryCreatures $creatures Хранение существ.
     * @param BestiaryAccess $access Проверка прав.
     * @param ICharacterSheetEngines $sheetEngines Ремап и сборка листа.
     * @param ICharacterRuleSlices $ruleSlices Срезы правил.
     * @param IBestiaryGameScope $gameScope Игровая область.
     *
     * @return void
     */
    public function __construct(
        private readonly IBestiaryCreatures $creatures,
        private readonly BestiaryAccess $access,
        private readonly ICharacterSheetEngines $sheetEngines,
        private readonly ICharacterRuleSlices $ruleSlices,
        private readonly IBestiaryGameScope $gameScope,
    ) {
    }

    /**
     * Переносит существо в целевую область, не меняя исходник и экземпляры.
     *
     * @param int $creatureId Исходное существо.
     * @param string $targetScope Цель: personal, shared или game.
     * @param RequestActor $actor Актор.
     * @param int|null $gameId Игра для game-области.
     * @param int|null $targetSpaceId Мир для personal/shared.
     * @param int|null $targetRevision Ревизия для personal/shared.
     * @param array<string, mixed>|null $choices Исправленные после конфликта choices.
     *
     * @return CopyResult Копия или conflicts.
     *
     * @throws BestiaryInvalidException Если метки, ревизия или исходник биты.
     */
    public function copyTo(
        int $creatureId,
        string $targetScope,
        RequestActor $actor,
        ?int $gameId = null,
        ?int $targetSpaceId = null,
        ?int $targetRevision = null,
        ?array $choices = null,
    ): CopyResult {
        $scope = BestiaryScope::fromInput($targetScope);
        $source = $this->creatures->getForActor($creatureId, $actor->getUserId());
        $this->access->assertCanCreate($scope, $actor, $gameId);
        $target = $this->targetRules($scope, $gameId, $targetSpaceId, $targetRevision);
        $origin = $this->sourceInput($source, $choices);
        $report = $this->remapReport($origin['choices'], $target, $origin['spaceId'], $origin['revision']);
        $remapped = is_array($report['choices'] ?? null) ? $report['choices'] : $origin['choices'];
        if (($report['kind'] ?? null) !== 'ok') {
            return CopyResult::conflicted($remapped, $this->conflicts($report['problems'] ?? []));
        }

        return CopyResult::done($this->copy($source, $scope, $actor, $gameId, $target, $remapped), $remapped);
    }

    /**
     * Исходные метки и choices: явные choices имеют приоритет после правки конфликтов.
     *
     * @param BestiaryCreatureRecord $source Существо.
     * @param array<string, mixed>|null $choices Choices из входа.
     *
     * @return array{spaceId: int, revision: int, choices: array<string, mixed>} Вход remap'а.
     *
     * @throws BestiaryInvalidException Если метки или choices биты.
     */
    private function sourceInput(
        BestiaryCreatureRecord $source,
        ?array $choices,
    ): array {
        $version = $source->getVersion();
        $spaceId = $version['spaceId'] ?? null;
        $revision = $version['rulesRevision'] ?? null;
        if (!is_int($spaceId) || !is_int($revision)) {
            throw new BestiaryInvalidException('Source creature has no revision labels');
        }

        $choices ??= $version['choices'] ?? [];
        if (!is_array($choices)) {
            throw new BestiaryInvalidException('Creature choices are invalid');
        }

        return ['spaceId' => $spaceId, 'revision' => $revision, 'choices' => $choices];
    }

    /**
     * Пишет копию с lineage, не трогая исходник.
     *
     * @param BestiaryCreatureRecord $source Существо.
     * @param BestiaryScope $scope Цель.
     * @param RequestActor $actor Актор.
     * @param int|null $gameId Игра.
     * @param array{spaceId: int, spaceCode: string, revision: int} $target Метки цели.
     * @param array<string, mixed> $choices Перемапленные choices.
     *
     * @return BestiaryCreatureRecord Копия.
     *
     * @throws BestiaryInvalidException Если поля копии биты.
     */
    private function copy(
        BestiaryCreatureRecord $source,
        BestiaryScope $scope,
        RequestActor $actor,
        ?int $gameId,
        array $target,
        array $choices,
    ): BestiaryCreatureRecord {
        return $this->creatures->create(BestiaryCreatureNew::fromNormalized([
            'name' => $source->getName(),
            'scope' => $scope->value,
            'ownerId' => $scope === BestiaryScope::Personal ? $actor->getUserId() : null,
            'gameId' => $scope === BestiaryScope::Game ? $gameId : null,
            'baseRaceCode' => $source->getBaseRaceCode(),
            'sourceCreatureId' => $source->getId(),
            'choices' => $choices,
            'spaceId' => $target['spaceId'],
            'revision' => $target['revision'],
            'spaceCode' => $target['spaceCode'],
        ]));
    }

    /**
     * Метки целевой ревизии: игра даёт их сама, остальные области задаются входом.
     *
     * @param BestiaryScope $scope Цель.
     * @param int|null $gameId Игра.
     * @param int|null $spaceId Мир.
     * @param int|null $revision Ревизия.
     *
     * @return array{spaceId: int, spaceCode: string, revision: int} Метки.
     *
     * @throws BestiaryInvalidException Если меток нет или ревизии не существует.
     */
    private function targetRules(
        BestiaryScope $scope,
        ?int $gameId,
        ?int $spaceId,
        ?int $revision,
    ): array {
        return $scope === BestiaryScope::Game
            ? $this->gameRules($gameId)
            : $this->explicitRules($spaceId, $revision);
    }

    /**
     * Метки правил целевой игры.
     *
     * @param int|null $gameId Игра.
     *
     * @return array{spaceId: int, spaceCode: string, revision: int} Метки.
     *
     * @throws BestiaryInvalidException Если игры нет.
     */
    private function gameRules(?int $gameId): array
    {
        $rules = $gameId === null ? null : $this->gameScope->gameRules($gameId);
        if ($rules === null) {
            throw new BestiaryInvalidException('Game rules were not found');
        }

        return $rules;
    }

    /**
     * Метки явно заданных мира и ревизии.
     *
     * @param int|null $spaceId Мир.
     * @param int|null $revision Ревизия.
     *
     * @return array{spaceId: int, spaceCode: string, revision: int} Метки.
     *
     * @throws BestiaryInvalidException Если меток нет или ревизии не существует.
     */
    private function explicitRules(?int $spaceId, ?int $revision): array
    {
        if (!is_int($spaceId) || !is_int($revision)) {
            throw new BestiaryInvalidException('Target space and revision are required');
        }

        try {
            $slice = $this->ruleSlices->get($spaceId, $revision);
        } catch (ActionException $exception) {
            throw new BestiaryInvalidException('Target revision was not found', $exception);
        }

        return [
            'spaceId' => $spaceId,
            'spaceCode' => $slice->getSpaceCode(),
            'revision' => $revision,
        ];
    }

    /**
     * Ремапит choices с мира и ревизии исходника на метки цели.
     *
     * @param array<string, mixed> $choices Choices.
     * @param array{spaceId: int, spaceCode: string, revision: int} $target Метки цели.
     * @param int $sourceSpaceId Мир исходника.
     * @param int $sourceRevision Ревизия исходника.
     *
     * @return array<string, mixed> Отчёт сборки.
     *
     * @throws BestiaryInvalidException Если среза или choices нет.
     */
    private function remapReport(
        array $choices,
        array $target,
        int $sourceSpaceId,
        int $sourceRevision,
    ): array {
        try {
            return $this->sheetEngines->remap(
                $choices,
                $target['spaceId'],
                $sourceRevision,
                $target['revision'],
                null,
                $sourceSpaceId,
            );
        } catch (ActionException $exception) {
            throw new BestiaryInvalidException('Creature sheet was not remapped', $exception);
        }
    }

    /**
     * Разбирает проблемы отчёта в конфликты редактора.
     *
     * @param mixed $problems Строки problems.
     *
     * @return array<int, BestiaryConflict> Конфликты.
     *
     * @throws BestiaryInvalidException Если строка битая.
     */
    private function conflicts(mixed $problems): array
    {
        if (!is_array($problems)) {
            throw new BestiaryInvalidException('Creature remap problems are invalid');
        }

        $conflicts = [];
        foreach ($problems as $problem) {
            $conflicts[] = BestiaryConflict::fromNormalized($problem);
        }

        return $conflicts;
    }
}
