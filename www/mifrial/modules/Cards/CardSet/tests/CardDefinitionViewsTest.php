<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Tests;

use LogicException;
use Mifrial\Cards\Card\Constant\DkiManifest;
use Mifrial\Cards\Card\Dto\RuleSetManifest;
use Mifrial\Cards\Card\Dto\RuleSetRecord;
use Mifrial\Cards\Card\Dto\TypeSchema;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\Card\Repository\CardRulesetRepository;
use Mifrial\Cards\Card\Service\CardHtmlSanitizer;
use Mifrial\Cards\Card\Service\RuleSetManifests;
use Mifrial\Cards\Card\Service\RuleSetManifestValidator;
use Mifrial\Cards\Card\Service\TypeSchemaMerger;
use Mifrial\Cards\Card\Tests\Fixture\DuelManifest;
use Mifrial\Cards\Card\Tests\Fixture\InMemoryOpenedRecords;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitions;
use Mifrial\Cards\CardSet\Interface\Service\ICardSets;
use Mifrial\Cards\CardSet\Repository\CardDefinitionRepository;
use Mifrial\Cards\CardSet\Repository\CardSetRepository;
use Mifrial\Cards\CardSet\Service\CardDefinitionRules;
use Mifrial\Cards\CardSet\Service\CardDefinitions;
use Mifrial\Cards\CardSet\Service\CardDefinitionViewAssembler;
use Mifrial\Cards\CardSet\Service\CardDefinitionViews;
use Mifrial\Cards\CardSet\Service\CardFieldValueValidator;
use Mifrial\Cards\CardSet\Service\CardSets;
use Mifrial\Cards\CardSet\Tests\Fixture\CountingOpenedRecords;
use Mifrial\Core\File\Dto\FileRecord;
use Mifrial\Core\File\Interface\Service\IFileAttachments;
use Mifrial\Core\File\Interface\Service\IFiles;
use Mifrial\Core\Kernel\Value\DateTime;
use PHPUnit\Framework\TestCase;

final class CardDefinitionViewsTest extends TestCase
{
    /**
     * Чанки ≤ 500 для определений, наборов и файлов; манифест читается один раз на ruleset.
     *
     * @return void
     */
    public function testFindViewsChunksAndCaches(): void
    {
        $definitionRows = [];
        $setRows = [];
        for ($index = 1; $index <= 600; ++$index) {
            $setRows[] = $this->setRow($index, $index % 2 === 1 ? 'dki' : 'duel', true);
            $definitionRows[] = $this->definitionRow(
                $index,
                $index,
                true,
                $index % 2 === 1 ? 'dki' : 'duel',
                $index,
            );
        }

        $definitionStore = new CountingOpenedRecords($definitionRows);
        $setStore = new CountingOpenedRecords($setRows);
        $definitionCounter = $this->counter();
        $setCounter = $this->counter();
        $manifestCounter = $this->counter();
        $manifests = $this->countingManifests($manifestCounter);
        $fileCounter = $this->counter();
        $files = $this->countingFiles($fileCounter);
        $service = new CardDefinitionViews(
            $this->countingDefinitionRepository($definitionStore, $definitionCounter),
            $this->countingSetRepository($setStore, $setCounter),
            $manifests,
            $files,
            new CardHtmlSanitizer(),
        );

        $ids = array_merge(range(1, 600), [1, 2, 600, 0, -5]);
        $views = $service->findViews($ids);
        self::assertCount(600, $views);
        self::assertSame(2, $definitionCounter->findByIdsCalls);
        self::assertSame([500, 100], $definitionCounter->findByIdsChunkSizes);
        self::assertSame(2, $setCounter->findByIdsCalls);
        self::assertSame([500, 100], $setCounter->findByIdsChunkSizes);
        self::assertSame(2, $manifestCounter->getByCode);
        self::assertSame(2, $manifestCounter->resolveTypesForManifest);
        self::assertSame(2, $fileCounter->activeFiles);
        self::assertSame([500, 100], $fileCounter->chunkSizes);
        $first = $views[1];
        self::assertSame(
            ['id', 'setId', 'ruleset', 'form', 'types', 'name', 'fields', 'imageId', 'imageDisplay', 'startingCards', 'startingCounters', 'requiredCards', 'deckable', 'active', 'createdAt', 'updatedAt', 'image', 'files'],
            array_keys($first),
        );
        self::assertSame('dki', $first['ruleset']);
        self::assertSame(1, $first['image']['id']);
        self::assertSame('duel', $views[600]['ruleset']);
        self::assertSame(600, $views[600]['image']['id']);
    }

