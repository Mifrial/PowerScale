<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Tests;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\Card\Repository\CardRulesetRepository;
use Mifrial\Cards\Card\Service\CardHtmlSanitizer;
use Mifrial\Cards\Card\Service\RuleSetManifests;
use Mifrial\Cards\Card\Service\RuleSetManifestValidator;
use Mifrial\Cards\Card\Service\TypeSchemaMerger;
use Mifrial\Cards\Card\Tests\Fixture\DuelManifest;
use Mifrial\Cards\Card\Tests\Fixture\InMemoryOpenedRecords;
use Mifrial\Cards\CardSet\Dto\CardDefinitionNew;
use Mifrial\Cards\CardSet\Dto\CardDefinitionPatch;
use Mifrial\Cards\CardSet\Dto\CardDefinitionRecord;
use Mifrial\Cards\CardSet\Dto\CardSetRecord;
use Mifrial\Cards\CardSet\Service\CardDefinitionRules;
use Mifrial\Cards\CardSet\Service\CardFieldValueValidator;
use Mifrial\Core\File\Dto\FileRecord;
use Mifrial\Core\File\Exception\FileDeniedException;
use Mifrial\Core\File\Interface\Service\IFileAttachments;
use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\Kernel\Value\JsonObject;
use PHPUnit\Framework\TestCase;

final class CardDefinitionRulesTest extends TestCase
{
    /**
     * form=image требует пустые types/fields и обязательный свой файл.
     *
     * @return void
     */
    public function testImageFormRules(): void
    {
        $store = $this->manifestStore(true);
        $rules = new CardDefinitionRules($this->manifests($store), $this->attachments([500]), new CardFieldValueValidator(new CardHtmlSanitizer()));

        $result = $rules->prepareCreate($this->set(), CardDefinitionNew::fromNormalized([
            'setId' => 1,
            'form' => 'image',
            'types' => [],
            'name' => ' Картинка ',
            'fields' => new JsonObject([]),
            'imageId' => 500,
        ]));
        self::assertSame('image', $result['form']->value);
        self::assertSame('Картинка', $result['name']);
        self::assertSame([], $result['fields']);
        self::assertSame(500, $result['imageId']);

        $this->assertCreateFails($rules, ['types' => ['fighter'], 'fields' => new JsonObject([]), 'imageId' => 500], 'types');
        $this->assertCreateFails($rules, ['types' => [], 'fields' => [], 'imageId' => 500], 'fields');
        $this->assertCreateFails($rules, ['types' => [], 'fields' => new JsonObject([]), 'imageId' => null], 'imageId');
        $this->assertCreateFails($rules, ['types' => [], 'fields' => new JsonObject([]), 'imageId' => 999], 'imageId');
    }

    /**
     * typed: multi-types, required, tags, unknown и сохранение stale-полей.
     *
     * @return void
     */
    public function testTypedCreateUpdateAndStaleFields(): void
    {
        $store = $this->manifestStore(true);
        $rules = new CardDefinitionRules($this->manifests($store), $this->attachments([500]), new CardFieldValueValidator(new CardHtmlSanitizer()));

        $created = $rules->prepareCreate($this->set(), CardDefinitionNew::fromNormalized([
            'setId' => 1,
            'form' => 'typed',
            'types' => ['fighter', 'scout'],
            'name' => 'Боец',
            'fields' => new JsonObject([
                'might' => 3,
                'rules' => '<p>Бой</p>',
                'keywords' => [' a ', 'a', 'b'],
                'agility' => 2,
            ]),
            'imageId' => 500,
        ]));
        self::assertSame(['fighter', 'scout'], $created['types']);
        self::assertSame(['a', 'b'], $created['fields']['keywords']);
        self::assertSame(500, $created['imageId']);

        $this->assertCreateFails($rules, ['form' => 'typed', 'types' => ['fighter'], 'fields' => new JsonObject(['rules' => 'x'])], 'fields.might');
        $this->assertCreateFails(
            $rules,
            ['form' => 'typed', 'types' => ['fighter'], 'fields' => new JsonObject(['might' => 3, 'rules' => 'x', 'old' => 1])],
            'fields.old',
        );

        $current = $this->definition([
            'might' => 3,
            'rules' => '<p>Бой</p>',
            'staleKey' => 'keep',
            'stance' => 'old',
        ]);
        $updated = $rules->prepareUpdate($this->set(), $current, CardDefinitionPatch::fromNormalized([
            'form' => 'typed',
            'types' => ['fighter'],
            'name' => 'Новое имя',
            'fields' => new JsonObject(['might' => 4, 'rules' => '<p>Бой</p>', 'staleKey' => 'ignored']),
            'imageId' => null,
        ]));
        self::assertSame(4, $updated['fields']['might']);
        self::assertSame('keep', $updated['fields']['staleKey']);
        self::assertArrayNotHasKey('stance', $updated['fields']);
        self::assertNull($updated['imageId']);
    }

