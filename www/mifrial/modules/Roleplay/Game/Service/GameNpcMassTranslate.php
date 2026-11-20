<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\GameNpcMassTranslateResult;
use Mifrial\Roleplay\Game\Dto\GameNpcRecord;
use Mifrial\Roleplay\Game\Dto\GameNpcTranslateOutcome;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Exception\GameEconomyConflictException;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;

/**
 * Массовый перевод NPC одной игры батчами без сохранения прогресса.
 */
final class GameNpcMassTranslate
{
    /**
     * Создаёт сценарий батча.
     *
     * @param GameNpcs $npcs Игра и guard completed.
     * @param GameNpcTranslate $translator Ремап и сборка листа.
     * @param GameNpcRepository $npcRepository Строки NPC.
     * @param GameNpcDocument $documents Документ NPC.
     *
     * @return void
     */
    public function __construct(
        private readonly GameNpcs $npcs,
        private readonly GameNpcTranslate $translator,
        private readonly GameNpcRepository $npcRepository,
        private readonly GameNpcDocument $documents,
    ) {
    }

    /**
     * Переводит одну страницу NPC после курсора.
     *
     * @param int $gameId Игра.
     * @param int $cursor Идентификатор последней просмотренной строки.
     * @param int $limit Размер страницы.
     *
     * @return GameNpcMassTranslateResult Итог батча.
     *
     * @throws GameInvalidException Если игра completed.
     * @throws GameNotFoundException Если игры нет.
     */
    public function translateBatch(int $gameId, int $cursor, int $limit): GameNpcMassTranslateResult
    {
        $game = $this->npcs->openGame($gameId);
        $records = $this->npcRepository->getListAfter($gameId, $cursor, $limit);
        $counts = ['translated' => 0, 'unchanged' => 0, 'changed' => 0];
        $skipped = [];
        foreach ($records as $record) {
            $outcome = $this->outcome($record, $game);
            $counts[$outcome->getStatus()]++;
            if ($outcome->isChanged()) {
                $skipped[] = $outcome->toJson($record);
            }
        }

        $last = $records === [] ? null : $records[array_key_last($records)];

        return new GameNpcMassTranslateResult(
            $counts['translated'],
            $counts['unchanged'],
            $counts['changed'],
            $this->npcRepository->countByGame($gameId),
            $last?->getId() ?? $cursor,
            count($records) < $limit,
            $skipped,
        );
    }

    /**
     * Переводит строку, только если пересборка ничего не изменила.
     *
     * Публичный метод — test seam для CAS: тест передаёт устаревшую строку.
     *
     * @param GameNpcRecord $record Строка.
     * @param GameRecord $game Игра.
     *
     * @return 'translated'|'unchanged'|'changed' Исход строки.
     *
     * @throws GameInvalidException Если ревизии в движке нет или поле битое.
     * @throws GameNotFoundException Если игры или строки нет.
     */
    public function translateIfUnchanged(GameNpcRecord $record, GameRecord $game): string
    {
        return $this->outcome($record, $game)->getStatus();
    }

    /**
     * Исход строки вместе с причиной, если её не удалось перевести.
     *
     * @param GameNpcRecord $record Строка.
     * @param GameRecord $game Игра.
     *
     * @return GameNpcTranslateOutcome Исход.
     *
     * @throws GameInvalidException Если ревизии в движке нет или поле битое.
     * @throws GameNotFoundException Если игры или строки нет.
     */
    private function outcome(GameNpcRecord $record, GameRecord $game): GameNpcTranslateOutcome
    {
        $version = $record->getVersion();
        if (!$this->hasFullDocument($version)) {
            return new GameNpcTranslateOutcome(GameNpcTranslateOutcome::UNCHANGED);
        }

        if (($version['spaceCode'] ?? null) !== $game->getSpaceCode()) {
            return $this->changed(GameNpcTranslateOutcome::FOREIGN_SPACE);
        }

        $sourceRevision = $version['rulesRevision'];
        if ($sourceRevision === $game->getRulesRevision()) {
            return new GameNpcTranslateOutcome(GameNpcTranslateOutcome::UNCHANGED);
        }

        return $this->rebuildAndSave($record, $game, $sourceRevision);
    }

    /**
     * Строка с причиной «были изменения».
     *
     * @param string $reason Код причины.
     * @param array<int, string> $details Пояснение.
     *
     * @return GameNpcTranslateOutcome Исход.
     */
    private function changed(string $reason, array $details = []): GameNpcTranslateOutcome
    {
        return new GameNpcTranslateOutcome(GameNpcTranslateOutcome::CHANGED, $reason, $details);
    }

