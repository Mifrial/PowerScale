# План 01 — Игровое пространство правил через наследника

**Статус:** ~СДЕЛАНО~ — сверено с кодом 2026-11-20; PHP и Vue реализованы. Два дефекта, найденные ручной проверкой 2026-11-21 (схема dev-БД, ложный `changed_both`), исправлены; пользователь подтвердил корректную работу в браузере, повторный полный гейт зелёный (2026-11-21).
**Реализация:** ~PHP~, ~VUE~.
**Опираться на:** ~PHP~ (`IRuleSpaces::add` + `RuleSpaceWorldWriter::insertWorld` — форк состава и каталога; `getRevisionList`/`commitSelected` — голова и выборочная публикация; `ruleSpace.getRevision`/`commitDraft` — чтение и черновик; `RuleRevisionSpecGuard` — канон валидации; `SmartTableGateway::transaction` — вложенная транзакция), ~МОК~ (`RevisionImportDialog` + `revisionFileImportService.prepare` как образец асинхронного превью; `PublishService.prepareFromDiff` — уже подключённый валидатор публикации), ~НЕ ОСНОВА~ (текущие Vue-редакторы и моки Game — показывают UX, не контракт).

См.: [`rule-system.md`](rule-system.md), [`rulespace-plan-01.md`](rulespace-plan-01.md),
[`rulespace-plan-11-sections-vue.md`](rulespace-plan-11-sections-vue.md),
[`game-plan-01.md`](game-plan-01.md), [`game-system.md`](game-system.md),
[`character-plan-08.md`](character-plan-08.md), [`revision-file-plan-03.md`](revision-file-plan-03.md).

## 1. Постановка

В игре создаются правила: предметы и вариации рас (существа). Публиковать их в общее авторское пространство нельзя — ревизия растёт, и `needsCharacterMigration()` (`draft-front_1.2ds/.../Game/Utils/membershipRevision.ts:21–30`) сравнивает голое `revision !== gameRulesRevision`. Поскольку ревизия общая для всех игр, добавление правила для одной игры поднимает шум миграции у всех участников системы.

Требования:

1. Правила, созданные для игры, не попадают в основное пространство, в которое публикуются авторские правила.
2. Игровое пространство можно обновлять из основного, видя удаления, изменения, конфликты и ошибки валидации до публикации.

Решение: игра при создании получает **наследника** основного пространства (`inherit`, snapshot-copy). Всё остальное — штатные механизмы RuleSpace. Обновление — трёхсторонний мердж на фронте; результатом является черновик, публикуемый обычно.

Форк убирает шум миграции из авторского пространства, но **не из самой игры**: публикация в наследнике по-прежнему поднимает его ревизию и срабатывает у участников этой игры (§9).

## 2. Что не делается

- **Не** создаётся второй `Versioning`-репозиторий, новый тип правила или «in-game space» как отдельная сущность. Форк — уже существующий `IRuleSpaces::add(..., inheritFromSpaceId)`.
- **Не** меняется боевой контур, `game_npc`, участники боя, `character.migrate`, `CharacterRevisionRemap`.
- **Не** меняется формула `needsCharacterMigration()` и сравнение по голому номеру ревизии.
- **Не** делается поздний переход игры в другое пространство. `GameRecord.spaceId` неизменяем (`game-plan-01.md:12`), а кросс-пространственный remap персонажей и одобренных снимков — отдельная дорогая работа. Игра рождается в наследнике.
- **Не** добавляется серверная проверка результата мерджа, то есть валидация кандидата: валидатор на фронте уже есть (§7). **Но** добавляются два действия RuleSpace: чтение контекста `ruleSpace.getMergeContext` и запись продвинутой базы `ruleSpace.setMergeBase` (§6.1). Они нужны для авторизации чтения основного пространства и сохранения точки мерджа, а не для проверки результата.
- **Не** переписываются `bestiary-plan-01…05`: существа пока остаются отдельным модулем с материализованным листом. Объединение их с игровыми правилами — отдельная линия.

## 3. Общая схема

```text
основное пространство M, ревизия r
        │  IRuleSpaces::add(inheritFromSpaceId = M)  — атомарный форк внутри TX
        ▼
игровое пространство G, ревизия 1:
  - состав = keep(все version_id M@r)
  - каталог = copyInherited(M, r → G, 1)
  - merge_base_revision = r
        │
        ├─ игра создаётся сразу с spaceId = G, rulesRevision = 1
        │
        └─ обновление:
             ruleSpace.getMergeContext(G) → {base = M@merge_base_revision, source = M@latest,
                                              target = G@head, sourceRevision, mergeBaseRevision}
             → RuleSpaceMergeService → черновик G → PublishDialog → commitDraft → G@head+1
             → ruleSpace.setMergeBase(G, sourceRevision, mergeBaseRevision)
             → game.update(rulesRevision = G@head+1)
```

