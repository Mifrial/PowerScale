# Нарезка Roleplay/Game

**Статус:** ~В РАБОТЕ~ — план, 2026-10-05 (сверено с кодом 2026-11-02). Линия G1–G22
сделана: G22 закрыт через Character C11 (`putDamageSplit`), запись исхода
идёт в лист. Отдельные implementation side-plans `game-plan-22`–`game-plan-27`
закрывают части расчёта и базовой записи. `game-plan-28` закрыт для backend
Game 28: projection, полный P1 и persistence/delivery acceptance
подтверждены. `game-plan-29` принят для backend принятого scope физических
профилей атаки (`APPROVED`). Cover, координаты и карта, authority
дальности/falloff и Game 30–33 в статус Game 29 не входят; при этом
дальность, `falloff`, укрытие, условия цели и боеприпасы позже закрыты
отдельным срезом (ревизия 15, `GamePhysicalProfileMysqlTest`,
`GameWideStrikeMysqlTest`), это не меняет исторический статус плана 29.
`game-plan-30` принят для backend принятого scope immediate consequences
(`APPROVED`): injury, damage/exhaustion, state hooks, stun/shock/knockout и
проверки Воли/увечья для игрока и NPC внутри close `1 → 1` и `1 → N`.
`game-plan-31` принят для backend принятого scope ран (`APPROVED`):
уникальность `id` строки состояния, sidecar, `heldBy`, `game.woundAction`,
`next_action_cost`, `pending_action_effects` и снятие зажима на `leave`.
`game-plan-32` принят для backend принятого scope конца хода (`APPROVED`):
`endTurn`, clotting, кровь, DOT, refill F1, курсор, долг ОД (`declareStrike` /
wide), continue/abort, leave/roster strip, replay/CAS. `game-plan-33` —
frontend → PHP E2E — выполнен на двух аккаунтах (P4 подтверждён
пользователем 2026-10-28). `game-plan-36` и `game-plan-37` закрыты: владелец
персонажа в ударе `1 → 1` и общая модель действий с ответами владельцев целей
`1 → N`. `push` («Толчок», «Толкающий удар») закрыт планом 42: одна проверка
`check-push`, урон по профилю с `damage_modifier`, Устойчивость/Неустойчивость
и отброс. Остаток боевого контура — не новые шаги G, а пункты бэклога атак:
требования оружия, фильтр модификатора, профили щита, `ammunition_requirements`
и `action_modifier` для серии/широкого удара. Процессы как тип действия
(`ProcessSpec`) — [`game-plan-43-processes.md`](game-plan-43-processes.md).
Срезы 1–2 реализованы в PHP и на фронте (ревизия 29, ручная проверка
2026-11-03): шаги, долг ОД, `failure`, счётчики, комбо и закрытие чужой
атакой. Срез 3 (описательные шаги) — технический черновик, не принят:
объявление движения без направления и дистанции неверно. Мок движения
остался только для режима без PHP; движение и battleground — `OPEN`.
Это не project-wide approval. Канон — `[game-system.md](game-system.md)`.
Границы — `[architecture.md](architecture.md)`, `[cross-domain.md](cross-domain.md)`.
Стык листа — `[character-system.md](character-system.md)`, `[character-roadmap.md](character-roadmap.md)`
(C8, C9). Порядок стыка, не замена канона Game —
`[../specs/character-actual-session-source-roadmap.md](../specs/character-actual-session-source-roadmap.md)`.
Сцена — `[battleground-system.md](battleground-system.md)`, в эту линию не
входит. PHP — `[php-coding-standards.md](php-coding-standards.md)`.

Цель линии: серверный модуль `Roleplay/Game`. Каркас G1–G5 — игра, люди, строка персонажа, смена ревизии и одна сессия без боя. Шаги ниже каркаса продолжают ту же линию. Сцена, каст, DOT и decay в неё по-прежнему не входят.

Перед планом шага сессия сверяет код: порт, таблица и формула, без которых шаг не работает, уже есть. Если нет — план реализации не пишется. Результат — имя недостающего шага в роудмапе владельца и остановка. Game не заводит свой бросок, свой обход формулы и пустые слоты «пока нет следующего шага». Поле листа выбирает Character. Следующий шаг этого файла не фиксирует физическую схему до плана, который её выбирает.

Фактура на 2026-10-05: PHP `Roleplay/Game` есть, планы `[game-plan-01.md](game-plan-01.md)`–`[game-plan-20.md](game-plan-20.md)` сделаны. Character не импортирует Game. `character.migrate` не применяет потолки игры и бонусы GM и отказывает, если персонаж уже в текущей сессии. Vue `draft-front_1.2ds/.../Roleplay/Game` — эскиз транспорта и моков, не схема хранения.

## Кто что хранит

```text
RuleSpace: (spaceId, revision) игры
Character: actualCharacter, character.migrate
Game: игра и её стартовые потолки ОС/ОЛ/ОР, moneyLimit,
      участник-пользователь (их у роли несколько персонажей),
      строка персонажа в игре: approvedCharacterVersion и бонус этого персонажа,
      NPC: один лист npc.version,
      летопись: смещение от эпохи,
      экономика и магазин,
      бой: battleId, состав, удар 1 → 1,
      проекции чтения и доставка уже принятого итога
```

Game читает строку actual через порт Character (`ICharacters::get`), не через HTTP `character.get` и не через `CharacterSheetAccess`. Публичная видимость листа GM не заменяет: модератор видит лист membership, который ему можно модерировать, даже если лист не публичный. Запись actual идёт отдельным портом мутации (G10): typed patch и ожидаемая `actual_version`. Полный лист Game в свои таблицы не кладёт. Character не начинает знать об игре.

