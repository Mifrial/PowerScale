<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryPackVariationRecord;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryCreatures;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryPacks;
use Mifrial\Roleplay\Game\Dto\BestiaryPackCompatibilityCreatureView;
use Mifrial\Roleplay\Game\Dto\BestiaryPackCompatibilityRuleView;
use Mifrial\Roleplay\Game\Dto\BestiaryPackCompatibilityView;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Interface\Service\IGames;

/**
 * Отчёт совместимости вариации бестиария с ревизией игры, без записи в БД.
 */
final class GameBestiaryPackCompatibility
{
    private const ITEM_LIMIT = 50;

    /**
     * Создаёт сценарий отчёта.
     *
     * @param IGames $games Игры.
     * @param GameBestiaryScope $scope Права ведущего.
     * @param IBestiaryPacks $packs Порт паков.
     * @param IBestiaryCreatures $creatures Порт существ.
     * @param GameNpcTranslate $translator Переводчик листа.
     * @param GameBestiaryRuleCompatibility $rules Сравнение правил.
     *
     * @return void
     */
    public function __construct(
        private readonly IGames $games,
        private readonly GameBestiaryScope $scope,
        private readonly IBestiaryPacks $packs,
        private readonly IBestiaryCreatures $creatures,
        private readonly GameNpcTranslate $translator,
        private readonly GameBestiaryRuleCompatibility $rules,
    ) {
    }

    /**
     * Собирает отчёт для вариации и игры.
     *
     * @param int $gameId Игра.
     * @param int $variationId Вариация.
     * @param RequestActor $actor Актор.
     * @param array<int, int> $creatureIds Отбор существ или пусто для всех.
     *
     * @return BestiaryPackCompatibilityView Отчёт.
     *
     * @throws GameNotFoundException Если игра, вариация или доступ недоступны.
     */
    public function check(
        int $gameId,
        int $variationId,
        RequestActor $actor,
        array $creatureIds,
    ): BestiaryPackCompatibilityView {
        if (!$this->scope->isGameEditor($gameId, $actor->getUserId())) {
            throw new GameNotFoundException();
        }

        $game = $this->games->get($gameId);
        $variation = $this->packs->getVariationForActor($variationId, $actor->getUserId());
        if ($variation === null) {
            throw new GameNotFoundException('Bestiary variation was not found');
        }

        $ids = $this->selectIds($variationId, $creatureIds);
        $rules = $this->ruleReport($game, $variation);
        $items = $this->creatureReport($game, $variation, $actor, $ids);

        return new BestiaryPackCompatibilityView(
            $game->getSpaceId(),
            $game->getSpaceCode(),
            $game->getRulesRevision(),
            $variation->getSpaceId(),
            $variation->getSpaceCode(),
            $variation->getRevision(),
            (int) $rules['matchPercent'],
            (int) $rules['sourceCount'],
            (int) $rules['targetCount'],
            (int) $rules['commonCount'],
            $rules['changedCodes'],
            $rules['addedCodes'],
            $rules['removedCodes'],
            $this->ruleViews($rules['ruleItems']),
            (int) $items['total'],
            (int) $items['unchanged'],
            (int) $items['changed'],
            (int) $items['conflicted'],
            $items['items'],
            (bool) $items['truncated'],
        );
    }

    /**
     * Отбирает id существ вариации.
     *
     * @param int $variationId Вариация.
     * @param array<int, int> $creatureIds Запрошенный отбор.
     *
     * @return array<int, int> Id в порядке вариации.
     */
    private function selectIds(int $variationId, array $creatureIds): array
    {
        $ids = $this->packs->creatureIdsForVariation($variationId);
        if ($creatureIds === []) {
            return $ids;
        }

        return array_values(array_filter($ids, static fn (int $id): bool => in_array($id, $creatureIds, true)));
    }

    /**
     * Сравнивает правила, кроме тривиального случая совпадающих меток.
     *
     * @param GameRecord $game Игра.
     * @param BestiaryPackVariationRecord $variation Вариация.
     *
     * @return array<string, mixed> Сводка по правилам.
     */
    private function ruleReport(GameRecord $game, BestiaryPackVariationRecord $variation): array
    {
        if (
            $variation->getSpaceId() === $game->getSpaceId()
            && $variation->getRevision() === $game->getRulesRevision()
        ) {
            return [
                'matchPercent' => 100,
                'sourceCount' => 0,
                'targetCount' => 0,
                'commonCount' => 0,
                'changedCodes' => [],
                'addedCodes' => [],
                'removedCodes' => [],
                'ruleItems' => [],
            ];
        }

        $pair = $this->rules->loadPair(
            $variation->getSpaceId(),
            $variation->getRevision(),
            $game->getSpaceId(),
            $game->getRulesRevision(),
        );

        return $this->rules->compare($pair['source'], $pair['target']);
    }