    /**
     * Неактивные определения и наборы, паритет с CardDefinitionViewAssembler, ошибки и пустой список.
     *
     * @return void
     */
    public function testInactiveParityAndErrors(): void
    {
        $definitionStore = new CountingOpenedRecords([
            $this->definitionRow(1, 1, true, 'dki', 10),
            $this->definitionRow(2, 1, false, 'dki', null),
            $this->definitionRow(3, 2, true, 'duel', null, ['portrait' => 11]),
        ]);
        $setStore = new CountingOpenedRecords([
            $this->setRow(1, 'dki', true),
            $this->setRow(2, 'duel', false),
        ]);
        $manifestCounter = $this->counter();
        $manifests = $this->countingManifests($manifestCounter);
        $files = $this->countingFiles($this->counter());
        $definitionsRepository = new CardDefinitionRepository($definitionStore);
        $setsRepository = new CardSetRepository($setStore);
        $service = new CardDefinitionViews($definitionsRepository, $setsRepository, $manifests, $files, new CardHtmlSanitizer());

        $all = $service->findViews([1, 2, 3], true);
        self::assertSame([1, 2, 3], array_keys($all));
        self::assertFalse($all[2]['active']);
        self::assertSame('duel', $all[3]['ruleset']);
        self::assertSame(11, $all[3]['files']['portrait']['id']);
        self::assertSame(2, $manifestCounter->getByCode);

        $activeOnly = $service->findViews([1, 2, 3], false);
        self::assertSame([1], array_keys($activeOnly));

        $assembler = new CardDefinitionViewAssembler(
            $files,
            new CardSets($setsRepository, $manifests),
            $manifests,
            new CardHtmlSanitizer(),
        );
        $parity = $assembler->assemble($definitionsRepository->getById(1));
        self::assertSame($parity, $all[1]);

        $callsBefore = $definitionStore->getListCalls;
        self::assertSame([], $service->findViews([], true));
        self::assertSame([], $service->findViews([999], true));
        self::assertSame($callsBefore + 1, $definitionStore->getListCalls);

        $broken = new CardDefinitionViews(
            new CardDefinitionRepository(new CountingOpenedRecords([['id' => 1]])),
            $setsRepository,
            $manifests,
            $files,
            new CardHtmlSanitizer(),
        );
        try {
            $broken->findViews([1]);
            self::fail('Ожидалась CARD_INVALID');
        } catch (CardInvalidException $exception) {
            self::assertSame('CARD_INVALID', $exception->getErrorCode());
        }
    }

    /**
     * Публичные findByIds портов возвращают существующие строки без проверки активности.
     *
     * @return void
     */
    public function testPortFindByIdsReturnsExisting(): void
    {
        $definitionStore = new CountingOpenedRecords([
            $this->definitionRow(1, 1, true, 'dki', null),
            $this->definitionRow(2, 1, false, 'dki', null),
            $this->definitionRow(3, 2, true, 'duel', null),
        ]);
        $setStore = new CountingOpenedRecords([
            $this->setRow(1, 'dki', true),
            $this->setRow(2, 'duel', false),
        ]);
        $manifests = $this->countingManifests($this->counter());
        $sets = new CardSets(new CardSetRepository($setStore), $manifests);
        $definitions = new CardDefinitions(
            new CardSetRepository($setStore),
            new CardDefinitionRepository($definitionStore),
            new CardDefinitionRules($manifests, $this->attachments(), new CardFieldValueValidator(new CardHtmlSanitizer())),
        );

        self::assertSame([1, 2], array_keys($sets->findByIds([1, 2, 999], true)));
        self::assertSame([1], array_keys($sets->findByIds([1, 2], false)));
        self::assertSame([1, 2, 3], array_keys($definitions->findByIds([1, 2, 3, 999], true)));
        self::assertSame([1], array_keys($definitions->findByIds([1, 2, 3], false)));
        self::assertInstanceOf(ICardSets::class, $sets);
        self::assertInstanceOf(ICardDefinitions::class, $definitions);
    }

