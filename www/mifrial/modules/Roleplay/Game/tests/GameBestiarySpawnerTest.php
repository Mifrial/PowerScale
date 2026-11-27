<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\SmartTable\Dto\ListResult;
use Mifrial\Core\SmartTable\Interface\Service\IConditionalOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedTable;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryCreatureRecord;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryCreatures;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheetEngines;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Exception\GameBattleConflictException;
use Mifrial\Roleplay\Game\Exception\GameBestiaryMigrationException;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Interface\Service\IGames;
use Mifrial\Roleplay\Game\Repository\GameCommandRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;
use Mifrial\Roleplay\Game\Service\GameBestiarySpawner;
use Mifrial\Roleplay\Game\Service\GameNpcDocument;
use Mifrial\Roleplay\Game\Service\GameNpcTranslate;
use Mifrial\Roleplay\Game\Service\GameReplayTransaction;
use Mifrial\Roleplay\Game\Table\GameCommandTable;
use Mifrial\Roleplay\Game\Table\GameNpcTable;
use PHPUnit\Framework\TestCase;

/**
 * Спавн пачки существ: идемпотентность, имена, ремап и происхождение.
 */
final class GameBestiarySpawnerTest extends TestCase
{
    /**
     * Пачка из трёх NPC пишется с creatureId и batchId.
     *
     * @return void
     */
    public function testSpawnBatchWritesOrigin(): void
    {
        $capture = self::capture();
        $spawner = $this->spawner($capture);

        $result = $spawner->spawnBatch(
            7,
            21,
            3,
            ['Вожак', 'Страж', 'Шпион'],
            9,
            'key-1',
            ['scope' => 'all', 'userIds' => [], 'sections' => []],
            5,
        );

        self::assertSame([101, 102, 103], $result['npcIds']);
        self::assertSame(21, $result['creatureId']);
        self::assertSame(42, $result['batchId']);
        self::assertSame(3, $capture['count']);
        self::assertSame('Вожак', $capture['names'][0]);
        self::assertSame('Страж', $capture['names'][1]);
        self::assertSame(21, $capture['creatureIds'][0]);
        self::assertSame(42, $capture['batchIds'][2]);
        self::assertSame(7, $capture['versions'][0]['spaceId']);
        self::assertSame(4, $capture['versions'][0]['rulesRevision']);
    }

    /**
     * Папка спавна доходит до строк NPC и канонического тела команды.
     *
     * @return void
     */
    public function testSpawnBatchWritesFolderCode(): void
    {
        $capture = self::capture();
        $spawner = $this->spawner($capture);

        $spawner->spawnBatch(
            7,
            21,
            2,
            [],
            9,
            'key-folder',
            ['scope' => 'all', 'userIds' => [], 'sections' => []],
            5,
            null,
            false,
            'statisty',
        );

        self::assertSame(['statisty', 'statisty'], $capture['folderCodes']);
        self::assertSame('statisty', $capture['bodies'][0]['folderCode']);
    }

    /**
     * Повтор того же ключа и тела возвращает сохранённый результат без записи.
     *
     * @return void
     */
    public function testReplayDoesNotWriteAgain(): void
    {
        $result = ['npcIds' => [201, 202], 'creatureId' => 21, 'batchId' => 55];
        $capture = self::capture();
        $spawner = $this->spawner($capture, [
            'id' => 55,
            'body' => self::body(2, []),
            'result' => $result,
        ]);

        $written = $spawner->spawnBatch(
            7,
            21,
            2,
            [],
            9,
            'key-1',
            ['scope' => 'all', 'userIds' => [], 'sections' => []],
            5,
        );

        self::assertSame($result, $written);
        self::assertSame(0, $capture['count']);
    }

    /**
     * Тот же ключ с другим телом даёт конфликт.
     *
     * @return void
     */
    public function testSameKeyWithAnotherBodyConflicts(): void
    {
        $capture = self::capture();
        $spawner = $this->spawner($capture, [
            'id' => 55,
            'body' => self::body(3, []),
            'result' => ['npcIds' => [1], 'creatureId' => 21, 'batchId' => 55],
        ]);

        $this->expectException(GameBattleConflictException::class);
        $spawner->spawnBatch(
            7,
            21,
            2,
            [],
            9,
            'key-1',
            ['scope' => 'all', 'userIds' => [], 'sections' => []],
            5,
        );
    }

