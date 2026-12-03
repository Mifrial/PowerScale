<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Roleplay\Character\Dto\Action\MigrateCharacterInput;
use Mifrial\Roleplay\Character\Dto\CharacterProblem;
use Mifrial\Roleplay\Character\Dto\CharacterRecord;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Exception\CharacterConflictException;
use Mifrial\Roleplay\Character\Exception\CharacterInvalidException;
use Mifrial\Roleplay\Character\Exception\CharacterNotFoundException;
use Mifrial\Roleplay\Character\Exception\CharacterSaveRejectedException;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Character\Interface\Service\ICharacters;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSessionParticipants;
use Mifrial\Roleplay\Character\Service\Save\CharacterItemInstances;
use Mifrial\Roleplay\Character\Service\Save\CharacterSaveAssembly;
use Mifrial\Roleplay\Character\Service\Save\CharacterSaveKeys;

/**
 * Перевод листа на другую ревизию того же мира. Create и update не меняет.
 */
final class CharacterMigration
{
    private readonly CharacterSaveKeys $keys;

    private readonly CharacterRevisionRemap $remap;

    private readonly CharacterMigrationResume $resume;

    private readonly CharacterItemInstances $instances;

    /**
     * Собирает сценарий.
     *
     * @param IUserAccess $userAccess Права.
     * @param ICharacters $characters Строки.
     * @param ICharacterRuleSlices $ruleSlices Срезы мира.
     * @param CharacterSaveAssembly $assembly Тот же прогон, что save.
     * @param ICharacterSessionParticipants $sessionParticipants Участник сессии.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly ICharacters $characters,
        private readonly ICharacterRuleSlices $ruleSlices,
        private readonly CharacterSaveAssembly $assembly,
        private readonly ICharacterSessionParticipants $sessionParticipants,
    ) {
        $this->keys = new CharacterSaveKeys();
        $this->remap = new CharacterRevisionRemap();
        $this->resume = new CharacterMigrationResume();
        $this->instances = new CharacterItemInstances();
    }

    /**
     * Ремапит или принимает тело редактора. Пишет только без problems.
     *
     * @param MigrateCharacterInput $input JSON.
     *
     * @return array<string, mixed> kind и лист либо conflicts.
     *
     * @throws ActionException AUTH или INVALID_PARAMS.
     * @throws CharacterInvalidException Если ревизия та же, version или тело неполное.
     * @throws CharacterNotFoundException Если лист чужой, его нет или нет ревизии.
     * @throws CharacterConflictException Если version устарел.
     */
    public function migrate(MigrateCharacterInput $input): array
    {
        $record = $this->owned($input->id, $this->userAccess->requireActor()->getUserId());
        if ($this->sessionParticipants->isActiveSessionParticipant($record->getId())) {
            throw new CharacterInvalidException('Active session participant cannot migrate');
        }

        $expectedVersion = $this->requiredVersion($input);
        $this->assertTargetRevision($input->revision, $record);
        $prepared = $this->prepare($input, $record);
        $built = $this->build($record, $input, $prepared);
        if ($built['problems'] !== [] || $prepared['itemDiffs'] !== []) {
            return $this->conflicts($input->revision, $built, $prepared['itemDiffs']);
        }

        return $this->savedView(
            $this->write($record, $built, $input->revision, $expectedVersion),
            $prepared['changed'] ? 'resolved' : 'ok',
        );
    }

    /**
     * Тот же прогон, что update: без шопа.
     *
     * @param CharacterRecord $record Строка.
     * @param MigrateCharacterInput $input JSON.
     * @param array{name: string, raceCode: string, abilities: array<mixed>, inventory: array<mixed>, characteristicPurchases: array<mixed>, customRules: array<mixed>, active: bool|null, limits: array<mixed>, money: int, expectedSheet: array<mixed>|null, choices: array<string, mixed>} $prepared Поля.
     *
     * @return array{problems: array<int, CharacterProblem>, choices: array<string, mixed>, sheet: array<string, mixed>, name: string, active: bool} Сборка.
     *
     * @throws ActionException INVALID_PARAMS.
     * @throws CharacterNotFoundException Если нет целевой ревизии.
     */
    private function build(CharacterRecord $record, MigrateCharacterInput $input, array $prepared): array
    {
        $this->assertPrepared($prepared);
        $built = $this->assembly->build(
            $record->getSpaceId(),
            $input->revision,
            $prepared['active'],
            $prepared['money'],
            false,
            $prepared['expectedSheet'],
            $prepared['choices'],
            $record->getSheet(),
            $record->getChoices(),
        );
        $built['problems'] = $this->assembly->withClientCash($built['problems'], $input->money);

        return $built;
    }

