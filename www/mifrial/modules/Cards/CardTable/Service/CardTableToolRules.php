<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Dto\ManifestTokenType;
use Mifrial\Cards\Card\Dto\ManifestZone;
use Mifrial\Cards\Card\Dto\RuleSetRecord;
use Mifrial\Cards\Card\Enum\CardForm;
use Mifrial\Cards\Card\Enum\ZoneKind;
use Mifrial\Cards\Card\Enum\ZoneVisibility;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\CardSet\Dto\CardDefinitionRecord;
use Mifrial\Cards\CardSet\Dto\CardSetRecord;
use Mifrial\Cards\CardTable\Constant\CardTableLimits;
use Mifrial\Cards\CardTable\Dto\CardInstanceRecord;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Dto\CardZoneRecord;
use Mifrial\Cards\CardTable\Enum\CounterTargetType;

/**
 * Stateless-правила нейтральных инструментов стола без знания конкретных систем.
 */
final class CardTableToolRules
{
    /**
     * Создаёт правила.
     *
     * @param IRuleSetManifests $manifests Манифесты систем правил.
     *
     * @return void
     */
    public function __construct(
        private readonly IRuleSetManifests $manifests,
    ) {
    }

    /**
     * Ищет тип жетона в манифесте.
     *
     * @param RuleSetRecord $record Система правил.
     * @param string $code Код типа.
     *
     * @return ManifestTokenType|null Тип или null.
     */
    public function findTokenType(RuleSetRecord $record, string $code): ?ManifestTokenType
    {
        foreach ($record->getManifest()->getTokenTypes() as $tokenType) {
            if ($tokenType->getCode() === $code) {
                return $tokenType;
            }
        }

        return null;
    }

    /**
     * Проверяет запись активного типа счётчика.
     *
     * @param RuleSetRecord $record Система правил.
     * @param string $raw Сырой код.
     *
     * @return string Нормализованный код.
     */
    public function normalizeCounterType(RuleSetRecord $record, string $raw): string
    {
        $type = $this->normalizeCounterTypeCode($raw, 'type');
        $tokenType = $this->findTokenType($record, $type);
        if (!$tokenType instanceof ManifestTokenType || !$tokenType->isActive()) {
            throw new CardInvalidException('Card counter type is invalid', null, ['field' => 'type']);
        }

        return $type;
    }

    /**
     * Нормализует код типа счётчика без проверки манифеста.
     *
     * @param string $raw Сырой код.
     * @param string $field Поле ошибки.
     *
     * @return string Нормализованный код.
     */
    public function normalizeCounterTypeCode(string $raw, string $field = 'type'): string
    {
        $type = trim($raw);
        if ($type === '' || mb_strlen($type, 'UTF-8') > CardTableLimits::COUNTER_TYPE_MAX) {
            throw new CardInvalidException('Card counter type is invalid', null, ['field' => $field]);
        }

        return $type;
    }

    /**
     * Проверяет число счётчика.
     *
     * @param mixed $raw Сырое значение.
     * @param string $field Поле ошибки.
     *
     * @return int Нормализованное число.
     */
    public function normalizeCounterCount(mixed $raw, string $field = 'count'): int
    {
        if (
            !is_int($raw)
            || $raw < 0
            || $raw > CardTableLimits::MAX_COUNTER_COUNT
        ) {
            throw new CardInvalidException('Card counter count is invalid', null, ['field' => $field]);
        }

        return $raw;
    }

    /**
     * Проверяет дельту счётчика.
     *
     * @param mixed $raw Сырое значение.
     * @param string $field Поле ошибки.
     *
     * @return int Нормализованная дельта.
     */
    public function normalizeCounterDelta(mixed $raw, string $field = 'delta'): int
    {
        if (
            !is_int($raw)
            || $raw < -CardTableLimits::MAX_COUNTER_DELTA
            || $raw > CardTableLimits::MAX_COUNTER_DELTA
        ) {
            throw new CardInvalidException('Card counter delta is invalid', null, ['field' => $field]);
        }

        return $raw;
    }

    /**
     * Нормализует id цели счётчика.
     *
     * @param CounterTargetType $targetType Вид цели.
     * @param int|null $targetId Сырой id.
     * @param int $tableId Стол.
     *
     * @return int Нормализованный id.
     */
    public function normalizeTargetId(CounterTargetType $targetType, ?int $targetId, int $tableId): int
    {
        if ($targetType === CounterTargetType::TABLE) {
            if ($targetId === null || $targetId === $tableId) {
                return $tableId;
            }

            throw new CardInvalidException('Card counter target is invalid', null, ['field' => 'targetId']);
        }

        if ($targetId === null) {
            throw new CardInvalidException('Card counter target is required', null, ['field' => 'targetId']);
        }

        return $targetId;
    }

    /**
     * Нормализует номер раунда.
     *
     * @param mixed $raw Сырое значение.
     *
     * @return int Номер.
     */
    public function normalizeRound(mixed $raw): int
    {
        if (!is_int($raw) || $raw < 0 || $raw > CardTableLimits::MAX_ROUND) {
            throw new CardInvalidException('Card table round is invalid', null, ['field' => 'round']);
        }

        return $raw;
    }

    /**
     * Нормализует подпись фазы.
     *
     * @param string $raw Сырая подпись.
     *
     * @return string Подпись после trim.
     */
    public function normalizePhase(string $raw): string
    {
        $phase = trim($raw);
        if (mb_strlen($phase, 'UTF-8') > CardTableLimits::PHASE_MAX) {
            throw new CardInvalidException('Card table phase is invalid', null, ['field' => 'phase']);
        }

        return $phase;
    }

