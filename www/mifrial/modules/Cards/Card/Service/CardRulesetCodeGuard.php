<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Service;

use Mifrial\Cards\Card\Dto\ManifestType;
use Mifrial\Cards\Card\Dto\ManifestZone;
use Mifrial\Cards\Card\Dto\RuleSetManifest;
use Mifrial\Cards\Card\Exception\CardRulesetConflictException;

/**
 * Запрещает жёсткое удаление уже сохранённых кодов манифеста.
 */
final class CardRulesetCodeGuard
{
    /**
     * Проверяет, что все сохранённые коды остались в новом манифесте.
     *
     * @param RuleSetManifest $oldManifest Прежний манифест.
     * @param RuleSetManifest $newManifest Новый манифест.
     *
     * @return void
     *
     * @throws CardRulesetConflictException Если код или пара удалены.
     */
    public function assertPreserved(RuleSetManifest $oldManifest, RuleSetManifest $newManifest): void
    {
        $this->assertModes($oldManifest, $newManifest);
        $this->assertTypes($oldManifest, $newManifest);
        $this->assertTokenTypes($oldManifest, $newManifest);
    }

    /**
     * Проверяет режимы и пары «режим + зона».
     *
     * @param RuleSetManifest $oldManifest Прежний манифест.
     * @param RuleSetManifest $newManifest Новый манифест.
     *
     * @return void
     *
     * @throws CardRulesetConflictException Если режим или зона удалены.
     */
    private function assertModes(RuleSetManifest $oldManifest, RuleSetManifest $newManifest): void
    {
        $newModes = [];
        foreach ($newManifest->getModes() as $mode) {
            $newModes[$mode->getCode()] = $mode;
        }

        foreach ($oldManifest->getModes() as $oldMode) {
            $oldModeCode = $oldMode->getCode();
            if (!isset($newModes[$oldModeCode])) {
                throw new CardRulesetConflictException('mode', $oldModeCode);
            }

            $this->assertZones($oldModeCode, $oldMode->getZones(), $newModes[$oldModeCode]->getZones());
        }
    }

    /**
     * Проверяет зоны одного режима.
     *
     * @param string $modeCode Код режима.
     * @param array<int, ManifestZone> $oldZones Прежние зоны.
     * @param array<int, ManifestZone> $newZones Новые зоны.
     *
     * @return void
     *
     * @throws CardRulesetConflictException Если зона удалена.
     */
    private function assertZones(string $modeCode, array $oldZones, array $newZones): void
    {
        $newCodes = [];
        foreach ($newZones as $zone) {
            $newCodes[$zone->getCode()] = true;
        }

        foreach ($oldZones as $oldZone) {
            if (!isset($newCodes[$oldZone->getCode()])) {
                throw new CardRulesetConflictException('zone', $oldZone->getCode(), $modeCode);
            }
        }
    }

    /**
     * Проверяет типы и пары «тип + поле».
     *
     * @param RuleSetManifest $oldManifest Прежний манифест.
     * @param RuleSetManifest $newManifest Новый манифест.
     *
     * @return void
     *
     * @throws CardRulesetConflictException Если тип или поле удалены.
     */
    private function assertTypes(RuleSetManifest $oldManifest, RuleSetManifest $newManifest): void
    {
        $newTypes = [];
        foreach ($newManifest->getTypes() as $type) {
            $newTypes[$type->getCode()] = $type;
        }

        foreach ($oldManifest->getTypes() as $oldType) {
            $oldTypeCode = $oldType->getCode();
            if (!isset($newTypes[$oldTypeCode])) {
                throw new CardRulesetConflictException('type', $oldTypeCode);
            }

            $this->assertFields($oldTypeCode, $oldType, $newTypes[$oldTypeCode]);
        }
    }

    /**
     * Проверяет поля одного типа.
     *
     * @param string $typeCode Код типа.
     * @param ManifestType $oldType Прежний тип.
     * @param ManifestType $newType Новый тип.
     *
     * @return void
     *
     * @throws CardRulesetConflictException Если поле удалено.
     */
    private function assertFields(string $typeCode, ManifestType $oldType, ManifestType $newType): void
    {
        $newCodes = [];
        foreach ($newType->getFields() as $field) {
            $newCodes[$field->getCode()] = true;
        }

        foreach ($oldType->getFields() as $oldField) {
            if (!isset($newCodes[$oldField->getCode()])) {
                throw new CardRulesetConflictException('field', $oldField->getCode(), null, $typeCode);
            }
        }
    }

    /**
     * Проверяет типы жетонов.
     *
     * @param RuleSetManifest $oldManifest Прежний манифест.
     * @param RuleSetManifest $newManifest Новый манифест.
     *
     * @return void
     *
     * @throws CardRulesetConflictException Если тип жетона удалён.
     */
    private function assertTokenTypes(RuleSetManifest $oldManifest, RuleSetManifest $newManifest): void
    {
        $newCodes = [];
        foreach ($newManifest->getTokenTypes() as $tokenType) {
            $newCodes[$tokenType->getCode()] = true;
        }

        foreach ($oldManifest->getTokenTypes() as $oldTokenType) {
            if (!isset($newCodes[$oldTokenType->getCode()])) {
                throw new CardRulesetConflictException('tokenType', $oldTokenType->getCode());
            }
        }
    }
}
