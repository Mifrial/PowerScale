<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Tests;

use Mifrial\Roleplay\Rule\Dto\Spec\MaimThresholds;
use PHPUnit\Framework\TestCase;

/**
 * Пороги увечья: порог смертельного провала и его сдвиги.
 */
final class MaimThresholdsTest extends TestCase
{
    /**
     * По умолчанию порога провала нет — работает старое правило по шестёркам.
     *
     * @return void
     */
    public function testDefaultsHaveNoLethalFailure(): void
    {
        self::assertNull(MaimThresholds::defaults()->getLethalFailure());
        self::assertArrayNotHasKey(
            MaimThresholds::LETHAL_FAILURE,
            MaimThresholds::defaults()->toArray(),
        );
    }

    /**
     * Сдвиг гранта переносит порог провала без изменений.
     *
     * @return void
     */
    public function testWithKeepsLethalFailure(): void
    {
        $thresholds = (new MaimThresholds(3, 2, 1, 2, 1, 8))->with([
            MaimThresholds::PERMANENT_FIVES => 1,
        ]);

        self::assertSame(8, $thresholds->getLethalFailure());
        self::assertSame(2, $thresholds->getPermanentFives());
        self::assertSame(8, $thresholds->toArray()[MaimThresholds::LETHAL_FAILURE]);
    }

    /**
     * Список имён порогов остаётся гранями и не получает новую ось.
     *
     * @return void
     */
    public function testNamesStayFaces(): void
    {
        self::assertNotContains(MaimThresholds::LETHAL_FAILURE, MaimThresholds::names());
    }
}
