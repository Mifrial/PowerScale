# План 01 — Каркас `Roleplay/Bestiary`: хранилище, схема, порт

**Статус:** ~СДЕЛАНО~, 2026-11-21
**Реализация:** ~PHP~.
**Опираться на:** ~PHP~ (`Library/Asset` — устройство lazy-модуля, `AssetItemTable` как образец
владельца/области, `AssetSchema`/`AssetModuleSetup` как регистрация таблиц; `Roleplay/Character` —
`ICharacterSheetEngines`, `ICharacterRuleSlices`; `game_npc` как образец версионированной записи
`version`+`actual_version`), ~НЕ ОСНОВА~ (концепт [`bestiary-concept.md`](bestiary-concept.md) —
согласованное намерение, не контракт вызова).

См.: [`bestiary-concept.md`](bestiary-concept.md), шаг B1.

## 1. Цель и границы

Создать модуль `Roleplay/Bestiary` как хранилище существ (шаблонов бойцов): контейнер, регистрацию,
схему, репозиторий, порт `IBestiaryGameScope` и низкоуровневый сервис. Никакого HTTP, UI и
спавна на этом шаге нет — только то, без чего нельзя написать B2.

Вне шага: редактор и права (B2), спавн и колонки `game_npc` (B3), `copyTo()` (B4), теги и
диалог выбора (B5).

## 2. Код-якоря (сверено)

- `www/mifrial/config/modules.php:20` — секция `lazy`; слот задаётся парой `group`/`name`.
- `modules/Library/Asset/module.config.php` — `container`/`locator`/`setup`/`ports`/`routes`/`events`.
- `modules/Library/Asset/Schema/AssetSchema.php` и `Setup/AssetModuleSetup.php` — таблицы модуля
  приходят через `getTableClasses()`, `getDataSteps()` может быть пустым.
- `modules/Library/Asset/Table/AssetItemTable.php` — `UserReferenceField('owner_id', ..., 'setNull')`,
  `BoolField('is_shared')`, `DateTimeField('created_at', default DateTimeNow)`.
- `modules/Roleplay/Game/Table/GameNpcTable.php` — `JsonField('version')`, `IntField('actual_version')`.
- `modules/Roleplay/Character/Interface/Service/ICharacterSheetEngines.php:29,51` — `build()`, `remap()`.
  **В B1 входит** расширение `remap()` необязательным `?int $sourceSpaceId = null` (по умолчанию
  `$spaceId`; источник грузится из него, target — из `$spaceId`). Меняются интерфейс,
  `CharacterSheetEngine::remap()` и единственный мок — в
  `Roleplay/Game/tests/GameNpcSheetRefreshTest.php`. Существующие вызовы не ломаются.
  Подробности переноса — B4 §2; спавн из B3 пользуется тем же расширением.
- `modules/Roleplay/Character/Interface/Service/ICharacterRuleSlices.php` — доступ к срезам правил.

## 3. Хранение

Одна таблица `bestiary_creature`; lineage — самоссылка, отдельной таблицы нет (уточнение B1 из
концепта: «таблицы существа и lineage» → «таблица существа с lineage-связью»).

| Поле | Тип | Назначение |
| --- | --- | --- |
| `id` | `IdField` | Первичный ключ. |
| `name` | `StringField(120)`, required | Имя существа. |
| `scope` | `StringField(16)`, required, indexed | `personal` / `shared` / `game` (enum `BestiaryScope`). |
| `owner_id` | `UserReferenceField`, nullable, `setNull`, indexed | Владелец личной части; для `shared`/`game` — автор-создатель как справочное поле. |
| `game_id` | `IntField`, nullable, indexed | Только для `scope='game'`; **не** `ReferenceField`, FK в Game нет. |
| `base_race_code` | `StringField(64)`, nullable | Происхождение: код расы-основы. |
| `source_creature_id` | `IntField`, nullable, indexed | Происхождение/lineage: существо, от которого скопировано. |
| `version` | `JsonField`, required | `choices`+`sheet`+`spaceId`+`spaceCode`+`rulesRevision` в формате `npc.version`. |
| `actual_version` | `IntField`, required, default 1 | CAS редактирования существа. |
| `meta` | `JsonField`, nullable | Описание; теги и видимость — B5. |
| `created_at` | `DateTimeField`, default `DateTimeNow` | — |

