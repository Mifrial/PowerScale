<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests;

use Closure;
use Mifrial\Cards\Card\Constant\DkiManifest;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\Card\Repository\CardRulesetRepository;
use Mifrial\Cards\Card\Service\RuleSetManifests;
use Mifrial\Cards\Card\Service\RuleSetManifestValidator;
use Mifrial\Cards\Card\Service\TypeSchemaMerger;
use Mifrial\Cards\Card\Tests\Fixture\InMemoryOpenedRecords;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitions;
use Mifrial\Cards\CardTable\Dto\CardCounterNew;
use Mifrial\Cards\CardTable\Dto\CardTableMutationPolicy;
use Mifrial\Cards\CardTable\Enum\CounterTargetType;
use Mifrial\Cards\CardTable\Enum\TableStatus;
use Mifrial\Cards\CardTable\Exception\CardTableConflictException;
use Mifrial\Cards\CardTable\Exception\CardTableDeniedException;
use Mifrial\Cards\CardTable\Repository\CardCounterRepository;
use Mifrial\Cards\CardTable\Repository\CardTableDeliveryRepository;
use Mifrial\Cards\CardTable\Repository\CardTableRepository;
use Mifrial\Cards\CardTable\Repository\CardTableSeatRepository;
use Mifrial\Cards\CardTable\Service\CardTableCommandMetaFactory;
use Mifrial\Cards\CardTable\Service\CardTableDeliveryKeys;
use Mifrial\Cards\CardTable\Service\CardTableMutationRunner;
use Mifrial\Cards\CardTable\Service\CardTableRules;
use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Service\ITransactionRunner;
use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\SmartTable\Dto\ConditionalCas;
use Mifrial\Core\SmartTable\Exception\Row\RowWriteFailedException;
use Mifrial\Core\SmartTable\Interface\Service\IConditionalOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\User\Interface\Service\IUserAccounts;
use PHPUnit\Framework\TestCase;
use Throwable;