База мерджа — **M@merge_base_revision**, а не фиксированная G@1. При форке `merge_base_revision = inherited_revision = r`, и `M@r` по содержимому равна `G@1`. После каждого успешного мерджа база продвигается до головы `source`, из которой были взяты изменения. С фиксированной базой G@1 повторное изменение основным уже забранного правила давало бы ложный конфликт «изменено/изменено»: `target` хранит предыдущую версию источника, а база осталась на версии форка. Все срезы читаются внутренним фасадом по праву владения наследником. Поля `inherited_from_space_id`/`inherited_revision` остаются **неизменным** происхождением: первое нужно `getMergeContext`, чтобы найти родителя, второе — проверке запрошенной ревизии при форке; `merge_base_revision` — единственное поле, которое меняется после форка.

Игровое пространство — полная копия основного, поэтому ссылки из игровых правил на базовые (`damage_type`, характеристики, способности) резолвятся **внутри одного среза**: фронтовому валидатору не нужен кросс-пространственный резолвер.

## 4. PHP — происхождение наследника

`RuleSpaceWorldWriter::insertWorld` (`RuleSpaceWorldWriter.php:51–73`) уже знает и `$inheritFromSpaceId`, и `$sourceSlice->getRevision()->getRevision()` (`:66`), но никуда их не пишет. Для мерджа нужна базовая ссылка.

- `RuleSpaceMetaTable.php`: три nullable `IntField` — `inherited_from_space_id`, `inherited_revision`, `merge_base_revision`. Класс `IntField` сейчас не импортирован — добавить import. Необязательность задаётся через `FieldSettings::fromOptions([])` (пятый аргумент `IntField` — `$big`, а не nullable), граница `1`. Выбор `IntField`, а не `ReferenceField`: родитель может быть выключен, и внешний ключ здесь не нужен. `RuleSpaceSchema::install()` уже вызывает `updateTable()` для существующей таблицы (`RuleSpaceSchema.php:72–81`), отдельной миграции не требуется; `updateTable()` не бэкрофитит, старые строки получат `NULL`.
- `RuleSpaceRepository::add()` (`Repository/RuleSpaceRepository.php:48–65`) принимает три новых nullable аргумента и пишет их в строку. Значения известны на входе в `insertWorld`: `inherited_from_space_id = $inheritFromSpaceId`, `inherited_revision = $sourceSlice?->getRevision()->getRevision()`, `merge_base_revision = inherited_revision`. **Все три пишутся только если `$sourceSlice !== null` (форк действительно состоялся); иначе все `null`** — полузаполненных комбинаций быть не должно. Вызов `add()` (`RuleSpaceWorldWriter.php:60`) стоит до ветки наследования, но значения уже пришли параметрами, поэтому переставлять код не требуется.
- Обновление базы — отдельный метод репозитория `updateBySpaceId` (`RuleSpaceRepository.php:101`) с полем `merge_base_revision`; `inherited_*` он не трогает.
- `RuleSpaceRecord.php`: **`FIELD_NAMES` (`:21–30`) не расширяем** — иначе сломаются существующие ручные фикстуры `GameUnitTest.php:139–148` и `CharacterRuleSlicesTest.php:282–290`. Читаем новые колонки через `$fields[...] ?? null` новым приватным `requireNullableInt()` (образец — `ChatMemberRecord.php:163`). Добавляем три поля в конструктор (`:46–55`) и три геттера `getInheritedFromSpaceId(): ?int` / `getInheritedRevision(): ?int` / `getMergeBaseRevision(): ?int`. На записях без inherit — `null`/`null`/`null`.
- `RuleSpaces::add()` (`RuleSpaces.php:69–93`) меняет только внутренний вызов `insertWorld`: источник ревизии уже есть в `$sourceSlice`, отдельный параметр в сигнатуру `add()` не вводим.
- HTTP-карточка мира: `RuleSpaceViewAssembler::assembleSpace` (`Service/RuleSpaceViewAssembler.php:27–43`) добавляет `inheritedFromSpaceId`, `inheritedRevision` и `mergeBaseRevision`; на фронте — необязательные поля в `Dto/Space.ts:3–14` и в моке `Mock/mockSpaces.ts`. Иначе мердж не узнает, кто родитель.

## 5. PHP — создание игры с наследником

`IRuleSpaces` уже содержит **11** публичных методов (`add, get, getByCode, update, deactivate, getRevision, getRevisionList, findInRevision, getCatalog, commit, commitSelected`), с `phpcs:disable ... TooManyPublicMethods` (`IRuleSpaces.php:5,23`). Новый метод в интерфейс **не добавляем**; оба действия мерджа (`getMergeContext`, `setMergeBase`) живут в отдельных обработчиках RuleSpace (§6.1).