    /**
     * Счётчик вызовов.
     *
     * @return object{getByCode: int, resolveTypesForManifest: int, activeFiles: int, chunkSizes: array<int, int>} Счётчик.
     */
    private function counter(): object
    {
        return new class () {
            public int $getByCode = 0;

            public int $resolveTypesForManifest = 0;

            public int $activeFiles = 0;

            public int $findByIdsCalls = 0;

            /**
             * @var array<int, int>
             */
            public array $chunkSizes = [];

            /**
             * @var array<int, int>
             */
            public array $findByIdsChunkSizes = [];
        };
    }

    /**
     * Репозиторий определений со счётчиками вызовов findByIds и размеров чанков.
     *
     * @param CountingOpenedRecords $store Строки.
     * @param object $counter Счётчик.
     *
     * @return CardDefinitionRepository Репозиторий.
     */
    private function countingDefinitionRepository(CountingOpenedRecords $store, object $counter): CardDefinitionRepository
    {
        return new class ($store, $counter) extends CardDefinitionRepository {
            /**
             * @param CountingOpenedRecords $store Строки.
             * @param object $counter Счётчик.
             *
             * @return void
             */
            public function __construct(
                CountingOpenedRecords $store,
                private readonly object $counter,
            ) {
                parent::__construct($store);
            }

            /**
             * Считает вызовы и размеры чанков.
             *
             * @param array<int, int> $ids Идентификаторы.
             *
             * @return array<int, \Mifrial\Cards\CardSet\Dto\CardDefinitionRecord> Записи.
             */
            public function findByIds(array $ids): array
            {
                ++$this->counter->findByIdsCalls;
                $this->counter->findByIdsChunkSizes[] = count($ids);

                return parent::findByIds($ids);
            }
        };
    }

    /**
     * Репозиторий наборов со счётчиками вызовов findByIds и размеров чанков.
     *
     * @param CountingOpenedRecords $store Строки.
     * @param object $counter Счётчик.
     *
     * @return CardSetRepository Репозиторий.
     */
    private function countingSetRepository(CountingOpenedRecords $store, object $counter): CardSetRepository
    {
        return new class ($store, $counter) extends CardSetRepository {
            /**
             * @param CountingOpenedRecords $store Строки.
             * @param object $counter Счётчик.
             *
             * @return void
             */
            public function __construct(
                CountingOpenedRecords $store,
                private readonly object $counter,
            ) {
                parent::__construct($store);
            }

            /**
             * Считает вызовы и размеры чанков.
             *
             * @param array<int, int> $ids Идентификаторы.
             *
             * @return array<int, \Mifrial\Cards\CardSet\Dto\CardSetRecord> Записи.
             */
            public function findByIds(array $ids): array
            {
                ++$this->counter->findByIdsCalls;
                $this->counter->findByIdsChunkSizes[] = count($ids);

                return parent::findByIds($ids);
            }
        };
    }

