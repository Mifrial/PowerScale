<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service\Save;

use Mifrial\Core\Kernel\Value\Optional\OptionalInt;
use Mifrial\Roleplay\Character\Dto\CharacterChoices;
use Mifrial\Roleplay\Character\Dto\CharacterProblem;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Dto\CharacterValidation;
use Mifrial\Roleplay\Character\Exception\CharacterInvalidException;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheets;
use Mifrial\Roleplay\Character\Service\Resource\CharacterResourceStorage;
use Mifrial\Roleplay\Character\Service\Runtime\Character;
use Mifrial\Roleplay\Character\Service\Sheet\CharacterAbilityGroupGate;
use Mifrial\Roleplay\Character\Service\Sheet\CharacterPathStudy;
use Mifrial\Roleplay\Character\Service\Sheet\CharacterRequirementGate;

/**
 * Прогон валидатора, шопа и снимка. Записи не делает.
 */
final class CharacterSaveAssembly
{
    private readonly CharacterChoiceAssembler $choiceAssembler;

    private readonly CharacterSheetDocument $sheetDocument;

    private readonly CharacterResourceStorage $resourceStorage;

    private readonly CharacterPathStudy $pathStudy;

    private readonly CharacterRequirementGate $requirementGate;

    private readonly CharacterAbilityGroupGate $groupGate;

    private readonly CharacterItemInstances $itemInstances;

    /**
     * Собирает части прогона.
     *
     * @param ICharacterRuleSlices $ruleSlices Срез.
     * @param ICharacterSheets $sheets Валидатор.
     * @param CharacterShopBalance $shopBalance Шоп.
     *
     * @return void
     */
    public function __construct(
        private readonly ICharacterRuleSlices $ruleSlices,
        private readonly ICharacterSheets $sheets,
        private readonly CharacterShopBalance $shopBalance,
    ) {
        $this->choiceAssembler = new CharacterChoiceAssembler();
        $this->sheetDocument = new CharacterSheetDocument();
        $this->resourceStorage = new CharacterResourceStorage();
        $this->pathStudy = new CharacterPathStudy();
        $this->requirementGate = new CharacterRequirementGate();
        $this->groupGate = new CharacterAbilityGroupGate();
        $this->itemInstances = new CharacterItemInstances();
    }

    /**
     * Валидатор, шоп и снимок.
     *
     * @param int $spaceId Мир.
     * @param int $revision Ревизия.
     * @param bool|null $active Флаг.
     * @param int|null $updateMoney Наличные update или null на create.
     * @param bool $shopCreate Считать шоп.
     * @param array<mixed>|null $expectedSheet Сверка.
     * @param array<string, mixed> $choices Документ choices.
     * @param array<string, mixed>|null $previousSheet Server-owned previous sheet.
     * @param array<string, mixed>|null $previousChoices Предыдущие выборы или null на create.
     *
     * @return array{problems: array<int, CharacterProblem>, choices: array<string, mixed>, sheet: array<string, mixed>, name: string, active: bool}
     * Снимок и отказы.
     */
    public function build(
        int $spaceId,
        int $revision,
        ?bool $active,
        ?int $updateMoney,
        bool $shopCreate,
        ?array $expectedSheet,
        array $choices,
        ?array $previousSheet = null,
        ?array $previousChoices = null,
    ): array {
        $slice = $this->ruleSlices->get($spaceId, $revision);
        $instances = $this->itemInstances->normalize($slice, $choices);
        $choices = $instances['choices'];
        $model = $this->assembleModel($choices, $active);
        $validation = $this->sheets->validate($slice, $model);
        $limits = $this->listOf($choices, 'limits');
        $money = $this->moneyOf($slice, $model, $limits, $updateMoney, $shopCreate);
        $sheet = $this->buildSheet($slice, $validation, $money['money'], $previousSheet);
        $choices['money'] = $money['money'];
        $sheet = Character::fromDocument($slice, $choices, $sheet, $this->sheets)->getSheet();
        $previous = $this->previousAbilities($previousChoices);
        $studied = $this->pathStudy->problems($slice, $model, $sheet, $previous);
        $required = $this->requirementGate->problems($model, $sheet, $previous, $slice);
        $groupProblems = $this->groupGate->problems($slice, $model);
        $name = $this->stringOf($choices, 'name');

        return $this->result(
            $validation,
            $limits,
            $money['problems'],
            $sheet,
            $expectedSheet,
            $choices,
            $name,
            [...$instances['problems'], ...$studied, ...$required, ...$groupProblems],
        );
    }

