<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service\Save;

use Mifrial\Roleplay\Character\Dto\CharacterProblem;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterBodyPlan;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterDonorGrants;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterRaceAbilityCodes;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\AbilityWithBase;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\ItemGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\ItemRecordedSpellGrant;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Параметры экземпляров предметов, полученных грантом способности.
 *
 * Значение берётся из живого параметра донора, а не из присланной строки:
 * клиент не может выдать ядру чужую мощь.
 */
final class CharacterItemInstances
{
    private readonly CharacterDonorGrants $grants;

    private readonly CharacterRaceAbilityCodes $raceAbilityCodes;

    private readonly CharacterBodyPlan $bodyPlan;

    /**
     * Создаёт пересчёт экземпляров.
     *
     * @return void
     */
    public function __construct()
    {
        $this->grants = new CharacterDonorGrants();
        $this->raceAbilityCodes = new CharacterRaceAbilityCodes();
        $this->bodyPlan = new CharacterBodyPlan();
    }

    /**
     * Пересчитывает parameters у строк, у которых есть ссылка на донора.
     *
     * @param CharacterRuleSlice $slice Срез ревизии.
     * @param array<string, mixed> $choices Документ choices.
     *
     * @return array{choices: array<string, mixed>, problems: array<int, CharacterProblem>} Документ и отказы.
     */
    public function normalize(CharacterRuleSlice $slice, array $choices): array
    {
        $choices = $this->preview($slice, $choices, false)['choices'];
        $abilities = $this->abilities($slice, $choices);
        $automatic = $this->raceAbilityCodes->getAutomaticParameters($slice, $this->raceCode($choices));
        $inventory = is_array($choices['inventory'] ?? null) ? $choices['inventory'] : [];
        $problems = [];

        foreach ($inventory as $index => $item) {
            if (!is_array($item)) {
                continue;
            }

            $donorCode = $this->donorCode($item);
            if ($donorCode === '') {
                $inventory[$index] = $item;
                continue;
            }

            if (CharacterBodyPlan::isBodyDonor($donorCode)) {
                $inventory[$index] = $this->withoutParameters($item);
                continue;
            }

            $item = $this->withoutParameters($item);

            $ability = $abilities[$donorCode] ?? null;
            if ($ability === null) {
                $problems[] = new CharacterProblem(
                    'CHARACTER_ITEM_DONOR',
                    'Item donor ability is missing',
                    'reference',
                    'inventory.' . $index . '.grantedBy',
                );
                $inventory[$index] = $item;
                continue;
            }

            $itemCode = $this->itemCode($item);
            $level = $this->level($ability);
            $grant = $this->grantFor($slice, $donorCode, $itemCode, $level);
            if (!$grant instanceof ItemGrant) {
                $problems[] = new CharacterProblem(
                    'CHARACTER_ITEM_POWER',
                    'Item grant does not bind instance parameters',
                    'reference',
                    'inventory.' . $index . '.parameters',
                );
                $inventory[$index] = $item;
                continue;
            }

            $item['quantity'] = $grant->getQuantity();
            $binding = $grant->getParameters();
            $payloadBinding = $grant->getPayload();
            if ($binding === [] && $payloadBinding === []) {
                $inventory[$index] = $item;
                continue;
            }

            $parameters = [];
            foreach ($binding as $instanceCode => $abilityCode) {
                $value = $this->abilityParameter($slice, $donorCode, $ability, $abilityCode, $automatic);
                if (!$value instanceof DimensionalNumber) {
                    $problems[] = new CharacterProblem(
                        'CHARACTER_ITEM_POWER',
                        'Item instance parameter is missing',
                        'reference',
                        'inventory.' . $index . '.parameters.' . $instanceCode,
                    );
                    continue;
                }

                $parameters[$instanceCode] = ['base' => $value->getBase(), 'size' => $value->getSize()];
            }

            if ($parameters !== []) {
                $item['parameters'] = $parameters;
            }

            $payload = is_array($item['payload'] ?? null) ? $item['payload'] : [];
            foreach ($payloadBinding as $instanceCode => $abilityCode) {
                $value = $this->abilityParameter($slice, $donorCode, $ability, $abilityCode, $automatic);
                if (!$value instanceof DimensionalNumber || $value->getSize() !== 0) {
                    $problems[] = new CharacterProblem(
                        'CHARACTER_ITEM_POWER',
                        'Item instance payload is missing',
                        'reference',
                        'inventory.' . $index . '.payload.' . $instanceCode,
                    );
                    continue;
                }

                $payload[$instanceCode] = $value->getBase();
            }

            if ($payload !== []) {
                $item['payload'] = $payload;
            }

            $inventory[$index] = $item;
        }

        $choices['inventory'] = $inventory;

        return ['choices' => $choices, 'problems' => $problems];
    }