    /**
     * Порт манифестов со счётчиками.
     *
     * @param object $counter Счётчик.
     *
     * @return IRuleSetManifests Порт.
     */
    private function countingManifests(object $counter): IRuleSetManifests
    {
        $validator = new RuleSetManifestValidator();
        $real = new RuleSetManifests(
            new CardRulesetRepository(new InMemoryOpenedRecords([
                [
                    'id' => 1,
                    'code' => 'dki',
                    'manifest' => $validator->validateManifest(DkiManifest::data())->toArray(),
                    'active' => true,
                ],
                [
                    'id' => 2,
                    'code' => 'duel',
                    'manifest' => $validator->validateManifest(DuelManifest::data())->toArray(),
                    'active' => true,
                ],
            ]), $validator),
            $validator,
            new TypeSchemaMerger(),
        );

        return new class ($real, $counter) implements IRuleSetManifests {
            /**
             * @param IRuleSetManifests $inner Реальный порт.
             * @param object $counter Счётчик.
             *
             * @return void
             */
            public function __construct(
                private readonly IRuleSetManifests $inner,
                private readonly object $counter,
            ) {
            }

            /**
             * Считает getByCode.
             *
             * @param string $code Код.
             *
             * @return RuleSetRecord Запись.
             */
            public function getByCode(string $code): RuleSetRecord
            {
                ++$this->counter->getByCode;

                return $this->inner->getByCode($code);
            }

            /**
             * Делегирует список.
             *
             * @param bool $includeInactive Включая выключенные.
             *
             * @return array<int, RuleSetRecord> Записи.
             */
            public function getList(bool $includeInactive = false): array
            {
                return $this->inner->getList($includeInactive);
            }

            /**
             * Делегирует валидацию.
             *
             * @param array<string, mixed> $data Манифест.
             *
             * @return RuleSetManifest Манифест.
             */
            public function validateManifest(array $data): RuleSetManifest
            {
                return $this->inner->validateManifest($data);
            }

            /**
             * Делегирует resolveTypes.
             *
             * @param string $ruleset Система.
             * @param array<int, mixed> $types Типы.
             * @param array<int, string> $allowedInactiveTypes Прежние типы.
             *
             * @return TypeSchema Схема.
             */
            public function resolveTypes(string $ruleset, array $types, array $allowedInactiveTypes = []): TypeSchema
            {
                return $this->inner->resolveTypes($ruleset, $types, $allowedInactiveTypes);
            }

            /**
             * Считает resolveTypesForManifest.
             *
             * @param RuleSetManifest $manifest Манифест.
             * @param array<int, mixed> $types Типы.
             * @param array<int, string> $allowedInactiveTypes Прежние типы.
             *
             * @return TypeSchema Схема.
             */
            public function resolveTypesForManifest(
                RuleSetManifest $manifest,
                array $types,
                array $allowedInactiveTypes = [],
            ): TypeSchema {
                ++$this->counter->resolveTypesForManifest;

                return $this->inner->resolveTypesForManifest($manifest, $types, $allowedInactiveTypes);
            }

            /**
             * Делегирует ensureManifest.
             *
             * @param RuleSetManifest $manifest Манифест.
             *
             * @return bool Вставлен ли.
             */
            public function ensureManifest(RuleSetManifest $manifest): bool
            {
                return $this->inner->ensureManifest($manifest);
            }
        };
    }

