<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests\Fixture;

use Closure;
use Mifrial\Cards\Card\Tests\Fixture\InMemoryOpenedRecords;
use Mifrial\Cards\CardTable\Repository\CardTableRepository;
use Mifrial\Cards\CardTable\Repository\CardTableSeatRepository;
use Mifrial\Core\Kernel\Interface\Service\ITransactionRunner;
use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\SmartTable\Dto\ConditionalCas;
use Mifrial\Core\SmartTable\Interface\Service\IConditionalOpenedRecords;

/**
 * In-memory стол, стулья и репозитории для unit-тестов шага 7.
 */
final class CardTableInMemoryState
{
    public InMemoryOpenedRecords $tableRecords;

    public InMemoryOpenedRecords $seatRecords;

    public IConditionalOpenedRecords $conditional;

    public ITransactionRunner $transaction;

    /**
     * Создаёт состояние с одним столом и тремя стульями.
     *
     * @return void
     */
    public function __construct()
    {
        $this->tableRecords = new InMemoryOpenedRecords([[
            'id' => 1,
            'host_id' => 1,
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Стол',
            'status' => 'running',
            'chat_id' => null,
            'version' => 3,
            'turn_seat_id' => 1,
            'round' => 0,
            'phase' => '',
            'hot_seat' => false,
            'created_at' => DateTime::fromUnix(1),
            'updated_at' => DateTime::fromUnix(1),
        ]]);
        $this->seatRecords = new InMemoryOpenedRecords([
            ['id' => 1, 'table_id' => 1, 'position' => 1, 'user_id' => 1, 'reserved_user_id' => null, 'deck_id' => null],
            ['id' => 2, 'table_id' => 1, 'position' => 2, 'user_id' => 2, 'reserved_user_id' => null, 'deck_id' => null],
            ['id' => 3, 'table_id' => 1, 'position' => 3, 'user_id' => null, 'reserved_user_id' => 3, 'deck_id' => null],
        ]);
        $records = $this->tableRecords;
        $this->conditional = new class ($records) implements IConditionalOpenedRecords {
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
                $row = $this->records->getById($rowId);
                if ($row === null || ($row[$cas->casField] ?? null) !== $cas->expectedValue) {
                    return false;
                }

                $this->records->update($rowId, array_merge($values, [$cas->casField => $cas->expectedValue + 1]));

                return true;
            }
        };
        $this->transaction = new class () implements ITransactionRunner {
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

    /**
     * Репозиторий столов.
     *
     * @return CardTableRepository Репозиторий.
     */
    public function tables(): CardTableRepository
    {
        return new CardTableRepository($this->tableRecords, $this->conditional);
    }

    /**
     * Репозиторий стульев.
     *
     * @return CardTableSeatRepository Репозиторий.
     */
    public function seats(): CardTableSeatRepository
    {
        return new CardTableSeatRepository($this->seatRecords);
    }
}