Две разные строки. Участник — `(gameId, userId)`: роль и права человека. Строка персонажа — `(gameId, characterId)`: заявка, snapshot, бонус этого персонажа. Один участник может иметь в игре несколько персонажей. Уникальность «не больше одной игры» — у `characterId`, не у `userId`.

Стартовый потолок ОС/ОЛ/ОР лежит на игре. Бонус ОС/ОЛ/ОР лежит на строке персонажа в этой игре, не на участнике и не на строке игры. Лимит персонажа в игре считает Game: стартовый потолок игры плюс бонус этого персонажа. `moneyLimit` — потолок игры без бонуса персонажа в текущем эскизе; отдельный денежный бонус не выдумывать. `null` у потолка игры значит, что потолка нет: бонус персонажа сам по себе потолок не создаёт. В `character.migrate` ни потолок, ни бонус не входят. Смена `rulesRevision` игры лист не мигрирует: владелец вызывает `character.migrate`; после успеха строка персонажа снова требует модерации.

`approvedCharacterVersion` — неизменяемая копия листа на момент approve. Это не история `CharacterVersion`. `actualCharacter` — единственный сохранённый лист. Overlay не хранит второй полный лист.

Один персонаж не более чем в одной игре, пока статус не `left`. Инвариант есть в `[character-system.md](character-system.md)` и в комментарии `GameCharacterMembership`. Исключение `left` — часть того же инварианта, не вторая модель.

## Главный критерий каркаса

Каркас `IMPLEMENTED` только если backend:

1. создаёт игру в выбранных `(spaceId, rulesRevision)` и не принимает derived листа с клиента;
2. держит статусы `draft → recruiting → in_process → paused → completed`; `visibility` и `join_policy` независимы от статуса;
3. пока запущена текущая сессия, не меняет `spaceId`, `spaceCode`, `rulesRevision`; `completed` read-only;
4. `game.update` сессию не запускает и не останавливает;
5. хранит строку персонажа в игре со статусом `submitted | active | left`, immutable `approvedCharacterVersion` и `membershipRevision`;
6. запрещает второе не-`left` участие того же `characterId`; одного `userId` это не ограничивает;
7. модерирует по `approved == null` или semantic diff к actual; `returned` хранится, `clean` и `changes_pending` вычисляются из diff; reject — только `submitted`;
8. после смены ревизии игры сам лист не переписывает и блокирует допуск, пока владелец не пройдёт `character.migrate` и модерацию заново;
9. не пишет полный лист в overlay и не зовёт Character так, чтобы Character импортировал Game.

До этого любая строка в MySQL — `BACKEND_OPEN`.

## Todo

План-файл пишем, когда шаг начинается.

### G0. Граница каркаса — этот документ

Отдельный `game-plan-00` не нужен: границы ниже. Физические колонки и точные тела HTTP — в плане выбранного шага, не в этом файле.

### G1. Каркас модуля и строка игры — `DONE` (`BACKEND_OPEN`)

Lazy-модуль `Roleplay/Game`. Строка игры: имя, описания, статус, visibility, join policy, владелец, `spaceId`, `spaceCode`, `rulesRevision`, потолки `osPointsLimit`, `olPointsLimit`, `orPointsLimit`, `moneyLimit` (`null` — потолок не задан). Бонусов GM на этой строке нет. Ревизия — через RuleSpace, не «latest» и не Versioning.

HTTP: `game.create`, `game.get`, `game.getList`, `game.update`. `game.update` сессию не запускает и не останавливает и не принимает признак сессии. Признак «текущая сессия запущена» в ответе до G5 всегда ложен: отдельной булевой колонки на строке игры нет, признак истинен ровно когда есть текущая сессия. Имя признака — `sessionRunning`, не значение статуса и не `in_process`.

`gameChatId` / `discussionChatId` в ответе списка — представление. Создание чатов этим шагом не делается. Это G16.

### G2. Участники-люди и права — `DONE` (`BACKEND_OPEN`)

План: `[game-plan-02.md](game-plan-02.md)`. Владелец остаётся `game.owner_id` и строки участника не имеет. Строка участника — только `gm` или `player`. Таблицы `game_member_permissions` нет. `game.update` на `game.edit` ведущего не переведён. Приглашения и заявки — G8, не этот шаг.

Зависимость: G1.

Строки участника `(gameId, userId)` и роль `gm | player`. Это человек, не персонаж: бонусов ОС/ОЛ/ОР здесь нет. Владелец строки не имеет: `game.edit`, `game.moderate`, `game.manage` идут от `game.owner_id`. `gm` даёт `game.edit`, `game.moderate`; `player` из роли ничего не добавляет. Запись в `game_member_permissions` для этих ключей не дублирует роль (`[auth-system.md](auth-system.md)`). Один пользователь может потом подать несколько своих персонажей (G3).

HTTP: добавить / изменить / снять участника. Глобальные `game.create`, `game.view_all`, `game.edit_all` — проверка уже описанных ключей, не новый каталог прав.

### G3. Строка персонажа — `DONE` (`BACKEND_OPEN`)

План: `[game-plan-03.md](game-plan-03.md)`. Таблица `game_character`, один semantic diff, бонус на строке персонажа. Подача пишет пустой список секций. Отдельная запись списка — G7.

Зависимость: G1, G2. Это серверная сторона гейта «C8 без Game».

Таблица строки персонажа вне Character и вне таблицы участника. Поля каркаса: `gameId`, `characterId`, статус `submitted | active | left`, `approvedCharacterVersion` (копия или `null`), `membershipRevision`, `reviewState` (`clean | changes_pending | returned`), `returnedAt`, `returnReason`, бонус этого персонажа (`osBonus`, `orBonus`, `olBonus`), видимость секций в игре. `returned` пишется return-ом. `clean` и `changes_pending` — вывод diff, не второй источник. Уникальность: один `characterId` среди статусов не `left`. Несколько строк с одним `userId` владельца в одной игре допустимы. Лимит листа в этой игре — стартовый потолок игры плюс бонус строки; в таблицу `character` эта сумма не пишется.

