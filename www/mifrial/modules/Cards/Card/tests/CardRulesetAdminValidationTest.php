<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Tests;

use Mifrial\Cards\Card\Exception\CardRulesetConflictException;
use Mifrial\Cards\Card\Exception\RuleSetManifestInvalidException;
use Mifrial\Cards\Card\Repository\CardRulesetRepository;
use Mifrial\Cards\Card\Service\CardRulesetAdmin;
use Mifrial\Cards\Card\Service\RuleSetManifestValidator;
use Mifrial\Cards\Card\Tests\Fixture\DuelManifest;
use Mifrial\Cards\Card\Tests\Fixture\InMemoryOpenedRecords;
use PHPUnit\Framework\TestCase;

final class CardRulesetAdminValidationTest extends TestCase
{
    /**
     * CRUD админского порта, code не меняется, setActive включает/выключает.
     *
     * @return void
     */
    public function testCreateGetUpdateAndSetActive(): void
    {
        $admin = $this->admin();
        $created = $admin->create(DuelManifest::data());
        self::assertSame('duel', $created->getCode());
        self::assertTrue($created->isActive());
        self::assertSame($created->getId(), $admin->get($created->getId())->getId());

        $changed = DuelManifest::data();
        $changed['title'] = 'Дуэль 2';
        $updated = $admin->update($created->getId(), $changed);
        self::assertSame('Дуэль 2', $updated->getManifest()->getTitle());

        $codeChanged = $changed;
        $codeChanged['code'] = 'other';
        try {
            $admin->update($created->getId(), $codeChanged);
            self::fail('Code change must fail');
        } catch (RuleSetManifestInvalidException $exception) {
            self::assertSame('CARD_MANIFEST_INVALID', $exception->getErrorCode());
        }

        $inactive = $admin->setActive($created->getId(), false);
        self::assertFalse($inactive->isActive());
        self::assertCount(1, $admin->getList());
        self::assertFalse($admin->getList()[0]->isActive());
    }

    /**
     * Удаление сохранённых режима, зоны, типа, поля и жетона даёт конфликт с деталями.
     *
     * @return void
     */
    public function testRemovingSavedCodesIsConflict(): void
    {
        $admin = $this->admin();
        $record = $admin->create(DuelManifest::data());

        $this->assertConflict($admin->update(...), $record->getId(), $this->withoutMode(), 'mode', 'arena');
        $this->assertConflict($admin->update(...), $record->getId(), $this->withoutZone(), 'zone', 'board', 'arena');
        $this->assertConflict($admin->update(...), $record->getId(), $this->withoutType(), 'type', 'scout');
        $this->assertConflict(
            $admin->update(...),
            $record->getId(),
            $this->withoutField(),
            'field',
            'elite',
            null,
            'fighter',
        );
        $this->assertConflict($admin->update(...), $record->getId(), $this->withoutToken(), 'tokenType', 'poison');
        $this->assertConflict($admin->update(...), $record->getId(), $this->movedZone(), 'zone', 'board', 'arena');
    }

    /**
     * Мягкое выключение всех видов кодов разрешено.
     *
     * @return void
     */
    public function testSoftDisableAllKindsIsAllowed(): void
    {
        $admin = $this->admin();
        $record = $admin->create(DuelManifest::data());
        $data = DuelManifest::data();
        $data['modes'][0]['active'] = false;
        $data['modes'][0]['zones'][0]['active'] = false;
        $data['types'][1]['active'] = false;
        $data['types'][0]['fields'][3]['active'] = false;
        $data['tokenTypes'][1]['active'] = false;

        $updated = $admin->update($record->getId(), $data);
        $manifest = $updated->getManifest();
        self::assertFalse($manifest->getModes()[0]->isActive());
        self::assertFalse($manifest->getModes()[0]->getZones()[0]->isActive());
        self::assertFalse($manifest->getTypes()[1]->isActive());
        self::assertFalse($manifest->getTypes()[0]->getFields()[3]->isActive());
        self::assertFalse($manifest->getTokenTypes()[1]->isActive());
    }