    /**
     * Зарезервированная команда без результата — явный конфликт, а не пустой replay.
     *
     * @return void
     */
    public function testReservedWithoutResultConflicts(): void
    {
        $capture = self::capture();
        $spawner = $this->spawner($capture, [
            'id' => 55,
            'body' => self::body(2, []),
            'result' => [],
        ]);

        $this->expectException(GameBattleConflictException::class);
        $spawner->spawnBatch(
            7,
            21,
            2,
            [],
            9,
            'key-1',
            ['scope' => 'all', 'userIds' => [], 'sections' => []],
            5,
        );
    }

    /**
     * Существо чужой ревизии ремапится с его мира на ревизию игры.
     *
     * @return void
     */
    public function testCreatureFromAnotherRevisionIsRemapped(): void
    {
        $capture = self::capture();
        $sheets = $this->createMock(ICharacterSheetEngines::class);
        $sheets->expects(self::exactly(2))->method('remap')->with(
            self::anything(),
            7,
            2,
            4,
            null,
            3,
        )->willReturnCallback(
            static fn (array $choices): array => self::report($choices['name'] ?? ''),
        );
        $spawner = $this->spawner($capture, null, $sheets, self::creature(3, 2));

        $spawner->spawnBatch(
            7,
            21,
            1,
            [],
            9,
            'key-1',
            ['scope' => 'all', 'userIds' => [], 'sections' => []],
            5,
            null,
            true,
        );

        self::assertSame(4, $capture['versions'][0]['rulesRevision']);
    }

    /**
     * Потеря элементов при переводе требует явного подтверждения до записи NPC и команды.
     *
     * @return void
     */
    public function testLossRequiresAcknowledgementBeforeWrite(): void
    {
        $capture = self::capture();
        $sheets = $this->createMock(ICharacterSheetEngines::class);
        $sheets->method('remap')->willReturnCallback(
            static fn (array $choices): array => self::report($choices['name'] ?? ''),
        );
        $spawner = $this->spawner($capture, null, $sheets, self::creature(3, 2));

        try {
            $spawner->spawnBatch(
                7,
                21,
                2,
                [],
                9,
                'key-loss',
                ['scope' => 'all', 'userIds' => [], 'sections' => []],
                5,
            );
            self::fail('Migration conflict was expected');
        } catch (GameBestiaryMigrationException $exception) {
            self::assertSame('GAME_BESTIARY_MIGRATION_CONFLICT', $exception->getErrorCode());
            self::assertSame(21, $exception->getErrorDetails()['creatureId']);
            self::assertNotEmpty($exception->getErrorDetails()['changes']);
            self::assertSame(0, $capture['count']);
            self::assertSame(0, $capture['completed']);
        }
    }

    /**
     * Подтверждённый спавн возвращает отчёт перевода и пишет choices из него.
     *
     * @return void
     */
    public function testAcknowledgedSpawnReportsMigration(): void
    {
        $capture = self::capture();
        $sheets = $this->createMock(ICharacterSheetEngines::class);
        $sheets->method('remap')->willReturnCallback(
            static fn (array $choices): array => self::report($choices['name'] ?? ''),
        );
        $spawner = $this->spawner($capture, null, $sheets, self::creature(3, 2));

        $result = $spawner->spawnBatch(
            7,
            21,
            1,
            [],
            9,
            'key-ack',
            ['scope' => 'all', 'userIds' => [], 'sections' => []],
            5,
            null,
            true,
        );

        self::assertTrue($result['migration']['applied']);
        self::assertSame(3, $result['migration']['fromSpaceId']);
        self::assertSame(2, $result['migration']['fromRevision']);
        self::assertNotEmpty($result['migration']['changes']);
        self::assertSame(4, $capture['versions'][0]['rulesRevision']);
        self::assertSame(['name' => 'Волк-мутант #1'], $capture['versions'][0]['choices']);
    }

