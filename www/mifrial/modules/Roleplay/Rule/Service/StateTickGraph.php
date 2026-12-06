<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Service;

use Mifrial\Roleplay\Rule\Dto\Spec\State\StateAddTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateCheckTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateRaiseTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateRemoveTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateTickEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateValueStepTick;
use Mifrial\Roleplay\Rule\Dto\Spec\StateSpec;
use Mifrial\Roleplay\Rule\Exception\RuleInvalidException;

/**
 * Общий граф тиков состояний: один топологический порядок для публикации и рантайма.
 *
 * Рёбра дают только целевые коды тиков: `state_add`, `state_raise`,
 * `state_check`, `state_remove`. Внутри состояния порядок тиков — порядок
 * массива; строки сортирует рантайм. Тики по кодам выбора входят в тот же
 * граф. Независимые компоненты — по коду состояния.
 */
final class StateTickGraph
{
    /**
     * Топологический порядок состояний.
     *
     * Коды без тиков, на которые ссылаются другие, входят в порядок как узлы
     * без работы: так вызывающий видит весь набор, а не только источники.
     *
     * @param array<string, StateSpec> $specs Состояния по коду.
     *
     * @return list<string> Коды в порядке выполнения.
     *
     * @throws RuleInvalidException Если граф содержит цикл.
     */
    public function order(array $specs): array
    {
        $edges = $this->edges($specs);
        $nodes = array_keys($edges);
        sort($nodes, SORT_STRING);

        $indegree = array_fill_keys($nodes, 0);
        foreach ($edges as $targets) {
            foreach ($targets as $target) {
                $indegree[$target] = ($indegree[$target] ?? 0) + 1;
            }
        }

        $ready = [];
        foreach ($indegree as $code => $degree) {
            if ($degree === 0) {
                $ready[] = (string) $code;
            }
        }

        sort($ready, SORT_STRING);
        $order = [];
        while ($ready !== []) {
            $code = array_shift($ready);
            $order[] = $code;
            foreach ($edges[$code] ?? [] as $target) {
                $indegree[$target]--;
                if ($indegree[$target] === 0) {
                    $ready[] = $target;
                    sort($ready, SORT_STRING);
                }
            }
        }

        if (count($order) !== count($indegree)) {
            throw new RuleInvalidException('State tick graph contains a cycle');
        }

        return $order;
    }

    /**
     * Рёбра графа: источник → цели тиков.
     *
     * @param array<string, StateSpec> $specs Состояния по коду.
     *
     * @return array<string, list<string>> Рёбра.
     */
    public function edges(array $specs): array
    {
        $edges = [];
        foreach ($specs as $code => $spec) {
            $edges[$code] = [];
        }

        foreach ($specs as $code => $spec) {
            foreach ($this->ticksOf($spec) as $tick) {
                $target = $this->targetOf($tick);
                if ($target !== null) {
                    $this->addEdge($edges, $code, $target);
                }

                foreach ($this->formulaCodes($tick) as $reference) {
                    if ($reference !== $code) {
                        $this->addEdge($edges, $reference, $code);
                    }
                }
            }
        }

        return $edges;
    }

    /**
     * Все тики состояния: базовые и по кодам выбора.
     *
     * @param StateSpec $spec Состояние.
     *
     * @return array<int, StateTickEffect> Тики.
     */
    private function ticksOf(StateSpec $spec): array
    {
        $ticks = $spec->getTicks();
        foreach ($spec->getTicksByCode() as $rows) {
            foreach ($rows as $tick) {
                $ticks[] = $tick;
            }
        }

        return $ticks;
    }

    /**
     * Добавляет ребро «раньше → позже».
     *
     * @param array<string, list<string>> $edges Рёбра.
     * @param string $before Код, который выполняется раньше.
     * @param string $after Код, который выполняется позже.
     *
     * @return void
     */
    private function addEdge(array &$edges, string $before, string $after): void
    {
        if (!isset($edges[$before])) {
            $edges[$before] = [];
        }

        if (!isset($edges[$after])) {
            $edges[$after] = [];
        }

        if (!in_array($after, $edges[$before], true)) {
            $edges[$before][] = $after;
        }
    }

    /**
     * Коды, которые читают формулы тика.
     *
     * @param StateTickEffect $tick Тик.
     *
     * @return array<int, string> Коды.
     */
    private function formulaCodes(StateTickEffect $tick): array
    {
        if ($tick instanceof StateAddTick || $tick instanceof StateRemoveTick) {
            return ScalarStateReferences::codes($tick->getAmount());
        }

        if ($tick instanceof StateValueStepTick) {
            return ScalarStateReferences::codes($tick->getAmount());
        }

        return [];
    }

    /**
     * Целевой код тика или null для самодействий.
     *
     * @param StateTickEffect $tick Тик.
     *
     * @return string|null Код.
     */
    private function targetOf(StateTickEffect $tick): ?string
    {
        if (
            $tick instanceof StateAddTick
            || $tick instanceof StateRaiseTick
            || $tick instanceof StateCheckTick
            || $tick instanceof StateRemoveTick
        ) {
            return $tick->getTargetStateCode();
        }

        return null;
    }
}