    /**
     * Считает статусы существ и режет список для ответа.
     *
     * @param GameRecord $game Игра.
     * @param BestiaryPackVariationRecord $variation Вариация.
     * @param RequestActor $actor Актор.
     * @param array<int, int> $ids Id существ.
     *
     * @return array<string, mixed> Счётчики и строки.
     */
    private function creatureReport(
        GameRecord $game,
        BestiaryPackVariationRecord $variation,
        RequestActor $actor,
        array $ids,
    ): array {
        $items = [];
        $unchanged = 0;
        $changed = 0;
        $conflicted = 0;
        foreach ($ids as $creatureId) {
            $item = $this->creatureItem($game, $variation, (int) $creatureId, $actor->getUserId());
            if ($item->status === 'changed') {
                $changed++;
            } elseif ($item->status === 'conflicted') {
                $conflicted++;
            } else {
                $unchanged++;
            }

            if (count($items) < self::ITEM_LIMIT) {
                $items[] = $item;
            }
        }

        return [
            'total' => count($ids),
            'unchanged' => $unchanged,
            'changed' => $changed,
            'conflicted' => $conflicted,
            'items' => $items,
            'truncated' => count($ids) > self::ITEM_LIMIT,
        ];
    }

    /**
     * Оценивает одно существо вариации.
     *
     * @param GameRecord $game Игра.
     * @param BestiaryPackVariationRecord $variation Вариация.
     * @param int $creatureId Существо.
     * @param int $userId Актор.
     *
     * @return BestiaryPackCompatibilityCreatureView Строка отчёта.
     */
    private function creatureItem(
        GameRecord $game,
        BestiaryPackVariationRecord $variation,
        int $creatureId,
        int $userId,
    ): BestiaryPackCompatibilityCreatureView {
        try {
            $creature = $this->creatures->getForActor($creatureId, $userId, $game->getId());
        } catch (ActionException $exception) {
            return new BestiaryPackCompatibilityCreatureView(
                $creatureId,
                '',
                'conflicted',
                [],
                [$exception->getMessage()],
            );
        }

        $version = $creature->getVersion();
        $assessment = $this->assess($game, $version);
        $warning = $this->warning($version['spaceId'] ?? null, $version['rulesRevision'] ?? null, $variation);

        return new BestiaryPackCompatibilityCreatureView(
            $creatureId,
            $creature->getName(),
            $assessment['status'],
            $assessment['changes'],
            $assessment['problems'],
            $warning,
        );
    }

    /**
     * Сравнивает версию существа с ревизией игры.
     *
     * @param GameRecord $game Игра.
     * @param array<string, mixed> $version Версия существа.
     *
     * @return array<string, mixed> Статус, отличия и проблемы.
     */
    private function assess(GameRecord $game, array $version): array
    {
        $choices = $version['choices'] ?? null;
        $spaceId = $version['spaceId'] ?? null;
        $revision = $version['rulesRevision'] ?? null;
        if (!is_array($choices) || !is_int($spaceId) || !is_int($revision)) {
            return ['status' => 'conflicted', 'changes' => [], 'problems' => ['Creature version is invalid']];
        }

        if ($spaceId === $game->getSpaceId() && $revision === $game->getRulesRevision()) {
            return ['status' => 'unchanged', 'changes' => [], 'problems' => []];
        }

        try {
            $report = $this->translator->remapCreature($choices, $game, $spaceId, $revision);
        } catch (ActionException $exception) {
            $report = [
                'kind' => 'conflicts',
                'problems' => [['message' => $exception->getMessage()]],
                'choices' => $choices,
                'sheet' => $version['sheet'] ?? [],
            ];
        }

        $changes = $this->translator->explainChanges(
            ['choices' => $choices, 'sheet' => $version['sheet'] ?? []],
            ['choices' => $report['choices'] ?? [], 'sheet' => $report['sheet'] ?? []],
            $game,
        );
        $problems = GameNpcTranslationDiagnostics::problemMessages($report['problems'] ?? []);
        $status = ($report['kind'] ?? null) !== 'ok' ? 'conflicted' : ($changes === [] ? 'unchanged' : 'changed');

        return ['status' => $status, 'changes' => $changes, 'problems' => $problems];
    }

    /**
     * Предупреждение о расхождении меток существа и вариации.
     *
     * @param mixed $spaceId Мир существа.
     * @param mixed $revision Ревизия существа.
     * @param BestiaryPackVariationRecord $variation Вариация.
     *
     * @return string|null Предупреждение или null.
     */
    private function warning(mixed $spaceId, mixed $revision, BestiaryPackVariationRecord $variation): ?string
    {
        if ($spaceId === $variation->getSpaceId() && $revision === $variation->getRevision()) {
            return null;
        }

        return 'Метки существа отличаются от меток вариации';
    }

    /**
     * Преобразует строки правил в DTO.
     *
     * @param array<int, array<string, string>> $items Строки сравнения.
     *
     * @return array<int, BestiaryPackCompatibilityRuleView> DTO.
     */
    private function ruleViews(array $items): array
    {
        $views = [];
        foreach ($items as $item) {
            $views[] = new BestiaryPackCompatibilityRuleView(
                (string) $item['code'],
                (string) $item['name'],
                (string) $item['status'],
                (string) $item['sourceName'],
                (string) $item['targetName'],
            );
        }

        return $views;
    }
}
