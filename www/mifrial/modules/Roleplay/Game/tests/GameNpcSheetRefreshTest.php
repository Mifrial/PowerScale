<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheetEngines;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Service\GameNpcSheetRefresh;
use PHPUnit\Framework\TestCase;

/**
 * Пересчёт листа NPC при чтении.
 */
final class GameNpcSheetRefreshTest extends TestCase
{
    /**
     * Состояния боя из сохранённого листа не теряются при пересборке.
     *
     * @return void
     */
    public function testKeepsRuntimeStates(): void
    {
        $states = [[
            'id' => 1,
            'stateRuleCode' => 'electrocharge',
            'value' => 1,
            'boundSourceKey' => 'inventory:5',
        ]];
        $engine = $this->engine([
            'sheet' => [
                'characteristics' => [],
                'money' => 0,
            ],
        ]);

        $version = (new GameNpcSheetRefresh($engine))->apply([
            'spaceId' => 13,
            'rulesRevision' => 50,
            'choices' => ['name' => 'Колдунец'],
            'sheet' => ['states' => $states, 'money' => 0],
        ]);

        self::assertSame($states, $version['sheet']['states']);
    }

    /**
     * Временные состояния эффектов не переносятся в сохранённый снимок.
     *
     * @return void
     */
    public function testDropsRuntimeEffectStates(): void
    {
        $previous = [[
            'stateRuleCode' => 'blindness',
            'value' => 4,
            'runtimeId' => '9:blindness',
            'runtime' => true,
        ], [
            'stateRuleCode' => 'electrocharge',
            'value' => 1,
        ]];

        $version = (new GameNpcSheetRefresh($this->engine([
            'sheet' => ['characteristics' => [], 'money' => 0],
        ])))->apply([
            'spaceId' => 13,
            'rulesRevision' => 50,
            'choices' => ['name' => 'Колдунец'],
            'sheet' => ['states' => $previous, 'money' => 0],
        ]);

        self::assertSame([$previous[1]], $version['sheet']['states']);
    }

    /**
     * Строгий пересчёт отдаёт лист с проекцией состояний.
     *
     * @return void
     */
    public function testApplyOrFailReturnsStateFields(): void
    {
        $version = (new GameNpcSheetRefresh($this->engine([
            'sheet' => [
                'stateFields' => ['wound' => ['total' => 1, 'rows' => [['value' => 1]]]],
                'money' => 0,
            ],
        ])))->applyOrFail([
            'spaceId' => 13,
            'rulesRevision' => 50,
            'choices' => ['name' => 'Колдунец'],
            'sheet' => ['states' => [], 'money' => 0],
        ]);

        self::assertArrayHasKey('stateFields', $version['sheet']);
    }

    /**
     * Без свежей проекции строгий пересчёт не откатывается на снимок.
     *
     * @return void
     */
    public function testApplyOrFailRejectsSheetWithoutStateFields(): void
    {
        $this->expectException(GameInvalidException::class);

        (new GameNpcSheetRefresh($this->engine([
            'sheet' => ['characteristics' => [], 'money' => 0],
        ])))->applyOrFail([
            'spaceId' => 13,
            'rulesRevision' => 50,
            'choices' => ['name' => 'Колдунец'],
            'sheet' => ['states' => [], 'money' => 0],
        ]);
    }

    /**
     * Движок, возвращающий заданный лист.
     *
     * @param array<string, mixed> $report Отчёт.
     *
     * @return ICharacterSheetEngines Движок.
     */
    private function engine(array $report): ICharacterSheetEngines
    {
        return new class ($report) implements ICharacterSheetEngines {
            /**
             * @param array<string, mixed> $report Отчёт.
             */
            public function __construct(private readonly array $report)
            {
            }

            public function build(
                array $choices,
                int $spaceId,
                int $revision,
                ?array $expectedSheet,
                ?array $previousSheet = null,
            ): array {
                return ['kind' => 'ok'] + $this->report;
            }

            public function remap(
                array $choices,
                int $spaceId,
                int $sourceRevision,
                int $targetRevision,
                ?array $previousSheet = null,
                ?int $sourceSpaceId = null,
            ): array {
                return ['kind' => 'ok'] + $this->report;
            }
        };
    }
}