    /**
     * Metadata комплекта, стартовых жетонов, требований и deckable нормализуется.
     *
     * @return void
     */
    public function testMetadataRules(): void
    {
        $store = $this->manifestStore(true);
        $rules = new CardDefinitionRules($this->manifests($store), $this->attachments([500]), new CardFieldValueValidator(new CardHtmlSanitizer()));
        $base = [
            'setId' => 1,
            'form' => 'typed',
            'types' => ['fighter'],
            'name' => 'Боец',
            'fields' => new JsonObject(['might' => 3, 'rules' => '<p>Бой</p>']),
            'imageId' => null,
        ];
        $created = $rules->prepareCreate($this->set(), CardDefinitionNew::fromNormalized($base));
        self::assertSame([], $created['startingCards']);
        self::assertSame([], $created['startingCounters']);
        self::assertSame([], $created['requiredCards']);
        self::assertTrue($created['deckable']);

        $full = $rules->prepareCreate($this->set(), CardDefinitionNew::fromNormalized($base + [
            'startingCards' => [new JsonObject(['definitionId' => 7, 'count' => 2])],
            'startingCounters' => [new JsonObject(['type' => 'shield', 'count' => 1])],
            'requiredCards' => [5],
            'deckable' => false,
        ]));
        self::assertSame([['definitionId' => 7, 'count' => 2]], $full['startingCards']);
        self::assertSame([['type' => 'shield', 'count' => 1]], $full['startingCounters']);
        self::assertSame([5], $full['requiredCards']);
        self::assertFalse($full['deckable']);

        foreach ([
            'startingCards' => [['definitionId' => 1]],
            'startingCounters' => [['type' => 'unknown', 'count' => 1]],
            'requiredCards' => [0],
            'deckable' => 'yes',
        ] as $field => $value) {
            $this->assertCreateFails($rules, $base + [$field => $value], $field);
        }
    }

    /**
     * Прежний неактивный тип сохраняется, новый неактивный отвергается.
     *
     * @return void
     */
    public function testAllowedInactiveTypesOnUpdate(): void
    {
        $data = DuelManifest::data();
        $data['types'][1]['active'] = false;
        $mage = $data['types'][1];
        $mage['code'] = 'mage';
        $mage['title'] = 'Маг';
        $data['types'][] = $mage;
        $store = $this->manifestStore(true, $data);
        $rules = new CardDefinitionRules($this->manifests($store), $this->attachments([500]), new CardFieldValueValidator(new CardHtmlSanitizer()));
        $current = $this->definition(['might' => 3, 'rules' => '<p>Бой</p>', 'agility' => 2], ['fighter', 'scout']);

        $saved = $rules->prepareUpdate($this->set(), $current, CardDefinitionPatch::fromNormalized([
            'form' => 'typed',
            'types' => ['fighter', 'scout'],
            'name' => 'Имя',
            'fields' => new JsonObject(['might' => 3, 'rules' => '<p>Бой</p>', 'agility' => 2]),
            'imageId' => null,
        ]));
        self::assertSame(['fighter', 'scout'], $saved['types']);

        try {
            $rules->prepareUpdate($this->set(), $current, CardDefinitionPatch::fromNormalized([
                'form' => 'typed',
                'types' => ['fighter', 'mage'],
                'name' => 'Имя',
                'fields' => new JsonObject(['might' => 3, 'rules' => '<p>Бой</p>']),
                'imageId' => null,
            ]));
            self::fail('New inactive type must be rejected');
        } catch (CardInvalidException $exception) {
            self::assertSame('CARD_INVALID', $exception->getErrorCode());
        }
    }

