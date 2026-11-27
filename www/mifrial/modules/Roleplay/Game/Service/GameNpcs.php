<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Value\Optional\OptionalArray;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Game\Dto\GameNpcRecord;
use Mifrial\Roleplay\Game\Dto\GameNpcResourceBackfillResult;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Exception\GameConflictException;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Interface\Service\IGames;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;

/**
 * Строка NPC: создание, сборка и перевод. Сессию не трогает.
 */
final class GameNpcs
{
    private readonly GameNpcDocument $documents;

    /**
     * Собирает сценарий.
     *
     * @param GameNpcRepository $npcRepository Строки.
     * @param IGames $games Игра.
     * @param GameNpcTranslate $translator Перевод и сборка листа.
     * @param ISmartTableGateway $smartTableGateway Транзакции.
     * @param GameNpcTagWriter $tagWriter Теги NPC.
     * @param GameNpcVisibility $visibility Нормализация видимости.
     *
     * @return void
     */
    public function __construct(
        private readonly GameNpcRepository $npcRepository,
        private readonly IGames $games,
        private readonly GameNpcTranslate $translator,
        private readonly ISmartTableGateway $smartTableGateway,
        private readonly GameNpcTagWriter $tagWriter,
        private readonly GameNpcVisibility $visibility,
    ) {
        $this->documents = new GameNpcDocument();
    }

    /**
     * Создаёт NPC на ревизии игры вместе с тегами.
     *
     * @param int $gameId Игра.
     * @param string $name Имя.
     * @param mixed $visibility Сырый объект видимости.
     * @param array<mixed> $rawTags Сырой ввод тегов.
     * @param string $folderCode Папка или '' для корня.
     *
     * @return GameNpcRecord Строка.
     *
     * @throws ActionException INVALID_PARAMS, если видимость некорректна.
     * @throws GameInvalidException Если игра completed или лист не собрался.
     * @throws GameNotFoundException Если игры нет.
     */
    public function add(
        int $gameId,
        string $name,
        mixed $visibility,
        array $rawTags = [],
        string $folderCode = '',
    ): GameNpcRecord {
        $visibility = $this->visibility->normalize($visibility);
        $game = $this->openGame($gameId);
        $report = $this->translator->build($this->seedChoices($name), $game, null);
        if ($report['kind'] !== 'ok') {
            throw new GameInvalidException('NPC sheet was not built');
        }

        $tags = $this->tagWriter->normalize($rawTags);

        return $this->tagWriter->writeWithTags(
            fn (): GameNpcRecord => $this->npcRepository->add(
                $gameId,
                $report['name'],
                $this->documents->version($game, $report),
                $visibility,
                folderCode: $folderCode,
            ),
            $gameId,
            $tags,
            true,
        );
    }

    /**
     * Инициализирует или выправляет resource rows NPC через CAS.
     *
     * @param GameNpcRecord $record NPC.
     * @param GameRecord $game Игра.
     * @param int $expectedActualVersion Ожидаемая версия.
     *
     * @return GameNpcResourceBackfillResult Результат backfill.
     *
     * @throws GameConflictException Если версия устарела.
     * @throws GameInvalidException Если лист не собирается.
     * @throws GameNotFoundException Если строки или ревизии нет.
     */
    public function backfill(
        GameNpcRecord $record,
        GameRecord $game,
        int $expectedActualVersion,
    ): GameNpcResourceBackfillResult {
        return $this->smartTableGateway->transaction(
            fn (): GameNpcResourceBackfillResult => $this->backfillFresh($record, $game, $expectedActualVersion),
        );
    }

    /**
     * Строка NPC этой игры.
     *
     * @param int $gameId Игра.
     * @param int $npcId NPC.
     *
     * @return GameNpcRecord Строка.
     *
     * @throws GameNotFoundException Если нет или чужая игра.
     * @throws GameInvalidException Если строка битая.
     */
    public function get(int $gameId, int $npcId): GameNpcRecord
    {
        $record = $this->npcRepository->getById($npcId);
        if ($record->getGameId() !== $gameId) {
            throw new GameNotFoundException();
        }

        return $record;
    }

    /**
     * Находит NPC по одному id: игра берётся из строки.
     *
     * @param int $npcId NPC.
     *
     * @return GameNpcRecord Строка.
     *
     * @throws GameNotFoundException Если строки нет.
     * @throws GameInvalidException Если строка битая.
     */
    public function find(int $npcId): GameNpcRecord
    {
        return $this->npcRepository->getById($npcId);
    }