    /**
     * Предпросмотр выдачи предметов из активных грантов. Ничего не пишет.
     *
     * Грант предмета (с параметрами или без) даёт строку инвентаря: существующая
     * строка той же пары «донор + предмет» обновляется, свободная строка того же
     * кода подхватывается, иначе создаётся новая. Строки без донора не трогаются.
     *
     * @param CharacterRuleSlice $slice Целевая ревизия.
     * @param array<string, mixed> $choices Документ choices.
     * @param bool $prune Удалять строки с неактивным донором.
     *
     * @return array{choices: array<string, mixed>, changed: bool} Документ и признак правки.
     */
    public function preview(CharacterRuleSlice $slice, array $choices, bool $prune = true): array
    {
        $abilities = $this->abilities($slice, $choices);
        $automatic = $this->raceAbilityCodes->getAutomaticParameters($slice, $this->raceCode($choices));
        $abilityBindings = $this->bindings($slice, $abilities, $automatic);
        $plan = $this->bodyPlan->resolve($slice, $this->raceCode($choices));
        $bodyBindings = $this->bodyBindings($plan, $abilityBindings);
        // На старой ревизии шаблона ещё нет: старые доноры остаются обычными грантами.
        $managesLegacy = $plan['code'] !== null && $slice->findLive($plan['code']) !== null;
        $bindings = [...$abilityBindings, ...$bodyBindings];
        $records = $this->recordedBindings($slice, $abilities);
        $hasInventory = array_key_exists('inventory', $choices);
        $inventory = array_values(is_array($choices['inventory'] ?? null) ? $choices['inventory'] : []);
        $nextId = 0;
        foreach ($inventory as $item) {
            if (is_array($item) && is_int($item['id'] ?? null)) {
                $nextId = max($nextId, $item['id']);
            }
        }

        $changed = false;
        $kept = [];
        foreach ($inventory as $item) {
            if (!is_array($item)) {
                $kept[] = $item;
                continue;
            }

            $donorCode = $this->donorCode($item);
            if ($donorCode === '') {
                $kept[] = $item;
                continue;
            }

            $itemCode = $this->itemCode($item);
            if (CharacterBodyPlan::isBodyDonor($donorCode)) {
                $isPlanDonor = str_starts_with($donorCode, CharacterBodyPlan::DONOR_PREFIX);
                if ($isPlanDonor || $managesLegacy) {
                    $binding = $this->findBindingByItem($bodyBindings, $itemCode);
                    if ($binding === null) {
                        // Части тела управляются шаблоном: устаревшая строка не ждёт сохранения.
                        $changed = true;
                        continue;
                    }

                    $kept[] = $this->applyBinding($item, $binding, $changed);
                    continue;
                }
            }

            $binding = $this->findBinding($bindings, $donorCode, $itemCode);
            if ($binding === null) {
                if ($prune) {
                    $changed = true;
                    continue;
                }

                $kept[] = $item;
                continue;
            }

            $kept[] = $this->applyBinding($item, $binding, $changed);
        }

        foreach ($bindings as $binding) {
            if ($this->hasBindingRow($kept, $binding['donorCode'], $binding['itemCode'])) {
                continue;
            }

            $adopted = false;
            foreach ($kept as $index => $item) {
                if (
                    !is_array($item)
                    || $this->itemCode($item) !== $binding['itemCode']
                    || $this->donorCode($item) !== ''
                ) {
                    continue;
                }

                $kept[$index] = $this->applyBinding($item, $binding, $changed);
                $adopted = true;
                $changed = true;
                break;
            }

            if ($adopted) {
                continue;
            }

            ++$nextId;
            $row = [
                'id' => $nextId,
                'ruleCode' => $binding['itemCode'],
                'quantity' => $binding['quantity'],
                'equipped' => true,
            ];
            if ($binding['parameters'] !== []) {
                $row['parameters'] = $binding['parameters'];
            }

            $row['grantedBy'] = ['ruleCode' => $binding['donorCode']];
            if ($binding['payload'] !== []) {
                $row['payload'] = $binding['payload'];
            }

            $kept[] = $row;
            $changed = true;
        }

        $kept = $this->withRecordedSpells($kept, $records, $changed);

        if ($hasInventory || $kept !== []) {
            $choices['inventory'] = $kept;
        }

        return ['choices' => $choices, 'changed' => $changed];
    }