final class CardTableMutationRunnerTest extends TestCase
{
    /**
     * Политики: статус, стул, relation-набор, hostOnly и CARD_NOT_FOUND vs CARD_TABLE_DENIED.
     *
     * @return void
     */
    public function testPoliciesAndRelations(): void
    {
        $state = $this->state('running', 1);
        $runner = $this->runner($state);
        $actor1 = new RequestActor(1, [], false);
        $actor2 = new RequestActor(2, [], false);
        $meta = $runner->run(
            $actor1,
            'cardTable.test',
            1,
            1,
            CardTableMutationPolicy::runningSeated(),
            function ($table, $seat, $seats, $expected) use ($state): array {
                self::assertSame(1, $expected);
                self::assertSame(1, $seat?->getId());
                self::assertCount(2, $seats);

                return [
                    'metaDraft' => ['visibility' => 'public', 'affectedCount' => 2, 'card' => null],
                    'tableValues' => ['round' => 3],
                    'keys' => [['type' => 'table', 'id' => 1]],
                ];
            },
        );
        self::assertSame(2, $meta->getVersion());
        self::assertSame('cardTable.test', $meta->getAction());
        self::assertSame(2, $meta->getAffectedCount());
        self::assertSame(1, $state['conditional']->updates);
        self::assertSame(3, $state['conditional']->lastValues['round'] ?? null);
        self::assertInstanceOf(DateTime::class, $state['conditional']->lastValues['updated_at'] ?? null);

        $this->assertNotFound(fn () => $runner->run(
            new RequestActor(5, [], false),
            'cardTable.test',
            1,
            2,
            CardTableMutationPolicy::runningSeated(),
            static fn (): array => ['metaDraft' => [], 'tableValues' => [], 'keys' => [['type' => 'table', 'id' => 1]]],
        ));
        $this->assertNotFound(fn () => $runner->run(
            $actor1,
            'cardTable.test',
            99,
            1,
            CardTableMutationPolicy::runningSeated(),
            static fn (): array => ['metaDraft' => [], 'tableValues' => [], 'keys' => [['type' => 'table', 'id' => 1]]],
        ));

        $onlyHost = new CardTableMutationPolicy(TableStatus::RUNNING, 'required', ['host'], true);
        $this->assertDenied(fn () => $runner->run(
            $actor2,
            'cardTable.test',
            1,
            2,
            $onlyHost,
            static fn (): array => ['metaDraft' => [], 'tableValues' => [], 'keys' => [['type' => 'table', 'id' => 1]]],
        ));
        $seatState = $this->state('running', 1, false);
        $seatRunner = $this->runner($seatState);
        $this->assertDenied(fn () => $seatRunner->run(
            new RequestActor(1, [], false),
            'cardTable.test',
            1,
            1,
            $onlyHost,
            static fn (): array => ['metaDraft' => [], 'tableValues' => [], 'keys' => [['type' => 'table', 'id' => 1]]],
        ));
        $this->assertDenied(fn () => $seatRunner->run(
            new RequestActor(1, [], false),
            'cardTable.test',
            1,
            1,
            new CardTableMutationPolicy(TableStatus::RUNNING, 'required', ['host'], false),
            static fn (): array => ['metaDraft' => [], 'tableValues' => [], 'keys' => [['type' => 'table', 'id' => 1]]],
        ));
        $hostNoSeatState = $this->state('running', 1, true);
        $hostNoSeatState['seats']->update(1, ['user_id' => 2]);
        $hostNoSeatRunner = $this->runner($hostNoSeatState);
        $this->assertDenied(fn () => $hostNoSeatRunner->run(
            new RequestActor(1, [], false),
            'cardTable.test',
            1,
            1,
            CardTableMutationPolicy::runningSeated(),
            static fn (): array => ['metaDraft' => [], 'tableValues' => [], 'keys' => [['type' => 'table', 'id' => 1]]],
        ));
        $noSeat = new CardTableMutationPolicy(TableStatus::RUNNING, 'none', ['host'], false);
        $hostNoSeatRunner->run(
            new RequestActor(1, [], false),
            'cardTable.test',
            1,
            1,
            $noSeat,
            static fn (): array => ['metaDraft' => [], 'tableValues' => [], 'keys' => [['type' => 'table', 'id' => 1]]],
        );

        $optionalState = $this->state('running', 1, true);
        $optionalState['seats']->update(1, ['user_id' => 2]);
        $optionalState['seats']->update(2, ['user_id' => null, 'reserved_user_id' => null]);
        $optionalRunner = $this->runner($optionalState);
        $optionalPolicy = new CardTableMutationPolicy(TableStatus::RUNNING, 'optional', ['host', 'seat'], false);
        $optionalMeta = $optionalRunner->run(
            new RequestActor(1, [], false),
            'cardTable.test',
            1,
            1,
            $optionalPolicy,
            static function ($table, $seat, $seats, $expected): array {
                self::assertNull($seat);
                self::assertCount(2, $seats);
                self::assertSame(1, $expected);

                return [
                    'metaDraft' => ['visibility' => 'public', 'affectedCount' => 1, 'card' => null],
                    'tableValues' => [],
                    'keys' => [['type' => 'table', 'id' => 1]],
                ];
            },
        );
        self::assertSame(2, $optionalMeta->getVersion());
        $this->assertNotFound(fn () => $optionalRunner->run(
            new RequestActor(7, [], false),
            'cardTable.test',
            1,
            2,
            $optionalPolicy,
            static fn (): array => ['metaDraft' => [], 'tableValues' => [], 'keys' => [['type' => 'table', 'id' => 1]]],
        ));

        $prepState = $this->state('preparing', 1);
        $prepRunner = $this->runner($prepState);
        $this->assertInvalidStatus(fn () => $prepRunner->run(
            new RequestActor(1, [], false),
            'cardTable.test',
            1,
            1,
            CardTableMutationPolicy::runningSeated(),
            static fn (): array => ['metaDraft' => [], 'tableValues' => [], 'keys' => [['type' => 'table', 'id' => 1]]],
        ));
        $anyStatus = new CardTableMutationPolicy(null, 'required', ['host'], false);
        $prepRunner->run(
            new RequestActor(1, [], false),
            'cardTable.test',
            1,
            1,
            $anyStatus,
            static fn (): array => ['metaDraft' => [], 'tableValues' => [], 'keys' => [['type' => 'table', 'id' => 1]]],
        );
    }

