<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Service;

use Mifrial\Cards\Card\Constant\RuleSetManifestSchema;
use Mifrial\Cards\Card\Dto\ManifestField;
use Mifrial\Cards\Card\Dto\ManifestType;
use Mifrial\Cards\Card\Exception\RuleSetManifestInvalidException;

/**
 * Проверяет объявления типов карты и их общую совместимость.
 */
final class ManifestTypeValidator
{
    /**
     * Создаёт валидатор типов.
     *
     * @param ManifestFieldValidator $fieldValidator Проверка полей.
     * @param ManifestLayoutValidator $layoutValidator Проверка раскладки.
     *
     * @return void
     */
    public function __construct(
        private readonly ManifestFieldValidator $fieldValidator = new ManifestFieldValidator(),
        private readonly ManifestLayoutValidator $layoutValidator = new ManifestLayoutValidator(),
    ) {
    }

    /**
     * Проверяет список типов.
     *
     * @param mixed $raw Сырое значение types.
     * @param string $label Путь для сообщения.
     *
     * @return array<int, ManifestType> Типы.
     *
     * @throws RuleSetManifestInvalidException Если типы неверны или конфликтуют.
     */
    public function validateTypes(mixed $raw, string $label): array
    {
        $rawTypes = ManifestPayload::requireList($raw, $label, 1, RuleSetManifestSchema::MAX_TYPES);
        $types = [];
        $seenCodes = [];
        foreach ($rawTypes as $index => $rawType) {
            $type = $this->validateType($rawType, $label . '[' . $index . ']');
            if (isset($seenCodes[$type->getCode()])) {
                throw new RuleSetManifestInvalidException($label . ' has duplicate type code: ' . $type->getCode());
            }

            $seenCodes[$type->getCode()] = true;
            $types[] = $type;
        }

        $this->assertCompatibleFields($types, $label);

        return $types;
    }

    /**
     * Проверяет один тип карты.
     *
     * @param mixed $raw Сырое значение типа.
     * @param string $label Путь.
     *
     * @return ManifestType Тип.
     *
     * @throws RuleSetManifestInvalidException Если тип неверен.
     */
    private function validateType(mixed $raw, string $label): ManifestType
    {
        $map = ManifestPayload::requireMap($raw, $label);
        ManifestPayload::assertExactKeys(
            $map,
            RuleSetManifestSchema::TYPE_KEYS,
            RuleSetManifestSchema::TYPE_REQUIRED_KEYS,
            $label,
        );
        $code = ManifestPayload::requireCode($map, 'code', $label);
        $title = ManifestPayload::requireString($map, 'title', $label, RuleSetManifestSchema::MAX_TITLE_LENGTH);
        $active = ManifestPayload::optionalBool($map, 'active', true, $label);
        $icon = null;
        if (array_key_exists('icon', $map) && $map['icon'] !== null) {
            $icon = ManifestPayload::requireString($map, 'icon', $label, 64);
            if (preg_match(RuleSetManifestSchema::FIELD_ICON_PATTERN, $icon) !== 1) {
                throw new RuleSetManifestInvalidException($label . '.icon has invalid format');
            }
        }

        $groupExpanded = ManifestPayload::optionalBool($map, 'groupExpanded', false, $label);
        $fields = $this->fieldValidator->validateFields($map['fields'], $label . '.fields');
        $layout = $this->layoutValidator->validateLayout(
            $map['layout'],
            $this->fieldsByCode($fields),
            $label . '.layout',
        );

        return new ManifestType($code, $title, $active, $fields, $layout, $icon, $groupExpanded);
    }

    /**
     * Индексирует поля типа по коду.
     *
     * @param array<int, ManifestField> $fields Поля.
     *
     * @return array<string, ManifestField> Поля по коду.
     */
    private function fieldsByCode(array $fields): array
    {
        $indexed = [];
        foreach ($fields as $field) {
            $indexed[$field->getCode()] = $field;
        }

        return $indexed;
    }

    /**
     * Проверяет совместимость одинаковых полей между типами.
     *
     * @param array<int, ManifestType> $types Типы.
     * @param string $label Путь.
     *
     * @return void
     *
     * @throws RuleSetManifestInvalidException Если type/title одного поля различаются.
     */
    private function assertCompatibleFields(array $types, string $label): void
    {
        $declared = [];
        foreach ($types as $type) {
            foreach ($type->getFields() as $field) {
                $declared[$field->getCode()] ??= $field;
                $existing = $declared[$field->getCode()];
                if (
                    $existing->getType() !== $field->getType()
                    || $existing->getTitle() !== $field->getTitle()
                    || $existing->getIcon() !== $field->getIcon()
                    || $existing->getColor() !== $field->getColor()
                ) {
                    throw new RuleSetManifestInvalidException(
                        $label . ' has incompatible field declaration: ' . $field->getCode(),
                    );
                }
            }
        }
    }
}