    /**
     * Пишет лист сборки на той же ревизии.
     *
     * @param GameNpcRecord $record Строка.
     * @param GameRecord $game Игра.
     * @param string $name Имя.
     * @param array<string, mixed> $choices Документ.
     * @param array<string, mixed>|null $sheet Сверка.
     * @param mixed $visibility Сырый объект видимости.
     * @param int $expectedActualVersion CAS.
     * @param OptionalArray $tags Теги: absent — не менять, present — заменить.
     *
     * @return array{record: GameNpcRecord|null, report: array<string, mixed>} Строка или conflicts.
     *
     * @throws ActionException INVALID_PARAMS, если видимость некорректна.
     * @throws GameConflictException Если CAS.
     * @throws GameInvalidException Если ревизии нет.
     */
    public function change(
        GameNpcRecord $record,
        GameRecord $game,
        string $name,
        array $choices,
        ?array $sheet,
        mixed $visibility,
        int $expectedActualVersion,
        ?OptionalArray $tags = null,
    ): array {
        $visibility = $this->visibility->normalize($visibility);
        $this->translator->assertVersion($record, $expectedActualVersion);
        $report = $this->changedReport($record, $game, $name, $choices, $sheet);
        if ($report['kind'] !== 'ok') {
            return ['record' => null, 'report' => $report];
        }

        $normalizedTags = $tags === null || !$tags->isPresent()
            ? null
            : $this->tagWriter->normalize($tags->getValue());
        $version = $this->documents->version($game, $report, $this->documents->storedRevision($record));
        $saved = $this->tagWriter->writeWithTags(
            fn (): GameNpcRecord => $this->npcRepository->save($record, $report['name'], $version, $visibility),
            $game->getId(),
            $normalizedTags ?? [],
            $normalizedTags !== null,
        );

        return ['record' => $saved, 'report' => $report];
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
     */
    public function translate(
        GameNpcRecord $record,
        GameRecord $game,
        int $expectedActualVersion,
        ?array $choices = null,
        ?string $name = null,
        ?array $sheet = null,
    ): array {
        return $this->translator->translate($record, $game, $expectedActualVersion, $choices, $name, $sheet);
    }

    /**
     * Безопасный предпросмотр перевода NPC на ревизию игры.
     *
     * @param GameNpcRecord $record Строка.
     * @param GameRecord $game Игра.
     *
     * @return array<string, mixed> kind, problems и changes.
     *
     * @throws GameInvalidException Если ревизии нет или лист битый.
     */
    public function preview(GameNpcRecord $record, GameRecord $game): array
    {
        return $this->translator->preview($record, $game);
    }

    /**
     * Игра не completed.
     *
     * @param int $gameId Игра.
     *
     * @return GameRecord Строка.
     *
     * @throws GameInvalidException Если completed.
     * @throws GameNotFoundException Если нет.
     */
    public function openGame(int $gameId): GameRecord
    {
        $game = $this->games->get($gameId);
        if ($game->isCompleted()) {
            throw new GameInvalidException('Completed game is read-only');
        }

        return $game;
    }

    /**
     * Пересобирает ресурсы уже внутри транзакции.
     *
     * @param GameNpcRecord $record NPC.
     * @param GameRecord $game Игра.
     * @param int $expectedActualVersion Ожидаемая версия.
     *
     * @return GameNpcResourceBackfillResult Результат backfill.
     *
     * @throws GameConflictException Если версия устарела.
     * @throws GameInvalidException Если лист не собирается.
     * @throws GameNotFoundException Если строки или ревизии нет.
     */
    private function backfillFresh(
        GameNpcRecord $record,
        GameRecord $game,
        int $expectedActualVersion,
    ): GameNpcResourceBackfillResult {
        $fresh = $this->npcRepository->getById($record->getId());
        $this->translator->assertVersion($fresh, $expectedActualVersion);
        $document = $fresh->getVersion();
        $previousSheet = $this->documents->sheetOf($fresh);
        $report = $this->rebuildFresh($fresh, $game, $previousSheet);
        $version = $this->documents->version($game, $report, $this->documents->storedRevision($fresh));
        if ($this->documents->sameDocument($document, $version)) {
            return new GameNpcResourceBackfillResult($fresh, 'noop');
        }

        $saved = $this->npcRepository->save(
            $fresh,
            $report['name'],
            $version,
            $fresh->getVisibility(),
        );
        $status = array_key_exists('resources', $previousSheet) ? 'changed' : 'initialized';

        return new GameNpcResourceBackfillResult($saved, $status);
    }

    /**
     * Пересобирает лист на ревизии самой строки.
     *
     * @param GameNpcRecord $fresh Свежая строка.
     * @param GameRecord $game Игра.
     * @param array<string, mixed> $previousSheet Server-owned предыдущий лист.
     *
     * @return array<string, mixed> Отчёт.
     *
     * @throws GameInvalidException Если лист не собирается.
     */
    private function rebuildFresh(GameNpcRecord $fresh, GameRecord $game, array $previousSheet): array
    {
        $report = $this->translator->build(
            $this->documents->choicesOf($fresh),
            $game,
            null,
            $this->documents->storedRevision($fresh),
            $previousSheet,
        );
        if ($report['kind'] !== 'ok') {
            throw new GameInvalidException('NPC resource backfill was not built');
        }

        return $report;
    }

    /**
     * Собирает присланные изменения на ревизии строки.
     *
     * @param GameNpcRecord $record Строка.
     * @param GameRecord $game Игра.
     * @param string $name Имя.
     * @param array<string, mixed> $choices Документ.
     * @param array<string, mixed>|null $sheet Сверка.
     *
     * @return array<string, mixed> Отчёт.
     *
     * @throws GameInvalidException Если ревизии нет.
     */
    private function changedReport(
        GameNpcRecord $record,
        GameRecord $game,
        string $name,
        array $choices,
        ?array $sheet,
    ): array {
        $choices['name'] = $name;
        $report = $this->translator->build(
            $choices,
            $game,
            null,
            $this->documents->storedRevision($record),
            $this->documents->sheetOf($record),
        );

        return $this->documents->withSheetCheck($report, $sheet);
    }

    /**
     * Минимальный документ создания.
     *
     * @param string $name Имя.
     *
     * @return array<string, mixed> Choices.
     */
    private function seedChoices(string $name): array
    {
        return [
            'name' => $name,
            'raceCode' => '',
            'abilities' => [],
            'inventory' => [],
            'characteristicPurchases' => [],
            'customRules' => [],
            'limits' => [],
            'money' => 0,
            'active' => true,
        ];
    }
}
