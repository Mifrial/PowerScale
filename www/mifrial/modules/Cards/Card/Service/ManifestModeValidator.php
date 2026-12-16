<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Service;

use Mifrial\Cards\Card\Constant\RuleSetManifestSchema;
use Mifrial\Cards\Card\Dto\ManifestMode;
use Mifrial\Cards\Card\Exception\RuleSetManifestInvalidException;

/**
 * Проверяет режимы манифеста и их зоны.
 */
final class ManifestModeValidator
{
    /**
     * Создаёт валидатор режимов.
     *
     * @param ManifestZoneValidator $zoneValidator Проверка зон.
     * @param ManifestDeckValidator $deckValidator Проверка состава колоды.
     *
     * @return void
     */
    public function __construct(
        private readonly ManifestZoneValidator $zoneValidator = new ManifestZoneValidator(),
        private readonly ManifestDeckValidator $deckValidator = new ManifestDeckValidator(),
    ) {
    }

    /**
     * Проверяет список режимов.
     *
     * @param mixed $raw Сырое значение modes.
     * @param string $label Путь для сообщения.
     *
     * @return array<int, ManifestMode> Режимы.
     *
     * @throws RuleSetManifestInvalidException Если режим неверен или дублируется.
     */
    public function validateModes(mixed $raw, string $label): array
    {
        $rawModes = ManifestPayload::requireList($raw, $label, 1, RuleSetManifestSchema::MAX_MODES);
        $modes = [];
        $seenCodes = [];
        foreach ($rawModes as $index => $rawMode) {
            $mode = $this->validateMode($rawMode, $label . '[' . $index . ']');
            if (isset($seenCodes[$mode->getCode()])) {
                throw new RuleSetManifestInvalidException($label . ' has duplicate mode code: ' . $mode->getCode());
            }

            $seenCodes[$mode->getCode()] = true;
            $modes[] = $mode;
        }

        return $modes;
    }

    /**
     * Проверяет один режим.
     *
     * @param mixed $raw Сырое значение режима.
     * @param string $label Путь.
     *
     * @return ManifestMode Режим.
     *
     * @throws RuleSetManifestInvalidException Если поля режима неверны.
     */
    private function validateMode(mixed $raw, string $label): ManifestMode
    {
        $map = ManifestPayload::requireMap($raw, $label);
        ManifestPayload::assertExactKeys(
            $map,
            RuleSetManifestSchema::MODE_KEYS,
            RuleSetManifestSchema::MODE_REQUIRED_KEYS,
            $label,
        );
        $code = ManifestPayload::requireCode($map, 'code', $label);
        $title = ManifestPayload::requireString($map, 'title', $label, RuleSetManifestSchema::MAX_TITLE_LENGTH);
        $active = ManifestPayload::optionalBool($map, 'active', true, $label);
        $zones = $this->zoneValidator->validateZones($map['zones'], $label . '.zones');
        $deck = array_key_exists('deck', $map)
            ? $this->deckValidator->validate($map['deck'], $label . '.deck', $zones)
            : null;

        return new ManifestMode($code, $title, $active, $zones, $deck);
    }
}