    /**
     * Проверка ключей подготовленных полей.
     *
     * @param array{limits: array<mixed>, abilities: array<mixed>, inventory: array<mixed>, characteristicPurchases: array<mixed>, customRules: array<mixed>, expectedSheet: array<mixed>|null} $prepared Поля.
     *
     * @return void
     *
     * @throws ActionException INVALID_PARAMS.
     */
    private function assertPrepared(array $prepared): void
    {
        $this->keys->assertLimits($prepared['limits'], false);
        $this->keys->assertLists(
            $prepared['abilities'],
            $prepared['inventory'],
            $prepared['characteristicPurchases'],
            $prepared['customRules'],
        );
        $this->keys->assertExpectedSheet($prepared['expectedSheet']);
    }

    /**
     * Пишет успешный перевод.
     *
     * @param CharacterRecord $record Строка.
     * @param array{name: string, active: bool, choices: array<string, mixed>, sheet: array<string, mixed>} $built Сборка.
     * @param int $revision Цель.
     * @param int $expectedVersion Lock.
     *
     * @return CharacterRecord После записи.
     *
     * @throws CharacterInvalidException Если имя или ревизия.
     * @throws CharacterNotFoundException Если строки нет.
     * @throws CharacterConflictException Если version устарел.
     */
    private function write(CharacterRecord $record, array $built, int $revision, int $expectedVersion): CharacterRecord
    {
        return $this->characters->replaceMigrated(
            $record->getId(),
            $built['name'],
            $built['active'],
            $built['choices'],
            $built['sheet'],
            $revision,
            $expectedVersion,
        );
    }

    /**
     * Ремап actual или тело продолжения.
     *
     * @param MigrateCharacterInput $input JSON.
     * @param CharacterRecord $record Строка.
     *
     * @return array{
     *     changed: bool,
     *     name: string,
     *     raceCode: string,
     *     abilities: array<mixed>,
     *     inventory: array<mixed>,
     *     characteristicPurchases: array<mixed>,
     *     customRules: array<mixed>,
     *     active: bool|null,
     *     limits: array<mixed>,
     *     money: int,
     *     expectedSheet: array<mixed>|null,
     *     choices: array<string, mixed>,
     *     itemDiffs: array<int, array{label: string, before: string, after: string, tone: string, explanation: string|null}>
     * } Поля сборки.
     *
     * @throws CharacterInvalidException Если продолжение неполное.
     * @throws CharacterNotFoundException Если нет ревизии.
     */
    private function prepare(MigrateCharacterInput $input, CharacterRecord $record): array
    {
        if ($this->resume->isStarted($input)) {
            return $this->resume->prepare($input, $record);
        }

        return $this->remapped($input, $record);
    }