    /**
     * Применяет привязку к строке: количество, донор, параметры и payload.
     *
     * @param array<string, mixed> $item Строка.
     * @param array{
     *     donorCode: string,
     *     itemCode: string,
     *     quantity: int,
     *     parameters: array<string, array{base: int, size: int}>,
     *     payload: array<string, int>
     * } $binding Привязка.
     * @param bool $changed Признак правки.
     *
     * @return array<string, mixed> Строка.
     */
    private function applyBinding(array $item, array $binding, bool &$changed): array
    {
        if (($item['quantity'] ?? null) !== $binding['quantity']) {
            $changed = true;
        }

        $item['quantity'] = $binding['quantity'];
        if ($this->donorCode($item) !== $binding['donorCode']) {
            $item['grantedBy'] = ['ruleCode' => $binding['donorCode']];
            $changed = true;
        }

        if ($binding['parameters'] === []) {
            if (array_key_exists('parameters', $item)) {
                $changed = true;
                unset($item['parameters']);
            }
        } else {
            if (($item['parameters'] ?? []) !== $binding['parameters']) {
                $changed = true;
            }

            $item['parameters'] = $binding['parameters'];
        }

        if ($binding['payload'] !== []) {
            $payload = is_array($item['payload'] ?? null) ? $item['payload'] : [];
            if (array_intersect_key($payload, $binding['payload']) !== $binding['payload']) {
                $changed = true;
            }

            $item['payload'] = [...$payload, ...$binding['payload']];
        }

        return $item;
    }

    /**
     * Привязка шаблона тела по коду предмета. Донор не важен: шаблон мог смениться.
     *
     * @param array<int, array{
     *     donorCode: string,
     *     itemCode: string,
     *     quantity: int,
     *     parameters: array<string, array{base: int, size: int}>,
     *     payload: array<string, int>
     * }> $bindings Привязки шаблона.
     * @param string $itemCode Код предмета.
     *
     * @return array{
     *     donorCode: string,
     *     itemCode: string,
     *     quantity: int,
     *     parameters: array<string, array{base: int, size: int}>,
     *     payload: array<string, int>
     * }|null Привязка или null.
     */
    private function findBindingByItem(array $bindings, string $itemCode): ?array
    {
        foreach ($bindings as $binding) {
            if ($binding['itemCode'] === $itemCode) {
                return $binding;
            }
        }

        return null;
    }

    /**
     * Привязки шаблона тела: донор, предмет и количество.
     *
     * Предмет, который уже выдаёт способность, шаблон не дублирует: явный грант важнее.
     *
     * @param array{code: string|null, donor: string|null, items: array<int, array{itemCode: string, quantity: int}>} $plan
     *        Эффективный шаблон.
     * @param array<int, array{
     *     donorCode: string,
     *     itemCode: string,
     *     quantity: int,
     *     parameters: array<string, array{base: int, size: int}>,
     *     payload: array<string, int>
     * }> $abilityBindings Привязки способностей.
     *
     * @return array<int, array{
     *     donorCode: string,
     *     itemCode: string,
     *     quantity: int,
     *     parameters: array<string, array{base: int, size: int}>,
     *     payload: array<string, int>
     * }> Привязки шаблона.
     */
    private function bodyBindings(array $plan, array $abilityBindings): array
    {
        $donor = $plan['donor'];
        if ($donor === null) {
            return [];
        }

        $taken = [];
        foreach ($abilityBindings as $binding) {
            $taken[$binding['itemCode']] = true;
        }

        $rows = [];
        foreach ($plan['items'] as $item) {
            if (isset($taken[$item['itemCode']])) {
                continue;
            }

            $taken[$item['itemCode']] = true;
            $rows[] = [
                'donorCode' => $donor,
                'itemCode' => $item['itemCode'],
                'quantity' => $item['quantity'],
                'parameters' => [],
                'payload' => [],
            ];
        }

        return $rows;
    }

