# План: автофокус текущего участника при входе и перезагрузке

**Статус:** ~ПЛАН~, 2026-12-06
**Реализация:** ~VUE~, ~МОК~
**Опираться на:** ~VUE~, ~PHP~ (контракт `battle.order` / `activeIndex`)

Роудмап — [`battleground-roadmap.md`](battleground-roadmap.md), шаг B1.
Канон сцены и боя — [`battleground-system.md`](battleground-system.md).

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
`draft-front_1.2ds/src/modules/Roleplay/Game/Dto/Combat/GameActiveTurn.ts`:

```ts
export interface GameActiveTurn {
  key: CombatEntityKey;
  battleId: number | null;
  round: number;
  activeIndex: number;
}
```

### `InitiativeTrack`

- `activeTurn(): GameActiveTurn | null` — по `initiative.value`:
  - `active === true`;
  - `activeIndex !== null`;
  - участник по индексу существует.
- `activeParticipantKey(): CombatEntityKey | null` — при необходимости.
- watch `turn` перевести с `activeIndex` на `[activeIndex, round]`.
- `defineExpose` расширить `activeTurn`.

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

- `loaded = computed(() => state.value !== null && !loading.value)`.
- `focusTurn(key): boolean`:
  - `null` → `false`;
  - фигура не найдена или `!isPlaced` → `false`;
  - `!canEdit && isHidden` → `false`;
  - выставить `activeBoardId`, `roofVisible`, `nextTick(canvas.reveal)`;
  - если `canMove` — `selectPieceForControl(piece.id)`;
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

1. `activeTurn = computed(() => combatPanel.value?.activeTurn() ?? null)`.
2. Если подпись `turn` изменилась:
   - `turnKey.value = key`;
   - `chat.onTurn(key)`;
   - запомнить подпись хода.
3. Если `activeTurn` есть и `sceneWorkspace.loaded === true`:
   - если подпись `focus` ещё не обработана — вызвать
     `sceneWorkspace.focusTurn(key)`;
   - запомнить подпись `focus` **после** попытки, независимо от результата,
     чтобы не дёргать камеру на каждом обновлении фигур.
4. Если `sceneWorkspace.sceneId` изменился — подпись `focus` новая, попытка
   повторяется один раз.
5. Если `sceneWorkspace` ещё `null` или `loaded === false` — не помечать
   попытку, ждать загрузки.
6. Если пользователь вручную выбрал другую фигуру, подписи не меняются,
   повторного фокуса нет.
7. При смене `round`/`activeIndex` подписи меняются, фокус выполняется снова.
8. При `preparing`, `activeTurn === null` или отсутствии сцены — ничего.

`chat.onTurn` вызывается только при смене подписи хода, а не при повторной
попытке фокуса после загрузки сцены. Это сохраняет ручной выбор говорящего,
если сцена догрузилась позже.

## Файлы

- `draft-front_1.2ds/src/modules/Roleplay/Game/Dto/Combat/GameActiveTurn.ts` — новый.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Component/InitiativeTrack.vue`.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Component/Detail/GameCombatPanel.vue`.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Composables/useGameSessionShell.ts`.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Composables/useGameScenePlay.ts`.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Component/Scene/GameSceneWorkspace.vue`.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Dto/Scene/GameSceneWorkspaceHandle.ts`.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Service/GameTurnFocusGuard.ts` — новый.
- тесты: `__tests__/Service/gameTurnFocusGuard.test.ts`,
  `__tests__/Service/gameSceneTurnFocus.test.ts`,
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

- chat speaker обновляется только при смене хода.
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
- `npx vitest run draft-front_1.2ds/src/modules/Roleplay/Game/__tests__/Service/gameSceneTurnFocus.test.ts`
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

- Если `sceneWorkspace.loaded` определяется по `pieces`, а не по завершению
  `store.load`, фокус может сработать на половине фигур. Определение должно
  быть «state + geometry + pieces загружены».
- Если `chat.onTurn` вызывать на каждой попытке фокуса, можно сбросить ручной
  выбор говорящего после догрузки сцены. Поэтому чат — только на смене хода.
- `followTurn` используется в других местах; совместимую обёртку оставляем до
  отдельной чистки.