    /**
     * Отрицательные наличные из тела — problem. Сохранённый остаток не проверяется.
     *
     * @param array<int, CharacterProblem> $problems Уже собранные отказы.
     * @param OptionalInt $money Ключ наличных.
     *
     * @return array<int, CharacterProblem> Отказы.
     */
    public function withClientCash(array $problems, OptionalInt $money): array
    {
        if (!$money->isPresent() || $money->getValue() === null || $money->getValue() >= 0) {
            return $problems;
        }

        $problems[] = new CharacterProblem('CHARACTER_MONEY', 'Money must not be negative', 'input', 'money');

        return $problems;
    }

    /**
     * Выборы из документа choices.
     *
     * @param array<string, mixed> $choices Документ.
     * @param bool|null $active Флаг. null — ключа во входе не было.
     *
     * @return CharacterChoices Выборы.
     */
    private function assembleModel(array $choices, ?bool $active): CharacterChoices
    {
        return $this->choiceAssembler->assemble(
            $this->stringOf($choices, 'name'),
            $this->stringOf($choices, 'raceCode'),
            $this->listOf($choices, 'abilities'),
            $this->listOf($choices, 'inventory'),
            $this->listOf($choices, 'characteristicPurchases'),
            $this->listOf($choices, 'customRules'),
            $active,
            is_array($choices['height'] ?? null) ? $choices['height'] : null,
        );
    }

    /**
     * Строка документа choices.
     *
     * @param array<string, mixed> $document Документ.
     * @param string $key Ключ.
     *
     * @return string Значение или пустая строка.
     */
    private function stringOf(array $document, string $key): string
    {
        $value = $document[$key] ?? null;

        return is_string($value) ? $value : '';
    }

    /**
     * Список документа choices.
     *
     * @param array<string, mixed> $document Документ.
     * @param string $key Ключ.
     *
     * @return array<mixed> Список или пустой массив.
     */
    private function listOf(array $document, string $key): array
    {
        $value = $document[$key] ?? null;

        return is_array($value) ? $value : [];
    }

    /**
     * Пакет сборки.
     *
     * @param CharacterValidation $validation Валидатор.
     * @param array<mixed> $limits Лимиты.
     * @param array<int, CharacterProblem> $shopProblems Шоп.
     * @param array<string, mixed> $sheet Снимок.
     * @param array<mixed>|null $expectedSheet Сверка.
     * @param array<string, mixed> $choices Документ.
     * @param string $name Имя.
     * @param array<int, CharacterProblem> $extraProblems Проверки после compute.
     *
     * @return array{problems: array<int, CharacterProblem>, choices: array<string, mixed>, sheet: array<string, mixed>, name: string, active: bool}
     * Снимок и отказы.
     */
    private function result(
        CharacterValidation $validation,
        array $limits,
        array $shopProblems,
        array $sheet,
        ?array $expectedSheet,
        array $choices,
        string $name,
        array $extraProblems = [],
    ): array {
        $problems = array_merge(
            $validation->getProblems(),
            $this->limitProblems($limits),
            $shopProblems,
            $this->sheetDocument->findMismatch($sheet, $expectedSheet),
            $extraProblems,
        );

        return [
            'problems' => $problems,
            'choices' => $choices,
            'sheet' => $sheet,
            'name' => trim($name),
            'active' => $validation->isActive(),
        ];
    }

    /**
     * Create считает шоп. Update берёт присланный или сохранённый остаток.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param CharacterChoices $model Выборы.
     * @param array<mixed> $limits Лимиты.
     * @param int|null $updateMoney Остаток update.
     * @param bool $shopCreate Считать шоп.
     *
     * @return array{money: int, problems: array<int, CharacterProblem>} Деньги.
     */
    private function moneyOf(
        CharacterRuleSlice $slice,
        CharacterChoices $model,
        array $limits,
        ?int $updateMoney,
        bool $shopCreate,
    ): array {
        if (!$shopCreate) {
            return ['money' => $updateMoney ?? 0, 'problems' => []];
        }

        return $this->shopBalance->getBalance(
            $slice,
            $model->getAbilities(),
            $model->getInventory(),
            $this->budget($limits),
        );
    }

    /**
     * Потолок шопа. Нет ключа и null — потолка нет.
     *
     * @param array<mixed> $limits Лимиты.
     *
     * @return int|null Бюджет.
     */
    private function budget(array $limits): ?int
    {
        $money = $limits['money'] ?? null;

        return is_int($money) ? $money : null;
    }

