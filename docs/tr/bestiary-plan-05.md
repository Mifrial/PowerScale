# План 05 — Теги, видимость и выбор существа в интерфейсе игры

**Статус:** ~СДЕЛАНО~, 2026-11-21
**Реализация:** ~PHP~, ~VUE~, ~МОК~.
**Опираться на:** ~PHP~ (`game_npc_tag`, `GameNpcTagNormalizer`, `GameNpcTagWriter` из плана 47 как
образец тегов; `Library/Asset` как образец связи библиотечной и игровой области), ~НЕ ОСНОВА~
(frontend `NpcsTab.vue`, `InitiativeDialog.vue` — текущий UX перечисления NPC).

См.: [`bestiary-concept.md`](bestiary-concept.md), шаг B5;
[`game-plan-47-npc-tags.md`](game-plan-47-npc-tags.md);
[`bestiary-plan-02.md`](bestiary-plan-02.md), [`bestiary-plan-03.md`](bestiary-plan-03.md).

## 1. Цель и границы

Добавить существам описательные теги и связать игровую область с библиотечной, чтобы диалог
выбора существа в редакторе NPC/боя показывал доступные существа и позволял заспавнить пачку.
Видимость игрового существа игрокам не вводится: существо — авторский артефакт ведущего, игроки
видят только экземпляр существа в бою (решение концепта §9). Вне шага: цвета/фильтр-бар тегов NPC —
план 48.

## 2. Теги существа

- Новая таблица `bestiary_creature_tag` по образцу `game_npc_tag`: `creature_id` (ссылка на
  `bestiary_creature`), `code`, `sort_order` (или та же нормализация через
  `BestiaryCreatureTagNormalizer`), уникальный ключ `(creature_id, code)`.
- `BestiaryCreatureTagWriter` — нормализация и запись в одной транзакции с `save()` существа,
  CAS по `actual_version` (как `GameNpcTagWriter`).
- Теги — справочные метаданные; в `version`/CAS не входят и **не наследуются** экземпляром при
  спавне (B3): теги экземпляра — обычные `game_npc_tag`. Поиск по тегам — серверный, через
  `findPage` из B2 с фильтром `tags`.

## 3. Связь library- и game-scope

- Кнопки «В библиотеку» и «В общий каталог» — это `bestiary.publish` из B2 (единственная точка
  публикации), а не смена `scope` и не `copyTo`. Результат — новое существо с `source_creature_id`;
  «в общий» доступна только администратору (`bypass`).
- Кнопка «В игру» из личного/общего существа — `copyTo('game', gameId, ...)` из B4; ревизию/мир
  подставляет `IBestiaryGameScope::gameRules()`.
- Ни одна операция не меняет `scope` существующей записи.

## 4. Диалог выбора в интерфейсе игры

- `Roleplay/Bestiary` экспортирует в `init.ts` диалог `BestiaryPicker.vue` и фасад
  `getBestiaryPickerApi()`; Game импортирует его динамическим `import()` (статический импорт
  `Component/` запрещён).
- Диалог: фильтр по области/тегам/имени, список доступных существ, выбор `count`, явные имена
  или маска имён, кнопка «Заспавнить» → `game.spawnBestiary` из B3.
- Вызывается из `NpcsTab.vue` и из `InitiativeDialog.vue`: диалог только спавнит пачку
  (`game.spawnBestiary`); добавление созданных `npc:<id>` в бой — отдельное существующее действие
  боя, в B3/B5 не меняется. После ответа список обновляется по `npcIds`, пачка сворачивается
  в «Волки-мутанты ×3» (поле `batchId` из B3).
- UX одиночного монстра: тот же путь с `count=1`, отдельного быстрого действия нет
  (решение концепта §9 зафиксировано).

## 5. Тесты

- PHP: `BestiaryCreatureTagWriterTest` — нормализация, уникальность, CAS; тег не влияет на
  `actual_version`; поиск по тегам в `findPage`.
- PHP: тесты связи областей — «в библиотеку»/`в общий` идут через `bestiary.publish`, «в игру» —
  через `copyTo`; все создают копии с `source_creature_id`, исходная запись не меняется; права
  на «в общий» только у администратора.
- Vitest: `BestiaryPicker` — фильтры, выбор `count`, вызов `spawnBestiary`, сворачивание строки
  пачки и раскрытие; диалог доступен из NPC-таба и диалога инициативы.
- Mock: `mockBestiaryPickerApi` со списком существ и тегами.

## 6. Фактическая реализация (2026-11-21)

- **Теги:** таблица `bestiary_creature_tag` (`creature_id`, `code`, `label`, уникальный ключ
  `(creature_id, code)`) добавлена в `BestiarySchema`. `BestiaryCreatureTagNormalizer` даёт trim +
  нижний регистр + уникальность, `BestiaryCreatureTagRepository` — замена набора и выборки по code,
  `BestiaryCreatureTagWriter` пишет теги в одной транзакции со строкой существа. Теги не входят в
  `version` и не сдвигают `actual_version`.
- **Интеграция:** `IBestiaryCreatures::create()/save()` получили необязательный `?array $tags`;
  `BestiaryEditor` пробрасывает теги из полей входа. `bestiary.create`/`bestiary.update` принимают
  `tags`, `bestiary.findPage` фильтрует по code через пересечение множеств. `BestiaryViewAssembler`
  отдаёт `tags` в JSON и грузит их для страницы одним запросом.
- **Найденная и исправленная ошибка B2:** `bestiary.create` с `scope='personal'` сохранял
  `owner_id = NULL`, поэтому `findPage` для личной области не возвращал созданные записи и теги
  «не находились». Теперь владелец проставляется из актора (проверено MySQL-тестом).
- **Области:** «В личное»/«В общее» — прежний `bestiary.publish` (копия с `source_creature_id`,
  без смены scope у исходника), «В игру» — `bestiary.copyTo` из B4 с метками из `gameRules()`.
  Теги при публикации/переносе не копируются: это метаданные конкретной записи.
- **Vue:** `BestiaryTag` в `BestiaryCreature`, поле тегов и кнопка «Сохранить теги» в редакторе;
  `BestiaryPicker.vue` и фасад `getBestiaryPickerApi()` в `init.ts`. Game подключает пикер только
  динамическим `import()` в `NpcsTab.vue` и `InitiativeDialog.vue`; справка с спавном передаётся
  колбэком, поэтому Bestiary не импортирует `GameApi`. После спавна NPC-таб и диалог инициативы
  обновляют свои списки, пачка сворачивается по `batchId` из B3.
- **Тесты:** `BestiaryCreatureTagWriterTest` (5), `BestiaryTagsMysqlTest` (1) — нормализация,
  замена в транзакции, фильтр по тегам, CAS; Vitest — `bestiaryPickerInput`, мок-фильтры по тегам,
  тест `gameApiSpawnBestiary`, сворачивание пачек. Полный Vitest: 400 файлов / 3027 тестов.

## 7. Критерии готовности B5

- Существо можно найти по тегу и заспавнить пачку из вкладки NPC и из диалога инициативы.
- Публикация между личной/общей/игровой областями — копирование через `publish`/`copyTo`, а не
  смена `scope`; lineage видна.
- Игроки не видят игровое существо; в бою они видят экземпляр существа как обычного NPC.
- Bestiary по-прежнему не знает про `game_session`, `game_battle`, боевые эффекты.
