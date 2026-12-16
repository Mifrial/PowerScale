<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests;

use Closure;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\CardTable\Dto\CardLinkRecord;
use Mifrial\Cards\CardTable\Enum\CardLinkKind;
use Mifrial\Cards\CardTable\Service\CardTableLinkRules;
use PHPUnit\Framework\TestCase;

final class CardTableLinkRulesTest extends TestCase
{
    /**
     * Вид, самоссылка, дубль, циклы 2/3/смешанных видов и допустимый DAG.
     *
     * @return void
     */
    public function testKindSelfDuplicateAndCycles(): void
    {
        $rules = new CardTableLinkRules();
        self::assertSame(CardLinkKind::ATTACH, $rules->normalizeKind(' attach '));
        self::assertSame(CardLinkKind::EMBED, $rules->normalizeKind('embed'));
        $this->assertInvalidField(fn () => $rules->normalizeKind('parent'), 'kind');
        $this->assertInvalidField(fn () => $rules->assertNotSelf(1, 1), 'childInstanceId');

        $links = [
            $this->link(1, 1, 2, 'attach'),
            $this->link(2, 2, 3, 'embed'),
        ];
        $rules->assertUnique($links, 1, 3, CardLinkKind::ATTACH);
        $this->assertInvalidField(
            fn () => $rules->assertUnique($links, 1, 2, CardLinkKind::ATTACH),
            'childInstanceId',
        );
        $this->assertInvalidField(fn () => $rules->assertNoCycle($links, 2, 1), 'childInstanceId');
        $this->assertInvalidField(fn () => $rules->assertNoCycle($links, 3, 1), 'childInstanceId');
        $rules->assertNoCycle($links, 1, 3);
        $rules->assertNoCycle($links, 3, 4);
        $mixed = [
            $this->link(1, 10, 11, 'attach'),
            $this->link(2, 12, 10, 'embed'),
            $this->link(3, 13, 12, 'attach'),
        ];
        $this->assertInvalidField(fn () => $rules->assertNoCycle($mixed, 11, 13), 'childInstanceId');
        $rules->assertNoCycle($mixed, 13, 14);
        $multiParent = [
            $this->link(1, 1, 3, 'attach'),
            $this->link(2, 2, 3, 'attach'),
            $this->link(3, 1, 4, 'embed'),
        ];
        $rules->assertNoCycle($multiParent, 2, 4);
    }

    /**
     * Позиция: явная 0..1 000 000 и append max+1 с переполнением.
     *
     * @return void
     */
    public function testPosition(): void
    {
        $rules = new CardTableLinkRules();
        self::assertSame(5, $rules->normalizePosition([], 1, CardLinkKind::ATTACH, 5));
        self::assertSame(0, $rules->normalizePosition([], 1, CardLinkKind::ATTACH, null));
        $links = [
            $this->link(1, 1, 2, 'attach'),
            $this->link(2, 1, 3, 'attach', 4),
        ];
        self::assertSame(5, $rules->normalizePosition($links, 1, CardLinkKind::ATTACH, null));
        self::assertSame(0, $rules->normalizePosition($links, 1, CardLinkKind::EMBED, null));
        $this->assertInvalidField(fn () => $rules->normalizePosition($links, 1, CardLinkKind::ATTACH, -1), 'position');
        $this->assertInvalidField(
            fn () => $rules->normalizePosition($links, 1, CardLinkKind::ATTACH, 1000001),
            'position',
        );
        $maxed = [$this->link(1, 1, 2, 'attach', 1000000)];
        $this->assertInvalidField(
            fn () => $rules->normalizePosition($maxed, 1, CardLinkKind::ATTACH, null),
            'position',
        );
        self::assertTrue($rules->isVisibleLink($links[0], [2 => true, 1 => true]));
        self::assertFalse($rules->isVisibleLink($links[0], [1 => true]));
    }

    /**
     * Связь-запись.
     *
     * @param int $id Id.
     * @param int $parentId Родитель.
     * @param int $childId Потомок.
     * @param string $kind Вид.
     * @param int $position Позиция.
     *
     * @return CardLinkRecord Запись.
     */
    private function link(int $id, int $parentId, int $childId, string $kind, int $position = 0): CardLinkRecord
    {
        return CardLinkRecord::fromNormalized([
            'id' => $id,
            'table_id' => 1,
            'parent_instance_id' => $parentId,
            'child_instance_id' => $childId,
            'kind' => $kind,
            'position' => $position,
        ]);
    }

    /**
     * Проверяет CARD_INVALID и details.field.
     *
     * @param Closure(): void $action Действие.
     * @param string $field Поле.
     *
     * @return void
     */
    private function assertInvalidField(Closure $action, string $field): void
    {
        try {
            $action();
            self::fail('CARD_INVALID expected');
        } catch (CardInvalidException $exception) {
            self::assertSame('CARD_INVALID', $exception->getErrorCode());
            self::assertSame($field, $exception->getErrorDetails()['field'] ?? null);
        }
    }
}
