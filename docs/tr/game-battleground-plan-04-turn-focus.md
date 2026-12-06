# План: автофокус текущего участника при входе и перезагрузке

**Статус:** ~СДЕЛАНО~, 2026-12-06 — автофокус, `focusTurn` и guard в коде; unit-тесты
зелёные, ручная проверка сценариев — за пользователем.
**Реализация:** ~VUE~, ~МОК~
**Опираться на:** ~VUE~, ~PHP~ (контракт `battle.order` / `activeIndex`)

Роудмап — [`battleground-roadmap.md`](battleground-roadmap.md), шаг B1.
Канон сцены и боя — [`battleground-system.md`](battleground-system.md).

## Что вошло

- `GameActiveTurn` (`Dto/GameActiveTurn.ts`) — ключ хода, `battleId`, `round`,
  `activeIndex`.
- `InitiativeTrack.activeTurn()` — hoisted-функция, отдаётся через
  `defineExpose`; watch `turn` слушает `[activeIndex, round]`.
- `GameCombatPanelHandle.activeTurn` — панель пробрасывает метод шкалы.
- `useGameScenePlay`: `loaded` (сверка `state.sceneId` с заказанной сценой) и
  `focusTurn(key): boolean` — камера/этаж/крыша для любого размещённого
  видимого участника, управление — только при `canMove`; `followTurn`
  осталась совместимой обёрткой.
- `GameTurnFocusGuard` — статeless-сервис подписей `turn`/`focus`;
  последняя подпись живёт в оболочке.
- `useGameSessionShell`: computed `activeTurn` и watcher автофокуса; `onTurn`
  больше не зовёт `followTurn` и отвечает только за `turnKey` и чат.
- Тесты: `__tests__/Service/gameTurnFocusGuard.test.ts`,
  `__tests__/Composables/gameSceneTurnFocus.test.ts`.

## Проблема

При входе в уже идущий бой или перезагрузке страницы текущего участника
приходится выбирать вручную. При передаче хода это работает, потому что
`InitiativeTrack` эмитит `turn`, а оболочка вызывает `followTurn()`.

На загрузке цепочка рвётся:

1. `GameApi.getGame()` в PHP-режиме кладёт `battle.order`, `activeIndex` и
   `round` в `gamePhpBattleContext` → `getScale()`.
2. `InitiativeTrack.load()` получает шкалу и watch по `activeIndex` эмитит
   `turn`.
3. `useGameSessionShell.onTurn()` зовёт `sceneWorkspace.followTurn()`.
4. `GameSceneWorkspace` в этот момент ещё не смонтирован или `store.pieces`
   пуст. `followTurn()` молча выходит.
5. Повторного вызова после загрузки фигур нет.

Дополнительно:

- watch в `InitiativeTrack` не реагирует на смену только `round`;
- наружу нет ключа текущего участника — `GameCombatPanelHandle` отдаёт только
  `activeScaleKeys()`;
- `followTurn()` не отделяет показ камеры от выдачи управления;
- нет guard, который не даёт повторно перебить ручной выбор.

## Принятые решения

- Камера, этаж и крыша переключаются на любого видимого и размещённого
  участника с `activeIndex`.
- `selectPieceForControl()` и режим движения включаются только при
  `canMove = true`.
- Скрытую от игрока фигуру не показываем и не подсвечиваем.
- Сцену автоматически не переключаем: фокус работает только на уже
  загруженной сцене.
- При смене сцены во время боя — одна попытка фокуса на новую сцену.
- Говорящий в чате обновляется по текущей семантике `onTurn`:
  `resolveActiveKey()` оставляет только доступные пользователю источники речи.
- Смена `round` без смены `activeIndex` — новый ход.
- Если участник не размещён, скрыт или не найден — фокус не выполняется,
  `turnKey` и плашка хода остаются.
- Ручной выбор пользователя не перебивается до следующего хода или смены
  сцены.

## Контракты

### `GameActiveTurn`

Новый DTO, например
`draft-front_1.2ds/src/modules/Roleplay/Game/Dto/GameActiveTurn.ts`:

