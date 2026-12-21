# Технические требования PowerScale

**Статус:** канонический индекс, 2026-08-30.

## Назначение

Этот файл задаёт карту текущего ТР. Подробные контракты разделены по доменам; старый монолитный текст и отменённые варианты находятся в [`history.md`](history.md).

## Приоритет источников

При расхождении используем следующий порядок:

1. код и тесты;
2. действующие правила frontend в `draft-front_1.2ds/frontend-rules.md`;
3. принятые решения в [`decisions.md`](decisions.md);
4. исторические спеки и старый текст ТР.

`OPEN` — контракт не подтверждён и не должен выдаваться за реализованный. `DEFERRED` — вопрос сознательно отложен. Ни код, ни спеки, ни этот индекс не изменяются автоматически из-за находки аудита.

## Канонические документы

- [Архитектура](architecture.md) — модули, таблица рёбер DAG, поверхность и CODE_GAP границ.
- [План Core/UI 1: режимы client/server для грида](core-ui-grid-plan-01-server-mode.md) — сделано; `useGridData`; Keyword/Mechanic/templates на client.
- [План Core/UI 2: Users/Groups на useGridData](core-ui-grid-plan-02-user-lists.md) — сделано; Users/Groups на `useGridData` server; без PHP sort; дальше Logger 4.
- [План Core/UI 3: вложенная навигация](core-ui-navigation-plan-01.md) — план; один реестр `menuSection`/`menuItem`; роли не в меню.
- [SmartTable](smarttable.md) — доступ к данным, Basic, `DEC-078`. Версионность — не ST, `DEC-080`.
- [Нарезка SmartTable](smarttable-roadmap.md) — планы реализации SmartTable.
- [План 1: соединение](smarttable-plan-01-connection.md) — Illuminate MySQL из `local.php`.
- [План 2: поля Basic](smarttable-plan-02-fields.md) — типы, getMap, hydrator-заготовка.
- [План 3: CRUD](smarttable-plan-03-crud.md) — open, строка, транзакция, DDL.
- [План 4: getList](smarttable-plan-04-getlist.md) — filter / sort / page / select.
- [План 5: multiple](smarttable-plan-05-multiple.md) — mfv и contains; reference отдельно.
- [План 5b: reference](smarttable-plan-05-reference.md) — INT+FK, restrict / setNull / none.
- [План 6: индексы](smarttable-plan-06-indexes.md) — indexed/unique из FieldSettings.
- [План 7a: force DDL](smarttable-plan-07-force-ddl.md) — forceUpdateTable / deleteTable.
- [План 7b: словарь](smarttable-plan-07-dictionary.md) — мета-таблицы и runtime DDL.
- [План 8: кэш](smarttable-plan-08-cache.md) — TTL getById/getList и теги после commit.
- [План 9: DDL vs прогон](smarttable-plan-09-migrations.md) — прогон модулей не в SmartTable.
- [План Kernel 1: setup](kernel-plan-01-setup.md) — установка/обновление модулей, граф `reference`, CLI.
- [План Kernel 2: DTO action](kernel-plan-02-action-input.md) — сделано; `IActionInput` в binder, Optional-поля.
- [План 10: ворота Basic](smarttable-plan-10-gates.md) — сверка канона v1, Basic закрыт.
- [План 13: DateTime now](smarttable-plan-13-datetime-now.md) — `default` sentinel «сейчас» на datetime.
- [План 14: путь reference](smarttable-plan-14-reference-path.md) — `reference` на `id` цели; путь в getList без JOIN.
- [План 15: BIGINT и cascade](smarttable-plan-15-bigint.md) — `IdField::big()`, `type: bigint`, `onDelete: cascade`.
- [План 16: составной unique](smarttable-plan-16-composite-unique.md) — `defineUniqueKeys()`; словарь `unique_keys`; не флаг поля.
- [План 17: агрегат](smarttable-plan-17-aggregate.md) — `aggregate` / `GROUP BY`; `CountField` / `SubqueryValue`; не JOIN; блокер Chat 5.
- [План 18: срез и addMany](smarttable-plan-18-slice-batch.md) — getList max 10000; `addMany`; блокер Versioning 1.
- [План 19: addMany + mfv](smarttable-plan-19-addmany-mfv.md) — sidecar в пачке; вложенная TX; блокер Rule 1.
- [План 20: linkset](smarttable-plan-20-linkset.md) — `LinkSetField`, 1:N, не hop; `reference` остаётся hop.
- [User (backend)](user.md) — учётка; сессия в Auth.
- [Нарезка User](user-roadmap.md) — планы модуля User.
- [План User 1: учётка](user-plan-01-account.md) — таблица `user`, фасад `IUserAccounts`, без HTTP.
- [План User 2: группы](user-plan-02-groups.md) — членство, ключи прав, bypass.
- [План Auth 1: сессия](auth-plan-01-session.md) — cookie, `user_identity`, login/register, seed групп.
- [План Auth 2: политика и сброс](auth-plan-02-password-flow.md) — сделано; remember, политика в БД, start/final reset, `setPassword`, право `auth.user.edit`.
- [План Auth 3: сброс через Mail](auth-plan-03-mail-reset.md) — сделано; `MailPasswordResetNotifier` + seed `auth.password_reset`; не SMTP.
- [Нарезка хвостов Guest / члены](core-tails-roadmap.md) — Guest и страница `getMembers` сделаны.
- [План Auth 4: гость](auth-plan-04-guest.md) — сделано; сессия без `user_id`.
- [План User 6: страница членов](user-plan-06-members-page.md) — сделано; `userGroup.getMembers` `{ items, total }`.
- [План User 7: unique членства](user-plan-07-member-unique.md) — `UNIQUE (user_id, group_id)`; без `member_key`.
- [План User 8: memberCount](user-plan-08-member-count-aggregate.md) — `getCountsByGroupIds` через `aggregate`; не страницы по 500.
- [План Agent 1: тик](agent-plan-01-tick.md) — таблица `agent`, `IAgents`, CLI `bin/agent.php`.
- [План Mail 1: очередь](mail-plan-01-queue.md) — `mail_event` / `mail_template` / `mail_job`, плейсхолдеры, flush.
- [План Logger 1: узкий логер](logger-plan-01.md) — сделано; таблица `log`, адаптер `ILogger`; не audit.
- [План Logger 2: куда писать](logger-plan-02.md) — сделано; mail job failed; CLI setup/agent.
- [План Logger 3: логер в site config](logger-plan-03.md) — сделано; class-string в `local.php`; extra `ILogger`; Kernel не импортирует Logger.
- [План Logger 4: просмотр журнала](logger-plan-04-view.md) — сделано; `logger.findPage`/`get`, Vue `/admin/logs` на `useGridData` server; не audit.
- [План Logger 5: даты на экране журнала](logger-plan-05-vue-datetime.md) — TODO; unix `createdAt` как дата/время и рабочий фильтр периода; HTTP не трогать.
- [Нарезка Chat](chat-roadmap.md) — `Messages/Chat`: фасад → HTTP → SSE → Vue → visibility.
- [План Chat 1: таблицы и фасад](chat-plan-01.md) — `IChats`; без HTTP/SSE.
- [План Chat 2: HTTP commands](chat-plan-02.md) — `chat.getChats` / `findMessagePage` / `sendMessage` / `markChatRead`; lazy + маршруты.
- [План Chat 3: SSE sync](chat-plan-03.md) — `/api/chat/sync`; кадр как HTTP; не action.
- [План Chat 4: Vue real](chat-plan-04.md) — `Engine.openSse`; unix; не `chat.sync` action.
- [План Chat 5: visibility](chat-plan-05.md) — аудитория `all`/`users`; unread/preview через `aggregate`; не `forRole`.
- [План Chat 6: создать host](chat-plan-06.md) — `addPrivate` / `addGroup` HTTP+UI; inbox/SSE — все чаты членства, без allowlist по `type`.
- [Нарезка личных заметок](notes-roadmap.md) — `Messages/Notes`: таблица `note` → фасад → HTTP → Vue → Character/Game; Map отложен.
- [План Notes 1: вынос Inline](notes-plan-01-inline-extract.md) — `Messages/Inline`; Chat реэкспортирует, доменных модулей не знает.
- [План Notes 2: хранение и HTTP](notes-plan-02-storage-http.md) — схема `note`, `INotes`, 8 действий `note.*`, MySQL/HTTP-тесты.
- [План Notes 3: Vue](notes-plan-03-vue.md) — API/mock, `NotesWorkspace`, `NotesSlider`, `/notes`, реестр хостов.
- [План Notes 4: Character и Game](notes-plan-04-character.md) — `owner_notes`/`personalNotes` сняты, слайдер на страницах хостов.
- [План Notes 5: inline-ссылки](notes-plan-05-entity-links.md) — персонаж/НПС в заметке открывает полную деталку в слайдере; Notes не знает домена.
- [План Cache 1: драйвер](cache-plan-01.md) — `Core/Cache`, `ICacheStore`; TTL ≤ 30 суток; ST и Versioning — политики.
- [Нарезка Versioning](versioning-roadmap.md) — `Versioning/Space`: кластер; хвост часов в Rule 1.
- [План Versioning 1: кластер и фасад](versioning-plan-01.md) — сделано; `vt_note`; TTL среза 30 суток.
- [Нарезка Rule](rule-roadmap.md) — Keyword → Mechanic → Rule → RuleSpace 1–6 → Vue-имя → HTTP справочников.
- [План Keyword 1](keyword-plan-01.md) — каркас `Roleplay/Keyword` под Rule.
- [План Keyword 2: HTTP](keyword-plan-02.md) — публичка `keyword.*` сделана.
- [План Keyword 3: Vue-модуль](keyword-plan-03.md) — папка `Roleplay/Keyword`; URL `/admin/keywords` без смены.
- [План Mechanic 1](mechanic-plan-01.md) — каркас `Roleplay/Mechanic` под Rule; HTTP — план 2; модуль не закрыт (нет Engine).
- [План Mechanic 2: HTTP](mechanic-plan-02.md) — публичка `mechanic.*` сделана; Vue-папка — план 3.
- [План Mechanic 3: Vue-модуль](mechanic-plan-03.md) — папка `Roleplay/Mechanic`, Binding, Engine; URL `/admin/mechanics` без смены.
- [Нарезка PHP Engine Mechanic](mechanic-roadmap.md) — `runEvent` в процессе, `purchase_surcharge`; без HTTP `mechanic.run`.
- [План Rule 1: кластер](rule-plan-01.md) — `Roleplay/Rule`; `rule*`; Reference на Keyword/Mechanic; generic body Versioning.
- [План Rule 2: поверхность init](rule-plan-02-init-surface.md) — Constant/Value публичны (`DEC-082`); `Rule/init` без барреля констант и без SFC/`defineAsyncComponent`; композабл-фасады в `init` по-прежнему тянут vue.
- [Нарезка магии и заклинаний](spell-roadmap.md) — inventory `AI.html`, representative slice, изучение в редакторе персонажа; полный каталог и runtime каста остаются `DEFERRED` до прохождения срезов.
- [Нарезка редакционного прохода каталога](rule-content-roadmap.md) — `contentStatus` / `contentNote`, пачки по 10, очередь runtime; не подгонять Game под сырой мок.
- [План RuleSpace 1: оператор](rulespace-plan-01.md) — sidecar мира, inherit `keep`, без HTTP.
- [План RuleSpace 4: HTTP](rulespace-plan-04.md) — `ruleSpace.*` в RuleSpace; JSON-вид; без прав шага 8.
- [План RuleSpace 5: права](rulespace-plan-05.md) — `space.create` / `view_all` / `edit_all` на HTTP; `owner_id` sidecar.
- [План RuleSpace 6: секции](rulespace-plan-06.md) — `section_version` + указатель на ревизии; каталог-only через all-keep часов.
- [План RuleSpace 10: Vue](rulespace-plan-10.md) — папка `Roleplay/RuleSpace`, клиент `ruleSpace.*`; URL `/space` без смены.
- [План RuleSpace 11: редактор секций](rulespace-plan-11-sections-vue.md) — Vue-дерево каталога в RuleSpace; draft local; не отдельный модуль.
- [Нарезка файла ревизии](revision-file-roadmap.md) — импорт/экспорт JSON на клиенте; коды на границе; без HTTP файла.
- [План файла ревизии 1](revision-file-plan-01.md) — формат v3, parse/serialize, без внутренних id.
- [План файла ревизии 2](revision-file-plan-02.md) — экспорт опубликованного среза в v3 сделан; used keyword/mechanic; без HTTP файла.
- [План файла ревизии 3](revision-file-plan-03.md) — импорт v3 в черновик сделан: preview, секции, latest, тройка при draft; не commitDraft.
- [План файла ревизии 4](revision-file-plan-04.md) — upsert used keyword/mechanic из снимков файла сделан; затем overlay шага 3.
- [План User 3: HTTP учётки](user-plan-03-http.md) — `user.*`, актор запроса, `user.create` в Auth.
- [План User 4: HTTP групп](user-plan-04-groups-http.md) — `userGroup.*`, `memberCount`, subset ключей.
- [План User 5: выправить контракт](user-plan-05-no-catalog-dump.md) — сделано; `findPage`, JSON-вид, Vue.
- [Система правил](rule-system.md) — RuleType, ревизии, каталог, ресурсы и публикация.
- [Система персонажей](character-system.md) — версии, membership, validation; полный пересчёт листа (`Character` Runtime, `sheet.characteristics`, `resources[].base` + `bonuses`); Game только generic ops.
- [Нарезка Character backend](character-roadmap.md) — actual state; save только после серверного build и validation; Engine — `runEvent`, не весь лист.
- [План Character 1: контракт](character-plan-01.md) — выборы, свои лимиты, `grantedBy`/`studyPairId`, валидатор; спеки без отмашки не готовы.
- [План Character 2: каркас](character-plan-02.md) — actual storage, `ICharacters` без save; видимость JSON+`is_public`; `BACKEND_OPEN`.
- [План Character 3: срез ревизии](character-plan-03.md) — `ICharacterRuleSlices` через `IRuleSpaces`; keyword codes; `BACKEND_OPEN`.
- [План 15: модельки, база и наборы](character-plan-15-modelki-baza-standee.md) — `Roleplay/Standee`; высота из листа, база тела, админка и импорт кадров.
- [Система игр](game-system.md) — игра, бой, абстрактное движение, overlay, инвентарь и экономика.
- [Нарезка карточных столов](cards-roadmap.md) — группа `Cards`, общий стол на несколько систем правил; DKI — первая, без механики.
- [План состояний 1: универсальная модель](state-model-plan-01-universal-states.md) — тиковый конвейер, параметры экземпляра, `state_modify`, формульный контекст; без фоллбэков.
- [План Game 34](game-plan-34.md) — ручная правка листа в сессии (`game.manualSheet`).
- [План Game 35](game-plan-35.md) — один журнал `game_command`.
- [Система локаций сцен](scene-system.md) — authoring-слой `SceneLocation`/`SceneBoard`, снимок и контракт копирования в Game.
- [Рендерер локаций сцен](scene-renderer.md) — PixiJS v8/WebGL, слои, камера, hit-test и инстансинг.
- [План локаций 1](scene-plan-01.md) — authoring-срез: список, редактор, сохранение.
- [Кодекс мира](lore-system.md) — миры, дерево разделов, статьи с inline-ссылками, видимость и файл `powerscale.lore`.
- [План кодекса 1](lore-plan-01.md) — backend, файл мира, читалка и редактор.
- [План кодекса 2](lore-plan-02-inline-links.md) — inline-ссылки статей в заметках и чатах.
- [Система battleground](battleground-system.md) — `GameScene`, occupancy, LOS и движение; authoring-слой локаций вынесен в [`scene-system.md`](scene-system.md).
- [Система Chat](chat-system.md) — host, attachments и plugin-контракты. PHP — [`chat-roadmap.md`](chat-roadmap.md).
- [Пользователи и авторизация](auth-system.md) — профили, группы, права и сессии.
- [Интерфейс и уведомления](ui-system.md) — UI-разделы, frontend-паттерны и незавершённые backend-контракты.
- [Система тем](theme-system.md) — токены, контраст, деривация, модель темы, хранение и аудит цветов.
- [Сквозные переходы](cross-domain.md) — границы Rule→Character→Game→Chat и GameScene→бой; события и concurrency.
- [Актуальные решения](decisions.md) — реестр решений с уникальными ID.
- [История](history.md) — отменённые модели, старые планы и отложенные вопросы.
- [Карта миграции](migration-map.md) — соответствие разделов старого монолита новым документам.
- [Статусы и владельцы контрактов](contract-status.md) — классификация, canonical owners, evidence и карта доверия стабильных модулей Core.
- Карты входа стабильных Core-модулей — `README.md` внутри `www/mifrial/modules/Core/{Kernel,SmartTable,Event,Cache,Auth,Logger}`.
- [Модель данных](data-model.md) — legacy-backed schema requirements и backend status.
- [Матрица статусов claims](migration-claims-status.md) — независимые статусы источника, реализации и документа.
- [Индекс evidence](migration-evidence-index.md) — exact source paths и symbols для claim verification.
- [Inventory parent claims](migration-parent-inventory-2026-08.md) — полный список 56 исходных parent claims.
- [Inventory atomic evidence](migration-evidence-inventory-2026-08.md) — проверяемый перечень evidence для atomic claims.
- [Реестр claims](migration-claims.md) — legacy ranges, owners, evidence и dispositions.
- [Отчёт миграции](migration-report.md) — покрытие, cross-domain проверки и исключения.

