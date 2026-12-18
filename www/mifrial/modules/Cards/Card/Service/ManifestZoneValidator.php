<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Service;

use Mifrial\Cards\Card\Constant\RuleSetManifestSchema;
use Mifrial\Cards\Card\Dto\ManifestStarting;
use Mifrial\Cards\Card\Dto\ManifestZone;
use Mifrial\Cards\Card\Enum\StartingSource;
use Mifrial\Cards\Card\Enum\ZoneKind;
use Mifrial\Cards\Card\Enum\ZoneScope;
use Mifrial\Cards\Card\Enum\ZoneVisibility;
use Mifrial\Cards\Card\Exception\RuleSetManifestInvalidException;

/**
 * Проверяет зоны режима манифеста и их стартовые ограничения.
 */
final class ManifestZoneValidator
{
    /**
     * Создаёт валидатор зон.
     *
     * @param ManifestStartingValidator $startingValidator Проверка starting.
     *
     * @return void
     */
    public function __construct(
        private readonly ManifestStartingValidator $startingValidator = new ManifestStartingValidator(),
    ) {
    }

    /**
     * Проверяет список зон режима.
     *
     * @param mixed $raw Сырое значение zones.
     * @param string $label Путь для сообщения.
     *
     * @return array<int, ManifestZone> Зоны.
     *
     * @throws RuleSetManifestInvalidException Если список или зона неверны.
     */
    public function validateZones(mixed $raw, string $label): array
    {
        $rawZones = ManifestPayload::requireList(
            $raw,
            $label,
            1,
            RuleSetManifestSchema::MAX_ZONES_PER_MODE,
        );
        $zones = [];
        $seenCodes = [];
        foreach ($rawZones as $index => $rawZone) {
            $zone = $this->validateZone($rawZone, $label . '[' . $index . ']');
            if (isset($seenCodes[$zone->getCode()])) {
                throw new RuleSetManifestInvalidException($label . ' has duplicate zone code: ' . $zone->getCode());
            }

            $seenCodes[$zone->getCode()] = true;
            $zones[] = $zone;
        }

        $this->assertPersonalDeckForDraw($zones, $label);

        return $zones;
    }

    /**
     * Проверяет одну зону.
     *
     * @param mixed $raw Сырое значение зоны.
     * @param string $label Путь.
     *
     * @return ManifestZone Зона.
     *
     * @throws RuleSetManifestInvalidException Если поля зоны неверны.
     */
    private function validateZone(mixed $raw, string $label): ManifestZone
    {
        $map = ManifestPayload::requireMap($raw, $label);
        ManifestPayload::assertExactKeys(
            $map,
            RuleSetManifestSchema::ZONE_KEYS,
            RuleSetManifestSchema::ZONE_REQUIRED_KEYS,
            $label,
        );
        $code = ManifestPayload::requireCode($map, 'code', $label);
        $title = ManifestPayload::requireString($map, 'title', $label, RuleSetManifestSchema::MAX_TITLE_LENGTH);
        $scope = ZoneScope::from(ManifestPayload::requireEnum($map, 'scope', RuleSetManifestSchema::SCOPES, $label));
        $kind = ZoneKind::from(ManifestPayload::requireEnum($map, 'kind', RuleSetManifestSchema::ZONE_KINDS, $label));
        $visibility = ZoneVisibility::from(
            ManifestPayload::requireEnum($map, 'visibility', RuleSetManifestSchema::ZONE_VISIBILITIES, $label),
        );
        $ownerOnly = ManifestPayload::requireBool($map, 'ownerOnly', $label);
        $active = ManifestPayload::optionalBool($map, 'active', true, $label);
        $publicFace = ManifestPayload::optionalBool($map, 'publicFace', false, $label);
        $starting = $this->starting($map, $label);
        $this->assertScopeConstraints($scope, $visibility, $ownerOnly, $publicFace, $label);
        $this->assertStartingConstraints($scope, $kind, $starting, $label);

        return new ManifestZone(
            $code,
            $title,
            $scope,
            $kind,
            $visibility,
            $ownerOnly,
            $active,
            $publicFace,
            $starting,
        );
    }