    /**
     * seatId резолвится до callback: чужой/несуществующий в normal отвергается до CAS,
     * в hotSeat активный стул определяет callback и права.
     *
     * @return void
     */
    public function testSeatIdResolutionNormalAndHotSeat(): void
    {
        $state = $this->state('running', 1);
        $runner = $this->runner($state);
        $actorTwo = new RequestActor(2, [], false);
        $meta = $runner->run(
            $actorTwo,
            'cardTable.test',
            1,
            1,
            CardTableMutationPolicy::runningSeated(),
            static function ($table, $seat, $seats, $expected): array {
                self::assertSame(2, $seat?->getId());
                self::assertCount(2, $seats);
                self::assertSame(1, $expected);

                return [
                    'metaDraft' => ['visibility' => 'public', 'affectedCount' => 1, 'card' => null],
                    'tableValues' => [],
                    'keys' => [['type' => 'table', 'id' => 1]],
                ];
            },
            2,
        );
        self::assertSame(2, $meta->getVersion());

        $calls = 0;
        $work = static function () use (&$calls): array {
            $calls++;

            return [
                'metaDraft' => ['visibility' => 'public', 'affectedCount' => 1, 'card' => null],
                'tableValues' => ['round' => 99],
                'keys' => [['type' => 'table', 'id' => 1]],
            ];
        };
        $beforeUpdates = $state['conditional']->updates;
        $versionBefore = $state['records']->getById(1)['version'] ?? null;
        try {
            $runner->run(
                $actorTwo,
                'cardTable.test',
                1,
                1,
                CardTableMutationPolicy::runningSeated(),
                $work,
                1,
            );
            self::fail('CARD_TABLE_DENIED expected');
        } catch (CardTableDeniedException $exception) {
            self::assertSame('seatId', $exception->getErrorDetails()['field'] ?? null);
        }
        self::assertSame(0, $calls);
        self::assertSame($beforeUpdates, $state['conditional']->updates);
        self::assertSame($versionBefore, $state['records']->getById(1)['version'] ?? null);
        $this->assertNotFound(fn () => $runner->run(
            $actorTwo,
            'cardTable.test',
            1,
            1,
            CardTableMutationPolicy::runningSeated(),
            $work,
            999,
        ));

        // Ошибка резолвера важнее конфликта версии.
        try {
            $runner->run(
                $actorTwo,
                'cardTable.test',
                1,
                999,
                CardTableMutationPolicy::runningSeated(),
                $work,
                1,
            );
            self::fail('CARD_TABLE_DENIED expected');
        } catch (CardTableDeniedException) {
            self::assertSame(0, $calls);
        }

        $hotState = $this->state('running', 1, true, true);
        $hotRunner = $this->runner($hotState);
        $actorOne = new RequestActor(1, [], false);
        $hotState['seats']->update(2, ['user_id' => null]);
        $hotRunner->run(
            $actorOne,
            'cardTable.test',
            1,
            1,
            CardTableMutationPolicy::runningSeated(),
            static function ($table, $seat, $seats, $expected): array {
                self::assertTrue($table->isHotSeat());
                self::assertSame(1, $seat?->getId());
                self::assertSame(1, $seats[0]->getUserId());
                self::assertNull($seats[1]->getUserId());

                return [
                    'metaDraft' => ['visibility' => 'public', 'affectedCount' => 1, 'card' => null],
                    'tableValues' => [],
                    'keys' => [['type' => 'table', 'id' => 1]],
                ];
            },
        );
        $hotRunner->run(
            $actorOne,
            'cardTable.test',
            1,
            2,
            CardTableMutationPolicy::runningSeated(),
            static function ($table, $seat, $seats, $expected): array {
                self::assertSame(2, $seat?->getId());
                self::assertSame(1, $table->getHostId());
                self::assertCount(2, $seats);

                return [
                    'metaDraft' => ['visibility' => 'public', 'affectedCount' => 1, 'card' => null],
                    'tableValues' => [],
                    'keys' => [['type' => 'table', 'id' => 1]],
                ];
            },
            2,
        );
        $hostOnly = new CardTableMutationPolicy(TableStatus::RUNNING, 'required', ['host'], true);
        $hotRunner->run($actorOne, 'cardTable.test', 1, 3, $hostOnly, $work, 1);
        self::assertSame(1, $calls);
        $this->assertNotFound(fn () => $hotRunner->run(
            new RequestActor(2, [], false),
            'cardTable.test',
            1,
            4,
            CardTableMutationPolicy::runningSeated(),
            $work,
            2,
        ));
        $this->assertNotFound(fn () => $hotRunner->run(
            $actorOne,
            'cardTable.test',
            1,
            4,
            CardTableMutationPolicy::runningSeated(),
            $work,
            999,
        ));
    }

