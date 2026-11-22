<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Tests;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryCreatureNew;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryCreatureRecord;
use Mifrial\Roleplay\Bestiary\Enum\BestiaryScope;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryConflictException;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryCreatures;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryGameScope;
use Mifrial\Roleplay\Bestiary\Service\BestiaryAccess;
use Mifrial\Roleplay\Bestiary\Service\BestiaryEditor;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use PHPUnit\Framework\TestCase;

/**
 * Создание, копирование, правка и публикация существа.
 */
final class BestiaryEditorTest extends TestCase
{
    /**
     * Из расы: метки берутся из входа, код мира — из среза.
     *
     * @return void
     */
    public function testCreateFromRace(): void
    {
        $written = [];
        $creatures = $this->creatures($written);
        $editor = $this->editor($creatures);
        $record = $editor->createFromRace($this->fields([
            'scope' => 'personal',
            'baseRaceCode' => 'wolf',
            'spaceId' => 3,
            'revision' => 2,
        ]), $this->actor());

        self::assertSame(7, $record->getId());
        self::assertSame('world', $written['spaceCode']);
        self::assertSame(3, $written['spaceId']);
        self::assertSame(2, $written['revision']);
        self::assertSame('wolf', $written['baseRaceCode']);
    }

    /**
     * Для игры метки приходят из игры, а не из входа.
     *
     * @return void
     */
    public function testCreateFromRaceInGameUsesGameRules(): void
    {
        $written = [];
        $creatures = $this->creatures($written);
        $editor = $this->editor($creatures);
        $editor->createFromRace($this->fields([
            'scope' => 'game',
            'gameId' => 7,
            'spaceId' => 999,
            'revision' => 999,
        ]), $this->actor());

        self::assertSame(3, $written['spaceId']);
        self::assertSame(2, $written['revision']);
        self::assertSame('world', $written['spaceCode']);
        self::assertSame(7, $written['gameId']);
    }

    /**
     * Копия берёт choices и расу исходника и хранит lineage.
     *
     * @return void
     */
    public function testCreateFromCreature(): void
    {
        $written = [];
        $creatures = $this->creatures($written);
        $source = $this->record(['id' => 21, 'base_race_code' => 'mutant']);
        $creatures->method('getForActor')->with(21, 5, null)->willReturn($source);

        $this->editor($creatures)->createFromCreature(21, $this->fields([
            'scope' => 'personal',
            'name' => 'Вожак',
        ]), $this->actor());

        self::assertSame(['abilities' => ['bite']], $written['choices']);
        self::assertSame('mutant', $written['baseRaceCode']);
        self::assertSame(21, $written['sourceCreatureId']);
        self::assertSame(3, $written['spaceId']);
        self::assertSame(2, $written['revision']);
    }

    /**
     * Актуальная версия проходит, устаревшая даёт конфликт.
     *
     * @return void
     */
    public function testUpdateChecksExpectedVersion(): void
    {
        $written = [];
        $creatures = $this->creatures($written);
        $record = $this->record(['actual_version' => 2]);
        $creatures->method('get')->with(7)->willReturn($record);
        $creatures->expects(self::once())->method('save')->with($record, ['abilities' => []], null)
            ->willReturn($record);

        $editor = $this->editor($creatures);
        $editor->update(7, 2, ['abilities' => []], null, $this->actor());

        $this->expectException(BestiaryConflictException::class);
        $editor->update(7, 1, ['abilities' => []], null, $this->actor());
    }

    /**
     * Публикация создаёт новую запись и не трогает исходную.
     *
     * @return void
     */
    public function testPublishCopiesInsteadOfChangingScope(): void
    {
        $written = [];
        $creatures = $this->creatures($written);
        $source = $this->record(['id' => 21, 'owner_id' => 5]);
        $creatures->method('getForActor')->with(21, 5, null)->willReturn($source);
        $creatures->expects(self::never())->method('save');

        $copy = $this->editor($creatures)->publish(21, BestiaryScope::Personal, $this->actor());

        self::assertSame(7, $copy->getId());
        self::assertSame('personal', $written['scope']);
        self::assertSame(21, $written['sourceCreatureId']);
        self::assertSame(5, $written['ownerId']);
        self::assertNull($written['gameId']);
        self::assertSame(['abilities' => ['bite']], $written['choices']);
    }