Чтение actual для модерации — `ICharacters::get` после проверки права игры и строки membership. `CharacterSheetAccess` для этого обхода не используется и не ослабляется. Game не пишет таблицу `character`.

HTTP: подать персонажа (`submitted`), approve, return, reject, выйти (`left`), записать бонусы GM. Approve пишет immutable snapshot actual и не меняет actual. CAS: ожидаемые `actual_version` и `membershipRevision`; конфликт не меняет ни snapshot, ни actual. Reject удаляет только `submitted`. Return оставляет membership и пишет причину. Сообщение в обсуждение персонажа и `returnMessageId` — G16, не этот шаг. Отмена process при return — когда появятся process, не в G3 и не в G16.

Создание персонажа «из игры» — обычный `character.create` плюс membership `submitted`. Лимиты игры в тело `character.create` не кладутся.

### G4. Смена ревизии и допуск — `DONE` (`BACKEND_OPEN`)

План: `[game-plan-04.md](game-plan-04.md)`. `game.update` пишет `rulesRevision` того же мира. `isActiveSessionParticipant` в этом шаге возвращал `false`. Validation допуска — `ICharacterSheets::acceptsStoredChoices`.

Зависимость: G3. Character C7 уже есть.

Смена `rulesRevision` разрешена, пока текущая сессия не запущена. Game не вызывает миграцию. Несовместимый персонаж не блокирует игру целиком: `canStartSession` для него ложен, пока actual не на ревизии игры и membership снова не approved.

После успешного `character.migrate` Game видит новый actual через порт и снова требует модерацию (snapshot больше не совпадает). Повторный approve — новый immutable snapshot.

Предикаты, без боевого состояния:

- `needsModeration` — нет snapshot или semantic diff;
- `canStartSession` — active membership, нет diff, ревизия игры совпадает с ревизией actual, нет `returned`, лист проходит validation, нет блокирующего repair;
- `isActiveSessionParticipant` — уже в текущей сессии; `changes_pending` его не выкидывает и не пускает в **следующую** сессию.

Repair в PHP Character сейчас не статус строки: `needs_fix` в каноне — результат проверки, не колонка. Пока отдельного repair-флага нет, блокер — непройденная validation и явный `returned`. Новый статус персонажа под repair не заводить.

Единый comparator — diff snapshot ↔ actual. Второй алгоритм сравнения не заводить. `isCharacterChanged` — только `hasChanges`.

Пока сессии нет, `isActiveSessionParticipant` всегда ложен. Предикат всё равно фиксируется здесь, чтобы G5 его не переопределял.

### G5. Сессия без боя — `DONE` (`BACKEND_OPEN`)

План: `[game-plan-05.md](game-plan-05.md)`. Одна текущая сессия. `sessionRunning` выводится из строки сессии. `isActiveSessionParticipant` читает её состав. Порт запрета migrate объявляет Character, реализует Game.

Зависимость: G4.

Одна текущая сессия игры: старт и `game.stopSession`. Старт не требует допуска всех `active`: персонаж с ложным `canStartSession` в сессию не входит, остальные могут. Старт и stop статус не меняют. Stop не принимает `targetStatus`, не ставит `in_process` или `completed` и не коммитит лист. `completed` — отдельный терминальный переход кампании, строка после него только для чтения. `in_process` — фаза кампании без живого стола. `paused` — заморозка кампании, не пауза сессии и не способ погасить стол.

Migrate активного участника этой сессии запрещён. Запрет не переносится внутрь правил листа. Сценарий остаётся в Character: `CharacterMigration` вызывает порт «участник в сессии». Сборка обработчика и маршрут `character.migrate` — в Game, чтобы Character не импортировал Game. Без порта текущий migrate о сессии не знает — это дыра до G5, не поведение G4.

Пока запущена текущая сессия, контекст правил неизменяем. Отдельного `gameRevision` нет.

Таблица сессии — идентификатор, статус, техническая версия. Battle, process, offer, initiative, effects — не эта таблица.

## После каркаса

План-файл пишем, когда шаг начинается. C8 целиком эти шаги не закрывают: в нём ещё process, runtime-эффект и доставка. Серверный контракт боя — несколько независимых боёв в одной текущей сессии (`[game-system.md](game-system.md)`). Ограничение мока R3-FE «не больше одного active battle» в PHP не переносится.

Хост Chat уже принимает непрозрачный тип (`[chat-roadmap.md](chat-roadmap.md)`, шаг 7). Создание чатов игры — G16, не шаг Chat.

### G6. NPC — `DONE` (`BACKEND_OPEN`)

План: `[game-plan-06.md](game-plan-06.md)`.

Зависимость: G1. Сессия G5 не обязательна для строки NPC и подключает NPC только следующим шагом боя.

NPC — персонаж игры без владельца-игрока. Лист хранит Game: `npc.version` и технический `npc.actual_version`. `approvedCharacterVersion`, модерации игрока и второй копии листа нет. Видимость: scope `all` / `gm` / выбранные игроки и секции. Обязательной расы и потолков игрока нет.

Смена `rulesRevision` игры лист NPC не мигрирует сама. Перевод пишет `npc.version` тем же движком миграции по `code`, с `expectedNpcActualVersion`, без approve и без строки `character`. Это не вызов `character.migrate`.