    /**
     * CAS-конфликт и ошибка callback не оставляют записи и версию прежней.
     *
     * @return void
     */
    public function testConflictAndCallbackFailure(): void
    {
        $state = $this->state('running', 1);
        $runner = $this->runner($state);
        try {
            $runner->run(
                new RequestActor(1, [], false),
                'cardTable.test',
                1,
                1,
                CardTableMutationPolicy::runningSeated(),
                static function (): array {
                    throw new CardTableDeniedException('fail');
                },
            );
            self::fail('CARD_TABLE_DENIED expected');
        } catch (CardTableDeniedException $exception) {
            self::assertSame('CARD_TABLE_DENIED', $exception->getErrorCode());
        }
        self::assertSame(0, $state['conditional']->updates);
        self::assertSame(1, $state['records']->getById(1)['version'] ?? 0);

        $state['conditional']->conflictNext = true;
        try {
            $runner->run(
                new RequestActor(1, [], false),
                'cardTable.test',
                1,
                1,
                CardTableMutationPolicy::runningSeated(),
                static fn (): array => ['metaDraft' => [], 'tableValues' => ['round' => 9], 'keys' => [['type' => 'table', 'id' => 1]]],
            );
            self::fail('CARD_CONFLICT expected');
        } catch (CardTableConflictException $exception) {
            self::assertSame('CARD_CONFLICT', $exception->getErrorCode());
            self::assertSame(['expectedVersion' => 1, 'actualVersion' => 2], $exception->getErrorDetails());
        }
        self::assertSame(0, $state['conditional']->updates);
        self::assertSame(2, $state['records']->getById(1)['version'] ?? 0);
        self::assertSame(0, $state['records']->getById(1)['round'] ?? 0);
    }

