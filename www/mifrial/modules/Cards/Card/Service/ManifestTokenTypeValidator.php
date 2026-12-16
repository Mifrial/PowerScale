<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Service;

use Mifrial\Cards\Card\Constant\RuleSetManifestSchema;
use Mifrial\Cards\Card\Dto\ManifestTokenType;
use Mifrial\Cards\Card\Exception\RuleSetManifestInvalidException;

/**
 * Проверяет типы жетонов/счётчиков манифеста.
 */
final class ManifestTokenTypeValidator
{
    /**
     * Проверяет список tokenTypes.
     *
     * @param mixed $raw Сырое значение tokenTypes.
     * @param string $label Путь для сообщения.
     *
     * @return array<int, ManifestTokenType> Типы жетонов.
     *
     * @throws RuleSetManifestInvalidException Если элемент неверен или дублируется.
     */
    public function validateTokenTypes(mixed $raw, string $label): array
    {
        $rawTokenTypes = ManifestPayload::requireList(
            $raw,
            $label,
            0,
            RuleSetManifestSchema::MAX_TOKEN_TYPES,
        );
        $tokenTypes = [];
        $seenCodes = [];
        foreach ($rawTokenTypes as $index => $rawTokenType) {
            $tokenType = $this->validateTokenType($rawTokenType, $label . '[' . $index . ']');
            if (isset($seenCodes[$tokenType->getCode()])) {
                throw new RuleSetManifestInvalidException(
                    $label . ' has duplicate token type code: ' . $tokenType->getCode(),
                );
            }

            $seenCodes[$tokenType->getCode()] = true;
            $tokenTypes[] = $tokenType;
        }

        return $tokenTypes;
    }

    /**
     * Проверяет один тип жетона.
     *
     * @param mixed $raw Сырое значение типа жетона.
     * @param string $label Путь.
     *
     * @return ManifestTokenType Тип жетона.
     *
     * @throws RuleSetManifestInvalidException Если поля неверны.
     */
    private function validateTokenType(mixed $raw, string $label): ManifestTokenType
    {
        $map = ManifestPayload::requireMap($raw, $label);
        ManifestPayload::assertExactKeys(
            $map,
            RuleSetManifestSchema::TOKEN_TYPE_KEYS,
            RuleSetManifestSchema::TOKEN_TYPE_REQUIRED_KEYS,
            $label,
        );
        $code = ManifestPayload::requireString(
            $map,
            'code',
            $label,
            RuleSetManifestSchema::MAX_TOKEN_CODE_LENGTH,
        );
        $title = ManifestPayload::requireString($map, 'title', $label, RuleSetManifestSchema::MAX_TITLE_LENGTH);
        $active = ManifestPayload::optionalBool($map, 'active', true, $label);

        return new ManifestTokenType($code, $title, $active);
    }
}
