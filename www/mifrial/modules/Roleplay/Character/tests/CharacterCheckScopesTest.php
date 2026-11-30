<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Exception\CharacterInvalidException;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterCheckScopes;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use PHPUnit\Framework\TestCase;

/**
 * Матчер `check_advantage` по эффективным строкам состояний.
 */
final class CharacterCheckScopesTest extends TestCase
{
    /**
     * Без кодов эффект действует на все проверки, включая попадание.
     *
     * @return void
     */
    public function testUnscopedAppliesToEveryCheckAndHit(): void
    {
        $scopes = new CharacterCheckScopes();
        $slice = $this->slice([$this->state('unstable', [
            'type' => 'check_advantage',
            'amount' => 1,
        ])]);
        $sheet = $this->sheet(['unstable' => 1]);

        self::assertSame(1, $this->delta($scopes->advantages($slice, $sheet, 'notice', null, false)));
        self::assertSame(1, $this->delta($scopes->advantages($slice, $sheet, null, null, true)));
    }

    /**
     * `check_codes` матчится по коду; попаданию нужен `includes_hit`.
     *
     * @return void
     */
    public function testCheckCodesMatchAndHitRequiresIncludesHit(): void
    {
        $scopes = new CharacterCheckScopes();
        $slice = $this->slice([$this->state('fear', [
            'type' => 'check_advantage',
            'amount' => -2,
            'check_codes' => ['notice'],
        ])]);
        $sheet = $this->sheet(['fear' => 1]);

        self::assertSame(-2, $this->delta($scopes->advantages($slice, $sheet, 'notice', null, false)));
        self::assertSame([], $scopes->advantages($slice, $sheet, 'stealth', null, false));
        self::assertSame([], $scopes->advantages($slice, $sheet, null, null, true));
    }

    /**
     * `includes_hit` расширяет кодовый эффект на попадание.
     *
     * @return void
     */
    public function testIncludesHitExtendsCodedEffect(): void
    {
        $scopes = new CharacterCheckScopes();
        $slice = $this->slice([$this->state('fear', [
            'type' => 'check_advantage',
            'amount' => -1,
            'check_codes' => ['notice'],
            'includes_hit' => true,
        ])]);
        $sheet = $this->sheet(['fear' => 1]);

        self::assertSame(-1, $this->delta($scopes->advantages($slice, $sheet, null, null, true)));
        self::assertSame([], $scopes->advantages($slice, $sheet, 'stealth', null, false));
    }

    /**
     * Корень `characteristic_codes` матчится через производную формулу.
     *
     * @return void
     */
    public function testCharacteristicRootMatchesDerivedCharacteristic(): void
    {
        $scopes = new CharacterCheckScopes();
        $slice = $this->slice(
            [$this->state('distracted', [
                'type' => 'check_advantage',
                'amount' => -1,
                'characteristic_codes' => ['attention'],
            ])],
            [
                $this->characteristic('perception', 'min(attention, reaction)'),
            ],
        );
        $sheet = $this->sheet(['distracted' => 1]);

        self::assertSame(-1, $this->delta($scopes->advantages($slice, $sheet, null, 'perception', false)));
        self::assertSame([], $scopes->advantages($slice, $sheet, null, 'willpower', false));
    }

    /**
     * `per_unit` берёт величину строки, `max_abs` режет итог.
     *
     * @return void
     */
    public function testPerUnitAndMaxAbs(): void
    {
        $scopes = new CharacterCheckScopes();
        $slice = $this->slice([$this->state('burden', [
            'type' => 'check_advantage',
            'amount' => 2,
            'per_unit' => true,
            'max_abs' => 4,
        ])]);
        $sheet = $this->sheet(['burden' => 3]);

        self::assertSame(4, $this->delta($scopes->advantages($slice, $sheet, 'notice', null, false)));
    }

    /**
     * `scale: sign` берёт знак состояния, а не его величину.
     *
     * @return void
     */
    public function testScaleSignUsesMagnitudeSign(): void
    {
        $scopes = new CharacterCheckScopes();
        $slice = $this->slice([$this->state('weakness', [
            'type' => 'check_advantage',
            'amount' => -2,
            'scale' => 'sign',
        ])]);
        $sheet = $this->sheet(['weakness' => 7]);

        self::assertSame(-2, $this->delta($scopes->advantages($slice, $sheet, 'notice', null, false)));
    }

    /**
     * Подавленное состояние не даёт преимуществ.
     *
     * @return void
     */
    public function testSuppressedStateGivesNothing(): void
    {
        $scopes = new CharacterCheckScopes();
        $slice = $this->slice([$this->state('weak', [
            'type' => 'check_advantage',
            'amount' => -1,
        ])]);
        $sheet = [
            'stateFields' => [
                'weak' => ['total' => 1, 'rows' => [
                    ['value' => 1, 'suppressed' => true],
                ]],
            ],
        ];

        self::assertSame([], $scopes->advantages($slice, $sheet, 'notice', null, false));
    }

