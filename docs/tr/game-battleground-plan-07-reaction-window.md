# План: окно защиты на реакции — сбой сервера и потеря окна

**Статус:** ~СДЕЛАНО~, 2026-12-06 — сервер больше не падает на состояниях NPC;
окно реакции переживает сбой объявления.
**Реализация:** ~PHP~, ~VUE~
**Опираться на:** ~PHP~, ~VUE~

Роудмап — [`battleground-roadmap.md`](battleground-roadmap.md), шаг B5.
Бой на сцене — [`battleground-system.md`](battleground-system.md).

## Симптом

- В бою выбираешь защиту на реакции (например, «Игрон»), нажимаешь
  «Применить» — окно исчезает, защита не применяется.
- Переоткрыть окно можно только перезаходом на страницу `play`.
- Повтор даёт ошибку конфликта, после неё в инициативе видны лишние тела;
  с третьего раза удар проходит.

В журнале `log` ошибки `game.runAction` с кодом `GAME_INVALID`:

```text
Game check state fields are invalid
← Character state fields are missing (StateEffectiveFields::effectiveRows)
← GameCheckRoll::stateAdvantages
← GameStrikeConsequenceWill::maim / willEffect
← GameStrikeConsequenceEffects::build
← GameStrikeResolutionDamage::sheetEffects
```

## Причина

Сохранённый лист NPC намеренно хранится **без** эффективной проекции
состояний (`StateEffectiveFields::withoutProjection`): `stateFields` — derived
и не пишется в БД. У цели с любым состоянием (`wound`, `exhaustion`, `maim`)
в листе остаётся непустой `states`, а проекции нет.

`GameStrikeResolutionDamage::sheetEffects()` брал сырой снимок
(`GameStrikeSheets::snapshot()`) и передавал его в последствия удара. Строгий
читатель `StateEffectiveFields::effectiveRows()` при непустых `states` без
`stateFields` намеренно бросает исключение — иначе проверка увидела бы
устаревшие эффекты. Отсюда `GAME_INVALID` и откат всего закрытия удара.

Почему не каждый раз: проверка Воли и увечья запускается только когда удар
наносит урон/истощение. При промахе или нулевом уроне окно закрывается
нормально; при попадании с уроном — падает. Поэтому «с третьего раза».

Клиент при этом уже вёл себя корректно на уровне `onReactionSubmit`: ошибка
попадала в `reactionError`. Но окно к этому моменту могло быть закрыто
фоновым обновлением боя, а повторный выбор без перезагрузки был недоступен.

## Что сделано

- `GameStrikeResolutionDamage::sheetEffects()` проецирует лист через
  `GameStrikeSheets::project()` перед `consequences->effects()`: состояния
  пересчитываются, `stateFields` появляется, строгие проверки видят тот же
  лист, что и защита/карточка.
- `useGameCombatPanel.onReactionSubmit()`:
  - состояние и листы читаются **до** закрытия окна; сбой чтения не оставляет
    игрока без окна и без объяснения;
  - при ошибке `restoreReactionAfterFailure()` перечитывает бой и возвращает
    предложения, если удар всё ещё открыт; если удар уже закрыт — окно
    закрывается штатно.
- Тест `testStrikeMaimCheckUsesStoredNpcStates` в `GameStrikeMysqlTest`:
  NPC с состоянием `hurt` в сохранённом листе без `stateFields`, удар с
  уроном — закрытие проходит. Без правки тест падает тем же
  `Game check state fields are invalid`.

## Не входит

- Лишние тела в инициативе после перезагрузки не воспроизведены отдельно:
  похоже на состояние боя после ручной проверки, а не на дубли от удара.
  Если повторится — отдельная задача с дампом инициативы до/после.
- Остальные потребители сырого снимка (`selfDamage` и т.п.) не переведены на
  проекцию: их проверки не входят в этот сценарий. Отдельный аудит — по мере
  надобности.

## Проверка

- `composer stan`, `composer test:unit`.
- `composer test:db -- --filter testStrikeMaimCheckUsesStoredNpcStates`.
- Регресс: `testDeclareAndResolveLeavesSheet`,
  `testSpellCastAppliesElectricityAndSpendsAp`.
- Руками: NPC с раной/истощением, удар с уроном, защита на реакции —
  либо применяется, либо показывает ошибку и оставляет окно открытым.