- Новый `game.createWithSpace` → `Action/CreateGameWithSpaceAction.php` + DTO `Dto/Action/CreateGameWithSpaceInput.php`. DTO повторяет поля `CreateGameInput`, кроме: `spaceId` → `inheritFromSpaceId`, `spaceCode` убран, `rulesRevision` → `inheritRevision` (это **ожидаемая голова родителя**, а не произвольная ревизия для форка: `RuleSpaces::add` всегда копирует текущую голову через `resolveInheritSlice`, поэтому поле служит оптимистической проверкой гонки — шаг 3 и проверка после `add()`). 12 параметров конструктора требуют тот же `phpcs:disable ... TooManyConstructorDependencies`, что и `CreateGameInput.php:5–6`.
- Сценарий `Service/GameSpaceFork.php` (4 зависимости: `IUserAccess`, `IRuleSpaces`, `GameHttp`, `ISmartTableGateway`):
  1. `$actor = $userAccess->requireKey(GamePermissionKeys::CREATE)` — тот же ключ, что у `game.create`.
  2. **Права на родителя:** `$parent = $ruleSpaces->get($inheritFromSpaceId)`; если `$parent->getOwnerId() !== $actor->getUserId()` и у актора нет `RuleSpacePermissionKeys::VIEW_ALL` (`Mifrial\Roleplay\RuleSpace\Service\RuleSpacePermissionKeys`) — `AUTH_DENIED`. Без этой проверки любой обладатель `game.create` мог бы клонировать чужое приватное авторское пространство. `RuleSpaceNotFoundException`/`RuleSpaceInvalidException` от `get()` и `getRevisionList()` переводить в `GAME_NOT_FOUND`/`GAME_INVALID` — явно описать в обработчике, а не оставлять сырой доменный код в HTTP-ответе.
  3. `$list = $ruleSpaces->getRevisionList($inheritFromSpaceId)`; пустой список → `GAME_INVALID` «родитель без ревизий» (иначе наследник останется с ревизией 0, а `Games::add` упадёт через `requireCode`). Если `inheritRevision !== $list[0]->getRevision()` — `GAME_INVALID`. Лента DESC, `$list[0]` — голова (`VersionedRepository.php:228,280–283`, `RuleSpaces.php:325–326`). Отдельно в тесте проверить случай «ревизии есть, указателя каталога нет»: `RuleSpaceCatalogRepository::getByRevision:44–57` тогда возвращает `RuleSpaceCatalog::empty()` и `copyInherited` молча скопирует пустое дерево секций. Обычные публикации идут через `RuleSpaces::commit` и указатель пишут, так что это защитный тест, а не отдельная ветка кода.
  4. Вся пара «форк + игра» оборачивается в `ISmartTableGateway::transaction()`. Вложенность поддерживается: `SmartTableGateway::transaction:82–95` при уже открытой TX просто выполняет замыкание (`:85–87`), поэтому внутренние транзакции `RuleSpaces::add` и `Games::add` не мешают.
     - `IRuleSpaces::add(code: 'game-' . bin2hex(random_bytes(8)), name: 'Игра: <name>', ownerUserId: $actor->getUserId(), description: $input->description ?? $input->shortDescription ?? '', inheritFromSpaceId)` — в проекте нет генератора UUID, используется случайная шестнадцатеричная строка; уникальность кода обеспечена `RuleSpaceRepository`. Пустая строка описания допустима (`StringField::castPresent` не требует непустоты).
     - Сразу после `add()` сверить `$record->getInheritedFromSpaceId()` и `$record->getInheritedRevision()` с запрошенными, а `$record->getMergeBaseRevision()` — с той же головой. Это закрывает гонку между шагом 3 и `add()`, где `resolveInheritSlice` берёт последнюю ревизию через `findLatestRevision` (`RuleSpaces.php:407–418`). Расхождение → `GAME_INVALID` внутри TX → rollback.
     - Собрать обычный `CreateGameInput` с `spaceId = $record->getId()`, `rulesRevision = 1`, `spaceCode = null` и вызвать `GameHttp::create()`. Проверки прав, лимитов и сборка карточки остаются штатными; `Games::add` через `GameWorldGate::requireCode:42–52` подтвердит, что мир активен и ревизия 1 существует. **Серверный `spaceCode` записывает `Games::add` (`Games.php:72–75`) из возврата `requireCode`** — сам гейт ничего не сохраняет, а `assertClientCode(null)` (`GameWorldGate.php:65–69`) проверку кода пропускает.
  5. Любой отказ после форка откатывает и игру, и пространство — сироты не остаётся.
- `game.create` (без форка) не меняется: старые игры продолжают жить в авторском пространстве.
- Регистрация: фабрика рядом с `module.config.php:322–324` и маршрут рядом с `:440–443`, плюс ожидание в `GamePortBootTest.php:26–37`. Требуется и публичный метод `GamePortFactory` для сборки `GameSpaceFork` (там уже есть приватные `smartTableGateway()` :411, `userAccess()` :612 и доступ к `IRuleSpaces` через `worldGate()` :651–658). Оба новых DTO — `final` + `implements IActionInput`, имена конструкторных параметров совпадают с ключами JSON (`Core/Kernel/README.md:112–117`, `ActionParameterBinder.php:108–168`). Конфигурационного соответствия «действие → право» нет: права проверяются в коде через `IUserAccess`, новый ключ и грант не нужны.
- Vue-часть обязательна: `Dto/CreateGameData.ts:10–12`, `GameForm.vue`, `GameApi.ts:120`, `Interface/IGameApi.ts:81`, `Mock/mockGameApi.ts:69`, `GameNewPage.vue:17`. Форма выбирает **родительское** пространство; `inheritRevision` — только его текущая голова (оптимистическая проверка), произвольную ревизию выбрать нельзя — сервер форкит всегда голову и при расхождении вернёт `GAME_INVALID`. `spaceCode` из формы больше не нужен; вызов `createGame` заменяется на `createGameWithSpace`. Без этого требование «форк при создании игры» не выполняется.