    /**
     * Подпись: внешность отдельно, остальное — состояние.
     *
     * @return void
     */
    public function testSourceLabels(): void
    {
        $scopes = new CharacterCheckScopes();
        $slice = $this->slice([
            $this->state('grace', [
                'type' => 'check_advantage',
                'amount' => 2,
                'source_code' => 'appearance',
            ], 'Grace'),
            $this->state('fear', [
                'type' => 'check_advantage',
                'amount' => -1,
            ], 'Fear'),
        ]);
        $sheet = [
            'stateFields' => [
                'grace' => ['total' => 1, 'rows' => [['value' => 1]]],
                'fear' => ['total' => 1, 'rows' => [['value' => 1]]],
            ],
        ];

        $entries = $scopes->advantages($slice, $sheet, 'notice', null, false);

        self::assertContains(
            ['source_code' => 'appearance', 'source_label' => 'внешность', 'delta' => 2],
            $entries,
        );
        self::assertContains(
            ['source_code' => 'fear', 'source_label' => 'Состояние (Fear)', 'delta' => -1],
            $entries,
        );
    }

    /**
     * Без `stateFields` при непустых `states` — ошибка миграции.
     *
     * @return void
     */
    public function testMissingStateFieldsWithStatesThrows(): void
    {
        $scopes = new CharacterCheckScopes();
        $slice = $this->slice([$this->state('weak', [
            'type' => 'check_advantage',
            'amount' => -1,
        ])]);

        $this->expectException(CharacterInvalidException::class);

        $scopes->advantages($slice, ['states' => [['stateRuleCode' => 'weak', 'value' => 1]]], 'notice', null, false);
    }

    /**
     * Пустой `stateFields` авторитетен даже при непустых `states`.
     *
     * @return void
     */
    public function testEmptyStateFieldsIsAuthoritative(): void
    {
        $scopes = new CharacterCheckScopes();
        $slice = $this->slice([$this->state('weak', [
            'type' => 'check_advantage',
            'amount' => -1,
        ])]);

        self::assertSame([], $scopes->advantages(
            $slice,
            ['stateFields' => [], 'states' => [['stateRuleCode' => 'weak', 'value' => 1]]],
            'notice',
            null,
            false,
        ));
    }

    /**
     * Scoped characteristic_modify входит только в свою проверку.
     *
     * @return void
     */
    public function testScopedCharacteristicDeltasMatchCheckCode(): void
    {
        $scopes = new CharacterCheckScopes();
        $slice = $this->slice([$this->state('focus', [
            'type' => 'characteristic_modify',
            'characteristic_code' => 'will',
            'amount' => 2,
            'check_codes' => ['willpower-check'],
        ])]);
        $sheet = $this->sheet(['focus' => 1]);

        $deltas = $scopes->characteristicDeltas($slice, $sheet, 'willpower-check');

        self::assertSame(['will' => [['source' => 'focus', 'delta' => 2]]], $deltas);
        self::assertSame([], $scopes->characteristicDeltas($slice, $sheet, 'other-check'));
        self::assertSame([], $scopes->characteristicDeltas($slice, $sheet, null));
    }

    /**
     * characteristic_modify с check_keywords матчится по признаку проверки.
     *
     * @return void
     */
    public function testCharacteristicDeltaMatchesCheckKeyword(): void
    {
        $scopes = new CharacterCheckScopes();
        $slice = $this->slice(
            [$this->state('trance', [
                'type' => 'characteristic_modify',
                'characteristic_code' => 'will',
                'amount' => 3,
                'per_unit' => true,
                'check_keywords' => ['pain', 'emotion', 'desire'],
            ])],
            [],
            [
                $this->check('check-pain', ['willpower', 'pain']),
                $this->check('check-willpower', ['willpower']),
            ],
        );
        $sheet = $this->sheet(['trance' => 2]);

        self::assertSame(
            ['will' => [['source' => 'trance', 'delta' => 6]]],
            $scopes->characteristicDeltas($slice, $sheet, 'check-pain'),
        );
        self::assertSame([], $scopes->characteristicDeltas($slice, $sheet, 'check-willpower'));
    }

    /**
     * check_codes и check_keywords объединяются по OR.
     *
     * @return void
     */
    public function testCharacteristicDeltaCodeOrKeyword(): void
    {
        $scopes = new CharacterCheckScopes();
        $slice = $this->slice(
            [$this->state('trance', [
                'type' => 'characteristic_modify',
                'characteristic_code' => 'will',
                'amount' => 1,
                'check_codes' => ['check-fear'],
                'check_keywords' => ['pain'],
            ])],
            [],
            [
                $this->check('check-fear', []),
                $this->check('check-pain', ['pain']),
                $this->check('check-desire', ['desire']),
            ],
        );
        $sheet = $this->sheet(['trance' => 1]);

        self::assertSame(
            ['will' => [['source' => 'trance', 'delta' => 1]]],
            $scopes->characteristicDeltas($slice, $sheet, 'check-fear'),
        );
        self::assertSame(
            ['will' => [['source' => 'trance', 'delta' => 1]]],
            $scopes->characteristicDeltas($slice, $sheet, 'check-pain'),
        );
        self::assertSame([], $scopes->characteristicDeltas($slice, $sheet, 'check-desire'));
    }

