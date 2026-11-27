<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// Спавн собирает готовые порты и репозитории; каждый аргумент — отдельная точка входа.

namespace Mifrial\Roleplay\Game\Service;

use Closure;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryCreatureRecord;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryCreatures;
use Mifrial\Roleplay\Game\Dto\BestiaryMigrationView;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Dto\SpawnBestiaryResult;
use Mifrial\Roleplay\Game\Exception\GameBattleConflictException;
use Mifrial\Roleplay\Game\Exception\GameBestiaryMigrationException;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Interface\Service\IGames;
use Mifrial\Roleplay\Game\Repository\GameCommandRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;

/**
 * Спавн пачки существ как обычных NPC через границу replay команды.
 */
final class GameBestiarySpawner
{
    /**
     * Собирает сценарий.
     *
     * @param IGames $games Игра.
     * @param GameNpcRepository $npcRepository Строки NPC.
     * @param GameNpcTranslate $translator Сборка и ремап листа.
     * @param GameNpcDocument $documents Документ NPC.
     * @param IBestiaryCreatures $creatures Существа (публичный порт с правами).
     * @param GameCommandRepository $commands Журнал команд.
     * @param GameReplayTransaction $replay Граница идемпотентности.
     *
     * @return void
     */
    public function __construct(
        private readonly IGames $games,
        private readonly GameNpcRepository $npcRepository,
        private readonly GameNpcTranslate $translator,
        private readonly GameNpcDocument $documents,
        private readonly IBestiaryCreatures $creatures,
        private readonly GameCommandRepository $commands,
        private readonly GameReplayTransaction $replay,
    ) {
    }

    /**
     * Создаёт пачку экземпляров существа одной идемпотентной командой.
     *
     * @param int $gameId Игра.
     * @param int $creatureId Существо-источник.
     * @param int $count Число экземпляров.
     * @param array<mixed> $names Явные имена или пустой массив.
     * @param int|null $sessionId Сессия или null для команды уровня игры.
     * @param string $idempotencyKey Клиентский UUID.
     * @param array<string, mixed> $visibility Нормализованная видимость.
     * @param int $actorUserId Актор для проверки доступа к существу.
     * @param int|null $variationId Вариация пака бестиария.
     * @param bool $acknowledgeLoss Подтверждение потери элементов при материализации.
     * @param string $folderCode Папка созданных NPC или '' для корня.
     *
     * @return array<string, mixed> npcIds, creatureId, batchId, migration.
     *
     * @throws GameBattleConflictException Если ключ занят другим телом или команда не завершена.
     * @throws GameInvalidException Если игра закрыта, лист не собрался или пачка не зарезервирована.
     * @throws GameBestiaryMigrationException Если перевод теряет элементы без подтверждения.
     */
    public function spawnBatch(
        int $gameId,
        int $creatureId,
        int $count,
        array $names,
        ?int $sessionId,
        string $idempotencyKey,
        array $visibility,
        int $actorUserId,
        ?int $variationId = null,
        bool $acknowledgeLoss = false,
        string $folderCode = '',
    ): array {
        $game = $this->games->get($gameId);
        if ($game->isCompleted()) {
            throw new GameInvalidException('Completed game is read-only');
        }

        $creature = $this->creatures->getForActor($creatureId, $actorUserId, $gameId);
        $version = $this->version($creature);
        $migration = $this->migration($game, $version);
        if (!$acknowledgeLoss && $this->hasLosses($migration)) {
            throw new GameBestiaryMigrationException(
                $creatureId,
                $migration->changes,
                $migration->problems,
                $migration->fromSpaceId,
                $migration->fromRevision,
            );
        }

        $body = $this->body(
            $creatureId,
            $count,
            $names,
            $visibility,
            $sessionId,
            $variationId,
            $acknowledgeLoss,
            $folderCode,
        );

        return $this->execute(
            $game,
            $creature,
            $gameId,
            $sessionId,
            $idempotencyKey,
            $body,
            $version,
            $migration,
            $acknowledgeLoss,
        )['result'];
    }