HTTP: создать, прочитать, изменить, перевести на ревизию игры. В состав сессии G5 NPC не входит. Участие в бою — G12, не побочный эффект создания NPC.

Поиск по тегам закрыт планом [game-plan-47-npc-tags.md](game-plan-47-npc-tags.md): описательные теги лежат в отдельной `game_npc_tag`, запись идёт в одной транзакции со строкой NPC, список отдаёт новый action `game.getNpcList` (подстрока + точные теги AND, видимость до курсора, `facets` по запросу). `game.getRoster` и `game.findNpc` не изменились. Цвета тегов и Filtering закрыты планом [game-plan-48-npc-tag-colors.md](game-plan-48-npc-tag-colors.md): цвет — свойство `(game_id, code)` в словаре `game_npc_tag_color`, color в ответах `game.getNpc` / `game.getNpcList`, пакетный action `game.setNpcTagColors` только для ведущего, единый `FilterBar` с кастомным полем `npc-tags` (AND) и кликабельные цветные чипы.

Папки НПС и выбор НПС в инициативе закрыты планом [game-plan-50-npc-folders.md](game-plan-50-npc-folders.md): дерево `game_npc_folder` по `parent_code` (≤500 узлов, глубина ≤5, одна папка на NPC через `game_npc.folder_code`), action-ы `game.getNpcFolders` / `game.saveNpcFolders` / `game.moveNpcToFolder` (CAS по `actual_version`), фильтр `folderCodes` в `game.getNpcList` и поле папки в `FilterBar`; на вкладке НПС — проводник прямого содержимого и редактор дерева, в диалоге инициативы — слайдер выбора НПС, автокомплит остаётся только для персонажей. Отображение conducts вынесено в общий `Core/UI/Component/FileExplorer` и используется бестиарием и NPC: папки и НПС-файлы показываются в одном проводнике, создание/редактирование папки — через общий диалог с кодом/названием/описанием/иконкой/родителем. Папки и файлы перетаскиваются с компактным drag-image, порядок файлов пишется action-ом `game.reorderNpc` в `game_npc.sort_order` без bumps версии листа. Теги остаются ортогональным измерением поиска.

Массовый перевод НПС закрыт планом [game-plan-49-mass-npc-translate.md](game-plan-49-mass-npc-translate.md): отдельный ручной action `game.translateNpcs` переводит НПС батчами по 50 (курсор в запросе/ответе, без таблицы прогресса) и только тех, чья пересборка на новой ревизии не изменила `choices`/`sheet`; `game.update` и поодиночный `game.translateNpc` не меняются. По итогам ручной проверки добавлены список пропущенных с причинами (`skipped`), порядочная кнопка «Перевести» в строке списка, явный старт цикла и read-only action `game.previewNpcTranslation` для честного предпросмотра в одиночном диалоге.

### G7. Видимость секций строки персонажа — `DONE` (`BACKEND_OPEN`)

План: `[game-plan-07.md](game-plan-07.md)`.

Зависимость: G3.

Колонка уже есть, подача пишет пустой список. Отдельное действие пишет секции видимости в игре. Это не публичная видимость Character и не `CharacterSheetAccess`.

### G8. Вступление — `DONE` (`BACKEND_OPEN`)

План: `[game-plan-08.md](game-plan-08.md)`.

Зависимость: G2.

`game.get` и `game.getList` толкуют `visibility`: `all` / `friends` / `players` / `invited` / `whitelist`. Вступление толкует `join_policy`: `anyone` / `friends` / `invite_only` / `whitelist`.

Приглашение и заявка — две таблицы, не строка персонажа. Whitelist — `linkset` на игре, не третья таблица. Строка владельца не появляется. Отношения дружбы в User нет: `friends` не равен `all` и участника не создаёт; карточку `friends` открывают владелец, `game.view_all` и уже записанный участник.

### G9. Летопись — `DONE` (`BACKEND_OPEN`)

План: `[game-plan-09.md](game-plan-09.md)`.

Зависимость: G1.

Запись летописи хранит смещение от эпохи одной колонкой минут. Сортировка по этому смещению, не по времени создания и не по `sort_order`. Шапка отдельной строкой не хранится. Чтение — тот же фильтр карточки, что `game.get`. Мутация — владелец, `gm` или `game.edit_all`; новый ключ прав не заведён. Бой, чат и overlay сюда не входят.

### G10. Порт мутации actual — `DONE` (`BACKEND_OPEN`)

План: `[game-plan-10.md](game-plan-10.md)`.

Зависимость: G3. Это узкий шов C9, не DOT, каст и decay.

Порт меняет только `actualCharacter`: typed patch и ожидаемая `actual_version`, не полный лист с клиента и не повторный build из устаревших choices. Character не импортирует Game. Своего боевого или экономического состояния у шага нет, поэтому «одна транзакция с состоянием Game» здесь не появляется: она обязательна в G11 и G13, когда мутация листа идёт вместе с операцией.

`npc.version` этот порт не пишет. NPC лежит в таблице Game, и CAS для него делает Game сам.

### G11. Экономика — `DONE` (`BACKEND_OPEN`)

План: `[game-plan-11.md](game-plan-11.md)`.

Зависимость: G6, G10. Выдача в NPC пишет `npc.version`; без строки NPC операция в персонажа игры не превращается в создание NPC.

Typed `EconomyOperation`: buy, sell, discard, transfer_item, transfer_money, loot. Idempotency key и ожидаемые версии. Деньги — одно число в минимальных единицах. Магазин — набор позиций игры. Обычная разрешённая операция не ждёт ручного approve. Конфликт версии не оставляет частичной записи. Обмен — согласованная комбинация передач, не отдельный тип склада.

`distributeLoot` эскиза не копировать как готовый контракт операции.