    /**
     * Выключенная система: создание запрещено; правка только name при неизменной форме.
     *
     * @return void
     */
    public function testInactiveRulesetUpdateRules(): void
    {
        $store = $this->manifestStore(false);
        $rules = new CardDefinitionRules($this->manifests($store), $this->attachments([500]), new CardFieldValueValidator(new CardHtmlSanitizer()));
        $current = $this->definition(['might' => 3, 'rules' => '<p>Бой</p>']);

        try {
            $rules->prepareCreate($this->set(), CardDefinitionNew::fromNormalized([
                'setId' => 1,
                'form' => 'typed',
                'types' => ['fighter'],
                'name' => 'Нельзя',
                'fields' => new JsonObject(['might' => 3, 'rules' => '<p>Бой</p>']),
                'imageId' => null,
            ]));
            self::fail('Inactive ruleset create must fail');
        } catch (CardInvalidException $exception) {
            self::assertSame('CARD_INVALID', $exception->getErrorCode());
        }

        $renamed = $rules->prepareUpdate($this->set(), $current, CardDefinitionPatch::fromNormalized([
            'form' => 'typed',
            'types' => ['fighter'],
            'name' => 'Только имя',
            'fields' => new JsonObject(['might' => 3, 'rules' => '<p>Бой</p>']),
            'imageId' => null,
        ]));
        self::assertSame('Только имя', $renamed['name']);
        self::assertSame(3, $renamed['fields']['might']);

        foreach ([
            ['might' => 4, 'rules' => '<p>Бой</p>'],
            ['rules' => '<p>Бой</p>'],
        ] as $changedFields) {
            try {
                $rules->prepareUpdate($this->set(), $current, CardDefinitionPatch::fromNormalized([
                    'form' => 'typed',
                    'types' => ['fighter'],
                    'name' => 'Имя',
                    'fields' => new JsonObject($changedFields),
                    'imageId' => null,
                ]));
                self::fail('Changed fields on inactive ruleset must fail');
            } catch (CardInvalidException $exception) {
                self::assertSame('CARD_INVALID', $exception->getErrorCode());
            }
        }
    }

    /**
     * Грязный сохранённый HTML сравнивается очищенным: name-only правка выключенной системы проходит.
     *
     * @return void
     */
    public function testInactiveDirtyHtmlNameOnlyPassesAndChangeFails(): void
    {
        $store = $this->manifestStore(false);
        $rules = new CardDefinitionRules(
            $this->manifests($store),
            $this->attachments([500]),
            new CardFieldValueValidator(new CardHtmlSanitizer()),
        );
        $current = $this->definition([
            'might' => 3,
            'rules' => '<p onclick="evil()">Бой</p><script>bad()</script>',
        ]);
        $saved = $rules->prepareUpdate($this->set(), $current, CardDefinitionPatch::fromNormalized([
            'form' => 'typed',
            'types' => ['fighter'],
            'name' => 'Новое имя',
            'fields' => new JsonObject(['might' => 3, 'rules' => '<p>Бой</p>']),
            'imageId' => null,
        ]));
        self::assertSame('Новое имя', $saved['name']);
        self::assertStringContainsString('onclick', (string) $saved['fields']['rules']);

        try {
            $rules->prepareUpdate($this->set(), $current, CardDefinitionPatch::fromNormalized([
                'form' => 'typed',
                'types' => ['fighter'],
                'name' => 'Новое имя',
                'fields' => new JsonObject(['might' => 3, 'rules' => '<p>Другой</p>']),
                'imageId' => null,
            ]));
            self::fail('Changed dirty html on inactive ruleset must fail');
        } catch (CardInvalidException $exception) {
            self::assertSame('CARD_INVALID', $exception->getErrorCode());
        }
    }