## 6. Vue — мердж

### 6.1 Контекст с бэкенда

`ruleSpace.getRevision` на основном пространстве проходит через `requireVisibleWorld` (`RuleSpaceHttpService.php:190,357–366`), а `publishedRead` по умолчанию `owner` (`RuleSpaceMetaTable.php:55–58`). Ведущий игры не является владельцем авторского пространства, поэтому напрямую загрузить `base`/`source` он не может. Добавляются **два действия**:

**`ruleSpace.getMergeContext` — чтение контекста:**

- `Action/GetMergeContextAction.php` + `Dto/Action/GetMergeContextInput.php` (`final`, `implements IActionInput`, ключ JSON `spaceId` игрового пространства) + `Service/RuleSpaceMergeContextService.php`. Отдельный сервис потому, что `RuleSpaceHttpService` уже имеет 6 зависимостей (`RuleSpaceHttpService.php:42–49`), то есть на пределе.
- Авторизация — `requireEditableWorld` (та же, что у `commitDraft`, `RuleSpaceHttpService.php:377–382`): если актор может публиковать в наследнике, он может прочитать срезы, из которых тот был создан.
- Сервис читает sidecar игрового пространства, отвергает не-наследника (`RULESPACE_INVALID`), и возвращает `{ base, source, target, inheritedFromSpaceId, inheritedRevision, mergeBaseRevision, sourceRevision }`, где `sourceRevision = getRevisionList(M)[0]->getRevision()`, `base = getRevision(M, mergeBaseRevision)`, `source = getRevision(M, sourceRevision)`, `target = getRevision(G, getRevisionList(G)[0]->getRevision())`. Срезы собираются через `RuleSpaceViewAssembler::assembleRevision`, каталог каждого среза — через `IRuleSpaces::getCatalog(spaceId, revision)`; чтение основного идёт через фасад `IRuleSpaces`, минуя HTTP-проверку видимости. Это осознанная возможность, вытекающая из владения форком, — зафиксировать в тесте.

**`ruleSpace.setMergeBase` — запись продвинутой базы:**

- `Action/SetMergeBaseAction.php` + `Dto/Action/SetMergeBaseInput.php` (`final`, `implements IActionInput`, ключи JSON `spaceId`, `revision`, `expectedMergeBase`) + `Service/RuleSpaceMergeContextService.php` (тот же сервис, второй публичный метод).
- Авторизация та же, `requireEditableWorld` на игровом пространстве; новых ключей прав не нужно.
- Проверки до записи: не-наследник → `RULESPACE_INVALID`; `revision < 1` или `revision > getRevisionList(M)[0]->getRevision()`, либо `getRevision(M, revision)` не резолвится → `RULESPACE_INVALID`; `revision < mergeBaseRevision` (попытка откатить базу) → `RULESPACE_INVALID`; текущее `mergeBaseRevision !== expectedMergeBase` → `RULESPACE_CONFLICT` (оптимистическая проверка параллельных мерджей). Успех → `updateBySpaceId(G, ['merge_base_revision' => revision])`.
- Вызывать фронтом **после успешного применения мерджа, до `game.update`**, с `revision = sourceRevision` и `expectedMergeBase = mergeBaseRevision` из ответа `getMergeContext`. Если черновик публиковался — сразу после `commitDraft`. Вызывать и когда изменений не было: иначе отклонённые добавления и отклонённые правки источника будут предлагаться при каждом следующем мердже. Ошибка здесь не отменяет уже опубликованный черновик (транзакции через HTTP нет): показываем ошибку, ближайший мердж может дать ложный конфликт из-за старой базы, но потери данных нет — пользователь повторяет запись базы или выбирает вариант вручную.

**Общее:**

- Регистрация — та же пара мест, что у любого действия RuleSpace: фабрики в `RuleSpace/module.config.php` `'ports'` (:26–60) и маршруты `'ruleSpace.getMergeContext'` / `'ruleSpace.setMergeBase'` с `['handler' => ..., 'csrf' => true]` в `'routes'` (:61–98); сборщик сервиса — метод `RuleSpacePortFactory` (приватные `ruleSpaces()` :111–119 и `userAccess()` :149–157 уже есть); ожидания добавить в `RuleSpacePortBootTest.php:19–25` (сейчас проверяет только `ruleSpace.getList`). Конфигурационного соответствия «действие → право» нет, новых ключей и грантов не требуется.
- Никакой серверной проверки корректности результата мерджа нет: `setMergeBase` сохраняет только номер использованной ревизии источника.

