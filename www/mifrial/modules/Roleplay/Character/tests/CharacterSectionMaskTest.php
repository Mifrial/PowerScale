<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterOpening;
use Mifrial\Roleplay\Character\Dto\CharacterRecord;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Dto\CharacterValidation;
use Mifrial\Roleplay\Character\Enum\CharacterSheetSection;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheets;
use Mifrial\Roleplay\Character\Service\Read\CharacterSectionMask;
use Mifrial\Roleplay\Character\Service\Read\CharacterViewAssembler;
use PHPUnit\Framework\TestCase;

final class CharacterSectionMaskTest extends TestCase
{
    /**
     * Чужой видит только ключи выданных секций и active.
     *
     * @return void
     */
    public function testMaskKeepsGrantedKeysOnly(): void
    {
        $mask = new CharacterSectionMask();
        $masked = $mask->apply(
            [
                'name' => 'Hero',
                'shortDescription' => 'Brief',
                'raceCode' => 'elf',
                'inventory' => [['ruleCode' => 'sword']],
                'limits' => ['os' => 1],
                'customRules' => [['id' => 1]],
                'ageYears' => 20,
            ],
            [
                'racialAbilityCodes' => ['sight'],
                'equippedModifiers' => [],
                'money' => 3,
                'height' => ['base' => 9, 'size' => -3],
                'body' => ['base' => ['shape' => 'ellipse']],
                'active' => true,
            ],
            ['race', 'inventory'],
        );

        self::assertSame([
            'raceCode' => 'elf',
            'inventory' => [['ruleCode' => 'sword']],
        ], $masked['choices']);
        self::assertSame([
            'racialAbilityCodes' => ['sight'],
            'equippedModifiers' => [],
            'active' => true,
        ], $masked['sheet']);
    }

    /**
     * Состояния и чувства не теряются, когда секция выдана.
     *
     * @return void
     */
    public function testMaskKeepsStatesAndSenses(): void
    {
        $mask = new CharacterSectionMask();
        $masked = $mask->apply(
            [],
            [
                'states' => [['id' => 1, 'stateRuleCode' => 'stunned']],
                'senses' => [['ruleCode' => 'sight']],
                'characteristics' => [],
            ],
            ['states'],
        );

        self::assertSame([
            'states' => [['id' => 1, 'stateRuleCode' => 'stunned']],
            'senses' => [['ruleCode' => 'sight']],
        ], $masked['sheet']);
    }

    /**
     * JSON чужого без заметок и закрытых ключей.
     *
     * @return void
     */
    public function testStrangerDetailOmitsOwnerFields(): void
    {
        $slices = $this->createMock(ICharacterRuleSlices::class);
        $slices->method('get')->willReturn(new CharacterRuleSlice(2, 3, 'world', [], []));
        $sheets = $this->createMock(ICharacterSheets::class);
        $sheets->method('validate')->willReturn(new CharacterValidation([], [], [], 0, [], [], [], true));
        $assembler = new CharacterViewAssembler(new CharacterSectionMask(), $slices, $sheets);
        $record = CharacterRecord::fromNormalized([
            'id' => 4,
            'owner_id' => 1,
            'space_id' => 2,
            'rules_revision' => 3,
            'name' => 'Hero',
            'active' => true,
            'actual_version' => 2,
            'choices' => [
                'name' => 'Hero',
                'limits' => ['os' => 1],
                'customRules' => [],
                'inventory' => [],
            ],
            'sheet' => ['active' => true, 'money' => 1],
            'visibility_fields' => ['inventory'],
            'is_public' => true,
            'created_at' => DateTime::now(),
            'updated_at' => DateTime::now(),
        ]);
        $view = $assembler->detail(new CharacterOpening($record, false, ['inventory'], []));

        self::assertSame('Hero', $view['name']);
        self::assertSame('world', $view['spaceCode']);
        self::assertSame('ready', $view['status']);
        self::assertNull($view['raceLabel']);
        self::assertSame(['inventory'], $view['visibleSections']);
        self::assertSame(['inventory' => []], $view['choices']);
        self::assertArrayNotHasKey('ownerNotes', $view);
        self::assertArrayNotHasKey('actualVersion', $view);
        self::assertArrayNotHasKey('limits', $view['choices']);
        self::assertArrayNotHasKey('name', $view['choices']);
    }

    /**
     * Bypass получает полный лист, но без личных полей владельца.
     *
     * @return void
     */
    public function testFullSheetDetailOmitsOwnerFields(): void
    {
        $slices = $this->createMock(ICharacterRuleSlices::class);
        $slices->method('get')->willReturn(new CharacterRuleSlice(2, 3, 'world', [], []));
        $sheets = $this->createMock(ICharacterSheets::class);
        $sheets->method('validate')->willReturn(new CharacterValidation([], [], [], 0, [], [], [], true));
        $assembler = new CharacterViewAssembler(new CharacterSectionMask(), $slices, $sheets);
        $record = CharacterRecord::fromNormalized([
            'id' => 4,
            'owner_id' => 1,
            'space_id' => 2,
            'rules_revision' => 3,
            'name' => 'Hero',
            'active' => true,
            'actual_version' => 2,
            'choices' => [
                'name' => 'Hero',
                'customRules' => [['id' => 1]],
                'inventory' => [],
            ],
            'sheet' => ['active' => true, 'money' => 1, 'states' => []],
            'visibility_fields' => [],
            'is_public' => false,
            'created_at' => DateTime::now(),
            'updated_at' => DateTime::now(),
        ]);
        $view = $assembler->detail(
            new CharacterOpening($record, false, CharacterSheetSection::codes(), [], true),
        );

        self::assertSame(CharacterSheetSection::codes(), $view['visibleSections']);
        self::assertSame('world', $view['spaceCode']);
        self::assertSame($record->getChoices(), $view['choices']);
        self::assertArrayNotHasKey('ownerNotes', $view);
        self::assertArrayNotHasKey('viewers', $view);
        self::assertArrayNotHasKey('actualVersion', $view);
    }
}
