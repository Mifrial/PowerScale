<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Cards\CardTable\Dto\CardTableMutationPolicy;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSeatRecord;
use Mifrial\Cards\CardTable\Exception\CardTableConflictException;
use Mifrial\Cards\CardTable\Exception\CardTableDeniedException;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableProgress;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Сценарии раунда и подписи фазы стола.
 */
final class CardTableProgress implements ICardTableProgress
{
    /**
     * Создаёт сценарий.
     *
     * @param CardTableMutationRunner $runner Каркас мутаций.
     * @param CardTableToolRules $toolRules Правила инструментов.
     *
     * @return void
     */
    public function __construct(
        private readonly CardTableMutationRunner $runner,
        private readonly CardTableToolRules $toolRules,
    ) {
    }

    /**
     * Меняет номер раунда.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param mixed $round Номер.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function setRound(
        RequestActor $actor,
        int $tableId,
        mixed $round,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.setRound',
            $tableId,
            $expectedVersion,
            CardTableMutationPolicy::runningSeated(),
            function (
                CardTableRecord $table,
                ?CardTableSeatRecord $seat,
                array $_seats,
                int $expected,
            ) use (
                $actor,
                $round,
            ): array {
                unset($_seats);
                $this->assertProgressRight($table, $seat, $actor);
                $normalized = $this->toolRules->normalizeRound($round);
                $this->assertVersion($table, $expected);

                return [
                    'metaDraft' => [
                        'visibility' => 'public',
                        'affectedCount' => 1,
                        'card' => null,
                        'details' => ['round' => $normalized],
                    ],
                    'tableValues' => ['round' => $normalized],
                    'keys' => [['type' => 'table', 'id' => $table->getId()]],
                ];
            },
            $seatId,
        );
    }

    /**
     * Меняет подпись фазы.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param string $phase Подпись.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function setPhase(
        RequestActor $actor,
        int $tableId,
        string $phase,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.setPhase',
            $tableId,
            $expectedVersion,
            CardTableMutationPolicy::runningSeated(),
            function (
                CardTableRecord $table,
                ?CardTableSeatRecord $seat,
                array $_seats,
                int $expected,
            ) use (
                $actor,
                $phase,
            ): array {
                unset($_seats);
                $this->assertProgressRight($table, $seat, $actor);
                $normalized = $this->toolRules->normalizePhase($phase);
                $this->assertVersion($table, $expected);

                return [
                    'metaDraft' => [
                        'visibility' => 'public',
                        'affectedCount' => 1,
                        'card' => null,
                        'details' => ['phase' => $normalized],
                    ],
                    'tableValues' => ['phase' => $normalized],
                    'keys' => [['type' => 'table', 'id' => $table->getId()]],
                ];
            },
            $seatId,
        );
    }

    /**
     * Проверяет право хоста или текущего игрока хода.
     *
     * @param CardTableRecord $table Стол.
     * @param CardTableSeatRecord|null $seat Стул.
     * @param RequestActor $actor Актор.
     *
     * @return void
     */
    private function assertProgressRight(CardTableRecord $table, ?CardTableSeatRecord $seat, RequestActor $actor): void
    {
        if (!$seat instanceof CardTableSeatRecord) {
            throw new CardTableDeniedException('Only seated actor may run commands');
        }

        if ($table->getHostId() === $actor->getUserId() || $table->getTurnSeatId() === $seat->getId()) {
            return;
        }

        throw new CardTableDeniedException('Only host or turn player may change progress');
    }

    /**
     * Проверяет версию стола.
     *
     * @param CardTableRecord $table Стол.
     * @param int $expected Ожидаемая версия.
     *
     * @return void
     */
    private function assertVersion(CardTableRecord $table, int $expected): void
    {
        if ($table->getVersion() !== $expected) {
            throw new CardTableConflictException($expected, $table->getVersion());
        }
    }
}
