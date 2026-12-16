<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Service;

use Mifrial\Cards\Card\Constant\RuleSetManifestSchema;
use Mifrial\Cards\Card\Dto\ManifestField;
use Mifrial\Cards\Card\Dto\ManifestLayoutSlot;
use Mifrial\Cards\Card\Dto\ManifestType;
use Mifrial\Cards\Card\Dto\RuleSetManifest;
use Mifrial\Cards\Card\Dto\TypeSchema;
use Mifrial\Cards\Card\Enum\CardLayoutSlot;
use Mifrial\Cards\Card\Exception\CardInvalidException;

/**
 * Объединяет поля и слоты выбранных типов карты без дублей.
 */
final class TypeSchemaMerger
{
    /**
     * Собирает эффективную схему выбранных типов.
     *
     * @param RuleSetManifest $manifest Манифест системы.
     * @param array<int, mixed> $types Коды выбранных типов.
     * @param array<int, string> $allowedInactiveTypes Прежние неактивные типы карты.
     *
     * @return TypeSchema Объединённая схема.
     *
     * @throws CardInvalidException Если тип неизвестен, неактивен, дублируется или поля несовместимы.
     */
    public function merge(RuleSetManifest $manifest, array $types, array $allowedInactiveTypes = []): TypeSchema
    {
        $selectedTypes = $this->selectTypes($manifest, $types, $allowedInactiveTypes);
        $fields = $this->mergeFields($selectedTypes);

        return new TypeSchema($fields, $this->mergeSlots($selectedTypes, $this->fieldCodes($fields)));
    }

    /**
     * Находит и проверяет выбранные типы.
     *
     * @param RuleSetManifest $manifest Манифест.
     * @param array<int, mixed> $types Коды типов.
     * @param array<int, string> $allowedInactiveTypes Прежние неактивные типы карты.
     *
     * @return array<int, ManifestType> Выбранные типы в порядке запроса.
     *
     * @throws CardInvalidException Если список пуст или тип недопустим.
     */
    private function selectTypes(RuleSetManifest $manifest, array $types, array $allowedInactiveTypes): array
    {
        if ($types === []) {
            throw new CardInvalidException('Card types list must not be empty');
        }

        $typesByCode = $this->typesByCode($manifest);
        $allowedInactive = array_fill_keys($allowedInactiveTypes, true);
        $selected = [];
        $seen = [];
        foreach ($types as $typeCode) {
            $selected[] = $this->selectType($typeCode, $typesByCode, $allowedInactive, $seen);
        }

        return $selected;
    }

    /**
     * Индексирует типы манифеста по коду.
     *
     * @param RuleSetManifest $manifest Манифест.
     *
     * @return array<string, ManifestType> Типы по коду.
     */
    private function typesByCode(RuleSetManifest $manifest): array
    {
        $typesByCode = [];
        foreach ($manifest->getTypes() as $type) {
            $typesByCode[$type->getCode()] = $type;
        }

        return $typesByCode;
    }

    /**
     * Проверяет и выбирает один тип.
     *
     * @param mixed $typeCode Код типа.
     * @param array<string, ManifestType> $typesByCode Типы манифеста.
     * @param array<string, true> $allowedInactive Разрешённые неактивные типы.
     * @param array<string, true> $seen Уже выбранные коды.
     *
     * @return ManifestType Выбранный тип.
     *
     * @throws CardInvalidException Если тип недопустим.
     */
    private function selectType(mixed $typeCode, array $typesByCode, array $allowedInactive, array &$seen): ManifestType
    {
        if (!is_string($typeCode) || $typeCode === '') {
            throw new CardInvalidException('Card type code is invalid');
        }

        if (isset($seen[$typeCode])) {
            throw new CardInvalidException('Card type is duplicated: ' . $typeCode);
        }

        if (!isset($typesByCode[$typeCode])) {
            throw new CardInvalidException('Card type is unknown: ' . $typeCode);
        }

        if (!$typesByCode[$typeCode]->isActive() && !isset($allowedInactive[$typeCode])) {
            throw new CardInvalidException('Card type is inactive: ' . $typeCode);
        }

        $seen[$typeCode] = true;

        return $typesByCode[$typeCode];
    }

    /**
     * Объединяет активные поля без дублей; required итоговое = OR.
     *
     * @param array<int, ManifestType> $types Выбранные типы.
     *
     * @return array<int, ManifestField> Поля.
     *
     * @throws CardInvalidException Если одинаковое поле объявлено несовместимо.
     */
    private function mergeFields(array $types): array
    {
        $fieldsByCode = [];
        $fieldOrder = [];
        foreach ($types as $type) {
            foreach ($type->getFields() as $field) {
                if (!$field->isActive()) {
                    continue;
                }

                $fieldCode = $field->getCode();
                if (!isset($fieldsByCode[$fieldCode])) {
                    $fieldsByCode[$fieldCode] = $field;
                    $fieldOrder[] = $fieldCode;
                    continue;
                }

                $fieldsByCode[$fieldCode] = $this->mergeField($fieldsByCode[$fieldCode], $field);
            }
        }

        $fields = [];
        foreach ($fieldOrder as $fieldCode) {
            $fields[] = $fieldsByCode[$fieldCode];
        }

        return $fields;
    }

