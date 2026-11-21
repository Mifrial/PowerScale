<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\RuleSpace\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\RuleSpace\Dto\RuleSpaceRecord;
use Mifrial\Roleplay\RuleSpace\Exception\RuleSpaceInvalidException;
use Mifrial\Roleplay\RuleSpace\Service\RuleSpaceViewAssembler;
use PHPUnit\Framework\TestCase;

/**
 * Происхождение наследника в Record и HTTP-карточке.
 */
final class RuleSpaceProvenanceUnitTest extends TestCase
{
    /**
     * Старые фикстуры без новых колонок читаются как null.
     *
     * @return void
     */
    public function testLegacyFixtureHasNoProvenance(): void
    {
        $record = $this->record();
        self::assertNull($record->getInheritedFromSpaceId());
        self::assertNull($record->getInheritedRevision());
        self::assertNull($record->getMergeBaseRevision());
    }

    /**
     * Тройка происхождения читается и попадает в карточку.
     *
     * @return void
     */
    public function testProvenanceIsExposed(): void
    {
        $record = $this->record([
            'inherited_from_space_id' => 7,
            'inherited_revision' => 3,
            'merge_base_revision' => 4,
        ]);
        self::assertSame(7, $record->getInheritedFromSpaceId());
        self::assertSame(3, $record->getInheritedRevision());
        self::assertSame(4, $record->getMergeBaseRevision());

        $view = (new RuleSpaceViewAssembler())->assembleSpace($record, []);
        self::assertSame(7, $view['inheritedFromSpaceId']);
        self::assertSame(3, $view['inheritedRevision']);
        self::assertSame(4, $view['mergeBaseRevision']);
    }

    /**
     * Ненулевое значение не-int отвергается.
     *
     * @return void
     */
    public function testBadProvenanceValueIsRejected(): void
    {
        try {
            $this->record(['inherited_revision' => '3']);
            self::fail('non-int revision must fail');
        } catch (RuleSpaceInvalidException $exception) {
            self::assertSame('RULESPACE_INVALID', $exception->getErrorCode());
        }
    }

    /**
     * Строка sidecar.
     *
     * @param array<string, mixed> $extra Дополнительные колонки.
     *
     * @return RuleSpaceRecord Мир.
     */
    private function record(array $extra = []): RuleSpaceRecord
    {
        return RuleSpaceRecord::fromNormalized($extra + [
            'space_id' => 4,
            'code' => 'game-x',
            'name' => 'Game X',
            'owner_id' => 1,
            'description' => '',
            'active' => true,
            'published_read' => 'owner',
            'created_at' => DateTime::fromUnix(1),
        ]);
    }
}