    /**
     * Runner пишет одну строку outbox в транзакции; ошибка записи откатывает мутацию.
     *
     * @return void
     */
    public function testWritesOutboxAndRollsBackOnDeliveryFailure(): void
    {
        $state = $this->state('running', 1);
        $deliveryRows = new InMemoryOpenedRecords();
        $runner = $this->runner($state, null, $deliveryRows);
        $runner->run(
            new RequestActor(1, [], false),
            'cardTable.test',
            1,
            1,
            CardTableMutationPolicy::runningSeated(),
            static fn (): array => [
                'metaDraft' => ['visibility' => 'public', 'affectedCount' => 1, 'card' => null],
                'tableValues' => [],
                'keys' => [['type' => 'seat', 'id' => 1], ['type' => 'table', 'id' => 1], ['type' => 'seat', 'id' => 1]],
            ],
        );
        $row = $deliveryRows->getById(1);
        self::assertIsArray($row);
        self::assertSame(1, $row['table_id']);
        self::assertSame(2, $row['version']);
        self::assertSame([
            ['type' => 'seat', 'id' => 1],
            ['type' => 'table', 'id' => 1],
        ], $row['keys']);

        $failState = $this->state('running', 1);
        $failingStore = new class () implements IOpenedRecords {
            /**
             * @param array<string, mixed> $values Поля.
             *
             * @return int Id.
             */
            public function add(array $values): int
            {
                throw new RowWriteFailedException();
            }

            /**
             * @param array<int, array<string, mixed>> $rows Строки.
             *
             * @return array<int, int> Id.
             */
            public function addMany(array $rows): array
            {
                throw new RowWriteFailedException();
            }

            /**
             * @param int $rowId Id.
             * @param array<string, mixed> $values Поля.
             *
             * @return void
             */
            public function update(int $rowId, array $values): void
            {
            }

            /**
             * @param int $rowId Id.
             *
             * @return void
             */
            public function delete(int $rowId): void
            {
            }

            /**
             * @param int $rowId Id.
             * @param int|null $cacheTtl TTL.
             *
             * @return array<string, mixed>|null Строка.
             */
            public function getById(int $rowId, ?int $cacheTtl = null): ?array
            {
                return null;
            }

            /**
             * @param \Mifrial\Core\SmartTable\Dto\ListQuery $listQuery Запрос.
             * @param int|null $cacheTtl TTL.
             *
             * @return \Mifrial\Core\SmartTable\Dto\ListResult Результат.
             */
            public function getList(\Mifrial\Core\SmartTable\Dto\ListQuery $listQuery, ?int $cacheTtl = null): \Mifrial\Core\SmartTable\Dto\ListResult
            {
                return new \Mifrial\Core\SmartTable\Dto\ListResult([], 0);
            }

            /**
             * @param \Mifrial\Core\SmartTable\Dto\ListQuery $listQuery Запрос.
             * @param int|null $cacheTtl TTL.
             *
             * @return array<string, mixed>|null Строка.
             */
            public function getUnique(\Mifrial\Core\SmartTable\Dto\ListQuery $listQuery, ?int $cacheTtl = null): ?array
            {
                return null;
            }

            /**
             * @param \Mifrial\Core\SmartTable\Dto\ListQuery $listQuery Запрос.
             * @param int|null $cacheTtl TTL.
             *
             * @return array<string, mixed>|null Строка.
             */
            public function getFirst(\Mifrial\Core\SmartTable\Dto\ListQuery $listQuery, ?int $cacheTtl = null): ?array
            {
                return null;
            }

            /**
             * @param \Mifrial\Core\SmartTable\Dto\AggregateQuery $query Запрос.
             * @param int|null $cacheTtl TTL.
             *
             * @return \Mifrial\Core\SmartTable\Dto\AggregateResult Результат.
             */
            public function aggregate(\Mifrial\Core\SmartTable\Dto\AggregateQuery $query, ?int $cacheTtl = null): \Mifrial\Core\SmartTable\Dto\AggregateResult
            {
                throw new \LogicException('unused');
            }
        };
        $transaction = new class ($failState['records']) implements ITransactionRunner {
            /**
             * @param InMemoryOpenedRecords $tables Столы.
             */
            public function __construct(private readonly InMemoryOpenedRecords $tables)
            {
            }

            /**
             * @param Closure $work Работа.
             *
             * @return mixed Результат.
             */
            public function run(Closure $work): mixed
            {
                $before = $this->tables->getById(1);
                try {
                    return $work();
                } catch (Throwable $exception) {
                    if ($before !== null) {
                        $this->tables->update(1, $before);
                    }

                    throw $exception;
                }
            }
        };
        $failRunner = $this->runner($failState, $transaction, $failingStore);
        try {
            $failRunner->run(
                new RequestActor(1, [], false),
                'cardTable.test',
                1,
                1,
                CardTableMutationPolicy::runningSeated(),
                static fn (): array => [
                    'metaDraft' => ['visibility' => 'public', 'affectedCount' => 1, 'card' => null],
                    'tableValues' => ['round' => 9],
                    'keys' => [['type' => 'table', 'id' => 1]],
                ],
            );
            self::fail('CARD_INVALID expected');
        } catch (CardInvalidException $exception) {
            self::assertSame('CARD_INVALID', $exception->getErrorCode());
        }
        self::assertSame(1, $failState['records']->getById(1)['version'] ?? 0);
        self::assertSame(0, $failState['records']->getById(1)['round'] ?? 0);
    }

