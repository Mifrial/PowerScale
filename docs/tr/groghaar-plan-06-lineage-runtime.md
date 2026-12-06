# G4a — Даргран Блют: рантайм

**Статус:** ~СДЕЛАНО~ — PHP-рантайм, TS-паритет, редактор и моки готовы 2026-12-03; ревизия 107 опубликована, миграция `--from=106`. Ручная проверка активации — за пользователем (G4b — интерфейс боя).
**Реализация:** ~PHP~ (примитивы `concomitant`, `state_absent`, `parameter_map`/`choices`, поле `action_progress`, сервис сопутствующих действий, кредит ОД), ~VUE~ (типы, валидация, редактор, подписи), ~МОК~ (карточки и тесты).
**Опираться на:** ~PHP~ (`AbilityBase`, `AbilityBases`, `ActionEffects`, `ApplyStateEffect`, `AbilityRequirements`, `AbilityRequirementCheck`, `CharacterRequirementFacts`, `GameActionPerformSteps`, `GameStrikeSpendAttacker`, `GameSpellCast`, `GameStrikeDeclaredSpend`, `GameBattleRepository`, `GameCharacterRelease`, `GameTurnEnd`), ~МОК~ (`mockLineageImport.ts`, `mockRules.ts` — состояния с параметрами; образец «Ожидания» и долга ОД), ~НЕ ОСНОВА~ ([AI.md](<../rule/race/draconic/groghaar/[AI] Дракониды/AI.md>) — сырьё, старые «Следы драконьей родословной»).

## 1. Цель и границы

Превратить `dragon-blood` из мгновенного действия в **сопутствующее действие** (concomitant): игрок объявляет его, дальше оно копит прогресс за каждый потраченный ОД и по завершении накладывает `lineage` и откат `lineage-cooldown`.

**Входит:**

- флаг `concomitant` у действия и его валидация;
- цель прогресса из цены карточки: `N ОД` или `K ходов` (живой лимит);
- хранение прогресса в бою (`game_battle.action_progress`), объявление, кредит, завершение, снятие;
- выбор кодов эффектов при объявлении (`stateParameters`) с проверкой каталога и `x`;
- заполнение параметров состояния из параметров способности (`n`, `t`) и выбранных кодов;
- требование `state_absent` — блокировка активации на время отката;
- PHP/TS-паритет примитивов, редактор, подписи, моки, тесты;
- правка карточки `dragon-blood` в миграции 107.

**Не входит:**

- счётчик «набрано / требуется», список попутчиков и выбор эффектов в интерфейсе боя — G4b (в G4a сервер отдаёт данные в итоге действия и в проекции боя);
- резолвер `lineage_access`/`lineage_modify` и привязка рас — G7; в G4a `x` берётся из автоматической ссылки вида (`x = 1`);
- ограничение «бесплатных» кодов по расе — G7; в G4a доступен весь каталог, но не более `x`;
- пересчёт цены/баланса — G7.

## 2. Решения

- **R1. Где прогресс — `game_battle.action_progress`.** Новое JSON-поле строки боя. Прогресс привязан к бою, умирает вместе с ним и не засоряет лист персонажа. Пишется без CAS и без подъёма `state_version` — как `action_debt`: это производное темпа, а не конкурирующее состояние. Все команды боя уже идут в транзакции (`GameReplayTransaction`), поэтому запись листа и прогресса атомарна.
- **R2. Один попутчик на действие.** `action_progress` — карта по ключу актора `kind:id`; внутри `riders` — карта по коду карточки. Повторное объявление того же действия при живом попутчике — ошибка. Пустые карты вычищаются.
- **R3. Форма записи.**
  ```json
  {
    "character:12": {
      "riders": {
        "dragon-blood": {
          "action_code": "dragon-blood",
          "target": { "kind": "points", "amount": 2, "resource_code": "action-points" },
          "progress": 1,
          "parameters": { "x": 1, "n": 2, "t": 6000 },
          "state_parameters": { "lineage": { "codes": ["lineage-strength"] } },
          "round": 3
        }
      }
    }
  }
  ```
- **R4. Цель — только из компонентов ОД.** Для сопутствующей карточки цель берётся из её `action_components` с кодом ресурса хода (`action-points`):
  - целое `N` → `{kind: 'points', amount: N}`;
  - `{type: 'turn', count: K}` → `{kind: 'turn', amount: K}` (требуется `K × живой лимит`).
  Несколько компонентов ОД суммируются; размерные и `chosen` суммы у сопутствующей карточки запрещены, другие ресурсные компоненты — тоже (неясно, когда их платить). Валидация — в спеке и повторно в рантайме.