    /**
     * Choices из actual на целевой ревизии.
     *
     * @param MigrateCharacterInput $input JSON.
     * @param CharacterRecord $record Строка.
     *
     * @return array{
     *     changed: bool,
     *     name: string,
     *     raceCode: string,
     *     abilities: array<mixed>,
     *     inventory: array<mixed>,
     *     characteristicPurchases: array<mixed>,
     *     customRules: array<mixed>,
     *     active: bool|null,
     *     limits: array<mixed>,
     *     money: int,
     *     expectedSheet: null,
     *     choices: array<string, mixed>,
     *     itemDiffs: array<int, array{label: string, before: string, after: string, tone: string, explanation: string|null}>
     * } Поля сборки.
     *
     * @throws CharacterNotFoundException Если нет ревизии.
     */
    private function remapped(MigrateCharacterInput $input, CharacterRecord $record): array
    {
        $stored = $record->getChoices();
        $source = $this->ruleSlices->get($record->getSpaceId(), $record->getRulesRevision());
        $target = $this->ruleSlices->get($record->getSpaceId(), $input->revision);
        $remapped = $this->remap->remap($stored, $source, $target);
        $remappedChoices = $remapped['choices'];
        $preview = $this->instances->preview($target, $remappedChoices);
        $choices = $preview['choices'];

        return [
            'changed' => $remapped['changed'] || $preview['changed'],
            'name' => $this->stringOf($choices, 'name', $record->getName()),
            'raceCode' => $this->stringOf($choices, 'raceCode', ''),
            'abilities' => $this->listOf($choices, 'abilities'),
            'inventory' => $this->listOf($choices, 'inventory'),
            'characteristicPurchases' => $this->listOf($choices, 'characteristicPurchases'),
            'customRules' => $this->listOf($choices, 'customRules'),
            'active' => $this->activeOf($choices, $record->isActive()),
            'limits' => $this->listOf($choices, 'limits'),
            'money' => $this->sheetMoney($record),
            'expectedSheet' => null,
            'choices' => $this->choiceDocument($choices, $record),
            'itemDiffs' => $this->itemDiffs(
                $target,
                $this->listOf($remappedChoices, 'inventory'),
                $this->listOf($choices, 'inventory'),
            ),
        ];
    }

    /**
     * money из сохранённого sheet.
     *
     * @param CharacterRecord $record Строка.
     *
     * @return int Остаток или 0.
     */
    private function sheetMoney(CharacterRecord $record): int
    {
        $money = $record->getSheet()['money'] ?? 0;

        return is_int($money) ? $money : 0;
    }

    /**
     * Документ choices для сборки. Наличные дописывает сборка.
     *
     * @param array<string, mixed> $choices После ремапа.
     * @param CharacterRecord $record Строка.
     *
     * @return array<string, mixed> Choices.
     */
    private function choiceDocument(array $choices, CharacterRecord $record): array
    {
        return [
            'name' => $this->stringOf($choices, 'name', $record->getName()),
            'shortDescription' => $this->stringOf($choices, 'shortDescription', ''),
            'fullDescription' => $this->stringOf($choices, 'fullDescription', ''),
            'ageYears' => is_int($choices['ageYears'] ?? null) ? $choices['ageYears'] : null,
            'height' => is_array($choices['height'] ?? null) ? $choices['height'] : null,
            'limits' => $this->listOf($choices, 'limits'),
            'raceCode' => $this->stringOf($choices, 'raceCode', ''),
            'characteristicPurchases' => $this->listOf($choices, 'characteristicPurchases'),
            'abilities' => $this->listOf($choices, 'abilities'),
            'inventory' => $this->listOf($choices, 'inventory'),
            'customRules' => $this->listOf($choices, 'customRules'),
            'active' => $this->activeOf($choices, $record->isActive()),
        ];
    }

    /**
     * Ответ conflicts без записи.
     *
     * @param int $revision Целевая ревизия.
     * @param array{problems: array<int, CharacterProblem>, choices: array<string, mixed>, sheet: array<string, mixed>} $built Сборка.
     * @param array<int, array{label: string, before: string, after: string, tone: string, explanation: string|null}> $diffs
     *     Изменения состава, требующие редактора.
     *
     * @return array<string, mixed> Отчёт.
     */
    private function conflicts(int $revision, array $built, array $diffs = []): array
    {
        return [
            'kind' => 'conflicts',
            'problems' => CharacterSaveRejectedException::rows($built['problems']),
            'diffs' => $diffs,
            'revision' => $revision,
            'choices' => $built['choices'],
            'sheet' => $built['sheet'],
        ];
    }

