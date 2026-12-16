<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Service;

use Mifrial\Cards\Card\Constant\RuleSetManifestSchema;
use Mifrial\Cards\Card\Dto\ManifestStarting;
use Mifrial\Cards\Card\Enum\StartingSource;
use Mifrial\Cards\Card\Exception\RuleSetManifestInvalidException;

/**
 * Проверяет стартовое наполнение зоны по схеме манифеста.
 */
final class ManifestStartingValidator
{
    /**
     * Проверяет объект starting.
     *
     * @param mixed $raw Сырое значение starting.
     * @param string $label Путь для сообщения.
     *
     * @return ManifestStarting Старт зоны.
     *
     * @throws RuleSetManifestInvalidException Если форма неверна.
     */
    public function validate(mixed $raw, string $label): ManifestStarting
    {
        $map = ManifestPayload::requireMap($raw, $label);
        ManifestPayload::assertExactKeys(
            $map,
            RuleSetManifestSchema::STARTING_KEYS,
            ['source'],
            $label,
        );
        $source = ManifestPayload::requireEnum($map, 'source', RuleSetManifestSchema::STARTING_SOURCES, $label);

        return match ($source) {
            StartingSource::NONE->value => $this->validateNone($map, $label),
            StartingSource::SEAT_DECK->value => $this->validateSeatDeck($map, $label),
            StartingSource::DRAW_FROM_DECK->value => $this->validateDrawFromDeck($map, $label),
            default => $this->validateManual($map, $label),
        };
    }

    /**
     * Проверяет source none.
     *
     * @param array<string, mixed> $map Объект starting.
     * @param string $label Путь.
     *
     * @return ManifestStarting Старт.
     */
    private function validateNone(array $map, string $label): ManifestStarting
    {
        ManifestPayload::assertExactKeys($map, ['source'], ['source'], $label . '.starting');

        return new ManifestStarting(StartingSource::NONE);
    }

    /**
     * Проверяет source seatDeck.
     *
     * @param array<string, mixed> $map Объект starting.
     * @param string $label Путь.
     *
     * @return ManifestStarting Старт.
     */
    private function validateSeatDeck(array $map, string $label): ManifestStarting
    {
        ManifestPayload::assertExactKeys($map, ['source', 'shuffle'], ['source', 'shuffle'], $label . '.starting');

        return new ManifestStarting(
            StartingSource::SEAT_DECK,
            shuffle: ManifestPayload::requireBool($map, 'shuffle', $label . '.starting'),
        );
    }

    /**
     * Проверяет source drawFromDeck.
     *
     * @param array<string, mixed> $map Объект starting.
     * @param string $label Путь.
     *
     * @return ManifestStarting Старт.
     */
    private function validateDrawFromDeck(array $map, string $label): ManifestStarting
    {
        ManifestPayload::assertExactKeys($map, ['source', 'count'], ['source', 'count'], $label . '.starting');
        $count = ManifestPayload::requireInt(
            $map,
            'count',
            $label . '.starting',
            RuleSetManifestSchema::MIN_DRAW_COUNT,
            RuleSetManifestSchema::MAX_DRAW_COUNT,
        );

        return new ManifestStarting(StartingSource::DRAW_FROM_DECK, count: $count);
    }

    /**
     * Проверяет source manual.
     *
     * @param array<string, mixed> $map Объект starting.
     * @param string $label Путь.
     *
     * @return ManifestStarting Старт.
     *
     * @throws RuleSetManifestInvalidException Если min больше max.
     */
    private function validateManual(array $map, string $label): ManifestStarting
    {
        ManifestPayload::assertExactKeys(
            $map,
            ['source', 'min', 'max'],
            ['source', 'min', 'max'],
            $label . '.starting',
        );
        $min = ManifestPayload::requireInt(
            $map,
            'min',
            $label . '.starting',
            0,
            RuleSetManifestSchema::MAX_MANUAL_VALUE,
        );
        $max = ManifestPayload::requireInt(
            $map,
            'max',
            $label . '.starting',
            0,
            RuleSetManifestSchema::MAX_MANUAL_VALUE,
        );
        if ($min > $max) {
            throw new RuleSetManifestInvalidException(
                $label . '.starting min cannot exceed max',
            );
        }

        return new ManifestStarting(StartingSource::MANUAL, min: $min, max: $max);
    }
}
