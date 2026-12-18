<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Dto\ManifestZone;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardTable\Dto\CardInstanceRecord;
use Mifrial\Cards\CardTable\Dto\CardOverrideNew;
use Mifrial\Cards\CardTable\Dto\CardOverridePatch;
use Mifrial\Cards\CardTable\Dto\CardOverrideRecord;
use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Cards\CardTable\Dto\CardTableMutationPolicy;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSeatRecord;
use Mifrial\Cards\CardTable\Dto\CardZoneRecord;
use Mifrial\Cards\CardTable\Exception\CardTableDeniedException;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableOverrides;
use Mifrial\Cards\CardTable\Repository\CardInstanceRepository;
use Mifrial\Cards\CardTable\Repository\CardOverrideRepository;
use Mifrial\Cards\CardTable\Repository\CardZoneRepository;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Сценарии установки и снятия оверрайдов полей экземпляра.
 */
final class CardTableOverrides implements ICardTableOverrides
{
    /**
     * Создаёт сценарий.
     *
     * @param CardTableMutationRunner $runner Каркас мутаций.
     * @param CardTableRules $rules Правила.
     * @param CardTableZoneResolver $zoneResolver Резолвер зон.
     * @param CardTableToolRules $toolRules Правила инструментов.
     * @param CardTableOverrideRules $overrideRules Правила оверрайдов.
     * @param CardZoneRepository $zones Зоны.
     * @param CardInstanceRepository $instances Экземпляры.
     * @param CardOverrideRepository $overrides Оверрайды.
     *
     * @return void
     */
    public function __construct(
        private readonly CardTableMutationRunner $runner,
        private readonly CardTableRules $rules,
        private readonly CardTableZoneResolver $zoneResolver,
        private readonly CardTableToolRules $toolRules,
        private readonly CardTableOverrideRules $overrideRules,
        private readonly CardZoneRepository $zones,
        private readonly CardInstanceRepository $instances,
        private readonly CardOverrideRepository $overrides,
    ) {
    }

    /**
     * Устанавливает оверрайд.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $cardId Экземпляр.
     * @param string $field Код поля.
     * @param mixed $value Значение.
     * @param string $until Срок.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function setOverride(
        RequestActor $actor,
        int $tableId,
        int $cardId,
        string $field,
        mixed $value,
        string $until,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.setOverride',
            $tableId,
            $expectedVersion,
            CardTableMutationPolicy::runningSeated(),
            function (
                CardTableRecord $table,
                ?CardTableSeatRecord $seat,
                array $_seats,
                int $expected,
            ) use (
                $cardId,
                $field,
                $value,
                $until,
            ): array {
                unset($_seats);
                $seat = $this->requireSeat($seat);
                $card = $this->requireCard($table->getId(), $cardId);
                $zone = $this->requireZone($table->getId(), $card->getZoneId());
                $manifestZone = $this->zoneResolver->requireManifestZone($table, $zone);
                if (!$this->rules->canActOnCard($card, $manifestZone, $zone, $seat)) {
                    throw new CardTableDeniedException('Card access is denied', null, ['field' => 'cardId']);
                }

                $manifestRecord = $this->rules->getManifestRecord($table->getRuleset());
                $normalized = $this->overrideRules->normalizeOverride(
                    $manifestRecord,
                    $card->getDefinitionId(),
                    $card->isToken(),
                    $field,
                    $value,
                    $until,
                );
                $this->rules->assertVersion($table, $expected);
                $existing = $this->overrides->getByInstanceAndField($card->getId(), $normalized['field']);
                if ($existing instanceof CardOverrideRecord) {
                    $this->overrides->update(
                        $existing->getId(),
                        CardOverridePatch::forValue($normalized['value'], $normalized['until']),
                    );
                } else {
                    $this->overrides->add(CardOverrideNew::fromNormalized([
                        'instanceId' => $card->getId(),
                        'field' => $normalized['field'],
                        'value' => $normalized['value'],
                        'until' => $normalized['until'],
                    ]));
                }

                return [
                    'metaDraft' => $this->metaDraft($card, $zone, $manifestZone, 1, $normalized['field']),
                    'tableValues' => [],
                    'keys' => $this->deliveryKeys($card, $zone),
                ];
            },
            $seatId,
        );
    }

    /**
     * Снимает оверрайд.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $cardId Экземпляр.
     * @param string $field Код поля.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function removeOverride(
        RequestActor $actor,
        int $tableId,
        int $cardId,
        string $field,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.removeOverride',
            $tableId,
            $expectedVersion,
            CardTableMutationPolicy::runningSeated(),
            function (
                CardTableRecord $table,
                ?CardTableSeatRecord $seat,
                array $_seats,
                int $expected,
            ) use (
                $cardId,
                $field,
            ): array {
                unset($_seats);
                $seat = $this->requireSeat($seat);
                $card = $this->requireCard($table->getId(), $cardId);
                $zone = $this->requireZone($table->getId(), $card->getZoneId());
                $manifestZone = $this->zoneResolver->requireManifestZone($table, $zone);
                if (!$this->rules->canActOnCard($card, $manifestZone, $zone, $seat)) {
                    throw new CardTableDeniedException('Card access is denied', null, ['field' => 'cardId']);
                }

                $normalizedField = $this->overrideRules->normalizeFieldCode($field);
                $this->rules->assertVersion($table, $expected);
                $existing = $this->overrides->getByInstanceAndField($card->getId(), $normalizedField);
                $affected = 0;
                if ($existing instanceof CardOverrideRecord) {
                    $this->overrides->delete($existing->getId());
                    $affected = 1;
                }

                return [
                    'metaDraft' => $this->metaDraft($card, $zone, $manifestZone, $affected, $normalizedField),
                    'tableValues' => [],
                    'keys' => $this->deliveryKeys($card, $zone),
                ];
            },
            $seatId,
        );
    }

    /**
     * Требует занятый стул.
     *
     * @param CardTableSeatRecord|null $seat Стул.
     *
     * @return CardTableSeatRecord Стул.
     */
    private function requireSeat(?CardTableSeatRecord $seat): CardTableSeatRecord
    {
        if (!$seat instanceof CardTableSeatRecord) {
            throw new CardTableDeniedException('Only seated actor may run commands');
        }

        return $seat;
    }

