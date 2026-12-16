<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Service;

use Mifrial\Cards\Card\Constant\RuleSetManifestSchema;
use Mifrial\Cards\Card\Dto\ManifestField;
use Mifrial\Cards\Card\Enum\CardFieldType;
use Mifrial\Cards\Card\Exception\RuleSetManifestInvalidException;

/**
 * Проверяет объявления полей типа карты.
 */
final class ManifestFieldValidator
{
    /**
     * Проверяет список полей типа.
     *
     * @param mixed $raw Сырое значение fields.
     * @param string $label Путь для сообщения.
     *
     * @return array<int, ManifestField> Поля.
     *
     * @throws RuleSetManifestInvalidException Если поле неверно или дублируется.
     */
    public function validateFields(mixed $raw, string $label): array
    {
        $rawFields = ManifestPayload::requireList(
            $raw,
            $label,
            1,
            RuleSetManifestSchema::MAX_FIELDS_PER_TYPE,
        );
        $fields = [];
        $seenCodes = [];
        foreach ($rawFields as $index => $rawField) {
            $field = $this->validateField($rawField, $label . '[' . $index . ']');
            if (isset($seenCodes[$field->getCode()])) {
                throw new RuleSetManifestInvalidException($label . ' has duplicate field code: ' . $field->getCode());
            }

            $seenCodes[$field->getCode()] = true;
            $fields[] = $field;
        }

        return $fields;
    }

    /**
     * Проверяет одно поле.
     *
     * @param mixed $raw Сырое значение поля.
     * @param string $label Путь.
     *
     * @return ManifestField Поле.
     *
     * @throws RuleSetManifestInvalidException Если поля неверны.
     */
    private function validateField(mixed $raw, string $label): ManifestField
    {
        $map = ManifestPayload::requireMap($raw, $label);
        ManifestPayload::assertExactKeys(
            $map,
            RuleSetManifestSchema::FIELD_KEYS,
            RuleSetManifestSchema::FIELD_REQUIRED_KEYS,
            $label,
        );
        $code = ManifestPayload::requireCode($map, 'code', $label);
        $title = ManifestPayload::requireString($map, 'title', $label, RuleSetManifestSchema::MAX_TITLE_LENGTH);
        $type = CardFieldType::from(
            ManifestPayload::requireEnum($map, 'type', RuleSetManifestSchema::FIELD_TYPES, $label),
        );
        $required = ManifestPayload::optionalBool($map, 'required', false, $label);
        $active = ManifestPayload::optionalBool($map, 'active', true, $label);
        $icon = $this->optionalPatternedString(
            $map,
            'icon',
            $label,
            RuleSetManifestSchema::FIELD_ICON_PATTERN,
        );
        $color = $this->optionalPatternedString(
            $map,
            'color',
            $label,
            RuleSetManifestSchema::FIELD_COLOR_PATTERN,
        );

        return new ManifestField($code, $title, $type, $required, $active, $icon, $color);
    }

    /**
     * Читает необязательную строку и проверяет шаблон.
     *
     * @param array<string, mixed> $map Объект поля.
     * @param string $key Ключ.
     * @param string $label Путь для сообщения.
     * @param string $pattern Шаблон.
     *
     * @return string|null Нормализованная строка или null.
     *
     * @throws RuleSetManifestInvalidException Если значение не строка или не подходит.
     */
    private function optionalPatternedString(array $map, string $key, string $label, string $pattern): ?string
    {
        if (!array_key_exists($key, $map) || $map[$key] === null) {
            return null;
        }

        $value = $map[$key];
        if (!is_string($value)) {
            throw new RuleSetManifestInvalidException($label . '.' . $key . ' must be a string');
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match($pattern, $trimmed) !== 1) {
            throw new RuleSetManifestInvalidException($label . '.' . $key . ' has an invalid format');
        }

        return $trimmed;
    }
}