    /**
     * Читает starting или ставит none по умолчанию.
     *
     * @param array<string, mixed> $map Объект зоны.
     * @param string $label Путь.
     *
     * @return ManifestStarting Старт зоны.
     *
     * @throws RuleSetManifestInvalidException Если starting неверен.
     */
    private function starting(array $map, string $label): ManifestStarting
    {
        if (!array_key_exists('starting', $map)) {
            return new ManifestStarting(StartingSource::NONE);
        }

        return $this->startingValidator->validate($map['starting'], $label . '.starting');
    }

    /**
     * Проверяет ограничения scope/visibility/ownerOnly/publicFace.
     *
     * @param ZoneScope $scope Область.
     * @param ZoneVisibility $visibility Видимость.
     * @param bool $ownerOnly Только владелец.
     * @param bool $publicFace Карты видны всем.
     * @param string $label Путь.
     *
     * @return void
     *
     * @throws RuleSetManifestInvalidException Если табличная зона приватна или publicFace без public.
     */
    private function assertScopeConstraints(
        ZoneScope $scope,
        ZoneVisibility $visibility,
        bool $ownerOnly,
        bool $publicFace,
        string $label,
    ): void {
        if ($scope === ZoneScope::TABLE && ($visibility === ZoneVisibility::PRIVATE || $ownerOnly)) {
            throw new RuleSetManifestInvalidException($label . ' table zone cannot be private or ownerOnly');
        }

        if ($publicFace && $visibility !== ZoneVisibility::PUBLIC) {
            throw new RuleSetManifestInvalidException($label . ' publicFace requires public visibility');
        }
    }

    /**
     * Проверяет совместимость starting со scope/kind.
     *
     * @param ZoneScope $scope Область.
     * @param ZoneKind $kind Вид.
     * @param ManifestStarting $starting Старт.
     * @param string $label Путь.
     *
     * @return void
     *
     * @throws RuleSetManifestInvalidException Если source несовместим с зоной.
     */
    private function assertStartingConstraints(
        ZoneScope $scope,
        ZoneKind $kind,
        ManifestStarting $starting,
        string $label,
    ): void {
        if ($starting->getSource() === StartingSource::SEAT_DECK) {
            $this->assertSeatDeckZone($scope, $kind, $label);
        }

        if ($starting->getSource() === StartingSource::DRAW_FROM_DECK && $scope !== ZoneScope::SEAT) {
            throw new RuleSetManifestInvalidException($label . ' drawFromDeck requires seat zone');
        }
    }

    /**
     * Проверяет, что seatDeck объявлен на личной deck-зоне.
     *
     * @param ZoneScope $scope Область.
     * @param ZoneKind $kind Вид.
     * @param string $label Путь.
     *
     * @return void
     *
     * @throws RuleSetManifestInvalidException Если это не seat deck.
     */
    private function assertSeatDeckZone(ZoneScope $scope, ZoneKind $kind, string $label): void
    {
        if ($scope !== ZoneScope::SEAT || $kind !== ZoneKind::DECK) {
            throw new RuleSetManifestInvalidException($label . ' seatDeck requires seat deck zone');
        }
    }

    /**
     * Проверяет наличие личной зоны deck при drawFromDeck в режиме.
     *
     * @param array<int, ManifestZone> $zones Зоны режима.
     * @param string $label Путь.
     *
     * @return void
     *
     * @throws RuleSetManifestInvalidException Если личной колоды нет.
     */
    private function assertPersonalDeckForDraw(array $zones, string $label): void
    {
        $hasDeck = false;
        $hasDraw = false;
        foreach ($zones as $zone) {
            $hasDeck = $hasDeck || ($zone->getScope() === ZoneScope::SEAT && $zone->getKind() === ZoneKind::DECK);
            $hasDraw = $hasDraw || $zone->getStarting()->getSource() === StartingSource::DRAW_FROM_DECK;
        }

        if ($hasDraw && !$hasDeck) {
            throw new RuleSetManifestInvalidException($label . ' drawFromDeck requires seat deck zone');
        }
    }
}
