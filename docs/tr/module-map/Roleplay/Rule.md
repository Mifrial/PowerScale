# Roleplay/Rule

**СГЕНЕРИРОВАНО.** Не редактировать вручную.
Команда: `composer maps` (из `www/mifrial`); сверка — `composer maps-check`.
Источник: `module.config.php`, `Interface/`, импорты модуля; планы — `doc-index.json`.
Карточка небольшая: открывать можно. Детали по планам — `show.php --module=Roleplay/Rule --zone=tr`.

- **Путь:** `modules/Roleplay/Rule`
- **Неймспейс:** `Mifrial\Roleplay\Rule`
- **Контейнер:** `Mifrial\Roleplay\Rule\Container\RuleContainer`
- **Локатор:** `Mifrial\Roleplay\Rule\Interface\Container\IRuleContainer`
- **Setup:** `Closure(IServiceLocator)`
- **Канон:** не зафиксирован

## Порты

- `Mifrial\Roleplay\Rule\Interface\Service\IRules`
- `Mifrial\Roleplay\Rule\Interface\Service\IFormulaEvaluations`

## Маршруты

| Action | Handler | CSRF |
|---|---|---|
| — | — | — |

## Контракты `Interface/`

- `Interface/Container/IRuleContainer.php` — Публичный контейнер модуля Roleplay/Rule.
- `Interface/Service/IFormulaEvaluations.php` — Обход уже разобранных узлов формулы.
- `Interface/Service/IRules.php` — Фасад правил: identity по code, состав на часах.

## Зависимости

- **Зависит от:** [Core/Kernel](../Core/Kernel.md), [Core/SmartTable](../Core/SmartTable.md), [Roleplay/Keyword](Keyword.md), [Roleplay/Mechanic](Mechanic.md), [Versioning/Space](../Versioning/Space.md)
- **От него зависят:** [Roleplay/Character](Character.md), [Roleplay/Game](Game.md), [Roleplay/RuleSpace](RuleSpace.md), [Roleplay/Scene](Scene.md)

## События

—

## Планы и документы

