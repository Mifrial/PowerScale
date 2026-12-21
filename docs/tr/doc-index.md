# Карта документации

**СГЕНЕРИРОВАНО.** Это сводка; не редактировать вручную.
Обновление: `composer maps` (из `www/mifrial`); сверка: `composer maps-check`.
Детали по документам — запросом, а не чтением файла:

```bash
php www/mifrial/tools/doc-index/show.php --module=Game --zone=tr
php www/mifrial/tools/doc-index/show.php --module=Roleplay/Rule --zone=tr --state=ПЛАН
php www/mifrial/tools/doc-index/show.php --zone=tr --kind=plan --no-status
php www/mifrial/tools/doc-index/show.php --broken --limit=0
```

`doc-index.json` — машинный источник для `show.php`; целиком его не читать.
Карточки `module-map/` — факты из кода; здесь — заявленные статусы документов.
Документов: 482, планов: 346.

## Схема статусов

- Состояние (один токен): `~ПЛАН~`, `~В РАБОТЕ~`, `~ЧАСТИЧНО~`, `~СДЕЛАНО~`, `~ОТЛОЖЕН~`, `~ОТМЕНЁН~`, `~СНИМОК~`.
- Слои реализации: `~PHP~`, `~VUE~`, `~МОК~`, `~НИГДЕ~`.
- Основание: `~PHP~`, `~МОК~`, `~НЕ ОСНОВА~` — на что опираться при постройке бэкенда.

Шапка нового документа:

```text
**Статус:** ~СДЕЛАНО~
**Реализация:** ~PHP~, ~VUE~
**Опираться на:** ~МОК~
```

Старый статус прозой распознаётся по строке `**Статус:**`; нераспознанное — в разделе
«Требуют внимания». Исходная строка лежит в `doc-index.json` в поле `statusRaw`.

## Состояния по зонам

| Зона | доков | ПЛАН | В РАБОТЕ | ЧАСТИЧНО | СДЕЛАНО | ОТЛОЖЕН | ОТМЕНЁН | СНИМОК | нет |
|---|---|---|---|---|---|---|---|---|---|
| `old` | 1 | 0 | 0 | 0 | 0 | 0 | 0 | 1 | 0 |
| `promts` | 2 | 0 | 0 | 0 | 0 | 0 | 0 | 0 | 2 |
| `review` | 63 | 1 | 0 | 0 | 2 | 0 | 0 | 49 | 11 |
| `rule` | 10 | 0 | 1 | 0 | 0 | 0 | 0 | 1 | 8 |
| `specs` | 22 | 3 | 0 | 0 | 0 | 3 | 0 | 5 | 11 |
| `tr` | 382 | 27 | 19 | 45 | 246 | 3 | 1 | 13 | 28 |
| `tz` | 2 | 0 | 0 | 0 | 0 | 0 | 0 | 1 | 1 |

## Модуль × состояние × слой

| Модуль | доков | ПЛАН | В РАБОТЕ | ЧАСТИЧНО | СДЕЛАНО | нет | PHP | VUE | МОК |
|---|---|---|---|---|---|---|---|---|---|
| [Core/Agent](module-map/Core/Agent.md) | 1 | 0 | 0 | 0 | 1 | 0 | 1 | 0 | 0 |
| [Core/Auth](module-map/Core/Auth.md) | 5 | 0 | 0 | 0 | 4 | 1 | 5 | 2 | 0 |
| [Core/File](module-map/Core/File.md) | 1 | 0 | 0 | 0 | 1 | 0 | 1 | 1 | 1 |
| [Core/Kernel](module-map/Core/Kernel.md) | 2 | 0 | 0 | 0 | 2 | 0 | 2 | 0 | 0 |
| [Core/Logger](module-map/Core/Logger.md) | 5 | 1 | 0 | 0 | 4 | 0 | 2 | 2 | 0 |
| [Core/Mail](module-map/Core/Mail.md) | 2 | 0 | 0 | 0 | 2 | 0 | 2 | 0 | 0 |
| [Core/SmartTable](module-map/Core/SmartTable.md) | 22 | 0 | 0 | 1 | 20 | 1 | 18 | 0 | 0 |
| [Core/Theme](module-map/Core/Theme.md) | 11 | 1 | 0 | 1 | 8 | 1 | 3 | 9 | 1 |
| `Core/UI` | 1 | 0 | 0 | 0 | 0 | 1 | 1 | 1 | 0 |
| [Core/User](module-map/Core/User.md) | 11 | 0 | 0 | 0 | 9 | 1 | 8 | 1 | 0 |
| [Library/Asset](module-map/Library/Asset.md) | 2 | 0 | 0 | 0 | 2 | 0 | 2 | 2 | 2 |
| [Messages/Chat](module-map/Messages/Chat.md) | 9 | 0 | 0 | 0 | 8 | 1 | 8 | 4 | 1 |
| [Messages/Notes](module-map/Messages/Notes.md) | 6 | 0 | 0 | 1 | 5 | 0 | 4 | 5 | 2 |
| [Roleplay/Character](module-map/Roleplay/Character.md) | 20 | 2 | 1 | 3 | 11 | 2 | 16 | 4 | 1 |
| [Roleplay/Game](module-map/Roleplay/Game.md) | 73 | 1 | 3 | 3 | 60 | 1 | 63 | 32 | 15 |
| [Roleplay/Keyword](module-map/Roleplay/Keyword.md) | 3 | 0 | 0 | 3 | 0 | 0 | 3 | 2 | 0 |
| [Roleplay/Map](module-map/Roleplay/Map.md) | 6 | 0 | 1 | 0 | 5 | 0 | 6 | 6 | 6 |
| [Roleplay/Mechanic](module-map/Roleplay/Mechanic.md) | 9 | 0 | 0 | 2 | 6 | 0 | 6 | 4 | 0 |
| [Roleplay/Rule](module-map/Roleplay/Rule.md) | 70 | 6 | 4 | 16 | 38 | 3 | 34 | 35 | 5 |
| [Roleplay/RuleSpace](module-map/Roleplay/RuleSpace.md) | 8 | 0 | 0 | 8 | 0 | 0 | 6 | 3 | 0 |
| [Roleplay/Scene](module-map/Roleplay/Scene.md) | 13 | 0 | 3 | 0 | 10 | 0 | 10 | 12 | 4 |
| [Versioning/Space](module-map/Versioning/Space.md) | 2 | 0 | 0 | 0 | 2 | 0 | 2 | 0 | 0 |
| — | 200 | 20 | 8 | 7 | 50 | 49 | 62 | 69 | 51 |