```ts
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';

export interface GameActiveTurn {
  key: CombatEntityKey;
  /** Числовой бой PHP; в mock — null, подпись строится по gameId. */
  battleId: number | null;
  round: number;
  activeIndex: number;
}
```

`round` уже есть в `GameInitiative`; отдельного поля в `GameBattleState`
(mock) нет, поэтому `battleId` берётся из `gamePhpBattleContext.battleId`.

`battleId` в `GamePhpBattleContext` — обычное поле, не `ref`. `activeTurn()`
читает его внутри `computed`, поэтому смена боя без смены `initiative` не
пересчитает подпись. Сейчас `rememberScale()` кладёт новый объект шкалы, и
`computed` пересчитывается; если появится смена боя без новой шкалы, `battleId`
нужно сделать реактивным так же, как `battleVersion`.

### `InitiativeTrack`

- `activeTurn(): GameActiveTurn | null` — по `initiative.value`:
  - `active === true`;
  - `activeIndex !== null`;
  - участник по индексу существует;
  - `round` есть в `GameInitiative`, `battleId` — из `gamePhpBattleContext`.
- Существующий `activeParticipantKey` (computed, объявлен ниже
  `defineExpose`) переиспользовать, второй такой же не заводить.
- watch `turn` перевести с `activeIndex` на `[activeIndex, round]`.
- `defineExpose` расширить `activeTurn`.

Важно: текущий `defineExpose` стоит выше объявления `activeParticipantKey`.
Нельзя просто добавить туда ссылку на `computed`, объявленный ниже, — это
TDZ-ошибка (`defineExpose` исполняется в setup). Либо `activeTurn` — обычная
hoisted-функция, либо `defineExpose` переносится ниже вычисляемых значений.
Сейчас безопасный вариант — hoisted `function activeTurn()`.

### `GameCombatPanelHandle`

В `useGameSessionShell.ts`:

```ts
activeTurn: () => GameActiveTurn | null;
```

`GameCombatPanel.vue` пробрасывает метод из `InitiativeTrack`.

### `GameSceneWorkspaceHandle`

В `Dto/Scene/GameSceneWorkspaceHandle.ts`:

```ts
/** Показывает этаж, крышу и камеру; управление — только если canMove. */
focusTurn: (key: CombatEntityKey | null) => boolean;
/** Сцена и фигуры реально загружены. */
readonly loaded: boolean;
```

`followTurn` можно оставить обёрткой над `focusTurn` на время перехода, чтобы
не ломать другие вызовы.

### `useGameScenePlay`

- `loaded = computed(() => !store.loading && state.value !== null &&
  geometry.value !== null && state.value.sceneId === props.sceneId)`.
  Проверять `pieces.length` нельзя: пустая сцена — валидный случай, а
  `store.load()` выставляет `loading = false` только после загрузки фигур.
- `focusTurn(key): boolean`:
  - `null` → `false`;
  - фигура не найдена, `!isPlaced` или `boardId === null` → `false`;
  - `!canEdit && isHidden` → `false`;
  - выставить `activeBoardId`, `roofVisible`, `nextTick(canvas.reveal)`;
  - если `piece.canMove` — `selectPieceForControl(piece.id)`;
  - вернуть `true`, если камера/этаж/крыша применены, даже когда управление
    не выдано.
- `followTurn(key)` — совместимая обёртка, вызывает `focusTurn`.
- `GameSceneWorkspace.vue` отдаёт `focusTurn` и `loaded` в handle.

## Оркестрация в `useGameSessionShell`

Вводится чистый guard `GameTurnFocusGuard` (новый сервис), чтобы его можно
было тестировать без компонентов.

Подписи:

```text
turn:  ${battleId ?? gameId}|${round}|${activeIndex}|${key}
focus: ${turn}|${sceneId}
```

Алгоритм:

1. `sceneWorkspace.followTurn` убирается из `onTurn`. `onTurn` остаётся
   единственным местом, где обновляются `turnKey` и `chat.onTurn`; это
   сохраняет текущую семантику чата и не дублирует камеру.
2. `activeTurn = computed(() => combatPanel.value?.activeTurn() ?? null)`.
   `combatPanel` — template ref; когда панель появится, computed пересчитается.
