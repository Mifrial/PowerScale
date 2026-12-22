<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Tests;

use Mifrial\Cards\Card\Constant\DkiManifest;
use Mifrial\Cards\Card\Dto\ManifestField;
use Mifrial\Cards\Card\Dto\ManifestLayoutSlot;
use Mifrial\Cards\Card\Dto\ManifestType;
use Mifrial\Cards\Card\Dto\RuleSetManifest;
use Mifrial\Cards\Card\Enum\CardFieldType;
use Mifrial\Cards\Card\Enum\CardLayoutSlot;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Service\RuleSetManifestValidator;
use Mifrial\Cards\Card\Service\TypeSchemaMerger;
use Mifrial\Cards\Card\Tests\Fixture\DuelManifest;
use PHPUnit\Framework\TestCase;

final class TypeSchemaMergerTest extends TestCase
{
    /**
     * DKI artifact+creature объединяет поля без дублей и блоки по первому появлению.
     *
     * @return void
     */
    public function testDkiArtifactCreature(): void
    {
        $manifest = (new RuleSetManifestValidator())->validateManifest(DkiManifest::data());
        $schema = (new TypeSchemaMerger())->merge($manifest, ['artifact', 'creature']);
        $fieldCodes = array_map(static fn (ManifestField $field): string => $field->getCode(), $schema->getFields());
        self::assertSame(
            ['mana_cost', 'tags', 'unique', 'description', 'tokens', 'leadership_cost', 'attack', 'health'],
            $fieldCodes,
        );
        self::assertCount(count(array_unique($fieldCodes)), $fieldCodes);
        self::assertSame(
            ['headerRight', 'art', 'typeLine', 'body', 'corner'],
            array_map(static fn (ManifestLayoutSlot $slot): string => $slot->getSlot()->value, $schema->getSlots()),
        );
        self::assertSame(
            ['mana_cost', 'leadership_cost'],
            $schema->getSlots()[0]->getFields(),
        );
        self::assertSame(['tags', 'unique'], $schema->getSlots()[2]->getFields());
        self::assertSame(['attack', 'health'], $schema->getSlots()[4]->getFields());
    }

    /**
     * DKI enchantment+wall: поля стены и общие поля без дублей.
     *
     * @return void
     */
    public function testDkiEnchantmentWall(): void
    {
        $manifest = (new RuleSetManifestValidator())->validateManifest(DkiManifest::data());
        $schema = (new TypeSchemaMerger())->merge($manifest, ['enchantment', 'wall']);
        $fieldCodes = array_map(static fn (ManifestField $field): string => $field->getCode(), $schema->getFields());
        self::assertSame(['mana_cost', 'tags', 'unique', 'description', 'tokens', 'wall', 'attack', 'health'], $fieldCodes);
        self::assertSame(
            ['wall', 'attack', 'health'],
            $schema->getSlots()[4]->getFields(),
        );
        self::assertSame(['description', 'tokens'], $schema->getSlots()[3]->getFields());
    }

    /**
     * Duel fighter+scout: общие keywords/rules один раз, header накапливает поля.
     *
     * @return void
     */
    public function testDuelFighterScout(): void
    {
        $manifest = (new RuleSetManifestValidator())->validateManifest(DuelManifest::data());
        $schema = (new TypeSchemaMerger())->merge($manifest, ['fighter', 'scout']);
        $fieldCodes = array_map(static fn (ManifestField $field): string => $field->getCode(), $schema->getFields());
        self::assertSame(
            ['might', 'stance', 'keywords', 'elite', 'portrait', 'rules', 'agility', 'trait'],
            $fieldCodes,
        );
        self::assertSame(
            ['headerRight', 'art', 'typeLine', 'body', 'corner'],
            array_map(static fn (ManifestLayoutSlot $slot): string => $slot->getSlot()->value, $schema->getSlots()),
        );
        self::assertSame(['stance', 'trait'], $schema->getSlots()[0]->getFields());
        self::assertSame(['might', 'elite', 'agility'], $schema->getSlots()[4]->getFields());
        self::assertSame(['portrait'], $schema->getSlots()[1]->getFields());
    }

