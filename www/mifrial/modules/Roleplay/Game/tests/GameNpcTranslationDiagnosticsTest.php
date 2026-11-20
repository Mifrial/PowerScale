<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Roleplay\Game\Service\GameNpcTranslationDiagnostics;
use PHPUnit\Framework\TestCase;

/**
 * Компактная диагностика отличий перевода NPC.
 */
final class GameNpcTranslationDiagnosticsTest extends TestCase
{
    /**
     * Отличия выводятся путями, additions и deletions — словами.
     *
     * @return void
     */
    public function testChangesDescribePaths(): void
    {
        $before = [
            'choices' => ['abilities' => [['ruleCode' => 'old', 'level' => 1]]],
            'sheet' => ['characteristics' => [['delta' => -9]]],
        ];
        $after = [
            'choices' => ['abilities' => [['ruleCode' => 'new', 'level' => 2]]],
            'sheet' => ['characteristics' => [['delta' => 0, 'extra' => true]]],
        ];

        self::assertSame([
            'choices.abilities[0].ruleCode: old → new',
            'choices.abilities[0].level: 1 → 2',
            'sheet.characteristics[0].delta: -9 → 0',
            'sheet.characteristics[0].extra: добавлено',
        ], GameNpcTranslationDiagnostics::changes($before, $after));
    }

    /**
     * Число строк ограничено.
     *
     * @return void
     */
    public function testChangesAreLimited(): void
    {
        $before = ['sheet' => ['a' => 1, 'b' => 2, 'c' => 3, 'd' => 4]];
        $after = ['sheet' => ['a' => 5, 'b' => 6, 'c' => 7, 'd' => 8]];

        self::assertCount(2, GameNpcTranslationDiagnostics::changes($before, $after, 2));
    }

    /**
     * Объяснение группируется по символам листа и называет характеристики и источники.
     *
     * @return void
     */
    public function testExplainGroupsBySheetSubject(): void
    {
        $before = [
            'choices' => [],
            'sheet' => [
                'characteristics' => [[
                    'characteristicCode' => 'dexterity',
                    'ruleCode' => 'dexterity',
                    'base' => ['base' => 3, 'size' => 0],
                    'value' => ['base' => 3, 'size' => -3],
                    'delta' => -9,
                    'modifiers' => [
                        ['sourceRuleCode' => 'training', 'delta' => 0],
                        ['sourceRuleCode' => 'shock', 'delta' => -9],
                    ],
                ]],
                'resources' => [[
                    'ruleCode' => 'action-points',
                    'base' => 5,
                    'current' => 0,
                    'bonuses' => [
                        ['sourceRuleCode' => 'unconscious', 'delta' => -5],
                        ['sourceRuleCode' => 'maim', 'delta' => -1],
                    ],
                ]],
                'states' => [['id' => 3, 'stateRuleCode' => 'shock', 'value' => 9]],
            ],
        ];
        $after = [
            'choices' => [],
            'sheet' => [
                'characteristics' => [[
                    'characteristicCode' => 'dexterity',
                    'ruleCode' => 'dexterity',
                    'base' => ['base' => 3, 'size' => 0],
                    'value' => ['base' => 3, 'size' => 0],
                    'delta' => 0,
                    'modifiers' => [['sourceRuleCode' => 'training', 'delta' => 0]],
                ]],
                'resources' => [[
                    'ruleCode' => 'action-points',
                    'base' => 5,
                    'current' => 0,
                    'bonuses' => [['sourceRuleCode' => 'perception_source', 'delta' => 1]],
                ]],
                'states' => [['id' => 3, 'stateRuleCode' => 'shock', 'value' => 9]],
            ],
        ];
        $names = static fn (string $code): string => match ($code) {
            'dexterity' => 'Ловкость',
            'shock' => 'Шок',
            'action-points' => 'Очки Действий',
            'unconscious' => 'Потеря сознания',
            'maim' => 'Увечье',
            'perception_source' => 'Восприятие',
            default => $code,
        };

        self::assertSame([
            'Ловкость: поправка (сумма модификаторов): -9 → 0 оч.; '
                . 'итог: -6 → 3 оч. (база + 3×размер); поправки: «Шок» -9 убрана',
            'Очки Действий: поправки к лимиту: «Потеря сознания» -5 убрана, '
                . '«Увечье» -1 убрана, «Восприятие» +1 добавлена',
        ], GameNpcTranslationDiagnostics::explain($before, $after, $names));
    }

    /**
     * Без каталога остаются коды, а неизвестные секции — сырые пути.
     *
     * @return void
     */
    public function testExplainFallsBackToCodesAndRawPaths(): void
    {
        $before = ['sheet' => [
            'characteristics' => [['characteristicCode' => 'dexterity', 'ruleCode' => 'dexterity', 'delta' => -3]],
            'senses' => ['vision' => 1],
        ]];
        $after = ['sheet' => [
            'characteristics' => [['characteristicCode' => 'dexterity', 'ruleCode' => 'dexterity', 'delta' => 0]],
            'senses' => ['vision' => 2],
        ]];

        self::assertSame([
            'dexterity: поправка (сумма модификаторов): -3 → 0 оч.',
            'sheet.senses.vision: 1 → 2',
        ], GameNpcTranslationDiagnostics::explain($before, $after));
    }

    /**
     * Объяснение ограничено числом строк с указанием остатка.
     *
     * @return void
     */
    public function testExplainIsLimited(): void
    {
        $before = ['sheet' => ['characteristics' => []]];
        $after = ['sheet' => ['characteristics' => []]];
        for ($index = 1; $index <= 7; $index++) {
            $code = 'char-' . $index;
            $before['sheet']['characteristics'][] = ['characteristicCode' => $code, 'delta' => -1];
            $after['sheet']['characteristics'][] = ['characteristicCode' => $code, 'delta' => 0];
        }

        $lines = GameNpcTranslationDiagnostics::explain($before, $after, null, 3);

        self::assertCount(3, $lines);
        self::assertSame('и ещё 5 изменений', $lines[2]);
    }

    /**
     * Из проблем берутся только сообщения.
     *
     * @return void
     */
    public function testProblemMessages(): void
    {
        $problems = [
            ['message' => 'Первая'],
            'Вторая',
            ['code' => 'Без сообщения'],
            ['message' => 'Третья'],
            ['message' => 'Четвёртая'],
        ];

        self::assertSame(
            ['Первая', 'Вторая', 'Третья'],
            GameNpcTranslationDiagnostics::problemMessages($problems, 3),
        );
    }
}