    /**
     * imageDisplay: по умолчанию полноразмерный без сдвига; границы и формат проверяются.
     *
     * @return void
     */
    public function testImageDisplayDefaultsAndValidation(): void
    {
        $store = $this->manifestStore(true);
        $rules = new CardDefinitionRules(
            $this->manifests($store),
            $this->attachments([500]),
            new CardFieldValueValidator(new CardHtmlSanitizer()),
        );
        $base = [
            'setId' => 1,
            'form' => 'typed',
            'types' => ['fighter'],
            'name' => 'Боец',
            'fields' => new JsonObject(['might' => 3, 'rules' => '<p>Бой</p>']),
            'imageId' => null,
        ];
        $created = $rules->prepareCreate($this->set(), CardDefinitionNew::fromNormalized($base));
        self::assertSame(
            [
                'mode' => 'full',
                'transforms' => [
                    'full' => ['scale' => 1.0, 'x' => 0.0, 'y' => 0.0],
                    'art' => ['scale' => 1.0, 'x' => 0.0, 'y' => 0.0],
                ],
            ],
            $created['imageDisplay']->toArray(),
        );

        $custom = $rules->prepareCreate($this->set(), CardDefinitionNew::fromNormalized($base + [
            'imageDisplay' => [
                'mode' => 'art',
                'transforms' => [
                    'full' => ['scale' => 1.5, 'x' => 0.1, 'y' => -0.2],
                    'art' => ['scale' => 2.0, 'x' => 0.25, 'y' => 0.0],
                ],
            ],
        ]));
        self::assertSame('art', $custom['imageDisplay']->toArray()['mode']);
        self::assertSame(['scale' => 2.0, 'x' => 0.25, 'y' => 0.0], $custom['imageDisplay']->toArray()['transforms']['art']);

        $fromHttp = $rules->prepareCreate($this->set(), CardDefinitionNew::fromNormalized($base + [
            'imageDisplay' => new JsonObject([
                'mode' => 'art',
                'transforms' => new JsonObject([
                    'full' => new JsonObject(['scale' => 1.25, 'x' => 0.05, 'y' => -0.05]),
                    'art' => new JsonObject(['scale' => 2.0, 'x' => 0.0, 'y' => 0.1]),
                ]),
            ]),
        ]));
        self::assertSame('art', $fromHttp['imageDisplay']->toArray()['mode']);
        self::assertSame(
            ['scale' => 1.25, 'x' => 0.05, 'y' => -0.05],
            $fromHttp['imageDisplay']->toArray()['transforms']['full'],
        );

        $this->assertCreateFails($rules, $base + ['imageDisplay' => ['mode' => 'bad']], 'imageDisplay');
        $this->assertCreateFails(
            $rules,
            $base + ['imageDisplay' => ['mode' => 'full', 'transforms' => ['full' => ['scale' => 0.5]]]],
            'imageDisplay',
        );
        $this->assertCreateFails(
            $rules,
            $base + ['imageDisplay' => ['mode' => 'full', 'transforms' => ['full' => ['scale' => 1.0, 'x' => 0, 'y' => 0, 'z' => 1]]]],
            'imageDisplay',
        );
    }

    /**
     * Создаёт манифесты на in-memory строке.
     *
     * @param bool $active Активна ли duel.
     * @param array<string, mixed>|null $data Манифест.
     *
     * @return InMemoryOpenedRecords Хранилище.
     */
    private function manifestStore(bool $active, ?array $data = null): InMemoryOpenedRecords
    {
        $validator = new RuleSetManifestValidator();
        $manifest = $validator->validateManifest($data ?? DuelManifest::data())->toArray();

        return new InMemoryOpenedRecords([[
            'id' => 1,
            'code' => 'duel',
            'manifest' => $manifest,
            'active' => $active,
        ]]);
    }

