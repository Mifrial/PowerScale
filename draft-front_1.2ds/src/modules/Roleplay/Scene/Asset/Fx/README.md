# Запечённые эффекты PixelFX

Эффекты из библиотеки [`pixelfx`](https://github.com/patch-gg/pixelfx) — 244 процедурных
пиксельных VFX, написанных как JS-код. Библиотека — **dev-инструмент**: в рантайм попадает
только запечённый спрайт-лист (PNG + JSON), сам JS не импортируется и в `src/` не копируется.

Лицензия — MIT, Copyright (c) 2026 Patch и Hugo Duprez (часть эффектов адаптирована из
открытых работ Hugo Duprez). Условия и NOTICE библиотеки обязательны к сохранению.

## Как переэкспортировать

```bash
git clone --depth 1 https://github.com/patch-gg/pixelfx.git /tmp/pixelfx
cd /tmp/pixelfx
node tools/render.mjs lightning/lightning-strike --sheet
# → records/lightning/lightning-strike/lightning-strike.png
# → records/lightning/lightning-strike/lightning-strike.json
```

Другие параметры экспорта: `--opts '{"palette":["#102","#215","#43a","#8cf","#cff","#fff"]}'`
(палитра), `--seed N` (другой вариант случайности), `--gif`/`--mp4` (посмотреть движение),
`--bg none` (контактный лист без подложки).

## Формат листа

Формат Aseprite: PNG-сетка кадров + JSON с прямоугольниками кадров и длительностями.
Наши метаданные — в `meta.pixelfx`: `fps`, `loop`, `frames`, `frameSize`, `pivot`, `columns`.
`pivot` — точка привязки в art-пикселях относительно левого верхнего угла кадра;
у эффектов удара это точка в земле, поэтому спрайт ставится на точку ног фигуры.

## Что лежит здесь

| Лист                                   | Кадров | FPS | Длительность | Pivot        | Источник                     |
| -------------------------------------- | ------ | --- | ------------ | ------------ | ---------------------------- |
| `LightningStrike/lightning-strike.png` | 91     | 30  | 3.03 с       | `[120, 228]` | `lightning/lightning-strike` |
| `ChainArc/chain-arc.png`               | 28     | 30  | 0.93 с       | `[76, 56]`   | `lightning/zap-hit`          |
| `Electrified/electrified.png`          | 60     | 30  | 2 с          | `[54, 76]`   | `lightning/electrified`      |
| `Electrocharge/electrocharge.png`      | 120    | 30  | 4 с          | `[68, 92]`   | `lightning/ball-lightning`   |

`ChainArc/chain-arc.png` — направленный лист: удар приходится в `pivot`, а дуга уходит
влево по кадру. Сцена поворачивает лист к предыдущей цели и растягивает по расстоянию,
поэтому лист годится только для звена цепи (связка «от цели к цели»), а не для удара
с неба.

`Electrified/electrified.png` — одноразовый эффект на цель: дуги по силуэту, искры и
вспышки тела. Масштабируется по высоте фигуры, а не по экрану.

`Electrocharge/electrocharge.png` — зацикленный шар электрозаряда. В метаданных
`meta.pixelfx.orbitFront` лежит по кадру признак «шар движется вправо»: такой кадр
рисуется перед фигурой, остальные — за ней. `orbitScale` — доля масштаба фигуры.