    /**
     * Отрицательный потолок — problem input.
     *
     * @param array<mixed> $limits Лимиты.
     *
     * @return array<int, CharacterProblem> Отказы.
     */
    private function limitProblems(array $limits): array
    {
        $problems = [];
        foreach (['os', 'or', 'money'] as $key) {
            if (array_key_exists($key, $limits) && !$this->nonNegative($limits[$key])) {
                $problems[] = new CharacterProblem(
                    'CHARACTER_LIMIT',
                    'Limit must be a non-negative integer or null',
                    'input',
                    'limits.' . $key,
                );
            }
        }

        return $problems;
    }

    /**
     * null или целое ≥ 0.
     *
     * @param mixed $value Значение.
     *
     * @return bool true, если потолок допустим.
     */
    private function nonNegative(mixed $value): bool
    {
        return $value === null || (is_int($value) && $value >= 0);
    }

    /**
     * Собирает sheet с server-owned resources.
     *
     * Ресурсы здесь не пересчитываются: лимит и кламп current считает
     * `Character::fromDocument` по полному контексту характеристик. Иначе
     * промежуточный контекст (только закупленные характеристики) обрезает
     * current до заниженного лимита раньше канонического прохода.
     *
     * @param CharacterRuleSlice $slice Live-срез.
     * @param CharacterValidation $validation Validation result.
     * @param int $money Current money.
     * @param array<string, mixed>|null $previousSheet Previous sheet.
     *
     * @return array<string, mixed> Sheet document.
     *
     * @throws \Mifrial\Roleplay\Character\Exception\CharacterInvalidException При битых resources.
     */
    private function buildSheet(
        CharacterRuleSlice $slice,
        CharacterValidation $validation,
        int $money,
        ?array $previousSheet,
    ): array {
        $previousRows = $this->previousRows($previousSheet, $slice);
        $items = is_array($previousSheet['items'] ?? null) ? $previousSheet['items'] : null;

        return $this->sheetDocument->build(
            $validation,
            $money,
            $previousRows === [] ? null : $this->resourceStorage->serializeRows($previousRows),
            $items,
            $this->previousStates($previousSheet),
        );
    }

    /**
     * Stored-строки состояний предыдущего листа без runtime.
     *
     * @param array<string, mixed>|null $previousSheet Previous sheet.
     *
     * @return array<int, array<string, mixed>>|null Строки или null.
     */
    private function previousStates(?array $previousSheet): ?array
    {
        if ($previousSheet === null || !array_key_exists('states', $previousSheet)) {
            return null;
        }

        $states = $previousSheet['states'];
        if (!is_array($states) || !array_is_list($states)) {
            throw new CharacterInvalidException('Character states shape is invalid');
        }

        $kept = [];
        foreach ($states as $row) {
            if (is_array($row) && ($row['runtime'] ?? false) !== true) {
                $kept[] = $row;
            }
        }

        return $kept;
    }

    /**
     * Купленные экземпляры из предыдущего документа choices.
     *
     * @param array<string, mixed>|null $choices Документ или null.
     *
     * @return array<int, array{code: string, level: int, domainCode: string}> Экземпляры.
     */
    private function previousAbilities(?array $choices): array
    {
        $rows = $choices['abilities'] ?? null;
        if (!is_array($rows)) {
            return [];
        }

        $result = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !is_string($row['ruleCode'] ?? null) || !is_int($row['level'] ?? null)) {
                continue;
            }

            $result[] = [
                'code' => $row['ruleCode'],
                'level' => $row['level'],
                'domainCode' => is_string($row['domainCode'] ?? null) ? $row['domainCode'] : '',
            ];
        }

        return $result;
    }

    /**
     * Разбирает server-owned previous resource rows.
     *
     * @param array<string, mixed>|null $previousSheet Previous sheet.
     * @param CharacterRuleSlice $slice Live rules.
     *
     * @return array<int, \Mifrial\Roleplay\Character\Dto\ResourceRow> Typed rows.
     *
     * @throws \Mifrial\Roleplay\Character\Exception\CharacterInvalidException If the stored shape is invalid.
     */
    private function previousRows(?array $previousSheet, CharacterRuleSlice $slice): array
    {
        if ($previousSheet === null || !array_key_exists('resources', $previousSheet)) {
            return [];
        }

        $resources = $previousSheet['resources'];
        if (!is_array($resources)) {
            throw new CharacterInvalidException('Character resources are invalid');
        }

        return $this->resourceStorage->parseRows($resources, $slice);
    }
}