### G12. Бой без тактики — `DONE` (`BACKEND_OPEN`)

План: `[game-plan-12.md](game-plan-12.md)`.

Зависимость: G5, G6, G10.

В одной текущей сессии несколько независимых боёв. У боя свой `battleId`. `endBattle` закрывает только этот бой и не останавливает сессию. Новый бой не наследует transient state предыдущего. Продолжение того же боя сохраняет его `battleId`.

В этот шаг входят идентичность боя, состав и CAS версии. Не входят расчёт удара, урон, DOT, каст, движение и battleground. Лист шаг не меняет: применение эффекта — G13, через порт G10, без второго листа в overlay.

### G13. Один удар — `DONE` (`BACKEND_OPEN`)

План: `[game-plan-13.md](game-plan-13.md)`.

Зависимость: G12.

Один сценарий `1 → 1`: `game.declareStrike` и `game.resolveStrike`. Клиент шлёт решения и ожидаемые версии. Готовый урон во входе не принимается. Если исход пишет лист, версия боя и лист меняются в одной транзакции: персонаж через порт G10, NPC через `npc.version` существующей строки. Повтор команды с тем же ключом эффект второй раз не применяет. Числовые успех и урон этот шаг не считает: их считает G20. `1 → N` и `N → 1` не входят. `endBattle` сессию не гасит.

### G14. Проекции чтения — `DONE` (`BACKEND_OPEN`)

План: `[game-plan-14.md](game-plan-14.md)`.

Зависимость: G6. Боевой subset опирается на G12. Список NPC от боя не зависит.

`game.getRoster` отдаёт краткие записи. `game.getSheets` отдаёт полный лист по выбранным ключам, не пачкой на всех NPC. Видимость применяется до ответа. Маска NPC та же, что у `game.getNpc`. Список `section_visibility` режет лист только в этом ответе; `game.getCharacter` по-прежнему лист не режет. `game.getBattleSheets` — участники одного `battleId`. Снимок сессии и `game.get` полный roster и листы не содержат.

Список NPC с поиском и тегами — отдельный action `game.getNpcList` из плана [game-plan-47-npc-tags.md](game-plan-47-npc-tags.md); `game.getRoster` кратким остаётся.

Стоимость чтения этой границы — отдельный шаг [game-plan-51-battle-sheets-performance.md](game-plan-51-battle-sheets-performance.md) (`~СДЕЛАНО~`, только P0: срез ревизии и ключевые слова грузятся один раз на запрос). Контракты G14 он не меняет.

### G15. Доставка — `DONE` (`BACKEND_OPEN`)

План: `[game-plan-15.md](game-plan-15.md)`.

Зависимость: G14.

Команда и доставка — разные границы. Outbox — таблица `game_delivery`, отдельный commit после уже применённых G11 и G13. Кадр SSE — `/api/game/sync`: курсор и ключи `{ type, id, actualVersion }`, без листа. Listener `IEventManager` пишет строку в том же процессе; другому соединению кадр везёт таблица. Повтор доставки мутацию не повторяет. Ошибка доставки уже применённую команду не откатывает. Roster и лист читаются действиями G14.

### G16. Чаты донора — `DONE` (`BACKEND_OPEN`)

План: `[game-plan-16.md](game-plan-16.md)`.

Зависимость: G1, G2, G3. Хост — шаг 7 `[chat-roadmap.md](chat-roadmap.md)`: `IChatTypeRegistry` и `IChats::addTyped`.

Game регистрирует свои строки типов и создаёт чаты через `IChats`. Chat Game не импортирует. Колонки `game_id` в таблицах чата нет. Имена `game`, `game_discussion`, `character_discussion` — строки этого модуля, не каталог Chat.

На игре появляются чат стола и чат обсуждения. Их идентификаторы читаются как `gameChatId` и `discussionChatId`. Чат строки персонажа создаёт Game; return пишет в него сообщение и `returnMessageId`. Inbox мессенджера и `/api/chat/sync` эти чаты не показывают. Состав членов ведёт Game своими переходами участника и строки персонажа, не HTTP `chat.addGroup`.

Отмена process при return, вкладка Discussion на фронте и SSE battleground в этот шаг не входят.

GAP обсуждения (не снимает DONE): вкладка «Обсуждение» видна тому, кого пускает карточка, тип `game_discussion`, а в `chat_member` сейчас только владелец при create и учётка при `game.addMember`. Целевой канон — читать тред может тот, кто видит карточку, посадка в члены при первом успешном сообщении; стол (`type game`) так не открывать. Способ посадки не выбран. Пока GAP открыт, `ChatThread` у зрителя даёт `CHAT_NOT_FOUND`. Inbox и `/api/chat/sync` без donor-типов.

### G17. Process — `DONE` (`BACKEND_OPEN`)

План: `[game-plan-17.md](game-plan-17.md)`.

Зависимость: G5, G12. Return — G3. Удар G13 и чаты G16 этот шаг не пересчитывает.

Строка process живёт в Game: привязка к текущей сессии или к одному `battleId`, участник, статус `open | resolved | cancelled`. Это не второй лист и не история `CharacterVersion`. Уже применённый эффект return, `endBattle` и `stopSession` не откатывают.

Return отменяет незакрытые process этой строки персонажа. `endBattle` отменяет незакрытые process этого боя и сессию не останавливает. `stopSession` отменяет оставшиеся process сессии. Проверка, предложение, инициатива и широкий удар — не этот шаг.

### G18. Проверка — `DONE` (`BACKEND_OPEN`)

План: `[game-plan-18.md](game-plan-18.md)`.

Зависимость: G17.