    /**
     * Scoped-дельта переносит размер и не меняет плоский лист.
     *
     * @return void
     */
    public function testScopedCharacteristicValueCarriesSize(): void
    {
        $scopes = new CharacterCheckScopes();
        $slice = $this->slice([], [$this->characteristic('will')]);
        $sheet = $this->characteristicSheet(['will' => [4, 0]]);
        $deltas = ['will' => [['source' => 'focus', 'delta' => 2]]];

        $value = $scopes->characteristicValue($slice, $sheet, 'will', $deltas);

        self::assertNotNull($value);
        self::assertSame(3, $value->getBase());
        self::assertSame(1, $value->getSize());
        self::assertSame(4, $sheet['characteristics'][0]['value']['base']);
    }

    /**
     * Производная min/max пересчитывается от сдвинутых операндов.
     *
     * @return void
     */
    public function testScopedCharacteristicValueRecalculatesDerived(): void
    {
        $scopes = new CharacterCheckScopes();
        $slice = $this->slice(
            [],
            [
                $this->characteristic('will'),
                $this->characteristic('fortitude'),
                $this->characteristic('willpower', 'min(will, fortitude)'),
            ],
        );
        $sheet = $this->characteristicSheet([
            'will' => [3, 0],
            'fortitude' => [4, 0],
            'willpower' => [3, 0],
        ]);

        $value = $scopes->characteristicValue(
            $slice,
            $sheet,
            'willpower',
            ['will' => [['source' => 'focus', 'delta' => 1]]],
        );

        self::assertNotNull($value);
        self::assertSame(4, $value->getBase());
        self::assertSame(0, $value->getSize());
    }

    /**
     * Лист с характеристиками.
     *
     * @param array<string, array{0: int, 1: int}> $values База и размер по коду.
     *
     * @return array<string, mixed> Лист.
     */
    private function characteristicSheet(array $values): array
    {
        $rows = [];
        foreach ($values as $code => [$base, $size]) {
            $rows[] = [
                'characteristicCode' => $code,
                'value' => ['base' => $base, 'size' => $size],
            ];
        }

        return ['characteristics' => $rows];
    }

    /**
     * Сумма дельт записей.
     *
     * @param array<int, array{source_code: string, source_label: string, delta: int}> $entries Записи.
     *
     * @return int Сумма.
     */
    private function delta(array $entries): int
    {
        return array_sum(array_column($entries, 'delta'));
    }

    /**
     * Проекция с одной строкой на состояние.
     *
     * @param array<string, int> $magnitudes Величины по коду.
     *
     * @return array<string, mixed> Лист.
     */
    private function sheet(array $magnitudes): array
    {
        $fields = [];
        foreach ($magnitudes as $code => $value) {
            $fields[$code] = ['total' => $value, 'rows' => [['value' => $value]]];
        }

        return ['stateFields' => $fields];
    }

    /**
     * Срез с живыми правилами.
     *
     * @param array<int, CharacterResolvedRule> $states Состояния.
     * @param array<int, CharacterResolvedRule> $characteristics Характеристики.
     * @param array<int, CharacterResolvedRule> $checks Проверки.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function slice(array $states, array $characteristics = [], array $checks = []): CharacterRuleSlice
    {
        return new CharacterRuleSlice(1, 1, 'world', [...$characteristics, ...$states, ...$checks], []);
    }

    /**
     * Проверка с признаками.
     *
     * @param string $code Код.
     * @param array<int, string> $keywords Признаки.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function check(string $code, array $keywords): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(1, 1, $code, true, 'check', $code, '', [
                'difficulty_input' => ['kind' => 'ask'],
            ], [], [], 'needs_work', '', DateTime::now()),
            $keywords,
        );
    }

    /**
     * Состояние с эффектом.
     *
     * @param string $code Код.
     * @param array<string, mixed> $effect Эффект.
     * @param string $name Имя.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function state(string $code, array $effect, string $name = 'Name'): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(1, 1, $code, true, 'state', $name, '', [
                'value_type' => 'number',
                'aggregation' => 'sum',
                'effects' => [$effect],
            ], [], [], 'needs_work', '', DateTime::now()),
            [],
        );
    }

    /**
     * Характеристика с формулой.
     *
     * @param string $code Код.
     * @param string|null $formula Формула или null.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function characteristic(string $code, ?string $formula = null): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(1, 1, $code, true, 'characteristic', $code, '', [
                ...($formula === null ? [] : ['formula' => $formula]),
            ], [], [], 'needs_work', '', DateTime::now()),
            [],
        );
    }
}