Инварианты хранения:
- `choices` внутри `version` — единственный источник правки; `sheet` — производная сборки.
- `game_id` и `owner_id` не образуют FK-цикла с Game; очистка при `completed` не нужна, существо
  становится read-only (решение концепта §4).
- Уникального ключа по имени нет: одинаковые имена допустимы в разных областях и играх.

## 4. Порт

`Roleplay/Bestiary/Interface/Service/IBestiaryGameScope.php` (инверсия по образцу
`ICharacterSessionParticipants`):

```php
public function isGameEditor(int $gameId, int $userId): bool;
public function isGameOpen(int $gameId): bool;
public function gameRules(int $gameId): ?array{spaceId: int, spaceCode: string, revision: int};
```

Ответственность Game (реализация в B2): проверить ведущего, считать игру открытой (не `completed`)
и вернуть мир/ревизию игры. `isGameEditor()` отвечает за запись; read-only завершённой игры
проверяется отдельно через `isGameOpen()`, чтобы ведущий не потерял чтение.
Bestiary не импортирует Game и не знает его таблиц.

## 5. Регистрация модуля (чеклист B1)

- `config/modules.php`: `IBestiaryContainer::class => ['group' => 'Roleplay', 'name' => 'Bestiary']`.
- `Container/BestiaryContainer.php` + `Interface/Container/IBestiaryContainer.php`.
- `module.config.php`: `container`, `locator`, `setup` → `BestiaryModuleSetup`; `ports` пока только
  низкоуровневый `IBestiaryCreatures`; `routes` пока пустой; `events` пустой.
- `Schema/BestiarySchema::getTableClasses()` → `[BestiaryCreatureTable::class]`.
- `Setup/BestiaryModuleSetup`: `getTableClasses()` из схемы, `getDataSteps()` — пустой.
- `architecture.md`: дерево модулей; строка `Bestiary → Engine, UI, User, Character (публично).
  PHP: SmartTable, Kernel, User, Character. Не Game` в «Разрешённые рёбра»; строка Character
  дополнена `Не Bestiary`, строка Game — `Bestiary (публично)`.
- `composer maps` и `composer maps-check` — новая карточка `module-map/Roleplay/Bestiary.md`.

## 6. Сервис и репозиторий

- `Repository/BestiaryCreatureRepository`: `getById`, `getListByScope`, `getListByGame`, `add`,
  `save` (CAS по `actual_version`), `delete`. Ошибки — свои `BestiaryNotFoundException`,
  `BestiaryConflictException`, `BestiaryInvalidException`, `BestiaryDeniedException` (B2).
- `Service/BestiaryCreatures`: `create(...)` — сборка `version` через `ICharacterSheetEngines::build()`
  на заданных `spaceId`/`revision`, `get(...)`, `save(...)` с CAS. Проверка прав — в B2.
- `Dto/BestiaryCreatureRecord` — проекция строки для сервисов и B2.
- Публичный метод чтения с проверкой прав (`getForActor(...)`) добавляется в B2 вместе с
  `BestiaryAccess`; B3 вызывает его, а не HTTP-экшен `bestiary.get`.

## 7. Тесты

- `modules/Roleplay/Bestiary/tests/BestiarySchemaMysqlTest.php` — установка схемы, типы полей,
  nullable `game_id`/`owner_id`, отсутствие FK на Game.
- `BestiaryCreatureRepositoryTest.php` — CRUD, CAS-конфликт по `actual_version`, выборки по
  области/игре, lineage как самоссылка.
- `BestiaryCreaturesTest.php` — сборка `version` через мок `ICharacterSheetEngines`, сохраняются
  и `choices`, и `sheet`; `build()` получает те же `spaceId`/`revision`.
- Character: тест `remap()` с разными `$sourceSpaceId` и `$spaceId` (срезы из разных пространств)
  и регрессия старого вызова без 6-го аргумента; мок в `GameNpcSheetRefreshTest` обновлён.

## 8. Критерии готовности B1

- Модуль грузится через lazy-слот; `composer maps-check` чисто; схема ставится и снимается.
- Существо можно создать/прочитать/изменить с CAS на уровне сервиса (без HTTP).
- Bestiary не содержит ни одного `use ...\Game\...` и не знает про `game_session`/`game_npc`.