3. `watcher` смотрит на `activeTurn`, `sceneWorkspace.value`,
   `sceneWorkspace.value?.sceneId`, `sceneWorkspace.value?.loaded`.
   При смене экземпляра `sceneWorkspace` (ref стал `null` или новым объектом)
   последняя подпись `focus` сбрасывается: после remount камера снова должна
   показать ходящего, даже если `sceneId` тот же.
4. Если `activeTurn` есть и `sceneWorkspace.value.loaded === true`:
   - вычислить подпись `focus`;
   - если она ещё не обработана — вызвать
     `sceneWorkspace.value.focusTurn(activeTurn.key)`;
   - запомнить подпись **после** попытки, независимо от результата,
     чтобы не дёргать камеру на каждом обновлении фигур.
5. Если `sceneWorkspace` ещё `null` или `loaded === false` — не помечать
   попытку, ждать загрузки. `loaded` не должен становиться `true` на старой
   сцене: он сверяет `state.sceneId` с `props.sceneId`.
6. Если пользователь вручную выбрал другую фигуру, подписи не меняются,
   повторного фокуса нет.
7. При смене `round`/`activeIndex` подпись `turn` меняется, фокус
   выполняется снова. Смена только `sceneId` меняет подпись `focus` и даёт
   ровно одну попытку на новую сцену.
8. При `preparing`, `activeTurn === null` или отсутствии сцены — guard ничего
   не делает. `turnKey` и чат при этом живут по текущей семантике `onTurn`,
   включая `null` при остановке шкалы.

Подпись `turn` строится по `battleId ?? gameId`, `round`, `activeIndex` и
`key`. `focus` = `turn` + `sceneId`. Сравнение — по строке, не по ссылке на
объект `GameActiveTurn`: computed каждый раз создаёт новый объект, и watcher
по объекту срабатывал бы лишний раз.

`GameTurnFocusGuard` — **статeless** сервис (правило фронта: классы-сервисы
не хранят изменяемое состояние). Он только строит подписи и отвечает, новая
ли она:

```ts
turnSignature(turn: GameActiveTurn | null, gameId: number): string | null;
focusSignature(turn: GameActiveTurn | null, gameId: number, sceneId: number | null): string | null;
/** false, если current === null: отсутствие хода не требует фокуса. */
isNew(previous: string | null, current: string | null): boolean;
```

Последняя обработанная подпись `focus` живёт в `useGameSessionShell` как
`ref<string | null>` (или обычная переменная setup), а не внутри сервиса.
Так guard тестируется без компонентов, а оболочка остаётся единственным
владельцем состояния.

## Файлы

