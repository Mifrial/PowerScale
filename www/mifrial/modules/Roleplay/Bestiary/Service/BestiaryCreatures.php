<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryCreatureNew;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryCreatureRecord;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryConflictException;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryDeniedException;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryNotFoundException;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryCreatures;
use Mifrial\Roleplay\Bestiary\Repository\BestiaryCreatureRepository;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheetEngines;

/**
 * Сборка листа и хранение существ без прав и HTTP.
 */
final class BestiaryCreatures implements IBestiaryCreatures
{
    /**
     * Создаёт сценарий.
     *
     * @param BestiaryCreatureRepository $repository Строки существ.
     * @param ICharacterSheetEngines $sheetEngines Сборка листа.
     * @param ICharacterRuleSlices $ruleSlices Срезы правил.
     * @param BestiaryAccess $access Проверка прав.
     * @param BestiaryCreatureTagWriter|null $tagWriter Запись тегов или null.
     *
     * @return void
     */
    public function __construct(
        private readonly BestiaryCreatureRepository $repository,
        private readonly ICharacterSheetEngines $sheetEngines,
        private readonly ICharacterRuleSlices $ruleSlices,
        private readonly BestiaryAccess $access,
        private readonly ?BestiaryCreatureTagWriter $tagWriter = null,
    ) {
    }

    /**
     * Собирает лист и создаёт существо.
     *
     * @param BestiaryCreatureNew $new Поля новой записи.
     * @param array<mixed>|null $tags Сырые теги или null.
     *
     * @return BestiaryCreatureRecord Строка.
     *
     * @throws BestiaryInvalidException Если лист не собран или поля биты.
     * @throws BestiaryNotFoundException Если вставка не вернула строку.
     */
    public function create(BestiaryCreatureNew $new, ?array $tags = null): BestiaryCreatureRecord
    {
        $fields = $new->fields();
        $version = $this->buildVersion(
            $fields['choices'],
            $fields['spaceId'],
            $fields['revision'],
            $fields['spaceCode'],
        );
        $add = function () use ($fields, $version): BestiaryCreatureRecord {
            return $this->repository->add(
                $fields['name'],
                $fields['scope'],
                $fields['ownerId'],
                $fields['gameId'],
                $fields['baseRaceCode'],
                $fields['sourceCreatureId'],
                $version,
                $fields['meta'],
            );
        };

        return $this->tagWriter === null
            ? $add()
            : $this->tagWriter->writeWithTags($add, $tags);
    }

    /**
     * Читает существо по id.
     *
     * @param int $creatureId Id.
     *
     * @return BestiaryCreatureRecord Строка.
     *
     * @throws BestiaryNotFoundException Если строки нет.
     * @throws BestiaryInvalidException Если строка битая.
     */
    public function get(int $creatureId): BestiaryCreatureRecord
    {
        return $this->repository->getById($creatureId);
    }

    /**
     * Читает существо с проверкой прав по области.
     *
     * @param int $creatureId Id.
     * @param int $userId Актор.
     * @param int|null $gameId Игра контекста вызова или null.
     *
     * @return BestiaryCreatureRecord Строка.
     *
     * @throws BestiaryDeniedException Если чтение запрещено.
     * @throws BestiaryNotFoundException Если строки нет.
     * @throws BestiaryInvalidException Если строка битая.
     */
    public function getForActor(int $creatureId, int $userId, ?int $gameId = null): BestiaryCreatureRecord
    {
        $record = $this->repository->getById($creatureId);
        $this->access->assertCanRead($record, new RequestActor($userId, [], false), $gameId);

        return $record;
    }

    /**
     * Пересобирает лист на ревизии существа и пишет его с CAS.
     *
     * @param BestiaryCreatureRecord $record Текущая строка.
     * @param array<string, mixed> $choices Новые choices.
     * @param array<string, mixed>|null $meta Описание или null.
     * @param array<mixed>|null $tags Сырые теги или null, если теги не меняются.
     *
     * @return BestiaryCreatureRecord Строка после записи.
     *
     * @throws BestiaryConflictException Если CAS устарел.
     * @throws BestiaryInvalidException Если ревизия, лист или поля биты.
     * @throws BestiaryNotFoundException Если строки нет.
     */
    public function save(
        BestiaryCreatureRecord $record,
        array $choices,
        ?array $meta = null,
        ?array $tags = null,
    ): BestiaryCreatureRecord {
        $version = $record->getVersion();
        $spaceId = $version['spaceId'] ?? null;
        $revision = $version['rulesRevision'] ?? null;
        if (!is_int($spaceId) || !is_int($revision)) {
            throw new BestiaryInvalidException('Creature sheet has no revision');
        }

        $version = $this->buildVersion($choices, $spaceId, $revision, $version['spaceCode'] ?? null);
        $name = $this->nameFromChoices($choices, $record);
        $save = function () use ($record, $name, $version, $meta): BestiaryCreatureRecord {
            return $this->repository->save($record, $name, $version, $meta);
        };

        return $this->tagWriter === null
            ? $save()
            : $this->tagWriter->writeWithTags($save, $tags);
    }

    /**
     * Имя существа из choices — тот же документ, что у персонажа и NPC.
     *
     * @param array<string, mixed> $choices Choices.
     * @param BestiaryCreatureRecord $record Текущая строка.
     *
     * @return string Имя.
     *
     * @throws BestiaryInvalidException Если присланное имя бито.
     */
    private function nameFromChoices(array $choices, BestiaryCreatureRecord $record): string
    {
        if (!array_key_exists('name', $choices)) {
            return $record->getName();
        }

        $name = $choices['name'];
        if (!is_string($name)) {
            throw new BestiaryInvalidException('Creature name is invalid');
        }

        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 120) {
            throw new BestiaryInvalidException('Creature name is invalid');
        }

        return $name;
    }

    /**
     * Собирает npc.version на заданных мире и ревизии.
     *
     * @param array<string, mixed> $choices Choices.
     * @param int $spaceId Мир.
     * @param int $revision Ревизия.
     * @param string|null $spaceCode Код мира из игры или null.
     *
     * @return array<string, mixed> Лист.
     *
     * @throws BestiaryInvalidException Если лист не собран или ревизии нет.
     */
    private function buildVersion(
        array $choices,
        int $spaceId,
        int $revision,
        ?string $spaceCode = null,
    ): array {
        try {
            $report = $this->sheetEngines->build($choices, $spaceId, $revision, null, null);
            $spaceCode ??= $this->ruleSlices->get($spaceId, $revision)->getSpaceCode();
        } catch (ActionException $exception) {
            throw new BestiaryInvalidException('Creature sheet was not built', $exception);
        }

        if (($report['kind'] ?? null) !== 'ok') {
            throw new BestiaryInvalidException('Creature sheet has conflicts');
        }

        return [
            'choices' => $report['choices'],
            'sheet' => $report['sheet'],
            'spaceId' => $spaceId,
            'spaceCode' => $spaceCode,
            'rulesRevision' => $revision,
        ];
    }
}
