<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Character\Exception\CharacterInvalidException;
use Mifrial\Roleplay\Character\Exception\CharacterNotFoundException;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheetEngines;
use Mifrial\Roleplay\Game\Dto\GameNpcRecord;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Exception\GameConflictException;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;

/**
 * Перевод листа NPC на ревизию игры: ремап, сборка и запись.
 */
final class GameNpcTranslate
{
    /**
     * Создаёт сценарий перевода.
     *
     * @param ICharacterSheetEngines $sheetEngines Сборка и ремап листа.
     * @param GameNpcDocument $documents Документ NPC.
     * @param GameNpcRepository $npcRepository Строки NPC.
     * @param ICharacterRuleSlices|null $ruleSlices Срез правил для имён в объяснениях.
     *
     * @return void
     */
    public function __construct(
        private readonly ICharacterSheetEngines $sheetEngines,
        private readonly GameNpcDocument $documents,
        private readonly GameNpcRepository $npcRepository,
        private readonly ?ICharacterRuleSlices $ruleSlices = null,
    ) {
    }

    /**
     * Объясняет отличия двух документов читаемым языком.
     *
     * @param array<string, mixed> $before Предыдущий документ.
     * @param array<string, mixed> $after Следующий документ.
     * @param GameRecord $game Игра с целевой ревизией.
     *
     * @return array<int, string> Строки объяснения.
     */
    public function explainChanges(array $before, array $after, GameRecord $game): array
    {
        $slice = $this->ruleSlices?->get($game->getSpaceId(), $game->getRulesRevision());
        $nameOf = static function (string $code) use ($slice): string {
            $rule = $slice?->findLive($code);

            return $rule?->getName() ?? $code;
        };

        return GameNpcTranslationDiagnostics::explain($before, $after, $nameOf);
    }

    /**
     * Переводит лист на ревизию игры.
     *
     * @param GameNpcRecord $record Строка.
     * @param GameRecord $game Игра.
     * @param int $expectedActualVersion CAS.
     * @param array<string, mixed>|null $choices Документ перевода.
     * @param string|null $name Имя перевода.
     * @param array<string, mixed>|null $sheet Сверка листа.
     *
     * @return array{record: GameNpcRecord|null, report: array<string, mixed>} Строка или conflicts.
     *
     * @throws GameConflictException Если CAS.
     * @throws GameInvalidException Если уже на ревизии, нет choices или нет ревизии.
     * @throws GameNotFoundException Если строки нет.
     */
    public function translate(
        GameNpcRecord $record,
        GameRecord $game,
        int $expectedActualVersion,
        ?array $choices = null,
        ?string $name = null,
        ?array $sheet = null,
    ): array {
        $this->assertVersion($record, $expectedActualVersion);
        $sourceRevision = $this->documents->storedRevision($record);
        if ($sourceRevision === $game->getRulesRevision()) {
            throw new GameInvalidException('NPC sheet is already on the game revision');
        }

        $report = $choices === null || $choices === []
            ? $this->remapForRevision($record, $game, $sourceRevision)
            : $this->translatedReport($choices, $game, $name, $sheet, $record);
        if ($report['kind'] !== 'ok') {
            return ['record' => null, 'report' => $report];
        }

        $saved = $this->npcRepository->save(
            $record,
            $report['name'],
            $this->documents->version($game, $report),
            $record->getVisibility(),
        );

        return ['record' => $saved, 'report' => $report];
    }

    /**
     * Серверный remap листа на ревизию игры.
     *
     * @param GameNpcRecord $record Строка.
     * @param GameRecord $game Игра.
     * @param int $sourceRevision Ревизия листа.
     *
     * @return array<string, mixed> Отчёт.
     *
     * @throws GameInvalidException Если ревизии нет или лист битый.
     */
    public function remapForRevision(GameNpcRecord $record, GameRecord $game, int $sourceRevision): array
    {
        $previousSheet = $this->documents->sheetOf($record);
        try {
            $report = $this->sheetEngines->remap(
                $this->documents->choicesOf($record),
                $game->getSpaceId(),
                $sourceRevision,
                $game->getRulesRevision(),
                $previousSheet,
            );
        } catch (CharacterNotFoundException $exception) {
            throw new GameInvalidException('NPC revision was not found', $exception);
        } catch (CharacterInvalidException $exception) {
            throw new GameInvalidException('NPC sheet is invalid', $exception);
        }

        if (is_array($report['sheet'] ?? null)) {
            $report['sheet'] = GameNpcSheetRefresh::mergeRuntime($report['sheet'], $previousSheet);
        }

        return $report;
    }