- `draft-front_1.2ds/src/modules/Roleplay/Game/Dto/GameActiveTurn.ts` — новый.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Component/InitiativeTrack.vue`.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Component/Detail/GameCombatPanel.vue`.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Composables/useGameSessionShell.ts`.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Composables/useGameScenePlay.ts`.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Component/Scene/GameSceneWorkspace.vue`.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Dto/Scene/GameSceneWorkspaceHandle.ts`.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Service/GameTurnFocusGuard.ts` — новый.
- тесты: `__tests__/Service/gameTurnFocusGuard.test.ts`,
  `__tests__/Composables/gameSceneTurnFocus.test.ts`,
  `__tests__/Mock/mockGameInitiative.test.ts` (при необходимости).

## Этапы

### B1.1. Контракты и ключ хода

- `GameActiveTurn`.
- `InitiativeTrack.activeTurn()`.
- `GameCombatPanelHandle.activeTurn`.
- watch по `[activeIndex, round]`.

Проверка: `npx vitest run` на тесте шкалы/`GameApi`; ручная проверка, что
`activeTurn` не null после загрузки mock и PHP.

### B1.2. Разделение показа и управления

- `loaded` в `useGameScenePlay`.
- `focusTurn()` вместо молчаливого `followTurn()`.
- `focusTurn` не выходит на `canMove = false`, а показывает камеру.
- `selectPieceForControl` остаётся единственным местом включения управления.

Проверка: тест на фигуру с `canMove = false` — камера/этаж меняются,
`selectedPieceId` остаётся прежним.

### B1.3. Guard и оболочка

- `GameTurnFocusGuard` с подписями `turn` и `focus`.
- watcher в `useGameSessionShell` по `activeTurn`, `sceneWorkspace.sceneId`,
  `sceneWorkspace.loaded`.
- «показать» вызывается один раз на ход+сцену; «дать управлять» — внутри
  `focusTurn` по `canMove`.

Проверка: тест guard:
- до `loaded` фокус не вызывается;
- после `loaded` — один раз;
- повторное обновление — ноль вызовов;
- смена `round` — снова один;
- смена `sceneId` — снова один;
- ручной выбор не сбрасывает guard.

### B1.4. Чат и mock/PHP

- `onTurn` продолжает обновлять `turnKey` и `chat.onTurn`, но больше не зовёт
  `followTurn`; иначе камера сработает дважды — из `onTurn` и из guard.
- mock: `getInitiative` → `activeTurn` → `loaded` → фокус.
- PHP: `getGame` → `gamePhpBattleContext.getScale()` → `activeTurn` →
  `loaded` → фокус.
- `battleId` в подписи брать из `gamePhpBattleContext.battleId`; при его
  отсутствии — `gameId`.

Проверка: mock-сценарий загрузки во время боя; PHP-перезагрузка вручную.

## Поведение по случаям

| Случай | Камера/этаж/крыша | Выбор/управление | Чат |
| --- | --- | --- | --- |
| Ходящий размещён, видим, `canMove = true` | да | да | да |
| Ходящий размещён, видим, `canMove = false` | да | нет | да, если доступен |
| Ходящий скрыт от игрока | нет | нет | да (ключ хода) |
| Ходящий не размещён | нет | нет | да |
| Ходящего нет на загруженной сцене | нет | нет | да |
| Сцена грузится | ждём `loaded` | ждём | да |
| `preparing` / нет инициативы | нет | нет | нет |
| Смена сцены во время боя | одна попытка | по `canMove` | не повторяем |

## Тесты и проверка

- `npx vitest run draft-front_1.2ds/src/modules/Roleplay/Game/__tests__/Service/gameTurnFocusGuard.test.ts`
- `npx vitest run draft-front_1.2ds/src/modules/Roleplay/Game/__tests__/Composables/gameSceneTurnFocus.test.ts`
- при изменении моков — `npx vitest run .../__tests__/Mock/mockGameInitiative.test.ts`
- ручная проверка:
  1. бой на сцене, перезагрузка;
  2. передача хода;
  3. ручной выбор другого персонажа;
  4. смена сцены во время боя;
  5. скрытая фигура и `canMove = false`.

## Не входит

- Автоматическое переключение на `battle.sceneId`, если загружена другая
  сцена.
- Новые бары, кнопки и панели выбора хода.
- Изменение механики передачи хода.
- Пересчёт дистанций и атаки — это B2.

## Риски

- `loaded` по `pieces` или по одному `!loading` без сверки `sceneId` даст
  фокус на старой сцене или на половине фигур. Определение —
  «`!loading` + `state` + `geometry` + `state.sceneId === props.sceneId`».
  Пустой список фигур — валидный случай, его нельзя считать «не загружено».
- `defineExpose` в `InitiativeTrack` стоит выше `activeParticipantKey`;
  добавление туда ссылки на нижний `computed` — TDZ-ошибка. `activeTurn` —
  hoisted-функция или `defineExpose` переносится ниже.
- Если `followTurn` внутри `onTurn` и guard включены вместе, камера
  сработает дважды. `onTurn` отвечает только за `turnKey` и чат.
- `GameSceneWorkspace` может перемонтироваться (панель, `v-if`): при смене
  экземпляра `sceneWorkspace` нужно сбросить последнюю подпись `focus`, иначе
  после remount камера не покажет ходящего.
- Если `chat.onTurn` вызывать на каждой попытке фокуса, можно сбросить ручной
  выбор говорящего после догрузки сцены. Поэтому чат — только на событии хода.
- `followTurn` используется в тестовом моке; совместимую обёртку оставляем до
  отдельной чистки.
