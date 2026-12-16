<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Service;

use Mifrial\Cards\Card\Constant\RuleSetManifestSchema;
use Mifrial\Cards\Card\Dto\ManifestMode;
use Mifrial\Cards\Card\Dto\ManifestType;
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
        $this->assertDeckSectionTypes($modes, $types);

        return new RuleSetManifest($code, $title, $modes, $types, $tokenTypes);
    }

    /**
     * Проверяет, что типы секций колоды объявлены в манифесте.
     *
     * @param array<int, ManifestMode> $modes Режимы.
     * @param array<int, ManifestType> $types Типы карт.
     *
     * @return void
     */
    private function assertDeckSectionTypes(array $modes, array $types): void
    {
        $known = [];
        foreach ($types as $type) {
            $known[$type->getCode()] = true;
        }

        foreach ($modes as $mode) {
            $deck = $mode->getDeck();
            if ($deck === null) {
                continue;
            }

            foreach ($deck->getSections() as $section) {
                foreach (array_merge($section->getCardTypes(), $section->getExcludeCardTypes()) as $typeCode) {
                    if (!isset($known[$typeCode])) {
                        throw new RuleSetManifestInvalidException(
                            'manifest deck section references unknown type: ' . $typeCode,
                        );
                    }
                }
            }
        }
    }
}
