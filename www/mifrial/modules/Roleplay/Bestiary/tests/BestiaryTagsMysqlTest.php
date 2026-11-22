<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Tests;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Container\IKernelContainer;
use Mifrial\Core\Kernel\Interface\Http\IRequestContext;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Bestiary\Table\BestiaryCreatureTable;
use Mifrial\Roleplay\Bestiary\Table\BestiaryCreatureTagTable;
use Mifrial\Roleplay\Game\Tests\GameMysqlFixture;
use PHPUnit\Framework\TestCase;

/**
 * Теги существа на реальной схеме: запись, поиск и правка без CAS-сдвига от тегов.
 */
final class BestiaryTagsMysqlTest extends TestCase
{
    use GameMysqlFixture;

    /**
     * MySQL или skip; ставит обе таблицы бестиария.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->connectGameMysql();
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        foreach ([BestiaryCreatureTable::class, BestiaryCreatureTagTable::class] as $tableClass) {
            $schema = $gateway->open($tableClass)->schema();
            if (!$schema->exists()) {
                $schema->createTable();
            }
        }

        $context = $this->gameApplication()->getLocator()->get(IKernelContainer::class)->get(IRequestContext::class);
        self::assertInstanceOf(IRequestContext::class, $context);
        $context->setActor(new RequestActor($this->ownerUserId, [], false));
    }

    /**
     * Теги пишутся в отдельной таблице, находятся фильтром и правятся без сдвига листа.
     *
     * @return void
     */
    public function testTagsAreWrittenFilteredAndUpdated(): void
    {
        $world = $this->addWorldWithRevision('tags-world');
        $created = $this->dispatch('bestiary.create', [
            'name' => 'Волк-охотник',
            'scope' => 'personal',
            'choices' => $this->choices(),
            'spaceId' => $world->getId(),
            'revision' => 1,
            'tags' => ['Волк', 'Охотник', 'волк'],
        ]);
        self::assertTrue($created['success'], json_encode($created['error'] ?? [], JSON_UNESCAPED_UNICODE));
        $creatureId = $created['data']['id'];
        self::assertSame(
            [
                ['code' => 'волк', 'label' => 'Волк'],
                ['code' => 'охотник', 'label' => 'Охотник'],
            ],
            $created['data']['tags'],
        );
        self::assertSame(1, $created['data']['actualVersion']);
        self::assertSame($this->ownerUserId, $created['data']['ownerId']);

        $byTag = $this->dispatch('bestiary.findPage', [
            'scope' => 'personal',
            'tags' => ['волк'],
        ]);
        self::assertTrue($byTag['success']);
        self::assertSame(
            [$creatureId],
            array_column($byTag['data']['items'], 'id'),
            json_encode($byTag['data'], JSON_UNESCAPED_UNICODE),
        );

        $none = $this->dispatch('bestiary.findPage', ['scope' => 'personal', 'tags' => ['не-тег']]);
        self::assertTrue($none['success']);
        self::assertSame([], $none['data']['items']);
        self::assertSame(0, $none['data']['total']);

        $updated = $this->dispatch('bestiary.update', [
            'id' => $creatureId,
            'expectedVersion' => 1,
            'choices' => $this->choices(),
            'tags' => ['Охотник'],
        ]);
        self::assertTrue($updated['success'], json_encode($updated['error'] ?? [], JSON_UNESCAPED_UNICODE));
        self::assertSame([['code' => 'охотник', 'label' => 'Охотник']], $updated['data']['tags']);
        self::assertSame(2, $updated['data']['actualVersion']);
        self::assertSame(
            [],
            $this->dispatch('bestiary.findPage', ['scope' => 'personal', 'tags' => ['волк']])['data']['items'],
        );

        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        $rows = $gateway->open(BestiaryCreatureTagTable::class)->records()->getList(new ListQuery(
            null,
            ['id' => 'ASC'],
            ListQuery::MAX_LIMIT,
            0,
            false,
            null,
        ))->rows();
        self::assertCount(1, $rows);
        self::assertSame($creatureId, $rows[0]['creature_id']);
        self::assertSame('охотник', $rows[0]['code']);
    }

    /**
     * Пустой choices с валидными списками.
     *
     * @return array<string, mixed> Choices.
     */
    private function choices(): array
    {
        return [
            'name' => 'Волк-охотник',
            'raceCode' => '',
            'abilities' => [],
            'inventory' => [],
            'characteristicPurchases' => [],
            'customRules' => [],
            'limits' => [],
            'money' => 0,
            'active' => true,
        ];
    }

    /**
     * Выполняет действие.
     *
     * @param string $action Код.
     * @param mixed $payload Тело.
     *
     * @return array<string, mixed> Конверт.
     */
    private function dispatch(string $action, mixed $payload): array
    {
        return $this->gameApplication()->dispatch($action, $payload)->toArray();
    }
}