    /**
     * Лист с choices, sheet и целой ревизией пригоден к ремапу.
     *
     * @param array<string, mixed> $version Лист строки.
     *
     * @return bool true, если форма полная.
     */
    private function hasFullDocument(array $version): bool
    {
        foreach (['choices', 'sheet'] as $key) {
            $value = $version[$key] ?? null;
            if (!is_array($value) || $value === [] || array_is_list($value)) {
                return false;
            }
        }

        return is_int($version['rulesRevision'] ?? null);
    }

    /**
     * Пересобирает лист и записывает его, если он совпадает с сохранённым.
     *
     * @param GameNpcRecord $record Строка.
     * @param GameRecord $game Игра.
     * @param int $sourceRevision Ревизия листа.
     *
     * @return GameNpcTranslateOutcome Исход строки.
     *
     * @throws GameInvalidException Если ревизии нет или поле битое.
     * @throws GameNotFoundException Если строки нет.
     */
    private function rebuildAndSave(
        GameNpcRecord $record,
        GameRecord $game,
        int $sourceRevision,
    ): GameNpcTranslateOutcome {
        try {
            $report = $this->translator->remapForRevision($record, $game, $sourceRevision);
        } catch (GameInvalidException) {
            return $this->changed(GameNpcTranslateOutcome::INVALID_SHEET);
        }

        if (($report['kind'] ?? null) !== 'ok' || ($report['problems'] ?? []) !== []) {
            $details = GameNpcTranslationDiagnostics::problemMessages($report['problems'] ?? []);

            return $this->changed(GameNpcTranslateOutcome::REPORT_PROBLEMS, $details);
        }

        $next = $this->documents->version($game, $report);
        if (!$this->sameContent($record, $next)) {
            $details = $this->translator->explainChanges(
                $this->projection($record->getVersion()),
                $this->projection($next),
                $game,
            );

            return $this->changed(GameNpcTranslateOutcome::CONTENT_CHANGED, $details);
        }

        return $this->saveIfUnchanged($record, $game, $report, $next);
    }

    /**
     * Каноническое сравнение choices и sheet без полей мира и ревизии.
     *
     * @param GameNpcRecord $record Строка.
     * @param array<string, mixed> $next Пересобранный лист.
     *
     * @return bool true, если содержимое совпадает.
     */
    private function sameContent(GameNpcRecord $record, array $next): bool
    {
        return $this->documents->sameDocument($this->projection($record->getVersion()), $this->projection($next));
    }

    /**
     * Сравниваемые поля листа.
     *
     * @param array<string, mixed> $version Лист.
     *
     * @return array<string, mixed> Choices и sheet.
     */
    private function projection(array $version): array
    {
        return [
            'choices' => $version['choices'] ?? [],
            'sheet' => $version['sheet'] ?? [],
        ];
    }

    /**
     * Пишет лист с CAS и гасит конфликт перечиткой.
     *
     * @param GameNpcRecord $record Строка.
     * @param GameRecord $game Игра.
     * @param array<string, mixed> $report Отчёт сборки.
     * @param array<string, mixed> $next Пересобранный лист.
     *
     * @return GameNpcTranslateOutcome Исход строки.
     *
     * @throws GameInvalidException Если поле битое.
     * @throws GameNotFoundException Если строки нет.
     */
    private function saveIfUnchanged(
        GameNpcRecord $record,
        GameRecord $game,
        array $report,
        array $next,
    ): GameNpcTranslateOutcome {
        try {
            $this->npcRepository->save($record, $report['name'], $next, $record->getVisibility());
        } catch (GameEconomyConflictException) {
            return $this->outcomeAfterConflict($record, $game);
        }

        return new GameNpcTranslateOutcome(GameNpcTranslateOutcome::TRANSLATED);
    }

    /**
     * Конкурент доехал до целевой ревизии — translated, иначе changed.
     *
     * @param GameNpcRecord $record Устаревшая строка.
     * @param GameRecord $game Игра.
     *
     * @return GameNpcTranslateOutcome Исход строки.
     *
     * @throws GameNotFoundException Если строки нет.
     */
    private function outcomeAfterConflict(GameNpcRecord $record, GameRecord $game): GameNpcTranslateOutcome
    {
        try {
            $fresh = $this->npcRepository->getById($record->getId());
        } catch (GameNotFoundException) {
            return $this->changed(GameNpcTranslateOutcome::CONFLICT);
        }

        $version = $fresh->getVersion();
        if (($version['rulesRevision'] ?? null) !== $game->getRulesRevision()) {
            return $this->changed(GameNpcTranslateOutcome::CONFLICT);
        }

        return ($version['spaceCode'] ?? null) === $game->getSpaceCode()
            ? new GameNpcTranslateOutcome(GameNpcTranslateOutcome::TRANSLATED)
            : $this->changed(GameNpcTranslateOutcome::FOREIGN_SPACE);
    }
}