    /**
     * Объединяет одно поле из двух объявлений.
     *
     * @param ManifestField $existing Уже добавленное поле.
     * @param ManifestField $incoming Повторное объявление.
     *
     * @return ManifestField Поле с OR-required.
     *
     * @throws CardInvalidException Если type или title различаются.
     */
    private function mergeField(ManifestField $existing, ManifestField $incoming): ManifestField
    {
        if (
            $existing->getType() !== $incoming->getType()
            || $existing->getTitle() !== $incoming->getTitle()
            || $existing->getIcon() !== $incoming->getIcon()
            || $existing->getColor() !== $incoming->getColor()
        ) {
            throw new CardInvalidException('Card field declaration is incompatible: ' . $existing->getCode());
        }

        return new ManifestField(
            $existing->getCode(),
            $existing->getTitle(),
            $existing->getType(),
            $existing->isRequired() || $incoming->isRequired(),
            true,
            $existing->getIcon(),
            $existing->getColor(),
        );
    }

    /**
     * Индексирует итоговые поля по коду.
     *
     * @param array<int, ManifestField> $fields Поля.
     *
     * @return array<string, true> Коды полей.
     */
    private function fieldCodes(array $fields): array
    {
        $codes = [];
        foreach ($fields as $field) {
            $codes[$field->getCode()] = true;
        }

        return $codes;
    }

    /**
     * Объединяет слоты по виду в порядке первого появления.
     *
     * @param array<int, ManifestType> $types Выбранные типы.
     * @param array<string, true> $activeFieldCodes Итоговые активные поля.
     *
     * @return array<int, ManifestLayoutSlot> Слоты без пустых неструктурных.
     */
    private function mergeSlots(array $types, array $activeFieldCodes): array
    {
        $state = ['order' => [], 'kinds' => [], 'fields' => [], 'seen' => []];
        foreach ($types as $type) {
            $this->appendTypeSlots($type, $activeFieldCodes, $state);
        }

        return $this->finishSlots($state);
    }

    /**
     * Добавляет слоты одного типа в накопитель.
     *
     * @param ManifestType $type Тип.
     * @param array<string, true> $activeFieldCodes Итоговые активные поля.
     * @param array{order: array<int, string>, kinds: array<string, CardLayoutSlot>, fields: array<string, array<int, string>>, seen: array<string, array<string, true>>} $state Накопитель.
     *
     * @return void
     */
    private function appendTypeSlots(ManifestType $type, array $activeFieldCodes, array &$state): void
    {
        foreach ($type->getLayout() as $slot) {
            $this->appendSlot($slot, $activeFieldCodes, $state);
        }
    }

    /**
     * Добавляет один слот и его активные поля без дублей.
     *
     * @param ManifestLayoutSlot $slot Слот.
     * @param array<string, true> $activeFieldCodes Итоговые активные поля.
     * @param array{order: array<int, string>, kinds: array<string, CardLayoutSlot>, fields: array<string, array<int, string>>, seen: array<string, array<string, true>>} $state Накопитель.
     *
     * @return void
     */
    private function appendSlot(ManifestLayoutSlot $slot, array $activeFieldCodes, array &$state): void
    {
        $kind = $slot->getSlot()->value;
        if (!isset($state['kinds'][$kind])) {
            $state['order'][] = $kind;
            $state['kinds'][$kind] = $slot->getSlot();
            $state['fields'][$kind] = [];
            $state['seen'][$kind] = [];
        }

        foreach ($slot->getFields() as $fieldCode) {
            if (!isset($activeFieldCodes[$fieldCode]) || isset($state['seen'][$kind][$fieldCode])) {
                continue;
            }

            $state['seen'][$kind][$fieldCode] = true;
            $state['fields'][$kind][] = $fieldCode;
        }
    }

    /**
     * Собирает итоговые слоты, отбрасывая пустые неструктурные.
     *
     * @param array{order: array<int, string>, kinds: array<string, CardLayoutSlot>, fields: array<string, array<int, string>>, seen: array<string, array<string, true>>} $state Накопитель.
     *
     * @return array<int, ManifestLayoutSlot> Слоты.
     */
    private function finishSlots(array $state): array
    {
        $slots = [];
        foreach ($state['order'] as $kind) {
            $slotFields = $state['fields'][$kind];
            if ($slotFields === [] && !in_array($kind, RuleSetManifestSchema::SLOTS_ALLOWING_EMPTY_FIELDS, true)) {
                continue;
            }

            $slots[] = new ManifestLayoutSlot($state['kinds'][$kind], $slotFields);
        }

        return $slots;
    }
}
