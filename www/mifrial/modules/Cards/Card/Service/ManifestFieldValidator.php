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

        return new ManifestField($code, $title, $type, $required, $active);
    }
}