    /**
     * Ошибка callback после частичных записей откатывает их и не меняет версию.
     *
     * @return void
     */
    public function testRollbackOnCallbackFailureAfterPartialWrites(): void
    {
        $state = $this->state('running', 1);
        $counterStore = new InMemoryOpenedRecords();
        $counterRepository = new CardCounterRepository($counterStore);
        $transaction = new class ($state['records'], $state['seats'], $counterStore) implements ITransactionRunner {
            public int $calls = 0;

            /**
             * @param InMemoryOpenedRecords $tableRecords Столы.
             * @param InMemoryOpenedRecords $seatRecords Стулья.
             * @param InMemoryOpenedRecords $counterRecords Счётчики.
             */
            public function __construct(
                private readonly InMemoryOpenedRecords $tableRecords,
                private readonly InMemoryOpenedRecords $seatRecords,
                private readonly InMemoryOpenedRecords $counterRecords,
            ) {
            }

            /**
             * @param Closure $work Работа.
             *
             * @return mixed Результат.
             */
            public function run(Closure $work): mixed
            {
                $this->calls++;
                $tableBefore = $this->tableRecords->getById(1);
                $seatBefore = $this->seatRecords->getById(1);
                try {
                    return $work();
                } catch (Throwable $exception) {
                    if ($tableBefore !== null) {
                        $this->tableRecords->update(1, ['version' => $tableBefore['version']]);
                    }

                    if ($seatBefore !== null) {
                        $this->seatRecords->update(1, ['deck_id' => $seatBefore['deck_id']]);
                    }

                    if ($this->counterRecords->getById(1) !== null) {
                        $this->counterRecords->delete(1);
                    }

                    throw $exception;
                }
            }
        };
        $runner = $this->runner($state, $transaction);
        try {
            $runner->run(
                new RequestActor(1, [], false),
                'cardTable.test',
                1,
                1,
                CardTableMutationPolicy::runningSeated(),
                static function ($table, $seat, $seats, $expected) use ($counterRepository, $state): array {
                    $counterRepository->add(CardCounterNew::fromNormalized([
                        'tableId' => 1,
                        'targetType' => CounterTargetType::TABLE,
                        'targetId' => 1,
                        'type' => 'hp',
                        'count' => 3,
                    ]));
                    (new CardTableSeatRepository($state['seats']))->update(1, ['deck_id' => 77]);
                    self::assertSame(1, $expected);

                    throw new CardTableDeniedException('fail after partial writes');
                },
            );
            self::fail('CARD_TABLE_DENIED expected');
        } catch (CardTableDeniedException $exception) {
            self::assertSame('CARD_TABLE_DENIED', $exception->getErrorCode());
        }
        self::assertSame(1, $transaction->calls);
        self::assertNull($counterStore->getById(1));
        self::assertNull($state['seats']->getById(1)['deck_id'] ?? null);
        self::assertSame(1, $state['records']->getById(1)['version'] ?? 0);
        self::assertSame(0, $state['conditional']->updates);
    }

    /**
     * Создаёт фейковое состояние стола/стула.
     *
     * @param string $status Статус.
     * @param int $version Версия.
     * @param bool $hostIsActor1 Хост ли актор 1.
     * @param bool $hotSeat Хот-сит режим.
     *
     * @return array{records: InMemoryOpenedRecords, seats: InMemoryOpenedRecords, conditional: object}
     */
    private function state(string $status, int $version, bool $hostIsActor1 = true, bool $hotSeat = false): array
    {
        $records = new InMemoryOpenedRecords([[
            'id' => 1,
            'host_id' => $hostIsActor1 ? 1 : 9,
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Стол',
            'status' => $status,
            'chat_id' => null,
            'version' => $version,
            'turn_seat_id' => 2,
            'round' => 0,
            'phase' => '',
            'hot_seat' => $hotSeat,
            'created_at' => DateTime::fromUnix(1),
            'updated_at' => DateTime::fromUnix(1),
        ]]);
        $seatRecords = new InMemoryOpenedRecords([
            [
                'id' => 1,
                'table_id' => 1,
                'position' => 1,
                'user_id' => 1,
                'reserved_user_id' => null,
                'deck_id' => null,
            ],
            [
                'id' => 2,
                'table_id' => 1,
                'position' => 2,
                'user_id' => 2,
                'reserved_user_id' => null,
                'deck_id' => null,
            ],
        ]);
        $conditional = new class ($records) implements IConditionalOpenedRecords {
            public int $updates = 0;

            /** @var array<string, mixed> */
            public array $lastValues = [];

            public bool $conflictNext = false;

            /**
             * @param InMemoryOpenedRecords $records Строки.
             */
            public function __construct(private readonly InMemoryOpenedRecords $records)
            {
            }

            /**
             * @param int $rowId Id.
             *
             * @return array<string, mixed>|null Строка.
             */
            public function getCurrentById(int $rowId): ?array
            {
                return $this->records->getById($rowId);
            }

            /**
             * @param int $rowId Id.
             * @param ConditionalCas $cas Условие.
             * @param array<string, mixed> $values Поля.
             *
             * @return bool Успех.
             */
            public function updateConditional(int $rowId, ConditionalCas $cas, array $values): bool
            {
                if ($this->conflictNext) {
                    $this->conflictNext = false;
                    $this->records->update($rowId, ['version' => $cas->expectedValue + 1]);

                    return false;
                }

                $row = $this->records->getById($rowId);
                if ($row === null || ($row[$cas->casField] ?? null) !== $cas->expectedValue) {
                    return false;
                }

                $this->updates++;
                $this->lastValues = $values;
                $this->records->update($rowId, array_merge($values, [$cas->casField => $cas->expectedValue + 1]));

                return true;
            }
        };

        return ['records' => $records, 'seats' => $seatRecords, 'conditional' => $conditional];
    }