    /**
     * Проверяет явную позицию.
     *
     * @param int $position Позиция.
     * @param string $field Поле ошибки.
     *
     * @return int Позиция.
     */
    public function assertPosition(int $position, string $field = 'position'): int
    {
        if ($position < 0 || $position > CardTableLimits::MAX_POSITION) {
            throw new CardInvalidException('Card position is invalid', null, ['field' => $field]);
        }

        return $position;
    }

    /**
     * Позиция добавления в конец списка карт.
     *
     * @param array<int, CardInstanceRecord> $cards Карты зоны.
     * @param string $field Поле ошибки переполнения.
     *
     * @return int Новая позиция.
     */
    public function appendPosition(array $cards, string $field): int
    {
        $max = null;
        foreach ($cards as $card) {
            if ($max === null || $card->getPosition() > $max) {
                $max = $card->getPosition();
            }
        }

        $position = $max === null ? 0 : $max + 1;
        if ($position > CardTableLimits::MAX_POSITION) {
            throw new CardInvalidException('Card position overflow', null, ['field' => $field]);
        }

        return $position;
    }

    /**
     * Нормализует состояние карты при переносе в целевую зону.
     *
     * @param CardInstanceRecord $card Карта.
     * @param CardZoneRecord $target Зона.
     * @param ManifestZone $manifestZone Объявление зоны.
     *
     * @return array<string, mixed> Поля состояния.
     */
    public function normalizeMoveState(
        CardInstanceRecord $card,
        CardZoneRecord $target,
        ManifestZone $manifestZone,
    ): array {
        $state = [
            'owner_seat_id' => $card->getOwnerSeatId(),
            'face_up' => $card->isFaceUp(),
            'rotated' => $card->isRotated(),
        ];
        if ($target->getSeatId() !== null) {
            $state['controller_seat_id'] = $target->getSeatId();
            if ($manifestZone->getKind() === ZoneKind::HAND) {
                $state['face_up'] = false;
                $state['rotated'] = false;
            }

            return $state;
        }

        if ($manifestZone->getKind() === ZoneKind::DECK) {
            $state['face_up'] = false;
            $state['controller_seat_id'] = null;

            return $state;
        }

        $state['controller_seat_id'] = $card->getControllerSeatId();

        return $state;
    }

    /**
     * Приватна ли зона для метаданных команды.
     *
     * @param ManifestZone|null $manifestZone Объявление.
     * @param CardZoneRecord $zone Зона.
     *
     * @return bool Признак.
     */
    public function isPrivateZone(?ManifestZone $manifestZone, CardZoneRecord $zone): bool
    {
        if ($zone->getSeatId() === null) {
            return $manifestZone?->getVisibility() === ZoneVisibility::PRIVATE;
        }

        if ($manifestZone === null) {
            return true;
        }

        return $manifestZone->getKind() === ZoneKind::HAND
            || $manifestZone->getVisibility() === ZoneVisibility::PRIVATE;
    }

    /**
     * Видна ли карта всем участникам лицом в момент команды.
     *
     * @param CardInstanceRecord $card Карта.
     * @param CardZoneRecord $zone Зона.
     * @param ManifestZone|null $manifestZone Объявление.
     * @param bool|null $faceUpOverride Лицом вверх после команды.
     *
     * @return bool Признак.
     */
    public function isPublicCardFace(
        CardInstanceRecord $card,
        CardZoneRecord $zone,
        ?ManifestZone $manifestZone,
        ?bool $faceUpOverride = null,
    ): bool {
        if (!($faceUpOverride ?? $card->isFaceUp()) && !($manifestZone?->hasPublicFace() ?? false)) {
            return false;
        }

        if ($zone->getSeatId() === null) {
            return $manifestZone === null || $manifestZone->getVisibility() === ZoneVisibility::PUBLIC;
        }

        if ($manifestZone === null) {
            return false;
        }

        return $manifestZone->getKind() !== ZoneKind::HAND
            && $manifestZone->getVisibility() !== ZoneVisibility::PRIVATE;
    }

    /**
     * Проверяет пригодность определения и набора для создания фишки.
     *
     * @param CardTableRecord $table Стол.
     * @param RuleSetRecord $record Система правил.
     * @param CardDefinitionRecord $definition Определение.
     * @param CardSetRecord $set Набор.
     *
     * @return void
     */
    public function assertTokenDefinition(
        CardTableRecord $table,
        RuleSetRecord $record,
        CardDefinitionRecord $definition,
        CardSetRecord $set,
    ): void {
        if (!$definition->isActive() || !$set->isActive() || $set->getRuleset() !== $table->getRuleset()) {
            throw new CardInvalidException(
                'Card definition cannot be used as token',
                null,
                ['field' => 'definitionId'],
            );
        }

        if ($definition->getForm() !== CardForm::TYPED) {
            return;
        }

        $types = [];
        foreach ($record->getManifest()->getTypes() as $type) {
            if ($type->isActive()) {
                $types[$type->getCode()] = true;
            }
        }

        foreach ($definition->getTypes() as $typeCode) {
            if (!isset($types[$typeCode])) {
                throw new CardInvalidException('Card token type is inactive', null, ['field' => 'definitionId']);
            }
        }

        try {
            $this->manifests->resolveTypesForManifest($record->getManifest(), $definition->getTypes(), []);
        } catch (CardInvalidException $exception) {
            throw new CardInvalidException('Card token types are invalid', $exception, ['field' => 'definitionId']);
        }
    }

    /**
     * Проверяет, что у исходного экземпляра есть определение.
     *
     * @param CardInstanceRecord $source Исходник.
     *
     * @return void
     */
    public function assertTokenSource(CardInstanceRecord $source): void
    {
        if ($source->getDefinitionId() === null) {
            throw new CardInvalidException('Card source has no definition', null, ['field' => 'sourceInstanceId']);
        }
    }
}
