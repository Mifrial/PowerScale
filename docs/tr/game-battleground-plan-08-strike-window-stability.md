# План: окно удара мигает и закрывается от раннего клика

**Статус:** ~СДЕЛАНО~, 2026-12-06 — окно защиты получает удар из боевого
ответа, запоздавшие ответы не воскрешают закрытый удар.
**Реализация:** ~PHP~, ~VUE~
**Опираться на:** ~PHP~, ~VUE~

Роудмап — [`battleground-roadmap.md`](battleground-roadmap.md), шаг B6.
Предыдущий шаг — [`game-battleground-plan-07-reaction-window.md`](game-battleground-plan-07-reaction-window.md).

## Симптом

В бою у защитника появляется окно удара. Сразу после появления видно, как
подгружаются данные, окно на мгновение закрывается и открывается снова.
Клик по кнопке в этот момент («Игнор», «Уклон» и т.п.) может закрыть окно
целиком; безопасно нажимать можно только после второй загрузки.

## Причина

Это регрессия `3c1b3371` («схлопнуть перечитывание боя после движения»).
До неё событие `strike` делало `game.getBattleSheets` + `game.get` +
`tryOpenPhpStrike`; после — только `getBattleSheets` + `tryOpenPhpStrike`.

`gamePhpBattleContext.openStrike` обновляется только в `GameApi.getGame()`
(`rememberPhpBattle` → `rememberOpenStrike`). `game.getBattleSheets` отдавал
`openWideStrike`, но не `openStrike`. Поэтому:

- окно строилось из устаревшего или пустого `openStrike`, а не из текущего
  удара;
- `tryOpenPhpStrike` на событии `strike` мог увидеть `openStrike = null` и
  закрыть окно (`useGameCombatPanel.ts`, ветка `!strike`);
- следующие `game.get` (из `load`, `check`, `battle`, `onStrikeRefresh`)
  возвращали удар и окно открывалось снова;
- ответы `game.get` не были упорядочены: запоздавший снимок с
  `openStrike = null` применялся поверх свежего и снова закрывал окно.

Дополнительно:

- `HitLaunchDialog` — обычный `v-dialog` без `persistent`: клик по подложке
  в момент пересоздания окна закрывал его и сбрасывал шаг;
- `hydrate()` перезапускался на каждую новую ссылку `props.phpOpenStrike`,
  которую приносил каждый `game.get`, — отсюда повторная «загрузка данных».

## Что сделано

**Сервер**

- `game.getBattleSheets` отдаёт `openStrike` в той же форме, что карточка
  игры (`GameStrikeProjection` + публичный `GameViewAssembler::openStrike`).
- `game.getBattleSheets` отдаёт `battleVersion` — версию боя на момент
  ответа (`GameBattleProjection::version`).

**Клиент**

- `GameBattleSheets` знает `openStrike` и `battleVersion`;
  `GameApi.getBattleSheets` обновляет боевой контекст, включая `openStrike`.
- `GamePhpBattleContext` не откатывает версию боя и не применяет
  `openStrike`/`openWideStrike` из версии ниже текущей: запоздавший ответ
  не воскрешает закрытое окно.
- `GameApi.getGame` применяет к контексту только последний запрос карточки;
  ответы, пришедшие не по порядку, боевой контекст не трогают.
- `tryOpenPhpStrike` получил поколение вызова: фоновый вызов, пока грузились
  листы, не открывает/не закрывает окно поверх более свежего. Явное
  «ответить» (`force`) не отменяется.
- `HitLaunchDialog`:
  - `persistent` — случайный клик по подложке не закрывает окно; закрытие
    остаётся кнопкой «Закрыть»;
  - `hydrate()` перезапускается по стабильному ключу удара (`strikeId`), а
    не по ссылке объекта; обновление условий того же удара идёт отдельным
    вотчером.

## Проверка

- `composer stan`, `composer test:unit`.
- `composer test:db -- --filter testBattleSheetsCarryOpenStrike`.
- Регресс: `testBattleSubsetAndSessionCard`,
  `testBattleSheetsCarryCurrentSpeed`, `testNpcStrikeStepsRequireWriter`,
  `testDeclareAndResolveLeavesSheet`.
- `npx vitest run src/modules/Roleplay/Game` — `gameApiBattleContext`,
  `gamePhpBattleContext` и весь модуль.
- Руками: защитник получает окно один раз с полными данными; ранний клик
  «Игнор» не закрывает его; повтор после ошибки не требует перезахода;
  после закрытия удара окно больше не открывается.

## Не входит

- Широкий удар: его `openWideStrike` уже приходил в боевом ответе и получил
  ту же защиту от запоздавших версий, но отдельного сценария «мигания» для
  него не воспроизводилось.
- Остальные потребители `game.get` не переводились на версионный гард:
  ограничение только боевым контекстом.