Соло-проверка и pairwise-предложение. Клиент шлёт решения и ожидаемые версии. Трудность, бросок и итог считает сервер. Итог, который пишет лист, меняет лист и process в одной транзакции: персонаж через порт G10, NPC через `npc.version`. Широкий удар, DOT и каст не входят.

### G19. Широкий удар — `DONE` (`BACKEND_OPEN`)

План: `[game-plan-19.md](game-plan-19.md)`.

Зависимость: G13, G18.

Один атакующий и несколько защит: `1 → N`. У каждой цели свой итог в `targetResults[]`. Свёртка не прячет отказ одной цели. Клиент шлёт решения и ожидаемые версии. Готовые успех и урон во входе не принимаются. Числа успеха и урона шаг не считает: слоты есть, значения пустые, пока нет G20. Если исход пишет лист, версии целей и листы меняются в одной транзакции: персонаж через порт G10, NPC через `npc.version` существующей строки. Повтор команды с тем же ключом эффект второй раз не применяет. `N → 1` и `N → N` не входят. `endBattle` сессию не гасит.

### G20. Исход удара — `DONE` (`BACKEND_OPEN`)

План: `[game-plan-20.md](game-plan-20.md)`.

Зависимость: G13, G19, шаг 14 Rule и Character C10. Исполнитель формулы — `IFormulaEvaluations`. Контекст листа — `ICharacterFormulaContexts`.

Общий расчёт одного удара для `1 → 1` и `1 → N`. Вход — уже проверенные решения G13 и G19 и `WeaponProfile`. Сервер считает успех и урон. Проверка G18 и `CheckSpec` этот расчёт не заменяют. Готовые числа во входе не принимаются. Список операций в этом шаге пуст: лист не меняется. Запись числа в лист — G22; Character C11 назвал kind `putDamageSplit`, запись сделана. Инициатива, DOT, каст и сцена не входят.

### G21. Инициатива — `DONE` (`BACKEND_OPEN`)

План: `[game-plan-21.md](game-plan-21.md)`.

Зависимость: G12, G18 и шаг 15 Rule. Пока у `CheckSpec` нет признака инициативы, план этого шага не пишется. Новый шаг Mechanic не нужен: бросок уже делает проверка G18.

Порядок хода одного боя. Game в срезе ревизии игры находит единственную живую проверку с признаком инициативы и считает её тем же путём, что G18. Строка кода правила в Game не зашивается. Порядок хранит бой, не лист и не таблица сессии. `endBattle` порядок снимает и сессию не останавливает. Запись урона в лист — не этот шаг.

### G22. Запись исхода — `DONE`

Зависимость: G20 и Character C11 — закрыты. Kind — `putDamageSplit` ([`character-plan-11.md`](character-plan-11.md)).

Уже посчитанные успех и урон G20 пишутся в лист этим kind. Game поле листа не выбирает и новый kind не заводит. Персонаж — порт G10, NPC — `npc.version` существующей строки. DOT, каст и хендлеры ран Mechanic не входят. Доказательства: `GameStrikeSplits`, `GameStrikeRules`, `GameTurnTicks`, `GameStrikeConsequences`, `GameStrikeMysqlTest`.

## Очередь implementation-планов после G27

Эта очередь закрывает физический боевой контур и не переименовывает его
шаги в новые G22+. Подробный `game-plan-N` создаётся только при начале
конкретного шага; отсутствие файла не означает, что контракт уже принят.

1. `game-plan-28` **— защита и resistance layers (**`CLOSED`**, backend).**
  Подтверждены Character/NPC parity, single/wide result shape, defender
   block-check, `{0|-1}` auto-fail, penetration, reliability, resource/CAS,
   replay/rollback, strike close, battle version, mutation и delivery path.
   Полный suite ранее пройден с одним environment-only Redis skip; в
   финальном read-only аудите тесты не запускались.
2. **`game-plan-29` — физические профили атаки (`APPROVED`, backend
  принятого scope).** Канон статуса —
   `[game-plan-29.md](game-plan-29.md)`. Приняты `strike`, `throw` и
   `shoot` в границах уже закрытого Game 28: identity профиля и выбранного
   экземпляра, расход бросаемого предмета и боеприпаса, parity персонажа и
   NPC, single/wide, CAS, replay и rollback. Cover, координаты и карта,
   authority дальности и falloff на момент принятия Game 29 не входили;
   позже они закрыты срезом дистанции/боеприпасов (ревизия 15), это не
   расширяет исторический статус плана 29. Evidence: `GamePhysicalProfileMysqlTest`
   19/1025; Game 28 strike/wide 83/4165; полный suite ранее 794/11776 с одним
   environment-only Redis skip. Это не project-wide approval и не перевод
   Game 30 в `IMPLEMENTED`.
3. **`game-plan-30` — immediate consequences (`APPROVED`, backend
  принятого scope).** Канон статуса —
   `[game-plan-30.md](game-plan-30.md)`. Принят единый атомарный pipeline
   close `1 → 1` и `1 → N`: injury, damage/exhaustion, state hooks,
   stun/shock/knockout и проверки Воли/увечья для игрока и NPC. Вне
   принятого scope: sidecar и `heldBy`, DOT и конец хода, frontend E2E,
   cover/range/falloff, C11 и G22. Focused MySQL не покрывает рану-state,
   пропуск Воли, увечье, blunt AND и chat thread/replay; эти пути закрыты
   чтением кода. В documentation-only сессии PHPUnit и frontend не
   запускались. Это не project-wide approval и не перевод Game 31 в
   `IMPLEMENTED`.