## Реализация: где есть PHP и где только мок

- **Не опираться на реализацию** (`~НЕ ОСНОВА~`): [cards-plan-00-navigation.md](cards-plan-00-navigation.md), [notes-plan-01-inline-extract.md](notes-plan-01-inline-extract.md), [theme-plan-01-tokens-canon.md](theme-plan-01-tokens-canon.md), [theme-plan-02-engine.md](theme-plan-02-engine.md), [theme-plan-03-token-migration.md](theme-plan-03-token-migration.md), [theme-plan-04-builtin-themes.md](theme-plan-04-builtin-themes.md).
- **Только мок, PHP нет**: [bestiary-plan-10.md](bestiary-plan-10.md), [game-battleground-plan-04-turn-focus.md](game-battleground-plan-04-turn-focus.md), [game-settings-plan-01.md](game-settings-plan-01.md), [lore-plan-02-inline-links.md](lore-plan-02-inline-links.md), [notes-plan-03-vue.md](notes-plan-03-vue.md), [rule-content-plan-02-concentration.md](rule-content-plan-02-concentration.md).
- **Есть PHP** — колонка `PHP` в таблице модулей ниже.

## Отложено до следующих релизов

`~ОТЛОЖЕН~` — известно, осознанно отложено, не потеряно: [battlegroundIdeaContext.md](../specs/battlegroundIdeaContext.md), [battlegroundImplementationPlan.md](../specs/battlegroundImplementationPlan.md), [battlegroundPerformanceBenchmarkPlan.md](../specs/battlegroundPerformanceBenchmarkPlan.md), [rule-content-plan-14-future-ability-ideas.md](rule-content-plan-14-future-ability-ideas.md), [rule-plan-07.md](rule-plan-07.md), [teron-plan-08-food-air.md](teron-plan-08-food-air.md).

## Требуют внимания

- **Статус прозой, но не распознан** (23, `docs/tr`): [TR.md](TR.md), [architecture.md](architecture.md), [auth-system.md](auth-system.md), [character-system.md](character-system.md), [chat-system.md](chat-system.md), [combat-layers-prerequisite.md](combat-layers-prerequisite.md), [contract-status.md](contract-status.md), [cross-domain.md](cross-domain.md), и ещё 15.
- Полный список: `show.php --unrecognized --zone=tr --limit=0`.
- **Планы без строки статуса** (0): нет.
- **Битые ссылки** (3):
- `docs/review/tr-code-reconciliation-2026-08.md` -> `tr-audit-2026-08.md` — исключение: снимок 2026-08-30: ссылается на документ аудита, который в репозиторий не попал
- `docs/tr/smarttable-plan-01-connection.md` -> `../../.cursor/plans` — исключение: внешний каталог планировщика, в репозитории его нет
- `docs/tr/spell-roadmap.md` -> `spell-plan-10-backend.md` — исключение: документ запланирован (веха M10, статус TODO), ещё не написан