    /**
     * Есть ли в списке строка этой пары «донор + предмет».
     *
     * @param array<int, mixed> $inventory Строки.
     * @param string $donorCode Код донора.
     * @param string $itemCode Код предмета.
     *
     * @return bool true, если есть.
     */
    private function hasBindingRow(array $inventory, string $donorCode, string $itemCode): bool
    {
        foreach ($inventory as $item) {
            if (
                is_array($item)
                && $this->donorCode($item) === $donorCode
                && $this->itemCode($item) === $itemCode
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Привязка по паре «донор + предмет».
     *
     * @param array<int, array{
     *     donorCode: string,
     *     itemCode: string,
     *     quantity: int,
     *     parameters: array<string, array{base: int, size: int}>,
     *     payload: array<string, int>
     * }> $bindings Привязки.
     * @param string $donorCode Код донора.
     * @param string $itemCode Код предмета.
     *
     * @return array{
     *     donorCode: string,
     *     itemCode: string,
     *     quantity: int,
     *     parameters: array<string, array{base: int, size: int}>,
     *     payload: array<string, int>
     * }|null Привязка или null.
     */
    private function findBinding(array $bindings, string $donorCode, string $itemCode): ?array
    {
        foreach ($bindings as $binding) {
            if ($binding['donorCode'] === $donorCode && $binding['itemCode'] === $itemCode) {
                return $binding;
            }
        }

        return null;
    }

    /**
     * Привязки активных грантов: донор, предмет, количество и значения параметров.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param array<string, array<string, mixed>> $abilities Способности по коду.
     * @param array<string, array<string, array{base: int, size: int}>> $automatic Automatic-значения расы.
     *
     * @return array<int, array{
     *     donorCode: string,
     *     itemCode: string,
     *     quantity: int,
     *     parameters: array<string, array{base: int, size: int}>,
     *     payload: array<string, int>
     * }> Привязки.
     */
    private function bindings(CharacterRuleSlice $slice, array $abilities, array $automatic): array
    {
        $result = [];
        foreach ($abilities as $donorCode => $ability) {
            $rule = $slice->findLive($donorCode);
            if ($rule === null || $rule->isSpecBroken()) {
                continue;
            }

            foreach ($this->grants->getForLevel($rule, $donorCode, $this->level($ability)) as $grant) {
                $body = $grant->getGrant();
                if (!$body instanceof ItemGrant) {
                    continue;
                }

                if ($slice->findLive($body->getItemCode()) === null) {
                    continue;
                }

                $parameters = [];
                foreach ($body->getParameters() as $instanceCode => $abilityCode) {
                    $value = $this->abilityParameter($slice, $donorCode, $ability, $abilityCode, $automatic);
                    if (!$value instanceof DimensionalNumber) {
                        continue;
                    }

                    $parameters[$instanceCode] = ['base' => $value->getBase(), 'size' => $value->getSize()];
                }

                $payload = [];
                foreach ($body->getPayload() as $instanceCode => $abilityCode) {
                    $value = $this->abilityParameter($slice, $donorCode, $ability, $abilityCode, $automatic);
                    if ($value instanceof DimensionalNumber && $value->getSize() === 0) {
                        $payload[$instanceCode] = $value->getBase();
                    }
                }

                $result[] = [
                    'donorCode' => $donorCode,
                    'itemCode' => $body->getItemCode(),
                    'quantity' => $body->getQuantity(),
                    'parameters' => $parameters,
                    'payload' => $payload,
                ];
            }
        }

        return $result;
    }

    /**
     * Записи заклинаний, которые дают активные гранты `item_recorded_spell`.
     *
     * @param CharacterRuleSlice $slice Срез ревизии.
     * @param array<string, array<string, mixed>> $abilities Доноры.
     *
     * @return array<int, array{donorCode: string, itemCode: string, spellCode: string}> Записи.
     */
    private function recordedBindings(CharacterRuleSlice $slice, array $abilities): array
    {
        $result = [];
        foreach ($abilities as $donorCode => $ability) {
            $rule = $slice->findLive($donorCode);
            if ($rule === null || $rule->isSpecBroken()) {
                continue;
            }

            foreach ($this->grants->getForLevel($rule, $donorCode, $this->level($ability)) as $row) {
                $grant = $row->getGrant();
                if (!$grant instanceof ItemRecordedSpellGrant) {
                    continue;
                }

                if ($slice->findLive($grant->getSpellCode()) === null) {
                    continue;
                }

                $result[] = [
                    'donorCode' => $donorCode,
                    'itemCode' => $grant->getItemCode(),
                    'spellCode' => $grant->getSpellCode(),
                ];
            }
        }

        return $result;
    }

    /**
     * Добавляет и снимает записи заклинаний, выданные грантами.
     *
     * @param array<int, mixed> $inventory Строки.
     * @param array<int, array{donorCode: string, itemCode: string, spellCode: string}> $records Записи.
     * @param bool $changed Признак правки.
     *
     * @return array<int, mixed> Строки.
     */
    private function withRecordedSpells(array $inventory, array $records, bool &$changed): array
    {
        $byItem = [];
        foreach ($records as $record) {
            $byItem[$record['itemCode']][] = $record;
        }

        foreach ($inventory as $index => $item) {
            if (!is_array($item)) {
                continue;
            }

            $itemCode = $this->itemCode($item);
            $payload = is_array($item['payload'] ?? null) ? $item['payload'] : [];
            $entries = is_array($payload['recorded_spells'] ?? null) ? $payload['recorded_spells'] : [];
            $active = [];
            foreach ($byItem[$itemCode] ?? [] as $record) {
                $active[$record['donorCode'] . '|' . $record['spellCode']] = true;
            }

            $kept = [];
            $seen = [];
            foreach ($entries as $entry) {
                if (!is_array($entry) || !is_string($entry['ruleCode'] ?? null)) {
                    continue;
                }

                $spellCode = $entry['ruleCode'];
                $donor = is_array($entry['grantedBy'] ?? null) ? ($entry['grantedBy']['ruleCode'] ?? null) : null;
                if (
                    is_string($donor)
                    && !isset($active[$donor . '|' . $spellCode])
                ) {
                    $changed = true;
                    continue;
                }

                if (isset($seen[$spellCode])) {
                    $changed = true;
                    continue;
                }

                $seen[$spellCode] = true;
                $kept[] = $entry;
            }

            foreach ($byItem[$itemCode] ?? [] as $record) {
                if (isset($seen[$record['spellCode']])) {
                    continue;
                }

                $seen[$record['spellCode']] = true;
                $kept[] = [
                    'ruleCode' => $record['spellCode'],
                    'grantedBy' => ['ruleCode' => $record['donorCode']],
                ];
                $changed = true;
            }

            if ($kept === []) {
                if (array_key_exists('recorded_spells', $payload)) {
                    unset($payload['recorded_spells']);
                    $changed = true;
                }
            } else {
                if (($payload['recorded_spells'] ?? null) !== $kept) {
                    $payload['recorded_spells'] = $kept;
                    $changed = true;
                }
            }

            if ($payload === []) {
                if (array_key_exists('payload', $item)) {
                    unset($item['payload']);
                    $changed = true;
                }
            } else {
                $item['payload'] = $payload;
            }

            $inventory[$index] = $item;
        }

        return $inventory;
    }

    /**
     * Доноры предметов по коду: выбранные способности (первый экземпляр уровня ≥ 1)
     * и автоматические ссылки расы — «Даёт способности».
     *
     * @param CharacterRuleSlice $slice Срез ревизии.
     * @param array<string, mixed> $choices Документ choices.
     *
     * @return array<string, array<string, mixed>> Код → способность.
     */
    private function abilities(CharacterRuleSlice $slice, array $choices): array
    {
        $rows = [];
        foreach (is_array($choices['abilities'] ?? null) ? $choices['abilities'] : [] as $ability) {
            if (!is_array($ability) || !is_string($ability['ruleCode'] ?? null)) {
                continue;
            }

            if ($this->level($ability) < 1 || isset($rows[$ability['ruleCode']])) {
                continue;
            }

            $rows[$ability['ruleCode']] = $ability;
        }

        $automatic = $this->raceAbilityCodes->getAutomaticParameters($slice, $this->raceCode($choices));
        foreach ($automatic as $code => $parameters) {
            if (isset($rows[$code])) {
                continue;
            }

            $rows[$code] = ['ruleCode' => $code, 'level' => 1, 'parameters' => $parameters];
        }

        return $rows;
    }

    /**
     * Код расы выборов.
     *
     * @param array<string, mixed> $choices Документ choices.
     *
     * @return string|null Код или null.
     */
    private function raceCode(array $choices): ?string
    {
        $code = $choices['raceCode'] ?? null;

        return is_string($code) && $code !== '' ? $code : null;
    }

    /**
     * Уровень способности.
     *
     * @param array<string, mixed> $ability Способность.
     *
     * @return int Уровень.
     */
    private function level(array $ability): int
    {
        $level = $ability['level'] ?? null;

        return is_int($level) ? $level : 0;
    }

    /**
     * Код предмета строки.
     *
     * @param array<string, mixed> $item Строка.
     *
     * @return string Код или пустая строка.
     */
    private function itemCode(array $item): string
    {
        $code = $item['ruleCode'] ?? null;

        return is_string($code) ? $code : '';
    }

    /**
     * Код способности-донора строки.
     *
     * @param array<string, mixed> $item Строка.
     *
     * @return string Код или пустая строка.
     */
    private function donorCode(array $item): string
    {
        $grant = is_array($item['grantedBy'] ?? null) ? $item['grantedBy'] : [];
        $code = $grant['ruleCode'] ?? null;

        return is_string($code) ? $code : '';
    }

    /**
     * Строка без клиентских параметров: сервер пишет их заново.
     *
     * @param array<string, mixed> $item Строка.
     *
     * @return array<string, mixed> Строка.
     */
    private function withoutParameters(array $item): array
    {
        unset($item['parameters']);

        return $item;
    }

    /**
     * Грант предмета этой пары «донор + предмет».
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param string $donorCode Код донора.
     * @param string $itemCode Код предмета.
     * @param int $level Уровень способности.
     *
     * @return ItemGrant|null Грант или null.
     */
    private function grantFor(CharacterRuleSlice $slice, string $donorCode, string $itemCode, int $level): ?ItemGrant
    {
        $rule = $slice->findLive($donorCode);
        if ($rule === null || $rule->isSpecBroken()) {
            return null;
        }

        foreach ($this->grants->getForLevel($rule, $donorCode, $level) as $grant) {
            $body = $grant->getGrant();
            if ($body instanceof ItemGrant && $body->getItemCode() === $itemCode) {
                return $body;
            }
        }

        return null;
    }

    /**
     * Живое значение параметра способности: выбор, затем default spec.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param string $donorCode Код донора.
     * @param array<string, mixed> $ability Способность из документа.
     * @param string $code Код параметра.
     * @param array<string, array<string, array{base: int, size: int}>> $automatic Automatic-значения расы.
     *
     * @return DimensionalNumber|null Значение или null.
     */
    private function abilityParameter(
        CharacterRuleSlice $slice,
        string $donorCode,
        array $ability,
        string $code,
        array $automatic = [],
    ): ?DimensionalNumber {
        $chosen = is_array($ability['parameters'] ?? null) ? $ability['parameters'] : [];
        $value = $this->number($chosen[$code] ?? null);
        if ($value instanceof DimensionalNumber) {
            return $value;
        }

        $fromRace = $this->number($automatic[$donorCode][$code] ?? null);
        if ($fromRace instanceof DimensionalNumber) {
            return $fromRace;
        }

        return $this->defaultOf($slice, $donorCode, $code);
    }

    /**
     * Значение параметра по умолчанию из спеки донора.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param string $donorCode Код донора.
     * @param string $code Код параметра.
     *
     * @return DimensionalNumber|null Значение или null.
     */
    private function defaultOf(CharacterRuleSlice $slice, string $donorCode, string $code): ?DimensionalNumber
    {
        $rule = $slice->findLive($donorCode);
        $spec = $rule?->getSpec();
        if ($rule === null || $rule->isSpecBroken() || !$spec instanceof AbilityWithBase) {
            return null;
        }

        foreach ($spec->getBase()->getParameters() as $parameter) {
            if ($parameter->getCode() === $code) {
                $default = $parameter->getDefault();

                return $default instanceof DimensionalNumber
                    ? $default
                    : new DimensionalNumber($default, 0);
            }
        }

        return null;
    }

    /**
     * Размерное значение из документа.
     *
     * @param mixed $value Число или объект.
     *
     * @return DimensionalNumber|null Значение или null.
     */
    private function number(mixed $value): ?DimensionalNumber
    {
        if (is_int($value)) {
            return new DimensionalNumber($value, 0);
        }

        if (!is_array($value) && !$value instanceof DimensionalNumber) {
            return null;
        }

        $base = is_array($value) ? ($value['base'] ?? null) : $value->getBase();
        $size = is_array($value) ? ($value['size'] ?? null) : $value->getSize();
        if (!is_int($base) || !is_int($size) || abs($size) > 20) {
            return null;
        }

        return new DimensionalNumber($base, $size);
    }
}