4. **`game-plan-31` — wounds (`APPROVED`, backend принятого scope).**
  Канон статуса — `[game-plan-31.md](game-plan-31.md)`. Приняты уникальный
  `id` строки `sheet.states`, sidecar раны, `heldBy`, команды
  `game.woundAction` (зажать / отпустить / перевязать), `next_action_cost`,
  карта `pending_action_effects` на открытом бою и снятие зажима на
  `leave` для персонажа и NPC. Вне принятого scope: DOT, tick и прибавка
  `clotting`, frontend E2E, C11 и G22, перенос `WOUND_STATE_CODE` в PHP.
  В documentation-only сессии PHPUnit и frontend не запускались. Это не
  project-wide approval и не перевод Game 32 в `IMPLEMENTED`.
5. **`game-plan-32` — конец хода и продолжение действия (`APPROVED`,
  backend принятого scope).** Канон статуса —
   `[game-plan-32.md](game-plan-32.md)`. Приняты `endTurn`, clotting,
   кровь, DOT, refill F1, курсор, долг ОД (`declareStrike` / wide),
   continue/abort, leave/roster strip, replay и CAS. Вне принятого
   scope: магия, сцена, `N → N`, сутки, frontend E2E, C11 и G22,
   `WOUND_STATE_CODE`, `blood_clotting` в `runEvent`. Residual evidence:
   focused MySQL не assert’ит `delivery.source` и увечье DOT; эти пути
   закрыты чтением кода. Полный suite в verification не запускался. В
   documentation-only сессии PHPUnit и frontend не запускались. Это не
   project-wide approval. Game 33 закрыт отдельно — [`game-plan-33.md`](game-plan-33.md).
6. **`game-plan-33` — frontend → PHP E2E (`DONE`).** Канон —
  [`game-plan-33.md`](game-plan-33.md). Два аккаунта, `1 → 1`/`1 → N`,
  реакции защиты, stale versions, replay/idempotency, actual/NPC updates,
  delivery/SSE и обновление второго клиента. P4 подтверждён пользователем
  2026-10-28.
7. **`game-plan-34` — ручная правка листа в сессии (`IMPLEMENTED`).**
  Канон — `[game-plan-34.md](game-plan-34.md)`. HTTP `game.manualSheet`,
  actual Character/NPC, чат, ACL цели. Слот 33 не занимает.
8. **`game-plan-35` — один журнал команд (`IMPLEMENTED`).**
  Канон — `[game-plan-35.md](game-plan-35.md)`. Таблица `game_command`,
  data-шаг CLI. HTTP не сливаются. Delivery-source wide остаётся `strike`.
9. **`game-plan-36` — владелец персонажа в ударе `1 → 1` (`DONE`).**
  Канон — [`game-plan-36-strike-owner-actions.md`](game-plan-36-strike-owner-actions.md).
  Права по действующему персонажу, ожидание и «Взять на себя», конкурентный
  тест «писатель + владелец защитника».
10. **`game-plan-37` — общая модель действий и ответы владельцев целей
  (`DONE`).** Канон — [`game-plan-37-wide-strike-owner-actions.md`](game-plan-37-wide-strike-owner-actions.md).
  `game_action` / `game_action_target`, накопление ответов по целям,
  атомарное разрешение последним ответом.
11. **`game-plan-51` — производительность чтения состава боя (`СДЕЛАНО`,
  только P0).** Канон —
  [`game-plan-51-battle-sheets-performance.md`](game-plan-51-battle-sheets-performance.md).
  P0a и P0b сделаны: один срез ревизии на запрос (порт
  `ICharacterRuleSlices` с кэшем) и батч ключевых слов
  (`IKeywords::getMany()`). Замеры на dev-базе: `game.getBattleSheets` с 4 NPC
  было 3,16 s и ~1 850 запросов, стало ~0,5 s и 52 запроса. Остаток — холодная
  загрузка среза ревизии (120–140 ms на запрос) и сборка листов; см. §1.1
  плана. Не входят: пересборка листа NPC на чтении (P1), профиль `compute()`
  (P2), кэш ответа по версиям строк (P3) и дедупликация HTTP-запросов на фронте.
  Проверено вручную 2026-12-18.

Зависимости: `game-plan-29` принят после полного P1 из 28 и только для
backend принятого scope. `game-plan-30` принят после 28–29 и только для
backend принятого scope immediate consequences. `game-plan-31` принят
после 28–30 и только для backend принятого scope ран. `game-plan-32`
принят после 28–31 и только для backend принятого scope конца хода.
Game 33 выполнен после 28–32 на двух аккаунтах и подтвердил E2E; 36 и 37
закрыли владельцев персонажа и общую модель действий. Rule не собирает
слои цели, Character не исполняет боевые последствия, Game не создаёт
второй лист.

## Порядок

```text
G1 → G2 → G3 → G4 → G5
G6 NPC
G7 видимость секций
G8 вступление
G9 летопись
G10 порт мутации actual
  → G11 экономика
  → G12 бой без тактики → G13 один удар → G14 проекции → G15 доставка
G16 чаты донора
G17 process → G18 проверка → G19 широкий удар → G20 исход удара
G21 инициатива
G22 запись исхода — сделано (Character C11)

implementation side-plans после G27:
28 → 29 → 30 → 31 → 32 → 33 → 34 → 35 → 36 → 37
```

G6, G7, G8 и G9 друг от друга не зависят. G11 не начинается без G6 и G10. G12 не начинается без G5, G6 и G10. G13 без G12 не считается боем. Список NPC в G14 не ждёт боя. G15 без G14 не проектируется. G16 не ждёт G6–G15: ему нужны строка игры, участник и строка персонажа, и уже сделанный шаг 7 Chat. G17 не ждёт G16. G18 без G17 не считается проверкой. G19 без G13 и G18 не считается широким ударом. G20 без G13 и G19 не считается исходом удара и не начинается без исполнителя `DimensionalFormula`. G21 не начинается без признака инициативы на `CheckSpec` и не зашивает код правила. G22 закрыт через C11 (`putDamageSplit`).