    /**
     * Неудачная сборка не завершает команду.
     *
     * @return void
     */
    public function testFailedBuildDoesNotCompleteCommand(): void
    {
        $capture = self::capture();
        $sheets = $this->createMock(ICharacterSheetEngines::class);
        $sheets->method('build')->willReturn(['kind' => 'conflicts', 'problems' => []]);
        $spawner = $this->spawner($capture, null, $sheets);

        try {
            $spawner->spawnBatch(
                7,
                21,
                2,
                [],
                9,
                'key-1',
                ['scope' => 'all', 'userIds' => [], 'sections' => []],
                5,
            );
            self::fail('Build conflict was expected');
        } catch (GameInvalidException) {
            self::assertSame(0, $capture['completed']);
        }
    }

    /**
     * Собирает спавнер с реальными репозиториями на мокованном шлюзе.
     *
     * @param array<string, mixed> $capture Перехват записи.
     * @param array<string, mixed>|null $stored Сохранённая команда.
     * @param ICharacterSheetEngines|null $sheets Сборка листа.
     * @param BestiaryCreatureRecord|null $creature Существо.
     *
     * @return GameBestiarySpawner Сценарий.
     */
    private function spawner(
        array &$capture,
        ?array $stored = null,
        ?ICharacterSheetEngines $sheets = null,
        ?BestiaryCreatureRecord $creature = null,
    ): GameBestiarySpawner {
        $gateway = $this->createMock(ISmartTableGateway::class);
        $gateway->method('transaction')->willReturnCallback(static fn (callable $work): mixed => $work());
        $gateway->method('open')->willReturnCallback(function (string $class) use (&$capture, $stored, $gateway) {
            if ($class === GameNpcTable::class) {
                return $this->npcTable($capture);
            }
            if ($class === GameCommandTable::class) {
                return $this->commandTable($capture, $stored);
            }

            self::fail('Unexpected table: ' . $class);
        });

        $games = $this->createMock(IGames::class);
        $games->method('get')->with(7)->willReturn(self::game());
        $creatures = $this->createMock(IBestiaryCreatures::class);
        $creatures->method('getForActor')->with(21, 5, 7)->willReturn($creature ?? self::creature(7, 4));

        $sheets ??= $this->createMock(ICharacterSheetEngines::class);
        $sheets->method('build')->willReturnCallback(
            static fn (array $choices): array => self::report($choices['name'] ?? ''),
        );
        $sheets->method('remap')->willReturnCallback(
            static fn (array $choices): array => self::report($choices['name'] ?? ''),
        );
        $npcRepository = new GameNpcRepository($gateway);
        $documents = new GameNpcDocument();

        return new GameBestiarySpawner(
            $games,
            $npcRepository,
            new GameNpcTranslate($sheets, $documents, $npcRepository),
            $documents,
            $creatures,
            new GameCommandRepository($gateway),
            new GameReplayTransaction($gateway),
        );
    }

    /**
     * Перехватчик записи.
     *
     * @return array<string, mixed> Перехватчик.
     */
    private static function capture(): array
    {
        return [
            'count' => 0,
            'names' => [],
            'creatureIds' => [],
            'batchIds' => [],
            'folderCodes' => [],
            'bodies' => [],
            'versions' => [],
            'completed' => 0,
        ];
    }

    /**
     * Открытая таблица NPC.
     *
     * @param array<string, mixed> $capture Перехватчик.
     *
     * @return IOpenedTable Таблица.
     */
    private function npcTable(array &$capture): IOpenedTable
    {
        $records = $this->createMock(IOpenedRecords::class);
        $records->method('add')->willReturnCallback(
            static function (array $row) use (&$capture): int {
                $id = 101 + $capture['count'];
                $capture['count']++;
                $capture['names'][] = $row['name'];
                $capture['creatureIds'][] = $row['creature_id'];
                $capture['batchIds'][] = $row['batch_id'];
                $capture['folderCodes'][] = $row['folder_code'];
                $capture['versions'][] = $row['version'];

                return $id;
            },
        );
        $records->method('getById')->willReturnCallback(
            static fn (int $id): array => self::npcRow($id),
        );
        $table = $this->createMock(IOpenedTable::class);
        $table->method('records')->willReturn($records);
        $table->method('conditionalRecords')->willReturn($this->createMock(IConditionalOpenedRecords::class));

        return $table;
    }