    /**
     * required итоговое = OR; несовместимые поля дают CARD_INVALID.
     *
     * @return void
     */
    public function testRequiredOrAndIncompatibleFields(): void
    {
        $first = new ManifestType('first', 'Первый', true, [
            new ManifestField('power', 'Сила', CardFieldType::NUMBER, false),
        ], [new ManifestLayoutSlot(CardLayoutSlot::CORNER, ['power'])]);
        $second = new ManifestType('second', 'Второй', true, [
            new ManifestField('power', 'Сила', CardFieldType::NUMBER, true),
        ], [new ManifestLayoutSlot(CardLayoutSlot::CORNER, ['power'])]);
        $manifest = new RuleSetManifest('custom', 'Custom', [], [$first, $second], []);
        $schema = (new TypeSchemaMerger())->merge($manifest, ['first', 'second']);
        self::assertTrue($schema->getFields()[0]->isRequired());

        $conflict = new ManifestType('third', 'Третий', true, [
            new ManifestField('power', 'Другая сила', CardFieldType::TEXT, true),
        ], [new ManifestLayoutSlot(CardLayoutSlot::CORNER, ['power'])]);
        $badManifest = new RuleSetManifest('custom', 'Custom', [], [$first, $conflict], []);
        $this->expectCardInvalid(static function () use ($badManifest): void {
            (new TypeSchemaMerger())->merge($badManifest, ['first', 'third']);
        });
    }

    /**
     * Пустой список, неизвестный, неактивный и дублирующийся тип — CARD_INVALID.
     *
     * @return void
     */
    public function testInvalidTypesList(): void
    {
        $manifest = (new RuleSetManifestValidator())->validateManifest(DkiManifest::data());
        $merger = new TypeSchemaMerger();
        $this->expectCardInvalid(static fn () => $merger->merge($manifest, []));
        $this->expectCardInvalid(static fn () => $merger->merge($manifest, ['missing']));
        $this->expectCardInvalid(static fn () => $merger->merge($manifest, ['hero', 'hero']));

        $inactiveData = DkiManifest::data();
        $inactiveData['types'][0]['active'] = false;
        $inactive = (new RuleSetManifestValidator())->validateManifest($inactiveData);
        $this->expectCardInvalid(static fn () => $merger->merge($inactive, ['hero']));
    }

    /**
     * Неактивное поле исключено из схемы и блоков; required не сохраняется.
     *
     * @return void
     */
    public function testInactiveFieldIsHidden(): void
    {
        $data = DuelManifest::data();
        $data['types'][0]['fields'][1]['active'] = false;
        $manifest = (new RuleSetManifestValidator())->validateManifest($data);
        $schema = (new TypeSchemaMerger())->merge($manifest, ['fighter', 'scout']);
        $fieldCodes = array_map(static fn (ManifestField $field): string => $field->getCode(), $schema->getFields());
        self::assertNotContains('stance', $fieldCodes);
        self::assertSame(['trait'], $schema->getSlots()[0]->getFields());
    }

    /**
     * Прежний неактивный тип разрешён через allowedInactiveTypes, новый — нет.
     *
     * @return void
     */
    public function testAllowedInactiveTypes(): void
    {
        $data = DuelManifest::data();
        $data['types'][1]['active'] = false;
        $manifest = (new RuleSetManifestValidator())->validateManifest($data);
        $merger = new TypeSchemaMerger();
        $this->expectCardInvalid(static fn () => $merger->merge($manifest, ['fighter', 'scout']));
        $schema = $merger->merge($manifest, ['fighter', 'scout'], ['scout']);
        $fieldCodes = array_map(static fn (ManifestField $field): string => $field->getCode(), $schema->getFields());
        self::assertContains('agility', $fieldCodes);

        $data['types'][0]['active'] = false;
        $secondInactive = (new RuleSetManifestValidator())->validateManifest($data);
        $this->expectCardInvalid(
            static fn () => $merger->merge($secondInactive, ['fighter', 'scout'], ['scout']),
        );
    }

    /**
     * Проверяет код ошибки CARD_INVALID.
     *
     * @param callable(): void $action Действие.
     *
     * @return void
     */
    private function expectCardInvalid(callable $action): void
    {
        try {
            $action();
            self::fail('Card merger must reject invalid input');
        } catch (CardInvalidException $exception) {
            self::assertSame('CARD_INVALID', $exception->getErrorCode());
        }
    }
}
