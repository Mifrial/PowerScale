<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Cards\CardTable\Dto\CardTableMutationPolicy;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSeatRecord;
use Mifrial\Cards\CardTable\Exception\CardTableConflictException;
use Mifrial\Cards\CardTable\Exception\CardTableDeniedException;
use Mifrial\Cards\CardTable\Repository\CardTableDeliveryRepository;
use Mifrial\Cards\CardTable\Repository\CardTableRepository;
use Mifrial\Cards\CardTable\Repository\CardTableSeatRepository;
use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Service\ITransactionRunner;
use Mifrial\Core\Kernel\Value\DateTime;

/**
 * Единый каркас мутации стола с политикой проверок и CAS в одной транзакции.
 */
final class CardTableMutationRunner
{
    /**
     * Создаёт runner мутаций.
     *
     * @param CardTableRepository $tables Столы.
     * @param CardTableSeatRepository $seats Стулья.
     * @param CardTableRules $rules Правила.
     * @param ITransactionRunner $transactionRunner Транзакции.
     * @param CardTableCommandMetaFactory $metaFactory Фабрика меты.
     * @param CardTableDeliveryRepository $delivery Outbox-строки доставки.
     *
     * @return void
     */
    public function __construct(
        private readonly CardTableRepository $tables,
        private readonly CardTableSeatRepository $seats,
        private readonly CardTableRules $rules,
        private readonly ITransactionRunner $transactionRunner,
        private readonly CardTableCommandMetaFactory $metaFactory,
        private readonly CardTableDeliveryRepository $delivery,
    ) {
    }

    /**
     * Выполняет мутацию по политике.
     *
     * @param RequestActor $actor Актор.
     * @param string $action Код действия.
     * @param int $tableId Стол.
     * @param int $expectedVersion Ожидаемая версия.
     * @param CardTableMutationPolicy $policy Политика.
     * @param callable $work Callback возвращает metaDraft, tableValues и keys.
     * @param int|null $seatId Запрошенный активный стул.
     *
     * @return CardTableCommandMeta Метаданные команды.
     */
    public function run(
        RequestActor $actor,
        string $action,
        int $tableId,
        int $expectedVersion,
        CardTableMutationPolicy $policy,
        callable $work,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->transactionRunner->run(function () use (
            $actor,
            $action,
            $tableId,
            $expectedVersion,
            $policy,
            $work,
            $seatId,
        ): CardTableCommandMeta {
            [$table, $seat, $seats] = $this->requireContext($actor, $tableId, $policy, $seatId);
            $result = $work($table, $seat, $seats, $expectedVersion);
            $keys = $result['keys'] ?? null;
            if (!is_array($keys)) {
                throw new CardInvalidException('Card table mutation keys are required');
            }

            $tableValues = is_array($result['tableValues'] ?? null) ? $result['tableValues'] : [];
            $tableValues['updated_at'] = DateTime::now();
            $this->updateConditional($tableId, $expectedVersion, $tableValues);
            $this->delivery->add($tableId, $expectedVersion + 1, $keys);
            $draft = is_array($result['metaDraft'] ?? null) ? $result['metaDraft'] : [];

            return $this->metaFactory->forCommand($actor, $action, $tableId, $expectedVersion + 1, $draft);
        });
    }

    /**
     * Проверяет существование, роль, стул, статус и hostOnly.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param CardTableMutationPolicy $policy Политика.
     * @param int|null $seatId Запрошенный активный стул.
     *
     * @return array{0: CardTableRecord, 1: CardTableSeatRecord|null, 2: array<int, CardTableSeatRecord>} Контекст.
     */
    private function requireContext(
        RequestActor $actor,
        int $tableId,
        CardTableMutationPolicy $policy,
        ?int $seatId,
    ): array {
        $table = $this->tables->getCurrentConditional($tableId);
        if (!$table instanceof CardTableRecord) {
            throw new CardNotFoundException('Card table was not found');
        }

        $seats = $this->seats->findByTableId($tableId);
        $relation = $this->rules->getRelation($table, $seats, $actor->getUserId());
        if ($relation === 'none') {
            throw new CardNotFoundException('Card table was not found');
        }

        if (!in_array($relation, $policy->getAllowedRelations(), true)) {
            throw new CardTableDeniedException();
        }

        $resolution = $this->rules->resolveActiveSeat($table, $seats, $actor, $seatId);
        $seat = $resolution->getSeat();
        $seatRequirement = $policy->getSeatRequirement();
        if ($seatRequirement === 'required' && !$seat instanceof CardTableSeatRecord) {
            throw new CardTableDeniedException('Only seated actor may run commands');
        }

        if ($seatRequirement === 'optional' && $relation === 'seat' && !$seat instanceof CardTableSeatRecord) {
            throw new CardTableDeniedException('Only seated actor may run commands');
        }

        if ($policy->isHostOnly() && $table->getHostId() !== $actor->getUserId()) {
            throw new CardTableDeniedException('Only host may run command');
        }

        $requiredStatus = $policy->getRequiredStatus();
        if ($requiredStatus !== null) {
            $this->rules->assertStatus($table, $requiredStatus);
        }

        return [$table, $seat, $seats];
    }

    /**
     * Условно обновляет версию/updated_at или бросает конфликт.
     *
     * @param int $tableId Стол.
     * @param int $expectedVersion Ожидаемая версия.
     * @param array<string, mixed> $values Поля.
     *
     * @return void
     */
    private function updateConditional(int $tableId, int $expectedVersion, array $values): void
    {
        if ($this->tables->updateConditional($tableId, $expectedVersion, $values)) {
            return;
        }

        $current = $this->tables->getCurrentConditional($tableId);
        throw new CardTableConflictException($expectedVersion, $current?->getVersion() ?? $expectedVersion + 1);
    }
}