| Документ | Тип | Состояние | Дата |
|---|---|---|---|
| [rule-content-plan-04-knowledge.md](../../rule-content-plan-04-knowledge.md) | план | `~ПЛАН~` | 2026-09-13 |
| [rule-content-plan-09-melee-speed.md](../../rule-content-plan-09-melee-speed.md) | план | `~ПЛАН~` | 2026-09-16 |
| [rule-content-plan-12-dodge-benefit.md](../../rule-content-plan-12-dodge-benefit.md) | план | `~ПЛАН~` | 2026-09-19 |
| [rule-content-plan-18-poymat-moment-redesign.md](../../rule-content-plan-18-poymat-moment-redesign.md) | план | `~ПЛАН~` | — |
| [spell-real-roadmap.md](../../spell-real-roadmap.md) | план | `~ПЛАН~` | 2026-11-09 |
| [spell-review-01.md](../../spell-review-01.md) | канон | `~ПЛАН~` | 2026-09-07 |
| [spell-real-plan-10-crystal.md](../../spell-real-plan-10-crystal.md) | план | `~В РАБОТЕ~` | 2026-11-14 |
| [spell-real-plan-20-target-states.md](../../spell-real-plan-20-target-states.md) | план | `~В РАБОТЕ~` | 2026-11-17 |
| [spell-real-plan-24-effects-and-instruments.md](../../spell-real-plan-24-effects-and-instruments.md) | план | `~В РАБОТЕ~` | 2026-12-06 |
| [spell-real-plan-25-scene-distance.md](../../spell-real-plan-25-scene-distance.md) | план | `~В РАБОТЕ~` | 2026-12-07 |
| [spell-real-plan-26-scene-falloff-ui.md](../../spell-real-plan-26-scene-falloff-ui.md) | план | `~В РАБОТЕ~` | 2026-12-08 |
| [rule-content-plan-02-concentration.md](../../rule-content-plan-02-concentration.md) | план | `~ЧАСТИЧНО~` | 2026-09-13 |
| [rule-content-plan-03-senses.md](../../rule-content-plan-03-senses.md) | план | `~ЧАСТИЧНО~` | 2026-12-16 |
| [rule-content-plan-07-languages.md](../../rule-content-plan-07-languages.md) | план | `~ЧАСТИЧНО~` | 2026-11-16 |
| [rule-content-plan-16-melee-tactics.md](../../rule-content-plan-16-melee-tactics.md) | план | `~ЧАСТИЧНО~` | 2026-11-16 |
| [rule-content-plan-17-melee-maneuvers.md](../../rule-content-plan-17-melee-maneuvers.md) | план | `~ЧАСТИЧНО~` | 2026-11-16 |
| [rule-content-roadmap.md](../../rule-content-roadmap.md) | план | `~ЧАСТИЧНО~` | 2026-11-16 |
| [rule-plan-01.md](../../rule-plan-01.md) | план | `~ЧАСТИЧНО~` | 2026-09-05 |
| [rule-plan-03.md](../../rule-plan-03.md) | план | `~ЧАСТИЧНО~` | 2026-10-05 |
| [rule-plan-04.md](../../rule-plan-04.md) | план | `~ЧАСТИЧНО~` | 2026-10-05 |
| [rule-roadmap.md](../../rule-roadmap.md) | план | `~ЧАСТИЧНО~` | 2026-10-05 |
| [spell-real-plan-01-action-components.md](../../spell-real-plan-01-action-components.md) | план | `~ЧАСТИЧНО~` | 2026-11-09 |
| [spell-real-plan-02-spell-upgrades.md](../../spell-real-plan-02-spell-upgrades.md) | план | `~ЧАСТИЧНО~` | 2026-11-10 |
| [spell-real-plan-03-check-efficiency.md](../../spell-real-plan-03-check-efficiency.md) | план | `~ЧАСТИЧНО~` | 2026-11-10 |
| [spell-real-plan-22-nolomancy-skills.md](../../spell-real-plan-22-nolomancy-skills.md) | план | `~ЧАСТИЧНО~` | 2026-11-17 |
| [spell-real-plan-23-nolomancy-states.md](../../spell-real-plan-23-nolomancy-states.md) | план | `~ЧАСТИЧНО~` | 2026-11-18 |
| [spell-roadmap.md](../../spell-roadmap.md) | план | `~ЧАСТИЧНО~` | 2026-09-07 |
| [rule-content-plan-14-future-ability-ideas.md](../../rule-content-plan-14-future-ability-ideas.md) | план | `~ОТЛОЖЕН~` | — |
| [rule-plan-07.md](../../rule-plan-07.md) | план | `~ОТЛОЖЕН~` | 2026-10-06 |
| [rule-content-plan-01-editorial.md](../../rule-content-plan-01-editorial.md) | план | `~СДЕЛАНО~` | — |
| [rule-content-plan-05-knowledge-game.md](../../rule-content-plan-05-knowledge-game.md) | план | `~СДЕЛАНО~` | 2026-09-13 |
| [rule-content-plan-06-wounds.md](../../rule-content-plan-06-wounds.md) | план | `~СДЕЛАНО~` | 2026-09-13 |
| [rule-content-plan-08-strike-upgrades.md](../../rule-content-plan-08-strike-upgrades.md) | план | `~СДЕЛАНО~` | 2026-11-03 |
| [rule-content-plan-10-melee-power.md](../../rule-content-plan-10-melee-power.md) | план | `~СДЕЛАНО~` | 2026-11-08 |
| [rule-content-plan-11-melee-accuracy.md](../../rule-content-plan-11-melee-accuracy.md) | план | `~СДЕЛАНО~` | 2026-11-08 |
| [rule-content-plan-13-melee-quantity.md](../../rule-content-plan-13-melee-quantity.md) | план | `~СДЕЛАНО~` | 2026-11-08 |
| [rule-content-plan-15-melee-tactics-design.md](../../rule-content-plan-15-melee-tactics-design.md) | план | `~СДЕЛАНО~` | 2026-11-16 |
| [rule-plan-02-init-surface.md](../../rule-plan-02-init-surface.md) | план | `~СДЕЛАНО~` | 2026-09-07 |
| [rule-plan-05.md](../../rule-plan-05.md) | план | `~СДЕЛАНО~` | 2026-10-05 |
| [rule-plan-06.md](../../rule-plan-06.md) | план | `~СДЕЛАНО~` | 2026-10-06 |
| [rule-plan-08.md](../../rule-plan-08.md) | план | `~СДЕЛАНО~` | 2026-10-06 |
| [rule-plan-09.md](../../rule-plan-09.md) | план | `~СДЕЛАНО~` | 2026-10-06 |
| [rule-plan-10.md](../../rule-plan-10.md) | план | `~СДЕЛАНО~` | 2026-10-07 |
| [rule-spec-manifest-plan-01.md](../../rule-spec-manifest-plan-01.md) | план | `~СДЕЛАНО~` | 2026-11-20 |
| [spell-nolomancy-design-01.md](../../spell-nolomancy-design-01.md) | канон | `~СДЕЛАНО~` | 2026-11-16 |
| [spell-plan-01-inventory.md](../../spell-plan-01-inventory.md) | план | `~СДЕЛАНО~` | 2026-09-07 |
| [spell-plan-02-slice.md](../../spell-plan-02-slice.md) | план | `~СДЕЛАНО~` | — |
| [spell-plan-03-contract.md](../../spell-plan-03-contract.md) | план | `~СДЕЛАНО~` | 2026-09-08 |
| [spell-plan-04-import.md](../../spell-plan-04-import.md) | план | `~СДЕЛАНО~` | 2026-09-08 |
| [spell-plan-05-frontend.md](../../spell-plan-05-frontend.md) | план | `~СДЕЛАНО~` | 2026-09-08 |
| [spell-plan-06-cast-check.md](../../spell-plan-06-cast-check.md) | план | `~СДЕЛАНО~` | 2026-09-09 |
| [spell-plan-07-runtime-slice.md](../../spell-plan-07-runtime-slice.md) | план | `~СДЕЛАНО~` | 2026-09-10 |
| [spell-plan-08-runtime-expansion.md](../../spell-plan-08-runtime-expansion.md) | план | `~СДЕЛАНО~` | 2026-09-11 |
| [spell-plan-09-magic-runtime.md](../../spell-plan-09-magic-runtime.md) | план | `~СДЕЛАНО~` | 2026-09-11 |
| [spell-real-plan-04-saturation.md](../../spell-real-plan-04-saturation.md) | план | `~СДЕЛАНО~` | 2026-11-11 |
| [spell-real-plan-05-magic-deviation.md](../../spell-real-plan-05-magic-deviation.md) | план | `~СДЕЛАНО~` | 2026-11-11 |
| [spell-real-plan-06-active-spells.md](../../spell-real-plan-06-active-spells.md) | план | `~СДЕЛАНО~` | 2026-11-11 |
| [spell-real-plan-08-charges.md](../../spell-real-plan-08-charges.md) | план | `~СДЕЛАНО~` | 2026-11-14 |
| [spell-real-plan-09-core.md](../../spell-real-plan-09-core.md) | план | `~СДЕЛАНО~` | 2026-11-14 |
| [spell-real-plan-11-psionic-shaman.md](../../spell-real-plan-11-psionic-shaman.md) | план | `~СДЕЛАНО~` | 2026-11-16 |
| [spell-real-plan-13-chain.md](../../spell-real-plan-13-chain.md) | план | `~СДЕЛАНО~` | 2026-11-16 |
| [spell-real-plan-16-spell-effects.md](../../spell-real-plan-16-spell-effects.md) | план | `~СДЕЛАНО~` | 2026-11-16 |
| [spell-real-plan-17-multi-turn-cast.md](../../spell-real-plan-17-multi-turn-cast.md) | план | `~СДЕЛАНО~` | 2026-11-16 |
| [spell-real-plan-18-nolomancy.md](../../spell-real-plan-18-nolomancy.md) | план | `~СДЕЛАНО~` | 2026-11-16 |
| [spell-real-plan-19-active-effects.md](../../spell-real-plan-19-active-effects.md) | план | `~СДЕЛАНО~` | 2026-11-16 |
| [spell-real-plan-21-magic-resistance.md](../../spell-real-plan-21-magic-resistance.md) | план | `~СДЕЛАНО~` | 2026-11-17 |
| [spell-inventory-01.md](../../spell-inventory-01.md) | канон | `~СНИМОК~` | 2026-09-07 |
| [rule-content-queue.md](../../rule-content-queue.md) | канон | ? | 2026-09-16 |
| [rule-system.md](../../rule-system.md) | канон | ? | 2026-08-30 |