    /**
     * Ремапит choices существа с его мира и ревизии на ревизию игры.
     *
     * @param array<string, mixed> $choices Choices существа.
     * @param GameRecord $game Игра с целевой ревизией.
     * @param int $sourceSpaceId Мир существа.
     * @param int $sourceRevision Ревизия существа.
     *
     * @return array<string, mixed> Отчёт сборки.
     *
     * @throws GameInvalidException Если ревизии нет или choices биты.
     */
    public function remapCreature(
        array $choices,
        GameRecord $game,
        int $sourceSpaceId,
        int $sourceRevision,
    ): array {
        try {
            return $this->sheetEngines->remap(
                $choices,
                $game->getSpaceId(),
                $sourceRevision,
                $game->getRulesRevision(),
                null,
                $sourceSpaceId,
            );
        } catch (CharacterNotFoundException $exception) {
            throw new GameInvalidException('Creature revision was not found', $exception);
        } catch (CharacterInvalidException $exception) {
            throw new GameInvalidException('Creature sheet is invalid', $exception);
        }
    }

    /**
     * Безопасный предпросмотр перевода строки: отчёт и отличия без записи.
     *
     * @param GameNpcRecord $record Строка.
     * @param GameRecord $game Игра.
     *
     * @return array<string, mixed> kind, problems, changes и пара документов before/after для сравнения.
     *
     * @throws GameInvalidException Если ревизии нет или лист битый.
     */
    public function preview(GameNpcRecord $record, GameRecord $game): array
    {
        $projection = static fn (array $version): array => [
            'choices' => $version['choices'] ?? [],
            'sheet' => $version['sheet'] ?? [],
        ];
        $before = $projection($record->getVersion());
        $sourceRevision = $this->documents->storedRevision($record);

        if ($sourceRevision === $game->getRulesRevision()) {
            return ['kind' => 'unchanged', 'problems' => [], 'changes' => [], 'before' => $before, 'after' => $before];
        }

        $report = $this->remapForRevision($record, $game, $sourceRevision);
        $next = $this->documents->version($game, $report);
        $after = $projection($next);

        return [
            'kind' => $report['kind'] ?? 'ok',
            'problems' => $report['problems'] ?? [],
            'changes' => $this->explainChanges($before, $after, $game),
            'before' => $before,
            'after' => $after,
        ];
    }

    /**
     * Сборка. Ревизия по умолчанию — ревизия игры.
     *
     * @param array<string, mixed> $choices Документ.
     * @param GameRecord $game Игра.
     * @param array<string, mixed>|null $sheet Сверка.
     * @param int|null $revision Ревизия листа.
     * @param array<string, mixed>|null $previousSheet Server-owned previous sheet.
     *
     * @return array<string, mixed> Отчёт.
     *
     * @throws GameInvalidException Если ревизии нет.
     */
    public function build(
        array $choices,
        GameRecord $game,
        ?array $sheet,
        ?int $revision = null,
        ?array $previousSheet = null,
    ): array {
        try {
            $report = $this->sheetEngines->build(
                $choices,
                $game->getSpaceId(),
                $revision ?? $game->getRulesRevision(),
                $sheet,
                $previousSheet,
            );
        } catch (CharacterNotFoundException $exception) {
            throw new GameInvalidException('NPC revision was not found', $exception);
        } catch (CharacterInvalidException $exception) {
            throw new GameInvalidException('NPC sheet is invalid', $exception);
        }

        if (is_array($report['sheet'] ?? null)) {
            $report['sheet'] = GameNpcSheetRefresh::mergeRuntime($report['sheet'], $previousSheet);
        }

        return $report;
    }

    /**
     * CAS до сборки.
     *
     * @param GameNpcRecord $record Строка.
     * @param int $expectedActualVersion Ожидание.
     *
     * @return void
     *
     * @throws GameConflictException Если счётчик другой.
     */
    public function assertVersion(GameNpcRecord $record, int $expectedActualVersion): void
    {
        if ($record->getActualVersion() !== $expectedActualVersion) {
            throw new GameConflictException($record->getActualVersion(), 0);
        }
    }

    /**
     * Сборка присланного перевода на ревизии игры.
     *
     * @param array<string, mixed> $choices Документ.
     * @param GameRecord $game Игра.
     * @param string|null $name Имя.
     * @param array<string, mixed>|null $sheet Сверка.
     * @param GameNpcRecord $record Строка.
     *
     * @return array<string, mixed> Отчёт.
     *
     * @throws GameInvalidException Если ревизии нет.
     */
    private function translatedReport(
        array $choices,
        GameRecord $game,
        ?string $name,
        ?array $sheet,
        GameNpcRecord $record,
    ): array {
        if (is_string($name) && $name !== '') {
            $choices['name'] = $name;
        }

        $report = $this->build(
            $choices,
            $game,
            null,
            $game->getRulesRevision(),
            $this->documents->sheetOf($record),
        );

        return $this->documents->withSheetCheck($report, $sheet);
    }
}