    /**
     * Публикация в общую область не назначает владельца.
     *
     * @return void
     */
    public function testPublishSharedHasNoOwner(): void
    {
        $written = [];
        $creatures = $this->creatures($written);
        $creatures->method('getForActor')->willReturn($this->record(['id' => 21]));

        $this->editor($creatures)->publish(21, BestiaryScope::Shared, new RequestActor(5, [], true));

        self::assertSame('shared', $written['scope']);
        self::assertNull($written['ownerId']);
    }

    /**
     * Редактор с фиктивными портами.
     *
     * @param IBestiaryCreatures $creatures Хранение.
     *
     * @return BestiaryEditor Редактор.
     */
    private function editor(IBestiaryCreatures $creatures): BestiaryEditor
    {
        $slices = $this->createMock(ICharacterRuleSlices::class);
        $slices->method('get')->willReturnCallback(
            static fn (int $spaceId, int $revision): CharacterRuleSlice => self::slice($spaceId, $revision),
        );
        $gameScope = $this->createMock(IBestiaryGameScope::class);
        $gameScope->method('isGameEditor')->willReturn(true);
        $gameScope->method('isGameOpen')->willReturn(true);
        $gameScope->method('gameRules')->willReturn([
            'spaceId' => 3,
            'spaceCode' => 'world',
            'revision' => 2,
        ]);

        return new BestiaryEditor(
            $creatures,
            new BestiaryAccess($gameScope),
            $slices,
            $gameScope,
        );
    }

    /**
     * Хранение с перехватом создаваемых полей.
     *
     * @param array<string, mixed> $written Сюда пишутся поля create.
     *
     * @return IBestiaryCreatures Порт.
     */
    private function creatures(array &$written): IBestiaryCreatures
    {
        $creatures = $this->createMock(IBestiaryCreatures::class);
        $creatures->method('create')->willReturnCallback(
            static function (BestiaryCreatureNew $new) use (&$written): BestiaryCreatureRecord {
                $written = $new->fields();

                return self::record(['id' => 7]);
            },
        );
        $creatures->method('save')->willReturn(self::record(['id' => 7]));

        return $creatures;
    }

    /**
     * Тестовый актор.
     *
     * @return RequestActor Актор.
     */
    private function actor(): RequestActor
    {
        return new RequestActor(5, [], false);
    }

    /**
     * Поля входа.
     *
     * @param array<string, mixed> $overrides Замены.
     *
     * @return array<string, mixed> Поля.
     */
    private function fields(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Волк',
            'scope' => 'personal',
            'ownerId' => 5,
            'gameId' => null,
            'baseRaceCode' => null,
            'sourceCreatureId' => null,
            'choices' => ['abilities' => ['bite']],
            'spaceId' => null,
            'revision' => null,
            'spaceCode' => null,
            'meta' => null,
        ], $overrides);
    }

    /**
     * Строка существа.
     *
     * @param array<string, mixed> $overrides Замены.
     *
     * @return BestiaryCreatureRecord Строка.
     */
    private static function record(array $overrides = []): BestiaryCreatureRecord
    {
        return BestiaryCreatureRecord::fromNormalized(array_merge([
            'id' => 21,
            'name' => 'Волк',
            'scope' => 'personal',
            'owner_id' => 5,
            'game_id' => null,
            'base_race_code' => 'wolf',
            'source_creature_id' => null,
            'version' => [
                'choices' => ['abilities' => ['bite']],
                'sheet' => [],
                'spaceId' => 3,
                'spaceCode' => 'world',
                'rulesRevision' => 2,
            ],
            'actual_version' => 1,
        ], $overrides));
    }

    /**
     * Срез с расой wolf.
     *
     * @param int $spaceId Мир.
     * @param int $revision Ревизия.
     *
     * @return CharacterRuleSlice Срез.
     */
    private static function slice(int $spaceId, int $revision): CharacterRuleSlice
    {
        return new CharacterRuleSlice($spaceId, $revision, 'world', [
            new CharacterResolvedRule(
                new RuleVersionRecord(10, 1, 'wolf', true, 'race', 'Wolf', '', [], [], [], 'needs_work', '', DateTime::now()),
                [],
            ),
        ], []);
    }
}