- **R5. Объявление ничего не стоит.** `perform` сопутствующей карточки не списывает ОД, не применяет `apply_state`, не выполняет операции (поза/движение): он проверяет доступность, разбирает выбор кодов и пишет попутчика с `progress = 0`. Цена карточки — это цель, а не платёж.
- **R6. Кредит — фактически списанные ОД.** Каждый раз, когда актор реально списывает ОД в бою, сумма прибавляется **всем** его живым попутчикам. Кредит ставится в пяти местах, где списание уже известно и есть бой: действие/шаг процесса, объявление удара, каст заклинания, объявление реакции/поддержки. Долг: кредитуется то, что реально списано сейчас; поздняя доплата кредитуется при доплате. Двойного кредита нет.
- **R7. Завершение — по цели.** `points`: `progress ≥ N`. `turn`: `progress ≥ K × живой лимит` ресурса карточки; лимит читается заново из свежего листа, не фиксируется. Пересчёт при каждом кредите и в конце хода (`GameTurnEnd`), где лимит чаще всего и меняется.
- **R8. Завершение накладывает состояния карточки.** Все `apply_state` эффекты выполняются одним пакетом операций листа: параметры = статические `parameters` + `parameter_map` (из параметров способности) + выбор игрока (`state_parameters`). Запись листа — CAS по версии после списания; затем попутчик удаляется и пишется прогресс. Ошибка — откат всей команды.
- **R9. `concomitant` — флаг базы способности.** `concomitant: true` в `AbilityBase` (PHP и TS), только для `type: action`. Валидация: есть компонент ОД, нет запрещённых компонентов, есть хотя бы один `apply_state`. В редакторе — переключатель с пояснением; в подписи карточки — «сопутствующее».
- **R10. Параметры состояния из способности.** `ApplyStateEffect` получает:
  - `parameter_map?: Record<string, string>` — параметр состояния ← код параметра способности (например, `duration ← n`);
  - `choices?: Record<string, string>` — параметр-список состояния ← код параметра-потолка способности (например, `codes ← x`).
  Значения `code`-параметров приходят в объявлении (`stateParameters`), проверяются по каталогу состояния, `max_choices` и потолку из `choices`. Остальные параметры заполняются `parameter_map` или дефолтом состояния. Кодов карточек в механике нет.
- **R11. Параметры покупки — из автоматической ссылки.** `x`, `n`, `t` читаются через `CharacterRaceAbilityCodes::getParameters` (ссылка вида `draconids` → `dragon-blood`), при отсутствии — дефолт карточки. В G4a аргхат получает `x = 1`; `lineage_modify` поднимет до 2 в G7. Это осознанный промежуточный шаг, зафиксирован в открытых вопросах.
- **R12. Ввод выбора — `stateParameters`.** Новое необязательное поле тела команды действия: `{ "<state_code>": { "<parameter>": ["<code>", ...] } }`. Разрешено только для сопутствующих карточек; незнакомое состояние, параметр, не типа `code`, неизвестный код каталога, превышение `max_choices` или потолка `x` — отказ. Для обычных действий поле запрещено.
- **R13. Откат — требование `state_absent`.** Новый тип требования `{ type: 'state_absent', state_code }`: не выполнено, если в листе есть живая строка состояния. Проверяется общим `AbilityRequirementCheck` через новые факты `RequirementValues.states` (набор кодов активных состояний). У `dragon-blood` — `state_absent: lineage-cooldown`.
- **R14. Цена `dragon-blood` — 2 ОД.** Карточка остаётся с ценой `2 ОД`; цель — 2 ОД. Форма «1 ход» поддерживается общим механизмом и тестируется мок-карточкой, но у Грогхаара не используется. Вопрос баланса вынесен в открытые.
- **R15. Снятие.** Выход из боя (`GameCharacterRelease`), смена состава (`GameBattleMutator`) чистят запись актора. Конец боя удаляет строку боя вместе с прогрессом. Отдельного тика «сгорания» нет.
- **R16. Сервер — единственный источник.** Клиент не считает прогресс и не присылает цель: только выбор кодов. Итог действия и `game.getBattleSheets.concomitant` отдают попутчиков актора (код карточки, набрано, требуется, цель, выбранные коды). Сырая карта `action_progress` наружу не выходит; в G4b форма ответа названа `concomitant` и убрана из `game.detail`.

