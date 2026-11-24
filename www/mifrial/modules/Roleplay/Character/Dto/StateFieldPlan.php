<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Dto;

use Mifrial\Roleplay\Rule\Dto\Spec\StateSpec;

/**
 * Зафиксированный план `state_modify` на один тиковый проход.
 *
 * Формулы модификаторов вычислены один раз; рабочая копия применяет готовые
 * числовые цепочки после каждого изменения строк, не пересчитывая их.
 */
final class StateFieldPlan
{
    /**
     * Создаёт план.
     *
     * @param array<string, StateSpec> $specs Карточки всех кодов, включая цели без строк.
     * @param array<string, array<string, array{default: array<int, array{operation: string, value: int, decay?: array<string, mixed>}>, rows: array<string, array<int, array{operation: string, value: int, decay?: array<string, mixed>}>>}>> $operations Цепочки по коду и полю.
     * @param array<string, array<int, array{operation: string, value: int, decay?: array<string, mixed>}>> $damageChains Цепочки damage для state_add.
     *
     * @return void
     */
    public function __construct(
        private readonly array $specs,
        private readonly array $operations,
        private readonly array $damageChains,
    ) {
    }

    /**
     * Карточки кодов.
     *
     * @return array<string, StateSpec> Значение.
     */
    public function getSpecs(): array
    {
        return $this->specs;
    }

    /**
     * Цепочка для строки или цепочка по умолчанию.
     *
     * @param string $code Код.
     * @param string $field Поле.
     * @param string $rowKey Идентичность строки.
     *
     * @return array<int, array{operation: string, value: int, decay?: array<string, mixed>}> Операции.
     */
    public function operationsFor(string $code, string $field, string $rowKey): array
    {
        $plan = $this->operations[$field][$code] ?? null;
        if ($plan === null) {
            return [];
        }

        return $plan['rows'][$rowKey] ?? $plan['default'];
    }

    /**
     * Цепочка damage для цели `state_add`.
     *
     * @param string $code Код цели.
     *
     * @return array<int, array{operation: string, value: int, decay?: array<string, mixed>}> Операции.
     */
    public function damageChain(string $code): array
    {
        return $this->damageChains[$code] ?? [];
    }
}
