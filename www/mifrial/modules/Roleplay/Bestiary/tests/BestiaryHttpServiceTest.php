<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Tests;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\Kernel\Value\Optional\OptionalArray;
use Mifrial\Core\Kernel\Value\Optional\OptionalInt;
use Mifrial\Core\Kernel\Value\Optional\OptionalString;
use Mifrial\Core\SmartTable\Dto\ListResult;
use Mifrial\Core\SmartTable\Interface\Service\IConditionalOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Roleplay\Bestiary\Dto\Action\CreateBestiaryCreatureInput;
use Mifrial\Roleplay\Bestiary\Dto\Action\FindBestiaryCreatureInput;
use Mifrial\Roleplay\Bestiary\Dto\Action\GetBestiaryCreatureInput;
use Mifrial\Roleplay\Bestiary\Dto\Action\PublishBestiaryCreatureInput;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryCreatureNew;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryCreatureRecord;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryCreatures;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryGameScope;
use Mifrial\Roleplay\Bestiary\Repository\BestiaryCreatureRepository;
use Mifrial\Roleplay\Bestiary\Service\BestiaryAccess;
use Mifrial\Roleplay\Bestiary\Service\BestiaryEditor;
use Mifrial\Roleplay\Bestiary\Service\BestiaryHttpService;
use Mifrial\Roleplay\Bestiary\Service\BestiaryViewAssembler;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use PHPUnit\Framework\TestCase;

/**
 * Оркестрация HTTP-сценариев редактора.
 */
final class BestiaryHttpServiceTest extends TestCase
{
    /**
     * Создание из расы отдаёт вид новой строки.
     *
     * @return void
     */
    public function testCreate(): void
    {
        $creatures = $this->createMock(IBestiaryCreatures::class);
        $creatures->method('create')->willReturnCallback(
            static fn (BestiaryCreatureNew $new): BestiaryCreatureRecord => self::record(),
        );
        $service = $this->service($creatures);

        $view = $service->create(new CreateBestiaryCreatureInput(
            'Волк',
            'personal',
            ['raceCode' => 'wolf'],
            OptionalString::present('wolf'),
            OptionalInt::absent(),
            OptionalInt::present(3),
            OptionalInt::present(2),
            OptionalInt::absent(),
            OptionalArray::absent(),
            OptionalArray::absent(),
        ));

        self::assertSame(7, $view['id']);
        self::assertSame('personal', $view['scope']);
        self::assertArrayHasKey('version', $view);
        self::assertArrayNotHasKey('sheet', $view);
    }

    /**
     * Чтение передаёт игру контекста в публичный порт.
     *
     * @return void
     */
    public function testGetPassesGameContext(): void
    {
        $creatures = $this->createMock(IBestiaryCreatures::class);
        $creatures->expects(self::once())->method('getForActor')->with(7, 5, 9)
            ->willReturn(self::record());

        $view = $this->service($creatures)->get(new GetBestiaryCreatureInput(
            7,
            OptionalInt::present(9),
        ));

        self::assertSame(7, $view['id']);
    }

    /**
     * Список личных существ сужается по владельцу актора.
     *
     * @return void
     */
    public function testFindPageFiltersOwner(): void
    {
        $records = $this->createMock(IOpenedRecords::class);
        $records->expects(self::exactly(2))->method('getList')->willReturnCallback(
            static function (object $query): ListResult {
                $conditions = $query->filter()?->children() ?? [];
                self::assertNotEmpty($conditions);

                return new ListResult([self::row()], 1);
            },
        );
        $conditional = $this->createMock(IConditionalOpenedRecords::class);
        $repository = new BestiaryCreatureRepository($records, $conditional);
        $service = $this->service($this->createMock(IBestiaryCreatures::class), $repository);

        $result = $service->findPage(new FindBestiaryCreatureInput(
            OptionalString::present('personal'),
            OptionalArray::absent(),
            OptionalString::absent(),
            OptionalInt::absent(),
            OptionalInt::absent(),
            OptionalInt::absent(),
        ));

        self::assertCount(1, $result['items']);
        self::assertSame(1, $result['total']);
    }

    /**
     * Публикация в игру не поддерживается.
     *
     * @return void
     */
    public function testPublishRejectsGameTarget(): void
    {
        $service = $this->service($this->createMock(IBestiaryCreatures::class));

        $this->expectException(BestiaryInvalidException::class);
        $service->publish(new PublishBestiaryCreatureInput(7, 'game'));
    }

    /**
     * Сценарий с тестовыми портами.
     *
     * @param IBestiaryCreatures $creatures Хранение.
     * @param BestiaryCreatureRepository|null $repository Выборки.
     *
     * @return BestiaryHttpService Сценарий.
     */
    private function service(
        IBestiaryCreatures $creatures,
        ?BestiaryCreatureRepository $repository = null,
    ): BestiaryHttpService {
        $userAccess = $this->createMock(IUserAccess::class);
        $userAccess->method('requireActor')->willReturn(new RequestActor(5, [], false));

        $gameScope = $this->createMock(IBestiaryGameScope::class);
        $gameScope->method('isGameEditor')->willReturn(true);
        $gameScope->method('isGameOpen')->willReturn(true);
        $gameScope->method('gameRules')->willReturn(['spaceId' => 3, 'spaceCode' => 'world', 'revision' => 2]);
        $slices = $this->createMock(ICharacterRuleSlices::class);
        $slices->method('get')->willReturnCallback(
            static fn (int $spaceId, int $revision): CharacterRuleSlice => new CharacterRuleSlice(
                $spaceId,
                $revision,
                'world',
                [new CharacterResolvedRule(
                    new RuleVersionRecord(10, 1, 'wolf', true, 'race', 'Wolf', '', [], [], [], 'needs_work', '', DateTime::now()),
                    [],
                )],
                [],
            ),
        );

        $editor = new BestiaryEditor($creatures, new BestiaryAccess($gameScope), $slices, $gameScope);
        $repository ??= new BestiaryCreatureRepository(
            $this->createMock(IOpenedRecords::class),
            $this->createMock(IConditionalOpenedRecords::class),
        );

        return new BestiaryHttpService(
            $userAccess,
            $editor,
            $creatures,
            new BestiaryAccess($gameScope),
            $repository,
            new BestiaryViewAssembler(),
        );
    }

    /**
     * Строка существа.
     *
     * @return BestiaryCreatureRecord Строка.
     */
    private static function record(): BestiaryCreatureRecord
    {
        return BestiaryCreatureRecord::fromNormalized(self::row());
    }

    /**
     * Нормализованная строка существа.
     *
     * @return array<string, mixed> Строка.
     */
    private static function row(): array
    {
        return [
            'id' => 7,
            'name' => 'Волк',
            'scope' => 'personal',
            'owner_id' => 5,
            'game_id' => null,
            'base_race_code' => 'wolf',
            'source_creature_id' => null,
            'version' => [
                'choices' => ['raceCode' => 'wolf'],
                'sheet' => ['race' => ['code' => 'wolf']],
                'spaceId' => 3,
                'spaceCode' => 'world',
                'rulesRevision' => 2,
            ],
            'actual_version' => 1,
        ];
    }
}
