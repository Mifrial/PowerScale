<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Service;

use Mifrial\Cards\Card\Constant\RuleSetManifestSchema;
use Mifrial\Cards\Card\Dto\RuleSetManifest;
use Mifrial\Cards\Card\Exception\RuleSetManifestInvalidException;

/**
 * Разбирает и проверяет JSON-манифест системы правил по схеме.
 */
final class RuleSetManifestValidator
{
    /**
     * Создаёт валидатор манифеста.
     *
     * @param ManifestModeValidator $modeValidator Проверка режимов.
     * @param ManifestTypeValidator $typeValidator Проверка типов.
     * @param ManifestTokenTypeValidator $tokenTypeValidator Проверка жетонов.
     *
     * @return void
     */
    public function __construct(
        private readonly ManifestModeValidator $modeValidator = new ManifestModeValidator(),
        private readonly ManifestTypeValidator $typeValidator = new ManifestTypeValidator(),
        private readonly ManifestTokenTypeValidator $tokenTypeValidator = new ManifestTokenTypeValidator(),
    ) {
    }

    /**
     * Проверяет манифест и собирает канонический DTO.
     *
     * @param array<string, mixed> $data Сырой манифест.
     *
     * @return RuleSetManifest Манифест.
     *
     * @throws RuleSetManifestInvalidException Если схема нарушена.
     */
    public function validateManifest(array $data): RuleSetManifest
    {
        $map = ManifestPayload::requireMap($data, 'manifest');
        ManifestPayload::assertExactKeys(
            $map,
            RuleSetManifestSchema::ROOT_KEYS,
            RuleSetManifestSchema::ROOT_KEYS,
            'manifest',
        );
        $code = ManifestPayload::requireCode($map, 'code', 'manifest');
        $title = ManifestPayload::requireString($map, 'title', 'manifest', RuleSetManifestSchema::MAX_TITLE_LENGTH);
        $modes = $this->modeValidator->validateModes($map['modes'], 'manifest.modes');
        $types = $this->typeValidator->validateTypes($map['types'], 'manifest.types');
        $tokenTypes = $this->tokenTypeValidator->validateTokenTypes($map['tokenTypes'], 'manifest.tokenTypes');

        return new RuleSetManifest($code, $title, $modes, $types, $tokenTypes);
    }
}