    /**
     * Порт манифестов.
     *
     * @param InMemoryOpenedRecords $store Хранилище.
     *
     * @return IRuleSetManifests Порт.
     */
    private function manifests(InMemoryOpenedRecords $store): IRuleSetManifests
    {
        $validator = new RuleSetManifestValidator();

        return new RuleSetManifests(
            new CardRulesetRepository($store, $validator),
            $validator,
            new TypeSchemaMerger(),
        );
    }

    /**
     * Заглушка привязки файлов.
     *
     * @param array<int, int> $ownedIds Доступные id.
     *
     * @return IFileAttachments Порт.
     */
    private function attachments(array $ownedIds): IFileAttachments
    {
        return new class ($ownedIds) implements IFileAttachments {
            /**
             * @param array<int, int> $ownedIds Доступные id.
             *
             * @return void
             */
            public function __construct(private readonly array $ownedIds)
            {
            }

            /**
             * Возвращает запись или ошибку.
             *
             * @param int $fileId Id.
             *
             * @return FileRecord Запись.
             */
            public function requireOwnedActiveById(int $fileId): FileRecord
            {
                if (!in_array($fileId, $this->ownedIds, true)) {
                    throw new FileDeniedException();
                }

                return FileRecord::fromNormalized([
                    'id' => $fileId,
                    'public_id' => str_pad((string) $fileId, 32, 'a'),
                    'owner_id' => 1,
                    'original_name' => 'card.png',
                    'mime' => 'image/png',
                    'size' => 1,
                    'sha256' => str_repeat('b', 64),
                    'storage_path' => 'aa/bb/' . $fileId,
                    'width' => 10,
                    'height' => 10,
                    'is_archived' => false,
                    'is_derived' => false,
                    'archived_at' => null,
                    'created_at' => DateTime::fromUnix(1),
                ]);
            }
        };
    }

    /**
     * Набор duel.
     *
     * @return CardSetRecord Набор.
     */
    private function set(): CardSetRecord
    {
        return CardSetRecord::fromNormalized([
            'id' => 1,
            'owner_id' => 7,
            'ruleset' => 'duel',
            'name' => 'Набор',
            'active' => true,
            'created_at' => DateTime::fromUnix(1),
            'updated_at' => DateTime::fromUnix(1),
        ]);
    }

    /**
     * Определение карты.
     *
     * @param array<string, mixed> $fields Поля.
     * @param array<int, string> $types Типы.
     *
     * @return CardDefinitionRecord Запись.
     */
    private function definition(array $fields, array $types = ['fighter']): CardDefinitionRecord
    {
        return CardDefinitionRecord::fromNormalized([
            'id' => 10,
            'set_id' => 1,
            'form' => 'typed',
            'types' => $types,
            'name' => 'Старое',
            'fields' => $fields,
            'image_id' => null,
            'active' => true,
            'created_at' => DateTime::fromUnix(1),
            'updated_at' => DateTime::fromUnix(1),
        ]);
    }

    /**
     * Проверяет отказ создания с details.field.
     *
     * @param CardDefinitionRules $rules Правила.
     * @param array<string, mixed> $overrides Переопределения входа.
     * @param string $field Ожидаемое поле.
     *
     * @return void
     */
    private function assertCreateFails(CardDefinitionRules $rules, array $overrides, string $field): void
    {
        $input = array_merge([
            'setId' => 1,
            'form' => 'image',
            'types' => [],
            'name' => 'Карта',
            'fields' => new JsonObject([]),
            'imageId' => 500,
        ], $overrides);
        try {
            $rules->prepareCreate($this->set(), CardDefinitionNew::fromNormalized($input));
            self::fail('CARD_INVALID expected for ' . $field);
        } catch (CardInvalidException $exception) {
            self::assertSame('CARD_INVALID', $exception->getErrorCode());
            self::assertSame($field, $exception->getErrorDetails()['field'] ?? null);
        }
    }
}