## 3. Примитивы

### 3.1 `concomitant` в `AbilityBase`

- PHP: поле `bool $concomitant` в `AbilityBase`, чтение `SpecShape::bool($document, 'concomitant')` в `AbilityBases`, геттер `isConcomitant()`.
- TS: `concomitant?: boolean` в `AbilitySpecBase`; `createEmptySpec`/нормализация/сериализация; чекбокс в `AbilityRestFieldsEditor` или отдельном блоке.
- Валидация PHP (`RuleSpecTest` через `AbilitySpecValidator`-подобный сервис) и TS (`RuleValidationService`):
  - `concomitant` допустим только у `type: 'action'`;
  - есть хотя бы один ресурсный компонент `action-points`;
  - суммы ОД — целое ≥ 1 или `turn` с `count ≥ 1`;
  - нет других ресурсных компонентов;
  - есть хотя бы один `apply_state`.
- Подпись: `FormatAbilityService`/`RuleViewLabelService` — «Сопутствующее действие».

### 3.2 `ApplyStateEffect.parameter_map` и `choices`

- PHP: два необязательных массива в конструкторе и геттеры; чтение `SpecShape::object($row, 'parameter_map')`, `SpecShape::object($row, 'choices')`; значения — непустые строки.
- TS: `parameter_map?: Record<string, string>`, `choices?: Record<string, string>` в `ActionEffect` варианта `apply_state`; валидация формы; редактор — две таблицы «ключ → код».
- Рантайм проверяет ключи по живой спеке состояния при объявлении/завершении (жёсткая кросс-проверка в валидации правил не нужна).
- Подпись: «параметры состояния: duration ← n» / «выбор кодов: codes (потолок x)».

### 3.3 Требование `state_absent`

- PHP: `StateAbsentRequirement` в `Dto/Spec/Ability/Requirement/`, чтение в `AbilityRequirements::keywordByType`, ветка в `AbilityRequirementCheck::leaf`.
- Факты: `RequirementTraits` или новый `RequirementStates` в `RequirementValues`; `CharacterRequirementFacts` заполняет коды живых строк `sheet.states`.
- TS: вариант `Requirement`, валидация, `RequirementNodeEditor` (выбор состояния из справочника), подпись.
- Семантика: `true`, если строки нет; `false`, если есть; `null` не используется (факты всегда известны).

### 3.4 Поле боя `action_progress`

- `GameBattleTable::stateFields()` — `new JsonField('action_progress', ...)`.
- `GameBattleRecord` — `getActionProgress()` + чтение `GameRowFields::map`.
- `GameBattleRepository`:
  - `replaceActionProgress(int $battleId, array $map): void` — без CAS и без версии (по образцу `replaceActionDebt`);
  - чтение через запись.
- Миграция таблицы — штатная (`composer` миграции SmartTable; проверить, как добавлялись `current_speed`/`marks`).

## 4. Рантайм

### 4.1 Сервис `GameConcomitant`

Чистые расчёты без БД:

- `targetOf(AbilityActionSpec $spec): array{kind: string, amount: int, resource_code: string}` — цель из компонентов;
- `ridersOf(array $progress, string $key): array<string, array<string, mixed>>`;
- `declare(array $progress, string $key, array $rider): array{progress: array<string, mixed>, rider: array<string, mixed>}`;
- `credit(array $progress, string $key, int $spent): array{progress: array<string, mixed>, riders: array<string, array<string, mixed>>}`;
- `completed(array $riders, int $liveLimit): array<int, array<string, mixed>>` — кто достиг цели;
- `clearActor(array $progress, string $key): array<string, mixed>`;
- `requiredOf(array $rider, int $liveLimit): int`.

### 4.2 Сервис `GameConcomitantActions`

Оркестрация с портами (лист, правила, репозиторий боя, чат не нужен):