    /**
     * Новые коды можно добавлять и выключать.
     *
     * @return void
     */
    public function testNewCodesCanBeAdded(): void
    {
        $admin = $this->admin();
        $record = $admin->create(DuelManifest::data());
        $data = DuelManifest::data();
        $data['tokenTypes'][] = ['code' => 'new-token', 'title' => 'Новый', 'active' => false];
        $updated = $admin->update($record->getId(), $data);
        self::assertCount(3, $updated->getManifest()->getTokenTypes());
        self::assertFalse($updated->getManifest()->getTokenTypes()[2]->isActive());
    }

    /**
     * Админский порт на in-memory строках.
     *
     * @return CardRulesetAdmin Сервис.
     */
    private function admin(): CardRulesetAdmin
    {
        $validator = new RuleSetManifestValidator();

        return new CardRulesetAdmin(
            new CardRulesetRepository(new InMemoryOpenedRecords(), $validator),
            $validator,
        );
    }

    /**
     * Проверяет конфликт и детали.
     *
     * @param callable $update Метод update.
     * @param int $id Id.
     * @param array<string, mixed> $data Манифест.
     * @param string $kind Вид.
     * @param string $code Код.
     * @param string|null $modeCode Режим.
     * @param string|null $typeCode Тип.
     *
     * @return void
     */
    private function assertConflict(
        callable $update,
        int $id,
        array $data,
        string $kind,
        string $code,
        ?string $modeCode = null,
        ?string $typeCode = null,
    ): void {
        try {
            $update($id, $data);
            self::fail('Conflict must be detected for ' . $kind . ':' . $code);
        } catch (CardRulesetConflictException $exception) {
            self::assertSame('CARD_RULESET_CONFLICT', $exception->getErrorCode());
            $details = $exception->getErrorDetails();
            self::assertSame($kind, $details['kind']);
            self::assertSame($code, $details['code']);
            if ($modeCode !== null) {
                self::assertSame($modeCode, $details['modeCode']);
            }

            if ($typeCode !== null) {
                self::assertSame($typeCode, $details['typeCode']);
            }
        }
    }

    /**
     * Убирает режим, оставляя валидный второй.
     *
     * @return array<string, mixed> Манифест.
     */
    private function withoutMode(): array
    {
        $data = DuelManifest::data();
        $extraMode = $data['modes'][0];
        $extraMode['code'] = 'extra';
        $data['modes'][] = $extraMode;
        array_shift($data['modes']);

        return $data;
    }

    /**
     * Убирает табличную зону board.
     *
     * @return array<string, mixed> Манифест.
     */
    private function withoutZone(): array
    {
        $data = DuelManifest::data();
        array_splice($data['modes'][0]['zones'], 3, 1);

        return $data;
    }

    /**
     * Убирает тип scout.
     *
     * @return array<string, mixed> Манифест.
     */
    private function withoutType(): array
    {
        $data = DuelManifest::data();
        array_splice($data['types'], 1, 1);

        return $data;
    }

    /**
     * Убирает поле elite из fighter и layout.
     *
     * @return array<string, mixed> Манифест.
     */
    private function withoutField(): array
    {
        $data = DuelManifest::data();
        unset($data['types'][0]['fields'][3]);
        $data['types'][0]['fields'] = array_values($data['types'][0]['fields']);
        foreach ($data['types'][0]['layout'] as &$slot) {
            $slot['fields'] = array_values(array_filter(
                $slot['fields'],
                static fn (string $fieldCode): bool => $fieldCode !== 'elite',
            ));
        }
        unset($slot);

        return $data;
    }

    /**
     * Убирает жетон poison.
     *
     * @return array<string, mixed> Манифест.
     */
    private function withoutToken(): array
    {
        $data = DuelManifest::data();
        array_splice($data['tokenTypes'], 1, 1);

        return $data;
    }

    /**
     * Переносит board в новый режим без сохранения в arena.
     *
     * @return array<string, mixed> Манифест.
     */
    private function movedZone(): array
    {
        $data = DuelManifest::data();
        $board = $data['modes'][0]['zones'][3];
        array_splice($data['modes'][0]['zones'], 3, 1);
        $data['modes'][] = [
            'code' => 'other',
            'title' => 'Другой',
            'zones' => [$board],
        ];

        return $data;
    }
}