    /**
     * Выполняет команду в границе replay.
     *
     * @param GameRecord $game Игра.
     * @param BestiaryCreatureRecord $creature Существо.
     * @param int $gameId Игра.
     * @param int|null $sessionId Сессия.
     * @param string $idempotencyKey Ключ.
     * @param array<string, mixed> $body Тело команды.
     * @param array<string, mixed> $version Версия существа.
     * @param BestiaryMigrationView $migration Отчёт перевода.
     * @param bool $acknowledgeLoss Подтверждение потери элементов.
     *
     * @return array{result: array<string, mixed>, replay: bool} Итог.
     *
     * @throws GameBattleConflictException Если ключ занят другим телом.
     * @throws GameInvalidException Если пачка не собралась.
     */
    private function execute(
        GameRecord $game,
        BestiaryCreatureRecord $creature,
        int $gameId,
        ?int $sessionId,
        string $idempotencyKey,
        array $body,
        array $version,
        BestiaryMigrationView $migration,
        bool $acknowledgeLoss,
    ): array {
        $reservationId = null;

        return $this->replay->execute(
            $this->lookup($gameId, $idempotencyKey),
            $this->reservation($gameId, $sessionId, $idempotencyKey, $body, $reservationId),
            $this->completion(),
            $this->work($game, $creature, $body, $version, $migration, $acknowledgeLoss, $reservationId),
            $body,
        );
    }

    /**
     * Резервирует ключ и запоминает id пачки для шага записи.
     *
     * @param int $gameId Игра.
     * @param int|null $sessionId Сессия.
     * @param string $idempotencyKey Ключ.
     * @param array<string, mixed> $body Тело команды.
     * @param int|null $reservationId Сюда пишется id reservation.
     *
     * @return Closure Резервирование.
     */
    private function reservation(
        int $gameId,
        ?int $sessionId,
        string $idempotencyKey,
        array $body,
        ?int &$reservationId,
    ): Closure {
        return function () use (&$reservationId, $gameId, $sessionId, $idempotencyKey, $body): int {
            $reservationId = $this->commands->reserve($gameId, $sessionId, 'spawn', $idempotencyKey, $body);

            return $reservationId;
        };
    }

    /**
     * Записывает итог команды.
     *
     * @return Closure Завершение.
     */
    private function completion(): Closure
    {
        return function (int $id, array $result): void {
            $this->commands->complete($id, $result);
        };
    }

    /**
     * Пишет экземпляры после резервирования ключа.
     *
     * @param GameRecord $game Игра.
     * @param BestiaryCreatureRecord $creature Существо.
     * @param array<string, mixed> $body Тело команды.
     * @param array<string, mixed> $version Версия существа.
     * @param BestiaryMigrationView $migration Отчёт перевода.
     * @param bool $acknowledgeLoss Подтверждение потери элементов.
     * @param int|null $reservationId Id reservation из замыкания выше.
     *
     * @return Closure Работа.
     */
    private function work(
        GameRecord $game,
        BestiaryCreatureRecord $creature,
        array $body,
        array $version,
        BestiaryMigrationView $migration,
        bool $acknowledgeLoss,
        ?int &$reservationId,
    ): Closure {
        return function () use (
            &$reservationId,
            $game,
            $creature,
            $body,
            $version,
            $migration,
            $acknowledgeLoss,
        ): array {
            return $this->spawnInstances(
                $game,
                $creature,
                $body['count'],
                $body['names'],
                $body['visibility'],
                $version,
                $migration,
                $acknowledgeLoss,
                $reservationId,
                $body['folderCode'] ?? '',
            );
        };
    }