    /**
     * Экземпляр стола.
     *
     * @param int $tableId Стол.
     * @param int $cardId Экземпляр.
     *
     * @return CardInstanceRecord Экземпляр.
     */
    private function requireCard(int $tableId, int $cardId): CardInstanceRecord
    {
        try {
            $card = $this->instances->getById($cardId);
        } catch (CardNotFoundException) {
            throw new CardNotFoundException('Card instance was not found');
        }

        $this->requireZone($tableId, $card->getZoneId());

        return $card;
    }

    /**
     * Зона стола.
     *
     * @param int $tableId Стол.
     * @param int $zoneId Зона.
     *
     * @return CardZoneRecord Зона.
     */
    private function requireZone(int $tableId, int $zoneId): CardZoneRecord
    {
        try {
            $zone = $this->zones->getById($zoneId);
        } catch (CardNotFoundException) {
            throw new CardNotFoundException('Card zone was not found');
        }

        if ($zone->getTableId() !== $tableId) {
            throw new CardNotFoundException('Card zone was not found');
        }

        return $zone;
    }

    /**
     * Ключи outbox карты и её зоны/стула.
     *
     * @param CardInstanceRecord $card Карта.
     * @param CardZoneRecord $zone Зона.
     *
     * @return array<int, array{type: string, id: int}> Ключи.
     */
    private function deliveryKeys(CardInstanceRecord $card, CardZoneRecord $zone): array
    {
        $keys = [
            ['type' => 'card', 'id' => $card->getId()],
            ['type' => 'zone', 'id' => $zone->getId()],
        ];
        if ($zone->getSeatId() !== null) {
            $keys[] = ['type' => 'seat', 'id' => $zone->getSeatId()];
        }

        return $keys;
    }

    /**
     * Черновик метаданных команды.
     *
     * @param CardInstanceRecord $card Карта.
     * @param CardZoneRecord $zone Зона.
     * @param ManifestZone $manifestZone Объявление.
     * @param int $affectedCount Число затронутых.
     * @param string $field Код поля оверрайда.
     *
     * @return array<string, mixed> Черновик.
     */
    private function metaDraft(
        CardInstanceRecord $card,
        CardZoneRecord $zone,
        ManifestZone $manifestZone,
        int $affectedCount,
        string $field,
    ): array {
        $isPrivate = $this->toolRules->isPrivateZone($manifestZone, $zone);
        $publicFace = !$isPrivate && $this->toolRules->isPublicCardFace($card, $zone, $manifestZone);

        return [
            'visibility' => $isPrivate ? 'private' : 'public',
            'affectedCount' => $affectedCount,
            'card' => [
                'id' => $card->getId(),
                'definitionId' => $card->getDefinitionId(),
                'publicFace' => $publicFace,
            ],
            'details' => ['field' => $field],
        ];
    }
}