Отдельно, до мерджа, нужно починить существующее расхождение: бэкенд отдаёт ленту DESC (`VersionedRepository.php:281`, `assembleSpace` берёт `[0]` — `RuleSpaceViewAssembler.php:29`), а фронт берёт последний элемент — `spaceRevision.ts:108,111` и `RevisionFileImportService.ts:42`. Иначе последняя ревизия на реальном API окажется ревизией 1. Мок строит ленту ASC (`Mock/mockSpaces.ts:271`), поэтому баг мок-тестами не ловится; `GameForm.vue:68,76` уже берёт `[0]` и корректен с обоими порядками. Сам мердж после введения `getMergeContext` голову на фронте не резолвит.

### 6.2 Трёхсторонний diff

Сравнение — по **полному телу версии**, а не только по `spec`. Использовать `ruleDiffService.samePayload` (`Rule/Service/RuleDiffService.ts:28–53`, реэкспорт из `Role/init.ts:10`): он уже игнорирует `id`/`spaceId`/даты и глубоко сравнивает `type`, `name`, `description`, `spec`, `keywordIds`, `mechanics`, `active`, `contentStatus`, `contentNote`. Перед сравнением обнулить `catalogSection`/`catalogSortOrder` у обеих копий — размещение разбирается отдельно в §8, иначе перетаскивание карточки ложно покажется правкой правила. Томбстоны (`active = false`) считаются отсутствующими: они остаются в срезе как обычные пункты (`RuleSpaceCommitAssembler.php:178–198`). Идентичность тел означает «изменение уже забрано прошлым мерджем» — тогда конфликта нет.

| base | source | target | результат |
| --- | --- | --- | --- |
| — | добавлено | — | добавить версией из source |
| — | — | добавлено | оставить игровое правило |
| — | добавлено | добавлено | тела равны → оставить игровую запись target; иначе конфликт «добавлено в обеих» |
| есть | удалено | — | томбстон в черновике (удаление пришло из source) |
| есть | удалено | уже томбстон | ничего не писать |
| есть | удалено | изменено | конфликт «удалено в основном / изменено в игре» |
| есть | изменено | не тронуто | принять версию source |
| есть | не тронуто | изменено | оставить target |
| есть | изменено | изменено | тела равны → не конфликт; иначе конфликт |
| есть | не тронуто | удалено/отсутствует в target | оставить удаление: в черновик ничего не писать |
| есть | изменено | удалено/отсутствует в target | конфликт «изменено в основном / удалено в игре» |

«Удалено/отсутствует» в `source`/`target` — это либо томбстон с этим `code` (`active = false`, `RuleSpaceCommitAssembler.php:178–198`), либо полное отсутствие записи: так выглядит правило, добавленное в основном уже после форка и не забранное игрой. После продвижения базы такое правило есть в `base`, но в `G` его нет — это и есть нижние две строки таблицы; трактуем отсутствие как удаление, чтобы отклонённое добавление не предлагалось снова. «Не тронуто» — активная запись с телом, равным `base`. Для правил, добавленных после форка (`base = «—»`), ни активной записи, ни томбстона в `base` нет — это первые три строки таблицы.

### 6.3 Файлы и применение

- `Dto/RuleSpaceMergePreview.ts`, `Dto/RuleSpaceMergeConflict.ts`, `Dto/RuleSpaceMergeSectionChoice.ts` — формы превью.
- `Service/RuleSpaceMergeService.ts` — класс-сервис: `prepare(base, source, target): RuleSpaceMergePreview` по матрице §6.2. Секции уже внутри срезов; keywords нужны только диалогу для валидации (§7), в `prepare` их передавать не надо.
- `Service/Instance/ruleSpaceMergeService.ts` — синглтон; реэкспорт в `init.ts`.
- `Component/SpaceMergeDialog.vue` — на детальке игрового пространства («Обновить из основного»). Группы added/changed/removed/conflicts, выбор варианта по каждому конфликту, счётчики, состояния загрузки/ошибки и повтор через новый вызов `prepare` — по образцу `RevisionImportDialog.vue:80–117`.
- Применение: в `useRuleDrafts` пишем только `added ∪ changed` (`saveRules`) и `removedCodes` (`setRemovedCodes`), в `sectionCatalog.saveDraft` — только если `sameCatalog` показывает различие. Весь кандидат в localStorage не сохраняем: `PublishDialog.vue:129` отправляет как правила только `added + changed`, но удаления уходят отдельно `removedCodes` (`:137` → `spaceRevision.ts:131–146`), секции — отдельным аргументом (`:130–131`), квота хранилища не безгранична. Перед открытием диалога проверить и `drafts.hasDraft(gameSpaceId)` (`useRuleDrafts.ts:11`), и `sectionCatalog.isDirty(...)` (`Store/sectionCatalog.ts:36–41`): первый не видит черновик, состоящий только из правки секций. Порядок записи важен: `saveRules` (`Store/draftRules.ts:37–48`) **сливает** правила по `code`, а `setRemovedCodes` (`:84–93`) **заменяет** весь список удалений. Поэтому после `saveRules` берём `getRemovedCodes(gameSpaceId)` и передаём в `setRemovedCodes` объединение с удалениями мерджа — иначе прежние удаления черновика потеряются; `saveRules` уже убрал из удалений те коды, которые мердж вернул. `spaceId` у принимаемых правил привести к игровому.
- Дальше — штатный `PublishDialog` → `commitDraft`. Своего `commitDraft` нет. **После успешного применения** (была публикация или нет) диалог вызывает `ruleSpace.setMergeBase(gameSpaceId, sourceRevision, mergeBaseRevision)` (§6.1), затем, если был `commitDraft`, поднимает `rulesRevision` игры штатным `game.update` (`GameHttp.php:138–163`), подставив новую голову наследника из ответа `commitDraft`; `spaceId`/`spaceCode` игры не меняются, `requireCode` подтвердит ревизию. Без этого шага участники не увидят правила: `needsCharacterMigration()` читает `game.rulesRevision`, а не голову пространства. Диалог получает `gameId` prop'ом и загружает полную карточку через `game.get`: `UpdateGameInput.php:36–50` содержит 14 обязательных полей (`id` + все поля create), поэтому отправить «только новую ревизию» нельзя — `ActionParameterBinder` (`Core/Kernel/README.md:112–117`) не соберёт вход. Отправляем карточку без изменений, кроме `rulesRevision`; `assertSameWorld` (`GameHttp.php:299–306`) подтвердит неизменность `spaceId`/`spaceCode`. Если по UX карточку получить неоткуда — шаг перенести на детальку игры, но тогда требование «автоматически после публикации» не выполняется; зафиксировать при реализации.

