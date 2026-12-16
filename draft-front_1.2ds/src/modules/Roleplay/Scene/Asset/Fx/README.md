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
| `FireBreath/fire-breath.png`           | 45     | 30  | 1.5 с        | `[132, 192]` | `fire/fire-breath`           |

`ChainArc/chain-arc.png` — направленный лист: удар приходится в `pivot`, а дуга уходит
влево по кадру. Сцена поворачивает лист к предыдущей цели и растягивает по расстоянию,
поэтому лист годится только для звена цепи (связка «от цели к цели»), а не для удара
с неба.

`Electrified/electrified.png` — одноразовый эффект на цель: дуги по силуэту, искры и
вспышки тела. Масштабируется по высоте фигуры, а не по экрану.

`Electrocharge/electrocharge.png` — зацикленный шар электрозаряда. В метаданных
`meta.pixelfx.orbitFront` лежит по кадру признак «шар движется вправо»: такой кадр
рисуется перед фигурой, остальные — за ней. `orbitScale` — доля масштаба фигуры.

`FireBreath/fire-breath.png` — конус «Пламенного выдоха»: веер из девяти узких
проходов `fire/fire-breath` с разными seed, повёрнутых от −44° до +44° с шагом
11° и наложенных с прозрачностью 0,45. Кадр расширен полями вокруг origin, край
пламени мягко обрезан маской по сектору ±45° и радиусу `reach = 124` art-px;
этот радиус в `meta.pixelfx.reach` совпадает с длиной конуса на поле. Файл
собран из библиотечного эффекта без изменения рецепта: исходные кадры взяты с
`margin: 70`, затем повёрнуты вокруг pivot и сложены.

Пересобрать этот лист можно из `pixelfx`: `fire/fire-breath` с `seed` 1–9 и
`--seed` (spread 0.24 по умолчанию), затем повернуть каждый проход вокруг pivot
на угол из веера, сложить с α 0.45 и применить маску конуса.