- `declare(GameRecord $game, GameBattleRecord $battle, string $kind, int $id, AbilityActionSpec $spec, array $input): array` — проверяет доступность, разбирает `stateParameters`, собирает параметры покупки, пишет попутчика; возвращает обновлённую карту прогресса и сводку для ответа.
- `credit(GameRecord $game, GameBattleRecord $battle, string $kind, int $id, int $spent, int $sheetVersion): array{sheetVersion: int, progress: array<string, mixed>, completed: list<string>}` — кредит, завершение, запись листа и прогресса.
- `recheck(GameRecord $game, GameBattleRecord $battle): array{progress: array, sheetVersions: array<string, int>}` — пересборка завершений по живому лимиту (конец хода).
- `release(GameRecord $game, GameBattleRecord $battle, string $kind, int $id): void` — снятие записи актора.
- `summary(array $rider, int $liveLimit): array` — `{actionCode, progress, required, kind, codes}` для ответа и проекции.

### 4.3 Точки кредита

| Место | Когда | Сумма |
| --- | --- | --- |
| `GameActionApply::performedApply` / `descriptiveApply` | после исполнения/описательного шага | `performed['spent']` (ОД) |
| `GameStrikeSpendAttacker::spendAttacker` | после списания объявления удара | `$spent` |
| `GameSpellCast` | после `perform->spend` и после `castDebt` | списанные ОД |
| `GameStrikeSingleDefender` / `GameStrikeWideOpening` | после `declaredSpend->spend` для реакции/поддержки | списанные ОД записи |
| `GameActionDebtStep` | при доплате долга | фактически списанные ОД |

Правило: кредит вызывается **только если** сумма > 0 и у актора есть попутчики. Если попутчиков нет — ни чтения прогресса, ни записи боя нет (нулевые накладные).

### 4.4 Объявление

1. `GameActionCards::assertServerPerformable` — карточка проходит (флаг не мешает).
2. Дополнительно для `concomitant`:
   - нет живого попутчика этого действия;
   - `stateParameters` разрешён и проверен;
   - цель вычислена;
   - параметры покупки `x/n/t` собраны из автоматической ссылки расы.
3. `perform` возвращает без списаний и без операций:
   ```json
   { "concomitant": { "declared": true, "actionCode": "dragon-blood", "required": 2, "kind": "points", "progress": 0 } }
   ```
4. `GameActionOutcome::store` пишет бой как обычно (ожидание не меняется) и прогресс актора.

### 4.5 Завершение

1. `completed` отбирает попутчиков по цели.
2. Для каждого — `apply_state` эффекты карточки в операции `putState` с параметрами:
   - статические `parameters`;
   - `parameter_map`: значение параметра способности (из снимка попутчика);
   - `state_parameters`: выбранные списки кодов.
3. Одна запись листа CAS по версии после списания; при нескольких завершённых — один пакет операций.
4. Попутчики удаляются, прогресс пишется. Состояние-откат ставится тем же пакетом (второй `apply_state` карточки).
5. Если завершённый попутчик был единственным — ключ актора удаляется.

### 4.6 Конец хода и снятие

- `GameTurnEnd` сначала исполняет Ожидание, затем тики листа и только после этого кредитует попутчиков на фактически списанные Ожиданием ОД; без этого прогресс не рос при передаче хода. Кредит идёт до `recheck`, а бой перечитывается, чтобы `recheck` не записал старую карту прогресса.
- `GameTurnEnd` после смены хода вызывает `recheck` — «живой лимит» мог измениться (новый ход, эффекты, урон).
- `GameCharacterRelease` — `release` для выходящего.
- `GameBattleMutator::removeMember`/`setRoster` — `release` для исключённых.
- Конец боя — строка удаляется, чистить нечего; тест подтверждает, что осиротевших записей нет.

## 5. Карточки (миграция 107, `--from=106`)

| Карточка | Правка |
| --- | --- |
| `dragon-blood` | `concomitant: true`; блок требований уровня 1: `state_absent: lineage-cooldown`; у `apply_state lineage` — `parameter_map: {duration: 'n'}`, `choices: {codes: 'x'}`; новый эффект `apply_state lineage-cooldown` с `parameter_map: {duration: 't'}` |
| `lineage` | без изменений |
| `lineage-cooldown` | без изменений |

Цена остаётся `2 ОД` — это цель, а не платёж.

## 6. PHP/TS-паритет и редактор

- PHP DTO + парсер + валидация + подписи; TS DTO + валидация + подписи.
- Редактор способности: чекбокс «Сопутствующее действие», поля `parameter_map`/`choices` в редакторе `apply_state`, выбор `state_absent` в `RequirementNodeEditor`.
- Моки: `mockLineageImport.ts` — `concomitant`, требование, два `apply_state` с картами; новая мок-карточка с ценой-`turn` для теста формы.
- Проекция боя: `game.getBattleSheets.concomitant` — попутчики актора (код, набрано, требуется, цель, коды); сырой `action_progress` остаётся серверным.