    /**
     * Проверяет тело канонической команды и возвращает поиск по ключу.
     *
     * @param int $gameId Игра.
     * @param string $idempotencyKey Клиентский ключ.
     *
     * @return Closure Поиск.
     */
    private function lookup(int $gameId, string $idempotencyKey): Closure
    {
        return function () use ($gameId, $idempotencyKey): ?array {
            $found = $this->commands->findByKey($gameId, 'spawn', $idempotencyKey);
            $this->assertCompleted($found);

            return $found;
        };
    }

    /**
     * Зарезервированная, но незавершённая команда — явный конфликт.
     *
     * @param array{id: int, body: array<string, mixed>, result: array<string, mixed>}|null $found Команда.
     *
     * @return void
     *
     * @throws GameBattleConflictException Если результат ещё не записан.
     */
    private function assertCompleted(?array $found): void
    {
        if ($found !== null && $found['result'] === []) {
            throw new GameBattleConflictException(null, 'Spawn command is reserved but not completed');
        }
    }

    /**
     * Тело команды без полей, меняющихся между попытками.
     *
     * @param int $creatureId Существо.
     * @param int $count Число экземпляров.
     * @param array<mixed> $names Имена.
     * @param array<string, mixed> $visibility Видимость.
     * @param int|null $sessionId Сессия.
     * @param int|null $variationId Вариация пака.
     * @param bool $acknowledgeLoss Подтверждение потери элементов.
     * @param string $folderCode Папка созданных NPC или '' для корня.
     *
     * @return array<string, mixed> Тело.
     */
    private function body(
        int $creatureId,
        int $count,
        array $names,
        array $visibility,
        ?int $sessionId,
        ?int $variationId = null,
        bool $acknowledgeLoss = false,
        string $folderCode = '',
    ): array {
        $body = [
            'creatureId' => $creatureId,
            'count' => $count,
            'names' => array_values($names),
            'visibility' => $visibility,
            'sessionId' => $sessionId,
        ];

        if ($variationId !== null) {
            $body['variationId'] = $variationId;
        }

        if ($acknowledgeLoss) {
            $body['acknowledgeLoss'] = true;
        }

        $body += $folderCode !== '' ? ['folderCode' => $folderCode] : [];

        return $body;
    }

    /**
     * Пишет экземпляры одной пачки.
     *
     * @param GameRecord $game Игра.
     * @param BestiaryCreatureRecord $creature Существо.
     * @param int $count Число экземпляров.
     * @param array<mixed> $names Имена.
     * @param array<string, mixed> $visibility Видимость.
     * @param array<string, mixed> $version Версия существа.
     * @param BestiaryMigrationView $migration Отчёт перевода.
     * @param bool $acknowledgeLoss Подтверждение потери элементов.
     * @param int|null $batchId Id reservation.
     * @param string $folderCode Папка созданных NPC или '' для корня.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameInvalidException Если пачка не зарезервирована.
     */
    private function spawnInstances(
        GameRecord $game,
        BestiaryCreatureRecord $creature,
        int $count,
        array $names,
        array $visibility,
        array $version,
        BestiaryMigrationView $migration,
        bool $acknowledgeLoss,
        ?int $batchId,
        string $folderCode = '',
    ): array {
        if ($batchId === null) {
            throw new GameInvalidException('Spawn batch was not reserved');
        }

        $npcIds = [];
        for ($index = 0; $index < $count; $index++) {
            $name = $this->instanceName($creature, $names, $index);
            $record = $this->npcRepository->add(
                $game->getId(),
                $name,
                $this->instanceVersion($game, $version, $name, $acknowledgeLoss),
                $visibility,
                $creature->getId(),
                $batchId,
                $folderCode,
            );
            $npcIds[] = $record->getId();
        }

        return (new SpawnBestiaryResult($npcIds, $creature->getId(), $batchId, $migration))->toArray();
    }