    /**
     * Порт файлов со счётчиками.
     *
     * @param object $counter Счётчик.
     *
     * @return IFiles Порт.
     */
    private function countingFiles(object $counter): IFiles
    {
        return new class ($counter) implements IFiles {
            /**
             * @param object $counter Счётчик.
             *
             * @return void
             */
            public function __construct(
                private readonly object $counter,
            ) {
            }

            /**
             * Не используется.
             *
             * @param string $publicId Внешний id.
             *
             * @return FileRecord Не возвращается.
             */
            public function requireReadable(string $publicId): FileRecord
            {
                throw new LogicException('requireReadable must not be used');
            }

            /**
             * Не используется.
             *
             * @param string $publicId Внешний id.
             *
             * @return FileRecord Не возвращается.
             */
            public function requireOwned(string $publicId): FileRecord
            {
                throw new LogicException('requireOwned must not be used');
            }

            /**
             * Не используется.
             *
             * @param string $publicId Внешний id.
             *
             * @return void Не возвращается.
             */
            public function archive(string $publicId): void
            {
                throw new LogicException('archive must not be used');
            }

            /**
             * Не используется.
             *
             * @param string $publicId Внешний id.
             * @param string $targetPath Назначение.
             *
             * @return FileRecord Не возвращается.
             */
            public function copyOwnedTo(string $publicId, string $targetPath): FileRecord
            {
                throw new LogicException('copyOwnedTo must not be used');
            }

            /**
             * Не используется.
             *
             * @param string $sourcePublicId Исходник.
             * @param string $sourcePath Байты.
             * @param string $originalName Имя.
             *
             * @return FileRecord Не возвращается.
             */
            public function storeDerived(
                string $sourcePublicId,
                string $sourcePath,
                string $originalName,
            ): FileRecord {
                throw new LogicException('storeDerived must not be used');
            }

            /**
             * Не используется.
             *
             * @param array<int, int> $fileIds Файлы.
             *
             * @return array<int, string> Пусто.
             */
            public function activePublicIds(array $fileIds): array
            {
                return [];
            }

            /**
             * Считает вызовы и возвращает живые записи.
             *
             * @param array<int, int> $fileIds Файлы.
             *
             * @return array<int, FileRecord> Записи.
             */
            public function activeFiles(array $fileIds): array
            {
                ++$this->counter->activeFiles;
                $this->counter->chunkSizes[] = count($fileIds);
                $records = [];
                foreach ($fileIds as $fileId) {
                    $records[$fileId] = FileRecord::fromNormalized([
                        'id' => $fileId,
                        'public_id' => str_pad((string) $fileId, 32, '0', STR_PAD_LEFT),
                        'owner_id' => 1,
                        'original_name' => 'card.png',
                        'mime' => 'image/png',
                        'size' => 1,
                        'sha256' => str_repeat('a', 64),
                        'storage_path' => 'aa/bb/card.png',
                        'width' => 10,
                        'height' => 10,
                        'content_box' => null,
                        'is_archived' => false,
                        'is_derived' => false,
                        'archived_at' => null,
                        'created_at' => DateTime::fromUnix(1),
                    ]);
                }

                return $records;
            }
        };
    }

    /**
     * Строка набора.
     *
     * @param int $id Id.
     * @param string $ruleset Система.
     * @param bool $active Активность.
     *
     * @return array<string, mixed> Строка.
     */
    private function setRow(int $id, string $ruleset, bool $active): array
    {
        return [
            'id' => $id,
            'owner_id' => 1,
            'ruleset' => $ruleset,
            'name' => 'Set ' . $id,
            'active' => $active,
            'created_at' => DateTime::fromUnix(1),
            'updated_at' => DateTime::fromUnix(1),
        ];
    }

    /**
     * Строка определения.
     *
     * @param int $id Id.
     * @param int $setId Набор.
     * @param bool $active Активность.
     * @param string $ruleset Система.
     * @param int|null $imageId Картинка.
     * @param array<string, mixed> $fields Поля.
     *
     * @return array<string, mixed> Строка.
     */
    private function definitionRow(
        int $id,
        int $setId,
        bool $active,
        string $ruleset,
        ?int $imageId,
        array $fields = [],
    ): array {
        return [
            'id' => $id,
            'set_id' => $setId,
            'form' => 'typed',
            'types' => [$ruleset === 'dki' ? 'hero' : 'fighter'],
            'name' => 'Card ' . $id,
            'fields' => $fields,
            'image_id' => $imageId,
            'active' => $active,
            'created_at' => DateTime::fromUnix(1),
            'updated_at' => DateTime::fromUnix(1),
        ];
    }

    /**
     * Заглушка привязки файлов для CardDefinitionRules.
     *
     * @return IFileAttachments Порт.
     */
    private function attachments(): IFileAttachments
    {
        return new class () implements IFileAttachments {
            /**
             * Не используется.
             *
             * @param int $fileId Файл.
             *
             * @return FileRecord Не возвращается.
             */
            public function requireOwnedActiveById(int $fileId): FileRecord
            {
                throw new LogicException('requireOwnedActiveById must not be used');
            }
        };
    }
}