## 7. Тесты

- **Rule PHP**: чтение/валидация `concomitant`, `parameter_map`, `choices`, `state_absent`; отказы (не-действие, нет ОД, чужой ресурс, размерная сумма, нет `apply_state`).
- **Rule TS**: те же ветки в `ruleValidation.test.ts`, подписи.
- **Character PHP**: факты активных состояний для `state_absent`.
- **Game PHP (unit)**: `GameConcomitant` — цель, кредит, завершение, `turn`-цель, очистка, защита от отрицательных/чужих значений.
- **Game PHP (MySQL)**: объявление (без списания), кредит ударом/действием/кастом/реакцией, завершение с параметрами `codes/duration`, откат блокирует повторное объявление, снятие при выходе и конце хода, повторное объявление — отказ.
- **Vue**: редактор (чекбокс, карты, требование), моки, проекция `actionProgress`.
- Гейт шага: `composer stan` + `composer test:unit`, vitest Rule+Character, `vue-tsc`, eslint, prettier; `composer maps`/`docs-check`. Полный прогон — после ручной проверки.

## 8. Открытые вопросы

- **Цена `dragon-blood`.** Цель 2 ОД завершается почти сразу (одним ударом). Альтернатива — `{type: 'turn', count: 1}` (полный ход). Оставлено 2 ОД по текущей карточке; форма «ход» поддержана и протестирована. Если автор захочет иначе — одна строка в миграции.
- **`x` аргхата до G7.** В G4a `x = 1` у всех: аргхат получит второй выбор только после резолвера `lineage_modify`.
- **Доступ к кодам до G7.** В G4a доступен весь каталог `lineage` (не более `x`); `lineage_access` начнёт ограничивать в G7.
- **Изменение лимита ОД вне кредита и конца хода.** Завершение проверится на ближайшем событии; отдельного реактивного триггера на каждую правку листа нет.

## 9. Журнал

| Дата | Изменение |
| --- | --- |
| 2026-12-03 | План написан. Хранение прогресса — `game_battle.action_progress` без CAS. Примитивы: `concomitant`, `parameter_map`/`choices` у `apply_state`, `state_absent`. Цена остаётся 2 ОД. |
| 2026-12-03 | PHP-модель: `AbilityBase.concomitant`, `ApplyStateEffect.parameter_map`/`choices`, `StateAbsentRequirement`, факты `RequirementStates`, манифест спеки. Рантайм: `GameConcomitant` + `GameConcomitantActions`, поле боя `action_progress`, объявление без списания, кредит в действии/ударе/касте/реакции, завершение с параметрами, `recheck` в конце хода, снятие при выходе и смене состава. Миграция 107 (от 106) — dry-run чистый. Тесты: `GameConcomitantTest`, `GameConcomitantMysqlTest` (объявление, кредит ударом, `lineage`/откат, повторный отказ), `RuleSpecTest`, `AbilityRequirementCheckTest`; `composer stan` и unit 1699 — OK. |
| 2026-12-03 | Кредит добавлен в доплату действия (`GameActionDebtStep`), доплату на конце хода (`GameTurnContinue`) и прикрытие (`GameStrikeSingleCoverPhase`). Итог действия отдаёт `concomitant: {declared, riders}`. Выбор кодов обязателен: пропуск `choices`-параметра — отказ. `php bin/setup.php` добавил колонку `action_progress`. |
| 2026-12-03 | G4b: `game.getBattleSheets` отдаёт `concomitant` (готовая проекция, `required` по живому лимиту), сырой `actionProgress` убран из `game.detail`. Потолок `x` в объявлении теперь берётся из разрешённых параметров (автоматическая ссылка вида → дефолт спеки), а не только из дефолта. |
| 2026-12-06 | Ожидание конца хода тоже кредитует попутчиков: `GameTurnEnd` после тиков листа передаёт фактически списанные ОД в `GameConcomitantActions::credit` и перечитывает бой перед `recheck`. Ручная проверка показала, что при передаче хода прогресс оставался нулевым. Добавлена отмена одного попутчика (`game.cancelConcomitant`) с проверкой владельца/ГМа. |