    /**
     * Изменения состава инвентаря между ремапом и предпросмотром выдачи.
     *
     * @param CharacterRuleSlice $slice Целевая ревизия.
     * @param array<mixed> $before До предпросмотра.
     * @param array<mixed> $after После предпросмотра.
     *
     * @return array<int, array{label: string, before: string, after: string, tone: string, explanation: string|null}>
     *     Изменения.
     */
    private function itemDiffs(CharacterRuleSlice $slice, array $before, array $after): array
    {
        $beforeById = $this->itemsById($before);
        $afterById = $this->itemsById($after);
        $diffs = [];
        foreach ($afterById as $id => $item) {
            $old = $beforeById[$id] ?? null;
            if ($old === null) {
                if ($this->donorOf($item) === '') {
                    continue;
                }

                $diffs[] = $this->itemDiff(
                    'Инвентарь',
                    '—',
                    $this->itemLabel($slice, $item),
                    'green',
                    'предмет выдан способностью',
                );
                continue;
            }

            if ($this->donorOf($old) === '' && $this->donorOf($item) === '') {
                continue;
            }

            if ($this->itemState($old) === $this->itemState($item)) {
                continue;
            }

            $diffs[] = $this->itemDiff(
                $this->itemLabel($slice, $item),
                $this->itemLabel($slice, $old),
                $this->itemLabel($slice, $item),
                'changed',
                'привязка экземпляра',
            );
        }

        foreach ($beforeById as $id => $item) {
            if (isset($afterById[$id]) || $this->donorOf($item) === '') {
                continue;
            }

            $diffs[] = $this->itemDiff(
                'Инвентарь',
                $this->itemLabel($slice, $item),
                '—',
                'red',
                'предмет потерян',
            );
        }

        return $diffs;
    }

    /**
     * Строки инвентаря по id.
     *
     * @param array<mixed> $inventory Строки.
     *
     * @return array<int, array<string, mixed>> Id → строка.
     */
    private function itemsById(array $inventory): array
    {
        $rows = [];
        foreach ($inventory as $item) {
            if (is_array($item) && is_int($item['id'] ?? null)) {
                $rows[$item['id']] = $item;
            }
        }

        return $rows;
    }

    /**
     * Состояние выданной строки без учёта порядка ключей.
     *
     * @param array<string, mixed> $item Строка.
     *
     * @return string Отпечаток.
     */
    private function itemState(array $item): string
    {
        $parameters = json_encode($item['parameters'] ?? null);

        return ($parameters === false ? '' : $parameters) . '|' . $this->donorOf($item);
    }

    /**
     * Код донора строки.
     *
     * @param array<string, mixed> $item Строка.
     *
     * @return string Код или пустая строка.
     */
    private function donorOf(array $item): string
    {
        $grant = is_array($item['grantedBy'] ?? null) ? $item['grantedBy'] : [];
        $donor = $grant['ruleCode'] ?? null;

        return is_string($donor) ? $donor : '';
    }

    /**
     * Подпись строки инвентаря с параметрами экземпляра.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param array<string, mixed> $item Строка.
     *
     * @return string Подпись.
     */
    private function itemLabel(CharacterRuleSlice $slice, array $item): string
    {
        $code = is_string($item['ruleCode'] ?? null) ? $item['ruleCode'] : '';
        $rule = $code === '' ? null : $slice->findLive($code);
        $custom = is_array($item['custom'] ?? null) ? $item['custom'] : [];
        $name = $rule !== null
            ? $rule->getName()
            : (is_string($custom['name'] ?? null) ? $custom['name'] : $code);
        $values = [];
        foreach (is_array($item['parameters'] ?? null) ? $item['parameters'] : [] as $value) {
            if (is_array($value)) {
                $values[] = $this->dimensionalText($value);
            }
        }

        return $values === [] ? $name : $name . ' ' . implode(', ', $values);
    }

    /**
     * Одна строка диффа.
     *
     * @param string $label Подпись.
     * @param string $before До.
     * @param string $after После.
     * @param string $tone Тон.
     * @param string|null $explanation Пояснение.
     *
     * @return array{label: string, before: string, after: string, tone: string, explanation: string|null} Строка.
     */
    private function itemDiff(
        string $label,
        string $before,
        string $after,
        string $tone,
        ?string $explanation,
    ): array {
        return [
            'label' => $label,
            'before' => $before,
            'after' => $after,
            'tone' => $tone,
            'explanation' => $explanation,
        ];
    }