## 7. Валидация в момент выбора конфликта

`PublishService.prepareFromDiff` (`PublishService.ts:31–42`) **уже вызывает** `ruleValidationService.validateCatalog` и передаёт `problems`/`spaceErrors` в `PublishDialog`, который блокирует публикацию через `hasPublishProblems` (`PublishDialog.vue:60,124`). Проверки внутри `RuleValidationService.ts:61–97`: ссылки, формат кода, структуры `spec`, циклы видов/языков/этносов, формулы. Экспорт из `Role/init.ts:8` есть; `RuleSpace/init.ts:7` уже импортирует этот модуль, нового цикла зависимостей не возникает.

Диалог мерджа добавляет **раннюю обратную связь на этапе выбора**, а не новую проверку:

1. После каждого выбора собрать полный кандидат `Rule[]` — все **активные** правила игрового пространства после мерджа, без томбстонов (иначе валидатор ругается на удалённые карточки). Диалог сам грузит keywords (`useKeywords().fetchTags`, как `PublishDialog.vue:89–91`); `CatalogValidationResult` содержит только `items` и `spaceErrors`.
2. `const result = ruleValidationService.validateCatalog(candidateRules, keywords)`.
3. Под строкой конфликта показывать только `result.items` с этим `ruleCode`. `blockingMessagesForRule` (`RuleValidationService.ts:99–104`) добавляет к ним **все** `spaceErrors`, поэтому использовать его для строк нельзя — циклы будут продублированы по каждой строке. `spaceErrors` выводим одним блоком.
4. Для отсечения унаследованного шума один раз считаем валидацию `target` до мерджа (те же активные правила без томбстонов) и блокируем применение только сообщениями, которых в базовом варианте не было; тождество сообщений — пара `(ruleCode, message)`. Унаследованные показываем как существующие и **не блокируем применение мерджа**, но финальная публикация по-прежнему блокируется `PublishDialog` любыми `spaceErrors` — это прежнее состояние пространства, а не регрессия мерджа.
5. Серверный валидатор (`RuleRevisionSpecGuard`) остаётся финальным гейтом при `commitDraft`.

## 8. Секции каталога

`copyInherited` на форке уже копирует дерево секций (`RuleSpaceCatalogBinder.php:66–75` через `RuleSpaceWorldWriter.php:64–69`), так что игровые правила попадают в свои секции без новой работы. При мердже секции идут по той же матрице §6.2 с `code` секции в роли ключа:
- изменены только в source — принять, только в target — оставить;
- добавлены в обеих с одним кодом и разным содержимым — конфликт;
- удалены в source — убрать из черновика сами секции и размещения правил в них, если в target не создавались новые; созданные в игре секции сохранить;
- изменены в обеих — показать два варианта дерева с явным предупреждением, что выбор целого дерева может потерять игровые секции.

Пустых правок секций не писать: `sameCatalog` определена в `Service/AbilitySectionTreeService.ts:118–120`, вызывается через `Store/sectionCatalog.ts:36–41` (`isDirty`); пример сравнения — `revision-file-plan-03.md:52`.

## 9. Что остаётся из миграций

Сравнение в `needsCharacterMigration()` не меняется, но оно читает **`game.rulesRevision`**, а не голову пространства (`membershipRevision.ts:21–30`). Публикация в наследнике поднимает ревизию часов; поле игры — отдельное и обновляется через `game.update` (`GameHttp.php:138–163`). Как и в текущей схеме, радиус шума — одна игра, а не все персонажи системы. Шаг обновления `game.rulesRevision` после публикации добавлен в §6.3 — это единственная автоматическая связка между ревизией наследника и карточкой игры; само по себе повышение ревизии часов поле игры не трогает.