    /**
     * Создаёт runner.
     *
     * @param array{records: InMemoryOpenedRecords, seats: InMemoryOpenedRecords, conditional: object} $state Состояние.
     * @param ITransactionRunner|null $transaction Транзакции (по умолчанию простой вызов).
     * @param IOpenedRecords|null $deliveryRecords Хранилище outbox.
     *
     * @return CardTableMutationRunner Runner.
     */
    private function runner(
        array $state,
        ?ITransactionRunner $transaction = null,
        ?IOpenedRecords $deliveryRecords = null,
    ): CardTableMutationRunner {
        $validator = new RuleSetManifestValidator();
        $manifestStore = new InMemoryOpenedRecords([[
            'id' => 1,
            'code' => 'dki',
            'manifest' => $validator->validateManifest(DkiManifest::data())->toArray(),
            'active' => true,
        ]]);
        $manifests = new RuleSetManifests(new CardRulesetRepository($manifestStore, $validator), $validator, new TypeSchemaMerger());
        $users = $this->createMock(IUserAccounts::class);
        $users->method('getByIds')->willReturn([]);
        $rules = new CardTableRules($manifests, $users);
        $tables = new CardTableRepository($state['records'], $state['conditional']);
        $seats = new CardTableSeatRepository($state['seats']);
        if ($transaction === null) {
            $transaction = new class () implements ITransactionRunner {
                /**
                 * @param Closure $work Работа.
                 *
                 * @return mixed Результат.
                 */
                public function run(Closure $work): mixed
                {
                    return $work();
                }
            };
        }
        $definitions = $this->createMock(ICardDefinitions::class);
        $definitions->method('findByIds')->willReturn([]);

        return new CardTableMutationRunner(
            $tables,
            $seats,
            $rules,
            $transaction,
            new CardTableCommandMetaFactory($definitions),
            new CardTableDeliveryRepository($deliveryRecords ?? new InMemoryOpenedRecords(), new CardTableDeliveryKeys()),
        );
    }

    /**
     * Ожидает CARD_NOT_FOUND.
     *
     * @param Closure(): void $action Действие.
     *
     * @return void
     */
    private function assertNotFound(Closure $action): void
    {
        try {
            $action();
            self::fail('CARD_NOT_FOUND expected');
        } catch (CardNotFoundException $exception) {
            self::assertSame('CARD_NOT_FOUND', $exception->getErrorCode());
        }
    }

    /**
     * Ожидает CARD_TABLE_DENIED.
     *
     * @param Closure(): void $action Действие.
     *
     * @return void
     */
    private function assertDenied(Closure $action): void
    {
        try {
            $action();
            self::fail('CARD_TABLE_DENIED expected');
        } catch (CardTableDeniedException $exception) {
            self::assertSame('CARD_TABLE_DENIED', $exception->getErrorCode());
        }
    }

    /**
     * Ожидает CARD_INVALID field=status.
     *
     * @param Closure(): void $action Действие.
     *
     * @return void
     */
    private function assertInvalidStatus(Closure $action): void
    {
        try {
            $action();
            self::fail('CARD_INVALID expected');
        } catch (CardInvalidException $exception) {
            self::assertSame('CARD_INVALID', $exception->getErrorCode());
            self::assertSame('status', $exception->getErrorDetails()['field'] ?? null);
        }
    }
}
