<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests;

use Mifrial\Cards\CardSet\Dto\CardDefinitionRecord;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitions;
use Mifrial\Cards\CardTable\Service\CardTableCommandMetaFactory;
use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Value\DateTime;
use PHPUnit\Framework\TestCase;

final class CardTableCommandMetaTest extends TestCase
{
    /**
     * Публичная карта лицом даёт id/имя, рубашка/private — null; create/delete отдельным путём.
     *
     * @return void
     */
    public function testMetaForCommandsAndLifecycle(): void
    {
        $definition = CardDefinitionRecord::fromNormalized([
            'id' => 5,
            'set_id' => 1,
            'form' => 'typed',
            'types' => ['creature'],
            'name' => 'Некромант',
            'fields' => [],
            'image_id' => null,
            'active' => true,
            'created_at' => DateTime::fromUnix(1),
            'updated_at' => DateTime::fromUnix(1),
        ]);
        $definitions = $this->createMock(ICardDefinitions::class);
        $definitions->method('findByIds')->willReturnCallback(
            static fn (array $ids): array => in_array(5, $ids, true) ? [5 => $definition] : [],
        );
        $factory = new CardTableCommandMetaFactory($definitions);
        $actor = new RequestActor(3, [], false);
        $public = $factory->forCommand($actor, 'cardTable.rotateCard', 7, 4, [
            'visibility' => 'public',
            'affectedCount' => 1,
            'card' => ['id' => 10, 'definitionId' => 5, 'publicFace' => true],
        ]);
        self::assertSame('cardTable.rotateCard', $public->getAction());
        self::assertSame(7, $public->getTableId());
        self::assertSame(3, $public->getActorUserId());
        self::assertSame(4, $public->getVersion());
        self::assertSame('public', $public->getVisibility());
        self::assertSame(1, $public->getAffectedCount());
        self::assertSame(10, $public->getCardId());
        self::assertSame('Некромант', $public->getCardName());

        $back = $factory->forCommand($actor, 'cardTable.flipCard', 7, 5, [
            'visibility' => 'public',
            'affectedCount' => 1,
            'card' => ['id' => 10, 'definitionId' => 5, 'publicFace' => false],
        ]);
        self::assertSame('public', $back->getVisibility());
        self::assertNull($back->getCardId());
        self::assertNull($back->getCardName());

        $private = $factory->forCommand($actor, 'cardTable.resetHand', 7, 6, [
            'visibility' => 'private',
            'affectedCount' => 3,
            'card' => ['id' => 10, 'definitionId' => 5, 'publicFace' => true],
        ]);
        self::assertSame('private', $private->getVisibility());
        self::assertSame(3, $private->getAffectedCount());
        self::assertNull($private->getCardId());
        self::assertNull($private->getCardName());

        $created = $factory->forCreatedTable($actor, 9);
        self::assertSame('cardTable.create', $created->getAction());
        self::assertSame(1, $created->getVersion());
        self::assertSame('public', $created->getVisibility());
        self::assertSame(1, $created->getAffectedCount());
        self::assertNull($created->getCardId());

        $deleted = $factory->forDeletedTable($actor, 9, 12, 55, 'Стол');
        self::assertSame('cardTable.delete', $deleted->getAction());
        self::assertSame(12, $deleted->getVersion());
        self::assertSame('public', $deleted->getVisibility());
        self::assertSame(['chatId' => 55, 'name' => 'Стол'], $deleted->getDetails());

        $linked = $factory->forCommand($actor, 'cardTable.linkCard', 7, 7, [
            'visibility' => 'public',
            'affectedCount' => 1,
            'card' => ['id' => 10, 'definitionId' => 5, 'publicFace' => true],
            'relatedCard' => ['id' => 11, 'definitionId' => 5, 'publicFace' => true],
            'details' => ['kind' => 'attach'],
        ]);
        self::assertSame(10, $linked->getCardId());
        self::assertSame(11, $linked->getRelatedCardId());
        self::assertSame('Некромант', $linked->getRelatedCardName());
        self::assertSame(['kind' => 'attach'], $linked->getDetails());

        $hiddenLink = $factory->forCommand($actor, 'cardTable.linkCard', 7, 8, [
            'visibility' => 'private',
            'affectedCount' => 1,
            'card' => ['id' => 10, 'definitionId' => 5, 'publicFace' => true],
            'relatedCard' => ['id' => 11, 'definitionId' => 5, 'publicFace' => true],
            'details' => ['kind' => 'attach'],
        ]);
        self::assertNull($hiddenLink->getCardId());
        self::assertNull($hiddenLink->getRelatedCardId());
        self::assertNull($hiddenLink->getRelatedCardName());
    }
}