Если позже понадобится убрать и этот шум — отдельный шаг: метка `contract_revision` на ревизии (наследуется, если diff только добавочный) и сравнение персонажем её, а не голого номера. В этот план не входит.

## 10. Тесты

**PHP (suite `rulespace` + `game`):**

- `RuleSpaceRecord` — `fromNormalized` с тройкой происхождения, без неё (старые фикстуры) и с `null` в новых колонках.
- mysql `RuleSpaces::add` — inherit пишет `inherited_from_space_id`/`inherited_revision`/`merge_base_revision`, причём две ревизии равны; обычный `add` — `null`/`null`/`null`; `insertWorld` берёт ревизию из `$sourceSlice`.
- `RuleSpaceViewAssembler::assembleSpace` — новые поля в карточке.
- `CreateGameWithSpaceAction`/`GameSpaceFork`: форк даёт ревизию 1 с составом и секциями источника; игра получает `spaceId` наследника и ревизию 1; запрос не с последней ревизией и родитель без ревизий → `GAME_INVALID`; приватный родитель чужого владельца без `space.view_all` → `AUTH_DENIED`; без ключа `game.create` → `AUTH_DENIED`; обычный `game.create` не создаёт пространство; отказ `create` откатывает форк (проверить в одной TX).
- `ruleSpace.getMergeContext`: не-наследник → `RULESPACE_INVALID`; без прав на игру → `AUTH_DENIED`; возвращает `base = M@mergeBaseRevision`, `source = M@sourceRevision`, `target = G@head`, плюс оба номера; чтение приватного родителя по праву владения наследником разрешено. После `setMergeBase` база в ответе сдвигается.
- `ruleSpace.setMergeBase`: меняет только `merge_base_revision`, `inherited_*` неизменны; не-наследник → `RULESPACE_INVALID`; `revision` вне диапазона или меньше текущей базы → `RULESPACE_INVALID`; несовпадение `expectedMergeBase` → `RULESPACE_CONFLICT`; без прав → `AUTH_DENIED`.
- Регистрация: `GamePortBootTest` и `RuleSpacePortBootTest` ожидают новые действия (два в RuleSpace); фабрики `GamePortFactory`/`RuleSpacePortFactory` собираются, `csrf` включён.

**Vue (`npx vitest run <файл>`):**

- `RuleSpaceMergeService`: все случаи матрицы §6.2, включая добавление в обеих сторонах, удаление в обеих, уже установленный томбстон, удаление + локальную правку, а также удаление в игре при неизменённом и при изменённом основном правиле (две новые нижние строки); совпадение **полного тела** не даёт ложного конфликта, расхождение только в `name`/`keywordIds`/`active` даёт конфликт. Отдельный тест на продвигаемую базу: после «забрать B1, база → r+1» повторный мердж с `source = B2` и `base = r+1` не даёт конфликта (с фиксированной базой G@1 он бы дал).
- Интеграция с валидацией: выбор, ломающий ссылку, даёт сообщение в строке и блокирует применение; унаследованные `spaceErrors` не блокируют; томбстоны не попадают в кандидат.
- `spaceRevision.resolveLatestRevision` и `RevisionFileImportService.loadLatest` — берут `[0]` DESC-ленты.
- `GameApi.createGameWithSpace` — шлёт `game.createWithSpace` и не шлёт `spaceCode`.
- После успешного применения мерджа (в том числе без публикации) вызван `setMergeBase(sourceRevision, mergeBaseRevision)`; после публикации дополнительно `updateGame` с полной карточкой игры и новой головой наследника. При черновике только по секциям (`sectionCatalog.isDirty`) мердж не применяется. `setRemovedCodes` получает объединение прежних удалений с удалениями мерджа.

**Ручная проверка пользователя:** форк при создании игры, добавление предмета в игровое пространство, мердж с конфликтом способности и с удалённым в основном правилом, повторный мердж (не должно быть ложных конфликтов), публикация черновика и подъём `rulesRevision` игры (участники видят миграцию). Полный прогон (`bash tools/test-full.sh`) — только после подтверждения пользователя.

## 11. Документация и карты

- `composer maps` из `www/mifrial` пересобирает `doc-index.json` и карточки `module-map`; на момент сверки 2026-11-20 карты уже пересобраны, `composer docs-check` и `composer maps-check` проходят. После правок плана перед коммитом пересобрать карты повторно и снова прогнать обе проверки. Generated-файлы руками не править.
- После реализации — короткие вставки в `game-system.md` (игра создаёт своё пространство правил) и `rule-system.md` (форк + обновление из основного), без переписывания канона.

## 12. Журнал решений