    /**
     * Имя экземпляра: явное или маска «Имя #N».
     *
     * @param BestiaryCreatureRecord $creature Существо.
     * @param array<mixed> $names Имена.
     * @param int $index Индекс.
     *
     * @return string Имя.
     */
    private function instanceName(BestiaryCreatureRecord $creature, array $names, int $index): string
    {
        $explicit = $names[$index] ?? null;

        return is_string($explicit) && trim($explicit) !== ''
            ? trim($explicit)
            : $creature->getName() . ' #' . ($index + 1);
    }

    /**
     * Читает и проверяет версию шаблона.
     *
     * @param BestiaryCreatureRecord $creature Существо.
     *
     * @return array<string, mixed> choices, sheet, spaceId и revision.
     *
     * @throws GameInvalidException Если версия бита.
     */
    private function version(BestiaryCreatureRecord $creature): array
    {
        $version = $creature->getVersion();
        $choices = $version['choices'] ?? null;
        $spaceId = $version['spaceId'] ?? null;
        $revision = $version['rulesRevision'] ?? null;
        if (!is_array($choices) || !is_int($spaceId) || !is_int($revision)) {
            throw new GameInvalidException('Creature sheet is invalid');
        }

        return [
            'choices' => $choices,
            'sheet' => $version['sheet'] ?? [],
            'spaceId' => $spaceId,
            'revision' => $revision,
        ];
    }

    /**
     * Готовит отчёт перевода шаблона на ревизию игры без записи.
     *
     * @param GameRecord $game Игра.
     * @param array<string, mixed> $version Версия существа.
     *
     * @return BestiaryMigrationView Отчёт.
     *
     * @throws GameInvalidException Если ревизия существа недоступна.
     */
    private function migration(GameRecord $game, array $version): BestiaryMigrationView
    {
        if ($version['spaceId'] === $game->getSpaceId() && $version['revision'] === $game->getRulesRevision()) {
            return new BestiaryMigrationView(false, $version['spaceId'], $version['revision'], [], []);
        }

        $report = $this->translator->remapCreature(
            $version['choices'],
            $game,
            $version['spaceId'],
            $version['revision'],
        );
        $changes = $this->translator->explainChanges(
            ['choices' => $version['choices'], 'sheet' => $version['sheet']],
            ['choices' => $report['choices'] ?? [], 'sheet' => $report['sheet'] ?? []],
            $game,
        );
        $problems = GameNpcTranslationDiagnostics::problemMessages($report['problems'] ?? []);

        return new BestiaryMigrationView(true, $version['spaceId'], $version['revision'], $changes, $problems);
    }

    /**
     * Требует ли перевод явного подтверждения материализации.
     *
     * @param BestiaryMigrationView $migration Отчёт перевода.
     *
     * @return bool true, если есть потери или отказы сборки.
     */
    private function hasLosses(BestiaryMigrationView $migration): bool
    {
        return $migration->changes !== [] || $migration->problems !== [];
    }

    /**
     * Лист экземпляра на ревизии игры: build или remap с чужого мира.
     *
     * @param GameRecord $game Игра.
     * @param array<string, mixed> $version Версия существа.
     * @param string $name Имя экземпляра.
     * @param bool $acknowledgeLoss Подтверждение потери элементов.
     *
     * @return array<string, mixed> Лист.
     *
     * @throws GameInvalidException Если лист не собран без подтверждения.
     */
    private function instanceVersion(
        GameRecord $game,
        array $version,
        string $name,
        bool $acknowledgeLoss,
    ): array {
        $choices = $version['choices'];
        $choices['name'] = $name;
        $report = $version['spaceId'] === $game->getSpaceId() && $version['revision'] === $game->getRulesRevision()
            ? $this->translator->build($choices, $game, null)
            : $this->translator->remapCreature($choices, $game, $version['spaceId'], $version['revision']);
        if (($report['kind'] ?? null) !== 'ok' && !$acknowledgeLoss) {
            throw new GameInvalidException('Creature sheet was not built');
        }

        return $this->documents->version($game, $report);
    }
}
