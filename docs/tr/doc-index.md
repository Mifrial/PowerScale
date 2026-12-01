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
Документов: 418, планов: 286.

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
| `rule` | 9 | 0 | 1 | 0 | 0 | 0 | 0 | 1 | 7 |
| `specs` | 22 | 3 | 0 | 0 | 0 | 3 | 0 | 5 | 11 |
| `tr` | 319 | 14 | 12 | 43 | 205 | 4 | 1 | 13 | 27 |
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
| `Core/UI` | 1 | 0 | 0 | 0 | 0 | 1 | 1 | 1 | 0 |
| [Core/User](module-map/Core/User.md) | 11 | 0 | 0 | 0 | 9 | 1 | 8 | 1 | 0 |
| [Library/Asset](module-map/Library/Asset.md) | 2 | 0 | 0 | 0 | 2 | 0 | 2 | 2 | 2 |
| [Messages/Chat](module-map/Messages/Chat.md) | 9 | 0 | 0 | 0 | 8 | 1 | 8 | 4 | 1 |
| [Messages/Notes](module-map/Messages/Notes.md) | 6 | 0 | 0 | 1 | 5 | 0 | 4 | 5 | 2 |
| [Roleplay/Character](module-map/Roleplay/Character.md) | 19 | 2 | 0 | 3 | 11 | 2 | 15 | 3 | 0 |
| [Roleplay/Game](module-map/Roleplay/Game.md) | 60 | 0 | 4 | 3 | 47 | 1 | 52 | 19 | 10 |
| [Roleplay/Keyword](module-map/Roleplay/Keyword.md) | 3 | 0 | 0 | 3 | 0 | 0 | 3 | 2 | 0 |
| [Roleplay/Map](module-map/Roleplay/Map.md) | 3 | 0 | 1 | 0 | 2 | 0 | 3 | 3 | 3 |
| [Roleplay/Mechanic](module-map/Roleplay/Mechanic.md) | 9 | 0 | 0 | 2 | 6 | 0 | 6 | 4 | 0 |
| [Roleplay/Rule](module-map/Roleplay/Rule.md) | 67 | 6 | 2 | 15 | 37 | 3 | 31 | 32 | 4 |
| [Roleplay/RuleSpace](module-map/Roleplay/RuleSpace.md) | 8 | 0 | 0 | 8 | 0 | 0 | 6 | 3 | 0 |
| [Roleplay/Scene](module-map/Roleplay/Scene.md) | 12 | 0 | 2 | 0 | 10 | 0 | 10 | 11 | 4 |
| [Versioning/Space](module-map/Versioning/Space.md) | 2 | 0 | 0 | 0 | 2 | 0 | 2 | 0 | 0 |
| — | 168 | 9 | 4 | 7 | 34 | 48 | 33 | 39 | 25 |

## Реализация: где есть PHP и где только мок

- **Не опираться на реализацию** (`~НЕ ОСНОВА~`): [notes-plan-01-inline-extract.md](notes-plan-01-inline-extract.md).
- **Только мок, PHP нет**: [bestiary-plan-10.md](bestiary-plan-10.md), [game-settings-plan-01.md](game-settings-plan-01.md), [lore-plan-02-inline-links.md](lore-plan-02-inline-links.md), [notes-plan-03-vue.md](notes-plan-03-vue.md), [rule-content-plan-02-concentration.md](rule-content-plan-02-concentration.md).
- **Есть PHP** — колонка `PHP` в таблице модулей ниже.

## Отложено до следующих релизов

`~ОТЛОЖЕН~` — известно, осознанно отложено, не потеряно: [battlegroundIdeaContext.md](../specs/battlegroundIdeaContext.md), [battlegroundImplementationPlan.md](../specs/battlegroundImplementationPlan.md), [battlegroundPerformanceBenchmarkPlan.md](../specs/battlegroundPerformanceBenchmarkPlan.md), [rule-content-plan-03-senses.md](rule-content-plan-03-senses.md), [rule-content-plan-14-future-ability-ideas.md](rule-content-plan-14-future-ability-ideas.md), [rule-plan-07.md](rule-plan-07.md), [teron-plan-08-food-air.md](teron-plan-08-food-air.md).

## Требуют внимания

- **Статус прозой, но не распознан** (22, `docs/tr`): [TR.md](TR.md), [architecture.md](architecture.md), [auth-system.md](auth-system.md), [character-system.md](character-system.md), [chat-system.md](chat-system.md), [combat-layers-prerequisite.md](combat-layers-prerequisite.md), [contract-status.md](contract-status.md), [cross-domain.md](cross-domain.md), и ещё 14.
- Полный список: `show.php --unrecognized --zone=tr --limit=0`.
- **Планы без строки статуса** (0): нет.
- **Битые ссылки** (5):
- `docs/review/tr-code-reconciliation-2026-08.md` -> `tr-audit-2026-08.md` — исключение: снимок 2026-08-30: ссылается на документ аудита, который в репозиторий не попал
- `docs/tr/groghar-concept.md` -> `../rule/race/draconic/groghaar/[AI]%20Дракониды/AI.html` — **не в исключениях**
- `docs/tr/groghar-concept.md` -> `../rule/race/draconic/groghaar/[AI]%20Дракониды/AI.md` — **не в исключениях**
- `docs/tr/smarttable-plan-01-connection.md` -> `../../.cursor/plans` — исключение: внешний каталог планировщика, в репозитории его нет
- `docs/tr/spell-roadmap.md` -> `spell-plan-10-backend.md` — исключение: документ запланирован (веха M10, статус TODO), ещё не написан