    /**
     * Размерное число в текст формата фронта: 4, 4↓, 3↑2.
     *
     * @param array<string, mixed> $value Значение.
     *
     * @return string Текст.
     */
    private function dimensionalText(array $value): string
    {
        if (!is_int($value['base'] ?? null) || !is_int($value['size'] ?? null)) {
            return '?';
        }

        $base = (string) $value['base'];
        $size = $value['size'];
        if ($size === 0) {
            return $base;
        }

        $arrow = $size > 0 ? '↑' : '↓';
        $power = abs($size);

        return $base . $arrow . ($power > 1 ? (string) $power : '');
    }

    /**
     * Ответ записи. Ключи как у save, плюс kind.
     *
     * @param CharacterRecord $record После записи.
     * @param string $kind ok или resolved.
     *
     * @return array<string, mixed> Лист.
     */
    private function savedView(CharacterRecord $record, string $kind): array
    {
        return [
            'kind' => $kind,
            'id' => $record->getId(),
            'name' => $record->getName(),
            'spaceId' => $record->getSpaceId(),
            'revision' => $record->getRulesRevision(),
            'active' => $record->isActive(),
            'actualVersion' => $record->getActualVersion(),
            'choices' => $record->getChoices(),
            'sheet' => $record->getSheet(),
            'validation' => ['valid' => true, 'problems' => []],
        ];
    }

    /**
     * Строка только владельца.
     *
     * @param int $characterId Идентификатор.
     * @param int $actorUserId Актор.
     *
     * @return CharacterRecord Строка.
     *
     * @throws CharacterNotFoundException Если нет или владелец другой.
     */
    private function owned(int $characterId, int $actorUserId): CharacterRecord
    {
        $record = $this->characters->get($characterId);
        if ($record->getOwnerId() !== $actorUserId) {
            throw new CharacterNotFoundException();
        }

        return $record;
    }

    /**
     * expectedVersion обязателен.
     *
     * @param MigrateCharacterInput $input JSON.
     *
     * @return int Версия.
     *
     * @throws CharacterInvalidException Если ключа нет.
     */
    private function requiredVersion(MigrateCharacterInput $input): int
    {
        if ($input->expectedVersion === null) {
            throw new CharacterInvalidException('Character expected version is required');
        }

        return $input->expectedVersion;
    }

    /**
     * Цель — другая ревизия того же мира.
     *
     * @param int $revision Цель.
     * @param CharacterRecord $record Строка.
     *
     * @return void
     *
     * @throws CharacterInvalidException Если номер тот же.
     */
    private function assertTargetRevision(int $revision, CharacterRecord $record): void
    {
        if ($revision === $record->getRulesRevision()) {
            throw new CharacterInvalidException('Character revision cannot stay');
        }
    }

    /**
     * Строка choices.
     *
     * @param array<string, mixed> $choices Документ.
     * @param string $key Ключ.
     * @param string $fallback Замена.
     *
     * @return string Текст.
     */
    private function stringOf(array $choices, string $key, string $fallback): string
    {
        $value = $choices[$key] ?? null;

        return is_string($value) ? $value : $fallback;
    }

    /**
     * Список choices.
     *
     * @param array<string, mixed> $choices Документ.
     * @param string $key Ключ.
     *
     * @return array<mixed> Список.
     */
    private function listOf(array $choices, string $key): array
    {
        $value = $choices[$key] ?? [];

        return is_array($value) ? $value : [];
    }

    /**
     * active из choices или строки.
     *
     * @param array<string, mixed> $choices Документ.
     * @param bool $fallback Флаг строки.
     *
     * @return bool Флаг.
     */
    private function activeOf(array $choices, bool $fallback): bool
    {
        if (!array_key_exists('active', $choices)) {
            return $fallback;
        }

        return is_bool($choices['active']) ? $choices['active'] : $fallback;
    }
}