| Дата | Решение |
| --- | --- |
| 2026-11-20 | Игровое пространство — наследник основного, создаётся в момент создания игры; поздний переход отвергнут. |
| 2026-11-20 | Мердж — трёхсторонний по `code`, выполняется на фронте и заканчивается штатным черновиком. База — `M@merge_base_revision`: на форке равна `M@r` (≡ `G@1`), после публикации продвигается до использованной головы источника. |
| 2026-11-20 | Валидация кандидата — существующий `RuleValidationService.validateCatalog` через `PublishService`; серверной проверки результата нет. |
| 2026-11-20 | Чтение срезов родителя для мерджа — отдельный `ruleSpace.getMergeContext`, авторизованный правом редактирования игрового пространства; прямое `ruleSpace.getRevision` на основном пространстве непригодно из-за `requireVisibleWorld`. |
| 2026-11-20 | Форк и создание игры идут в одной внешней транзакции: вложенность `SmartTableGateway` поддерживается, сирота-пространство не допускается. |
| 2026-11-20 | Bestiary и игровые правила — разные линии до отдельного решения об объединении. |
| 2026-11-20 | Владелец наследника — только ведущий; со-ведущие не портируются. |
| 2026-11-20 | `inherited_*` пишутся только при новых форках; бэкрофит старых пространств не делается. |
| 2026-11-20 | «Обновить из основного» — только на детальке игрового пространства. |
| 2026-11-20 | После публикации мерджа `game.rulesRevision` поднимается автоматически через `game.update`. |
| 2026-11-20 | Продвигаемая база мерджа хранится в `merge_base_revision`; запись — отдельным `ruleSpace.setMergeBase` с оптимистической проверкой `expectedMergeBase`, чтобы не было ложных конфликтов при повторном обновлении того же правила. |
| 2026-11-20 | Реализация PHP и Vue выполнена: sidecar, `game.createWithSpace`, два действия RuleSpace, трёхсторонний мердж, диалог и автоподъём `game.rulesRevision`; частичные гейты зелёные. |
| 2026-11-21 | По явной просьбе пользователя запущен `bash tools/test-full.sh`: static=0, backend=0 (1962 теста, 29938 проверок, 1 пропуск), frontend=0 (395 файлов, 3013 тестов). План был переведён в `~СДЕЛАНО~` преждевременно. |
| 2026-11-21 | Ручная проверка выявила `SCHEMA_MISMATCH` на dev-БД: карта `RuleSpaceMetaTable` получила три колонки, а физическая схема не применялась. Данные space 13 целы (74 ревизии, 55406 элементов); лечение — `php bin/setup.php` на dev-БД. Полный гейт не поймал это, поскольку использует отдельную `powerscale_test`. Правило: после изменения карты таблицы прогонять setup на dev-БД до проверки в браузере. |
| 2026-11-21 | Ручная проверка выявила ложный `changed_both`: `RuleSpaceMergeService.classify()` сравнивал source с target, а не с базой, из-за чего правка только в игре выглядела двусторонним конфликтом. Добавлена проверка «source == base → конфликта нет, остаётся игровая версия» и регрессионный тест; частичные гейты зелёные. |
| 2026-11-21 | В диалог мерджа добавлены «глазики» просмотра обеих версий правила через существующий `RuleSlider`; `SlidePanel` получил настраиваемый `zIndex` (слайдер поверх диалога) и отступы у иконок. |
| 2026-11-21 | Пользователь подтвердил корректную работу в браузере; повторный `bash tools/test-full.sh`: static=0, backend=0 (1962 теста), frontend=0 (395 файлов, 3014 тестов). Изменения закоммичены. |

## 13. Бывшие открытые вопросы (решено 2026-11-20)

- **Права:** только владелец-ведущий. Со-ведущие (порт `IBestiaryGameScope`) в эту задачу не входят: владелец наследника может редактировать и мержить, остальные — нет.
- **Происхождение:** бэкрофит не делается. Реальных игр ещё нет, поэтому все новые игры рождаются с корректной тройкой `inherited_*`/`merge_base_revision`; старые авторские пространства остаются с `null`/`null`/`null`. Прописывать им «родителя» было бы ошибкой — у авторского пространства его нет; для бывших наследников из разработки при необходимости это отдельный ручной шаг, в план не входит.
- **UI:** «Обновить из основного» только на детальке игрового пространства. В списке игр кнопки нет.
- **Ревизия игры:** после публикации мерджа `game.rulesRevision` поднимается автоматически (§6.3). Ручной `game.update` остаётся доступным, но больше не является обязательным продолжением мерджа.

## 14. Документы захода

[`rule-system.md`](rule-system.md), [`game-system.md`](game-system.md), [`game-plan-01.md`](game-plan-01.md),
[`rulespace-plan-01.md`](rulespace-plan-01.md), [`rulespace-plan-11-sections-vue.md`](rulespace-plan-11-sections-vue.md),
[`character-plan-08.md`](character-plan-08.md), [`revision-file-plan-03.md`](revision-file-plan-03.md),
[`draft-front_1.2ds/frontend-rules.md`](../../draft-front_1.2ds/frontend-rules.md),
[`docs/tr/php-coding-standards.md`](php-coding-standards.md).