## Обзор сущностей (DEC-006)

Текущие сущности: пользователь и группы (права суммируются); правило с глобальным ID; пространство с scoped numeric `revision` и immutable `publishedAt`; персонаж, привязанный к `(spaceId, revision)`; игра на той же ревизии. Старые формулировки версии как `created_at` timestamp, A.B.C пространства и `rules_version_at` как внешний selector — [`history.md`](history.md).

Наследование пространств — snapshot-copy независимых копий. Публикация создаёт новую версию того же `rule_id` в целевом пространстве с diff. Удаление — marker-version `active=false`. Выборочная публикация — `DEC-015`.

Полная классификация фрагментов legacy: [`../review/tr-reconciliation-2026-08.md`](../review/tr-reconciliation-2026-08.md).

## Общие ограничения

- Документы описывают подтверждённый текущий контракт, а не желаемую архитектуру.
- Backend-гипотезы помечаются `OPEN`.
- Полный каталог магии и runtime сотворения — `DEFERRED`; срез путей и изучение листа — [`spell-roadmap.md`](spell-roadmap.md).
- Редакционные статусы контента и runtime-поддержка независимы.
- Исправления кода, frontend-правил и дизайн-спек выполняются отдельными задачами после явного решения.

## Связанные материалы

- [Карта документации](doc-index.md) — статусы, слои реализации и связи всех документов `docs/`.
- [Реестр модулей](module-map/index.md) — карточки модулей: контракты, маршруты, зависимости, планы со статусами.
- [Legacy archive](history/TR-legacy-2026-08.md) — неизменяемая копия исходного монолитного ТР.
- [Baseline первого прохода](migration-baseline-2026-08.md).
- [Baseline второго прохода](migration-baseline-second-2026-08.md).
- [Baseline корректирующего прохода](migration-baseline-correction-2026-08.md).
- [Baseline полной трассировки](migration-baseline-traceability-2026-08.md).
- [Baseline точечной доработки](migration-baseline-pass2-2026-08.md).
- [Baseline следующего этапа](migration-baseline-next-pass-2026-08.md).
- [Baseline полного переноса содержания](migration-baseline-recon-2026-08.md).
- [Журнал reconciliation](../review/tr-reconciliation-2026-08.md).
- [Сверка ТР с реальным кодом](../review/tr-code-reconciliation-2026-08.md) — 2026-08-30.
- [Журнал решений по аудиту ТР](../review/tr-decisions-2026-08.md) — сам `tr-audit-2026-08.md` в репозиторий не попал; рассмотренные пункты аудита здесь.
- [Frontend rules](../../draft-front_1.2ds/frontend-rules.md)