    /**
     * Открытая таблица команд.
     *
     * @param array<string, mixed> $capture Перехватчик.
     * @param array<string, mixed>|null $stored Сохранённая команда.
     *
     * @return IOpenedTable Таблица.
     */
    private function commandTable(array &$capture, ?array $stored): IOpenedTable
    {
        $records = $this->createMock(IOpenedRecords::class);
        $records->method('getList')->willReturn(new ListResult($stored === null ? [] : [$stored], null));
        $records->method('add')->willReturnCallback(
            static function (array $row) use (&$capture): int {
                $capture['bodies'][] = $row['body'];

                return 42;
            },
        );
        $records->method('update')->willReturnCallback(
            static function (int $id, array $fields) use (&$capture): void {
                $capture['completed']++;
            },
        );
        $table = $this->createMock(IOpenedTable::class);
        $table->method('records')->willReturn($records);

        return $table;
    }

    /**
     * Тело команды.
     *
     * @param int $count Число экземпляров.
     * @param array<mixed> $names Имена.
     *
     * @return array<string, mixed> Тело.
     */
    private static function body(int $count, array $names): array
    {
        return [
            'creatureId' => 21,
            'count' => $count,
            'names' => $names,
            'visibility' => ['scope' => 'all', 'userIds' => [], 'sections' => []],
            'sessionId' => 9,
        ];
    }

    /**
     * Отчёт сборки.
     *
     * @param string $name Имя.
     *
     * @return array<string, mixed> Отчёт.
     */
    private static function report(string $name): array
    {
        return [
            'kind' => 'ok',
            'problems' => [],
            'choices' => ['name' => $name],
            'sheet' => [],
            'name' => $name,
        ];
    }

    /**
     * Существо.
     *
     * @param int $spaceId Мир.
     * @param int $revision Ревизия.
     *
     * @return BestiaryCreatureRecord Существо.
     */
    private static function creature(int $spaceId, int $revision): BestiaryCreatureRecord
    {
        return BestiaryCreatureRecord::fromNormalized([
            'id' => 21,
            'name' => 'Волк-мутант',
            'scope' => 'personal',
            'owner_id' => 5,
            'game_id' => null,
            'base_race_code' => null,
            'source_creature_id' => null,
            'version' => [
                'choices' => ['name' => 'Волк-мутант', 'raceCode' => ''],
                'sheet' => [],
                'spaceId' => $spaceId,
                'spaceCode' => 'world',
                'rulesRevision' => $revision,
            ],
            'actual_version' => 1,
        ]);
    }

    /**
     * Игра.
     *
     * @return GameRecord Игра.
     */
    private static function game(): GameRecord
    {
        return GameRecord::fromNormalized([
            'id' => 7,
            'owner_id' => 5,
            'name' => 'Tale',
            'short_description' => '',
            'description' => '',
            'status' => 'draft',
            'visibility' => 'all',
            'join_policy' => 'anyone',
            'space_id' => 7,
            'space_code' => 'world',
            'rules_revision' => 4,
            'os_points_limit' => null,
            'ol_points_limit' => null,
            'or_points_limit' => null,
            'money_limit' => null,
            'whitelist' => [],
            'created_at' => DateTime::now(),
            'updated_at' => DateTime::now(),
        ]);
    }

    /**
     * Строка NPC для getById.
     *
     * @param int $id Id.
     *
     * @return array<string, mixed> Строка.
     */
    private static function npcRow(int $id): array
    {
        return [
            'id' => $id,
            'game_id' => 7,
            'name' => 'Волк',
            'version' => ['choices' => [], 'sheet' => [], 'spaceId' => 7, 'rulesRevision' => 4],
            'actual_version' => 1,
            'visibility' => ['scope' => 'all', 'userIds' => [], 'sections' => []],
        ];
    }
}
