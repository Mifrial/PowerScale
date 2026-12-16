<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Service;

use Mifrial\Cards\Card\Constant\RuleSetManifestSchema;
use Mifrial\Cards\Card\Dto\ManifestDeck;
use Mifrial\Cards\Card\Dto\ManifestDeckSection;
use Mifrial\Cards\Card\Dto\ManifestZone;
use Mifrial\Cards\Card\Enum\ZoneScope;
use Mifrial\Cards\Card\Exception\RuleSetManifestInvalidException;

/**
 * Проверяет описание состава колоды режима манифеста.
 */
final class ManifestDeckValidator
{
    /**
     * Проверяет deck режима.
     *
     * @param mixed $raw Сырое значение.
     * @param string $label Путь.
     * @param array<int, ManifestZone> $zones Зоны режима.
     *
     * @return ManifestDeck Описание колоды.
     */
    public function validate(mixed $raw, string $label, array $zones): ManifestDeck
    {
        $map = ManifestPayload::requireMap($raw, $label);
        ManifestPayload::assertExactKeys(
            $map,
            RuleSetManifestSchema::DECK_KEYS,
            RuleSetManifestSchema::DECK_REQUIRED_KEYS,
            $label,
        );
        $rawSections = ManifestPayload::requireList(
            $map['sections'],
            $label . '.sections',
            1,
            RuleSetManifestSchema::MAX_DECK_SECTIONS,
        );
        $zoneByCode = [];
        foreach ($zones as $zone) {
            $zoneByCode[$zone->getCode()] = $zone;
        }

        $sections = [];
        $seenCodes = [];
        foreach ($rawSections as $index => $rawSection) {
            $section = $this->validateSection($rawSection, $label . '.sections[' . $index . ']', $zoneByCode);
            if (isset($seenCodes[$section->getCode()])) {
                throw new RuleSetManifestInvalidException(
                    $label . ' has duplicate deck section code: ' . $section->getCode(),
                );
            }

            $seenCodes[$section->getCode()] = true;
            $sections[] = $section;
        }

        $uniqueField = null;
        if (array_key_exists('uniqueField', $map) && $map['uniqueField'] !== null) {
            $uniqueField = ManifestPayload::requireCode($map, 'uniqueField', $label);
        }

        return new ManifestDeck($sections, $uniqueField);
    }

    /**
     * Проверяет одну секцию.
     *
     * @param mixed $raw Сырое значение.
     * @param string $label Путь.
     * @param array<string, ManifestZone> $zones Зоны режима по коду.
     *
     * @return ManifestDeckSection Секция.
     */
    private function validateSection(mixed $raw, string $label, array $zones): ManifestDeckSection
    {
        $map = ManifestPayload::requireMap($raw, $label);
        ManifestPayload::assertExactKeys(
            $map,
            RuleSetManifestSchema::DECK_SECTION_KEYS,
            RuleSetManifestSchema::DECK_SECTION_REQUIRED_KEYS,
            $label,
        );
        $code = ManifestPayload::requireCode($map, 'code', $label);
        $title = ManifestPayload::requireString($map, 'title', $label, RuleSetManifestSchema::MAX_TITLE_LENGTH);
        $min = ManifestPayload::requireInt($map, 'min', $label, 0, RuleSetManifestSchema::MAX_DECK_SECTION_COUNT);
        $max = ManifestPayload::requireInt($map, 'max', $label, 0, RuleSetManifestSchema::MAX_DECK_SECTION_COUNT);
        if ($min > $max) {
            throw new RuleSetManifestInvalidException($label . '.min cannot exceed max');
        }

        $cardTypes = $this->validateCodeList($map['cardTypes'] ?? [], $label . '.cardTypes');
        $excludeCardTypes = $this->validateCodeList($map['excludeCardTypes'] ?? [], $label . '.excludeCardTypes');
        $fieldFilters = $this->validateFieldFilters($map['fieldFilters'] ?? [], $label . '.fieldFilters');
        $maxCopies = ManifestPayload::requireInt($map, 'maxCopies', $label, 1, RuleSetManifestSchema::MAX_DECK_COPIES);
        $targetZone = ManifestPayload::requireCode($map, 'targetZone', $label);
        $zone = $zones[$targetZone] ?? null;
        if (!$zone instanceof ManifestZone || !$zone->isActive() || $zone->getScope() !== ZoneScope::SEAT) {
            throw new RuleSetManifestInvalidException($label . '.targetZone must be an active seat zone');
        }

        $shuffle = ManifestPayload::optionalBool($map, 'shuffle', false, $label);
        $faceUp = null;
        if (array_key_exists('faceUp', $map) && $map['faceUp'] !== null) {
            if (!is_bool($map['faceUp'])) {
                throw new RuleSetManifestInvalidException($label . '.faceUp must be a bool or null');
            }

            $faceUp = $map['faceUp'];
        }

        return new ManifestDeckSection(
            $code,
            $title,
            $min,
            $max,
            $cardTypes,
            $excludeCardTypes,
            $fieldFilters,
            $maxCopies,
            $targetZone,
            $shuffle,
            $faceUp,
        );
    }

    /**
     * Проверяет список кодов типов.
     *
     * @param mixed $raw Сырое значение.
     * @param string $label Путь.
     *
     * @return array<int, string> Коды.
     */
    public function validateCodeList(mixed $raw, string $label): array
    {
        $items = ManifestPayload::requireList($raw, $label, 0, RuleSetManifestSchema::MAX_TYPES);
        $codes = [];
        foreach ($items as $index => $item) {
            if (!is_string($item) || preg_match('/^[a-z][a-z0-9_-]{0,63}$/', $item) !== 1) {
                throw new RuleSetManifestInvalidException($label . '[' . $index . '] has an invalid code');
            }

            if (in_array($item, $codes, true)) {
                throw new RuleSetManifestInvalidException($label . ' has duplicate code: ' . $item);
            }

            $codes[] = $item;
        }

        return $codes;
    }

    /**
     * Проверяет фильтры по полям.
     *
     * @param mixed $raw Сырое значение.
     * @param string $label Путь.
     *
     * @return array<int, array{field: string, value: string|int|float|bool}> Фильтры.
     */
    private function validateFieldFilters(mixed $raw, string $label): array
    {
        $items = ManifestPayload::requireList($raw, $label, 0, RuleSetManifestSchema::MAX_FIELD_FILTERS);
        $filters = [];
        foreach ($items as $index => $item) {
            $map = ManifestPayload::requireMap($item, $label . '[' . $index . ']');
            ManifestPayload::assertExactKeys($map, ['field', 'value'], ['field', 'value'], $label . '[' . $index . ']');
            $field = ManifestPayload::requireCode($map, 'field', $label . '[' . $index . ']');
            $value = $map['value'] ?? null;
            if (!is_string($value) && !is_int($value) && !is_float($value) && !is_bool($value)) {
                throw new RuleSetManifestInvalidException($label . '[' . $index . '].value must be a scalar');
            }

            $filters[] = ['field' => $field, 'value' => $value];
        }

        return $filters;
    }
}
