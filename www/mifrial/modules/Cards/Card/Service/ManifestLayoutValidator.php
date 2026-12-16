<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Service;

use Mifrial\Cards\Card\Constant\RuleSetManifestSchema;
use Mifrial\Cards\Card\Dto\ManifestField;
use Mifrial\Cards\Card\Dto\ManifestLayoutSlot;
use Mifrial\Cards\Card\Enum\CardLayoutSlot;
use Mifrial\Cards\Card\Exception\RuleSetManifestInvalidException;

/**
 * Проверяет раскладку слотов типа карты и привязку полей.
 */
final class ManifestLayoutValidator
{
    /**
     * Проверяет layout и допустимость размещения полей.
     *
     * @param mixed $raw Сырое значение layout.
     * @param array<string, ManifestField> $fieldsByCode Поля типа по коду.
     * @param string $label Путь для сообщения.
     *
     * @return array<int, ManifestLayoutSlot> Слоты.
     *
     * @throws RuleSetManifestInvalidException Если раскладка неверна.
     */
    public function validateLayout(mixed $raw, array $fieldsByCode, string $label): array
    {
        $rawSlots = ManifestPayload::requireList(
            $raw,
            $label,
            1,
            RuleSetManifestSchema::MAX_SLOTS_PER_TYPE,
        );
        $slots = [];
        $seenSlots = [];
        $usedFields = [];
        foreach ($rawSlots as $index => $rawSlot) {
            $slots[] = $this->validateSlot(
                $rawSlot,
                $fieldsByCode,
                $usedFields,
                $seenSlots,
                $label . '[' . $index . ']',
                $label,
            );
        }

        return $slots;
    }

    /**
     * Проверяет заголовок слота и собирает его поля.
     *
     * @param mixed $rawSlot Сырой слот.
     * @param array<string, ManifestField> $fieldsByCode Поля типа.
     * @param array<string, true> $usedFields Уже размещённые поля.
     * @param array<string, true> $seenSlots Уже встреченные слоты.
     * @param string $slotLabel Путь слота.
     * @param string $label Путь списка.
     *
     * @return ManifestLayoutSlot Слот.
     *
     * @throws RuleSetManifestInvalidException Если заголовок или поля неверны.
     */
    private function validateSlot(
        mixed $rawSlot,
        array $fieldsByCode,
        array &$usedFields,
        array &$seenSlots,
        string $slotLabel,
        string $label,
    ): ManifestLayoutSlot {
        $map = ManifestPayload::requireMap($rawSlot, $slotLabel);
        ManifestPayload::assertExactKeys(
            $map,
            RuleSetManifestSchema::LAYOUT_SLOT_KEYS,
            RuleSetManifestSchema::LAYOUT_SLOT_KEYS,
            $slotLabel,
        );
        $slotValue = ManifestPayload::requireEnum(
            $map,
            'slot',
            RuleSetManifestSchema::LAYOUT_SLOTS,
            $slotLabel,
        );
        if (isset($seenSlots[$slotValue])) {
            throw new RuleSetManifestInvalidException($label . ' has duplicate slot: ' . $slotValue);
        }

        $seenSlots[$slotValue] = true;

        return $this->buildSlot($slotValue, $map['fields'], $fieldsByCode, $usedFields, $slotLabel);
    }

    /**
     * Собирает слот после проверки его полей.
     *
     * @param string $slotValue Вид слота.
     * @param mixed $rawFields Сырой список полей слота.
     * @param array<string, ManifestField> $fieldsByCode Поля типа.
     * @param array<string, true> $usedFields Уже размещённые поля.
     * @param string $label Путь.
     *
     * @return ManifestLayoutSlot Слот.
     *
     * @throws RuleSetManifestInvalidException Если поля слота неверны.
     */
    private function buildSlot(
        string $slotValue,
        mixed $rawFields,
        array $fieldsByCode,
        array &$usedFields,
        string $label,
    ): ManifestLayoutSlot {
        $fieldCodes = ManifestPayload::requireList(
            $rawFields,
            $label . '.fields',
            0,
            RuleSetManifestSchema::MAX_FIELDS_PER_TYPE,
        );
        if ($fieldCodes === [] && !in_array($slotValue, RuleSetManifestSchema::SLOTS_ALLOWING_EMPTY_FIELDS, true)) {
            throw new RuleSetManifestInvalidException($label . ' slot cannot be empty');
        }

        foreach ($fieldCodes as $fieldCode) {
            $this->useField($slotValue, $fieldCode, $fieldsByCode, $usedFields, $label);
        }

        return new ManifestLayoutSlot(CardLayoutSlot::from($slotValue), $fieldCodes);
    }

    /**
     * Проверяет ссылку слота на поле и отмечает его использованным.
     *
     * @param string $slotValue Вид слота.
     * @param mixed $fieldCode Код поля.
     * @param array<string, ManifestField> $fieldsByCode Поля типа.
     * @param array<string, true> $usedFields Уже размещённые поля.
     * @param string $label Путь.
     *
     * @return void
     *
     * @throws RuleSetManifestInvalidException Если ссылка неверна.
     */
    private function useField(
        string $slotValue,
        mixed $fieldCode,
        array $fieldsByCode,
        array &$usedFields,
        string $label,
    ): void {
        if (!is_string($fieldCode) || !isset($fieldsByCode[$fieldCode])) {
            throw new RuleSetManifestInvalidException($label . ' references unknown field');
        }

        if (isset($usedFields[$fieldCode])) {
            throw new RuleSetManifestInvalidException($label . ' places field more than once: ' . $fieldCode);
        }

        $allowedTypes = RuleSetManifestSchema::SLOT_FIELD_TYPES[$slotValue] ?? [];
        if (!in_array($fieldsByCode[$fieldCode]->getType()->value, $allowedTypes, true)) {
            throw new RuleSetManifestInvalidException($label . ' has incompatible field type: ' . $fieldCode);
        }

        $usedFields[$fieldCode] = true;
    }
}