Нельзя закрыть:

- G3 без порта Character и без запрета второго не-`left` membership;
- G4 без G3 и без уже существующего `character.migrate`;
- G5 без предикатов G4;
- C8 Character без G3–G4;
- C9 (decay, DOT, каст) как замену G5 или как обход C5;
- G11 без G6 и без G10;
- G12 без сессии, NPC и порта мутации;
- G13 как обход G12;
- G15 по мокам, пока нет G14;
- G16 как каталог типов внутри Chat или как колонка `game_id`;
- G17 как полный лист в overlay;
- G18 как обход G17;
- G19 как `N → 1`, как сцена или как расчёт урона;
- G20 как вторая модель проверки или как замена G18;
- G21 как свой бросок, как строка `check-initiative` или как обход G18;
- G22 как выбор поля листа или как новый kind, которого нет в C11.



## Гейты

**Строка игры (G1):** create/update не меняют чужой `spaceId`; `update` сессию не запускает и не останавливает; `completed` отвергает запись.

**Membership (G3):** второй не-`left` вход того же персонажа — отказ; approve не пишет `character`; reject `active` — отказ; snapshot не становится историей версий Character.

**Ревизия (G4):** смена ревизии не вызывает migrate и не портит actual; допуск ложен до migrate владельца и нового approve; бонусы GM и потолки игры не уходят в `character.migrate`.

**Сессия (G5):** stop не меняет статус и не принимает `targetStatus`; несовместимый персонаж не блокирует старт остальных; migrate активного участника отклоняется портом; лист после stop тот же.

**NPC (G6):** нет approved snapshot и нет второго листа; в сессию G5 сам по себе не попадает.

**Мутация (G10):** stale `actual_version` не пишет лист; Game не кладёт полный лист в своё состояние.

**Бой (G12–G13):** `endBattle` не гасит сессию; повтор команды не удваивает эффект; сцена и широкий удар не появляются.

**Экономика (G11):** конфликт версии не оставляет частичной записи; тот же ключ не применяет операцию дважды; выдача в NPC строку NPC не создаёт.

**Проекции (G14):** roster без полного листа; чужая секция не уходит в `game.getSheets`; снимок сессии без полного roster.

**Доставка (G15):** повтор кадра лист не пишет; ошибка доставки не откатывает уже применённую команду.

**Чаты (G16):** тип регистрирует Game; Chat Roleplay не импортирует; донорский чат виден в inbox и `/api/chat/sync` по членству, без allowlist типа; return без чата строки `returnMessageId` не пишет.

**Process (G17):** return, `endBattle` и `stopSession` гасят незакрытый process и не откатывают уже применённый эффект; полный лист в process не пишется.

**Проверка (G18):** готовый итог во входе не принимается; конфликт версии не оставляет частичной записи.

**Широкий удар (G19):** у каждой цели свой итог; успех и урон в ответе пустые; `N → 1` не появляется.

**Исход удара (G20):** успех и урон считает сервер для `1 → 1` и `1 → N`; готовые числа во входе не принимаются; проверка G18 не подменяется; лист этим шагом не меняется.

**Инициатива (G21):** проверка находится по признаку `CheckSpec`, не по зашитому коду; порядок лежит на бое; `endBattle` сессию не гасит.

**Запись исхода (G22):** kind берётся из C11; Game поле не выбирает; конфликт версии не оставляет частичной записи.

## HTTP и таблицы

Сделано G1–G22: строка игры, участники, строка персонажа, сессия, NPC, секции видимости, вступление, летопись, порт мутации actual, экономика, бой, удар `1 → 1`, проекции чтения, доставка уже принятого итога, чаты донора, `returnMessageId`, строка process, проверка, широкий удар, расчёт успеха с уроном, инициатива и запись исхода через Character C11.

Личные заметки игры (`personalNotes`) вынесены из карточки игры в общий `Messages/Notes` (`host_type = 'game'`): отдельный слайдер и страница `/notes`, без поля на `GameDetail`. Инициатива — G21. Запись исхода — G22, закрыта через Character C11. Сцена, каст, DOT и decay в G1–G22 не входят.

Legacy SQL в `[data-model.md](data-model.md)` (`games`, `game_members`, `game_rule_sets`, старый `game_characters`) — не физическая схема этого каркаса. Целевое membership там же помечено `implementation OPEN`. Колонки выбираются в плане шага.

## Дефекты эскиза

Не копировать в фасад:

- `game.stopSession` принимает `targetStatus`. Канон: stop статус не меняет и `targetStatus` не принимает; `completed` — отдельный терминальный переход.
- Рядом есть `game.stopStateSession`. На каркасе один stop — `game.stopSession`.
- `GameCharacterMembership.overlay: GameCombatOverlay` в эскизе исторически тащил лист. В PHP overlay каркаса нет: полный лист туда не пишется.
- Лимиты ОС/ОЛ/ОР и `moneyLimit` живут на игре (`GameDetail`), не во входе `character.create`. `osBonus` / `orBonus` / `olBonus` в эскизе лежат на `GameCharacterMembership` (строка персонажа), не на `GameMember` (участник-пользователь). На участника и на строку игры их не переносить.



## Не входит

Battleground и `ISpatialResolver`. Каст, DOT, decay. `N → 1` и `N → N`. Реакции и прерывания. История `CharacterVersion`. Импорт Game из Character. Перенос `game.update` на `game.edit` ведущего: G2 это сознательно не сделал. Восстановление оборванной команды: G15 его не делает, отдельного шага нет.

Личные заметки игры в шаги не поставлены: это не membership и не сессия.