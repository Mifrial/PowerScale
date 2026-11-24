# План Asset Library 2 — превью ассетов через Core/Image

**Статус:** ~СДЕЛАНО~, 2026-11-24 — PHP, Vue и mock готовы; полный прогон —
после ручной проверки.

**Реализация:** ~PHP~, ~VUE~, ~МОК~

**Опираться на:** ~PHP~ (`Core/Image`, `Core/File`, `Core/User`), ~VUE~
(`Core/File`), [`asset-library-plan-01.md`](asset-library-plan-01.md),
[`image-plan-01.md`](image-plan-01.md).

Первый срез библиотеки отдаёт исходные байты: сетка грузит полноразмерные
картинки, хотя карточке хватает миниатюры. Это осознанный долг —
[`asset-library-plan-01.md`](asset-library-plan-01.md), §10. План закрывает
его: библиотека становится потребителем `Core/Image`, как аватар
([`image-plan-01.md`](image-plan-01.md)), но без кропа пользователя — превью
строится сервером при создании ассета и добирается data-шагом для старых
строк.

## 1. Решения

- **Превью — производная `Core/File`, а не отдельное хранилище.** Байты,
  `public_id`, архив и выдача остаются у File; Asset лишь просит Image
  построить уменьшенную копию и кладёт её через `IFiles::storeDerived`.
  Отдельной таблицы байтов и второго HTTP-эндпоинта нет.
- **Ссылка — `asset_item.preview_file_id`.** Nullable `IntField` без FK, как
  `user_avatar.file_id`: Asset не тянет схему File в свою установку, а строки
  файлов не удаляются, только архивируются. `meta` не используем — это данные
  потребителя, библиотека их не толкует.
- **Рамка сохраняет пропорции.** Превью — webp q85, длинная сторона не больше
  320 px. Целевые `width`/`height` считаются от размеров исходника, поэтому
  `FitMode::Cover` не режет картинку: пропорции рамки совпадают с пропорциями
  исходника. `Contain` не годится — свободное место заливается белым и убивает
  прозрачный фон декора.
- **Без апскейла.** Если длинная сторона исходника ≤ 320, превью не строим:
  `preview_file_id = null`, фронт берёт оригинал. Это дешевле и не мылит
  маленькие картинки.
- **Генерация — при `asset.create`.** Ассет создаётся один раз и файл не
  меняет (`asset.update` правит только `name`/`meta`), поэтому превью тоже
  строится один раз. Повторная генерация при чтении не нужна.
- **Soft-fail.** Если Image или File не смогли построить производную, ассет
  всё равно создаётся с `preview_file_id = null`; фронт грузит оригинал.
  Превью — оптимизация, а не смысл ассета. Сбой пишется в `ILogger`
  предупреждением, чтобы не терять диагностику Imagick. Ловим
  `MifrialException`, а не `ImageException|FileException`:
  `FileStorageException` (`exportTo`, `store`, диск) наследует
  `MifrialException` напрямую, и иначе сбой хранилища всплыл бы в HTTP как
  500. `TypeError` и прочие ошибки кода не глушим.
- **Источник — только свой оригинал.** `asset.create` переходит с
  `IFiles::requireReadable` на `requireOwned`, а `isDerived`-файлы
  отклоняются. Иначе производную нечем строить (у `storeDerived` владелец —
  текущий актор), и получается «из своего файла превью есть, из чужого — нет».
  UI это не ломает: диалог сначала грузит файл (`file.upload`, владелец —
  актор), затем создаёт ассет; общую часть наполняет админ своим файлом.
  Меняется только сценарий «ассет из чужого `publicId`» — теперь это
  `ASSET_FILE_INVALID`.
- **Backfill входит.** Для старых строк добавляется data-шаг
  `BackfillAssetPreviewsStep`: он проходит по `asset_item` с
  `preview_file_id = null` и строит превью. Штатные `copyOwnedTo` и
  `storeDerived` требуют текущего актора, а CLI-setup актора не имеет, поэтому
  в `Core/File` появляется отдельный привилегированный порт
  `IFileDerivedStore` с двумя входами: `copyForOwner` и
  `storeDerivedForOwner`. Оба проверяют, что источник принадлежит `$ownerId` и
  не архивный. Порт — только для setup/data-шагов, не для HTTP.
- **Оригинал не трогаем.** `filePublicId` и `contentBox` остаются прежними:
  Scene и Map продолжают получать исходный файл, а не превью. Превью — только
  для показа в библиотеке.

## 2. Контракты

### 2.1 Данные

```
asset_item
  preview_file_id  IntField  nullable, без FK
```

Строка ассета без превью валидна: поле `null`, JSON отдаёт
`previewPublicId: null`. На существующей установке колонку добавляет
`bin/setup.php`: `SmartTable` `updateTable` досоздаёт недостающие колонки и
индексы.

### 2.2 PHP

- `Dto/AssetRecord` — `previewFileId` (`optionalInt`) и `getPreviewFileId()`.
- `Repository/AssetItemRepository`:
  - `add()` получает `?int $previewFileId = null` и пишет колонку в той же
    вставке; превью строится до вставки, строка создаётся атомарно;
  - `updatePreview(int $assetId, int $previewFileId)` — для backfill;
  - `findWithoutPreviewAfter(int $afterId, int $limit)` — страница активных
    ассетов с `preview_file_id IS NULL`, сортировка по `id ASC`. Курсор по id,
    а не offset: строки, получившие превью, выпадают из фильтра и не сдвигают
    выборку.
- Новый порт `Core/File` — `Interface/Service/IFileDerivedStore`:

  ```php
  public function copyForOwner(int $ownerId, string $publicId, string $targetPath): FileRecord;
  public function storeDerivedForOwner(int $ownerId, string $sourcePublicId, string $sourcePath, string $originalName): FileRecord;
  ```

  Оба проверяют, что источник принадлежит `$ownerId` и не архивный, иначе
  `FILE_DENIED`. Реализация — `Service/FileDerivedService`; порт собирается в
  `FilePortFactory::createDerivedStore()` и публикуется в
  `Core/File/module.config.php`. Не для HTTP: только setup/backfill.
  Отдельный порт, а не методы на `IFiles`, чтобы привилегированный вход был
  явным и не расширял обычный контракт соседей.
- Новый `Service/AssetPreviewService`:

  ```php
  public function derive(FileRecord $source): ?FileRecord;                    // HTTP, текущий актор
  public function deriveForOwner(FileRecord $source, int $ownerId): ?FileRecord; // setup/backfill
  ```

  Общий порядок: если `width`/`height` неизвестны или
  `max(width, height) <= 320` — `null`; иначе целевые размеры с сохранением
  пропорций; copy источника во временный файл →
  `IImageTransform::transform($tmp, $spec)` → производная через File.
  Для HTTP — `IFiles::copyOwnedTo` + `IFiles::storeDerived`; для backfill —
  `IFileDerivedStore::copyForOwner` + `IFileDerivedStore::storeDerivedForOwner`.
  `MifrialException` (Image, File, `FileStorageException`) → предупреждение в
  `ILogger` и `null`; прочие `Throwable` не глушим.
  Целевая сторона — `max(1, (int) round(...))`: у крайних пропорций округление
  даёт 0, а `ImageTransformSpec` отвергает сторону меньше 1.
  Оба временных файла удаляются в `finally`, как в `UserAvatarService`.

- `Service/AssetFileResolver::requireImage()` — `IFiles::requireOwned` вместо
  `requireReadable`; дополнительно отклоняет `isDerived`. Ошибка остаётся
  `ASSET_FILE_INVALID`.
- `Service/AssetFileResolver::findPageFiles()` — `IFiles::activeFiles($ids)`
  вместо `activePublicIds` + N×`requireReadable`: один запрос на страницу,
  включая превью. `$ids` — объединение `file_id` и непустых
  `preview_file_id`; `null` отбрасывается до запроса.
- `Service/AssetHttpService`:
  - `create`: актор → коллекция → права на общую часть → `requireImage` →
    `name`/`meta` → `preview = previewService->derive($fileRecord)` →
    `add(..., $preview?->getId())` → сборка JSON;
  - `findPage`: собирает `file_id` + непустые `preview_file_id` одной пачкой и
    передаёт в сборщик оба `FileRecord`;
  - `update`: добавляет `preview_file_id` в выборку файлов.
- `Service/AssetViewAssembler::assemble()` получает второй `?FileRecord`
  (превью) и отдаёт `previewPublicId`.
- `Service/AssetPortFactory`:
  - `createHttp()` собирает `AssetPreviewService`: `IFiles` и
    `IFileDerivedStore` из `IFileContainer`, `IImageTransform` из
    `IImageContainer`, `ILogger` из `IKernelContainer`;
  - `createSetup()` собирает `AssetModuleSetup` с репозиторием, тем же
    `AssetPreviewService`, `IFiles` и логгером.
- `Setup/AssetModuleSetup` получает зависимости через
  `AssetPortFactory::createSetup()`; `getDataSteps()` возвращает
  `BackfillAssetPreviewsStep`. `module.config.php` меняет `'setup'` с
  class-string на closure, как у `Core/File`.
- `Setup/BackfillAssetPreviewsStep` — проход по страницам:
  `findWithoutPreviewAfter` → `IFiles::activeFiles([$fileId])` →
  `AssetPreviewService::deriveForOwner($source, $source->getOwnerId())` →
  `updatePreview`. Пропускает архивные ассеты, отсутствующие/архивные/
  `isDerived` источники и маленькие картинки; сбой одной строки не валит
  установку (warning в лог). `getId()` — `Library/Asset:backfill.previews`.
  Реестр setup выполняет шаг один раз: `run()`, затем `markApplied`. Курсор
  нужен только внутри одного прогона, а строка, у которой превью не
  получилось, при следующем `bin/setup.php` уже не пересматривается.
- `Core/Image` не меняется: используются существующие `IImageTransform`,
  `ImageTransformSpec`, `FitMode::Cover`, `OutputFormat::Webp`.

### 2.3 JSON

К существующему виду добавляется одно поле:

```json
{
  "filePublicId": "…",
  "previewPublicId": "…"
}
```

- `filePublicId` — оригинал, как и раньше; его используют Scene и Map.
- `previewPublicId` — производная или `null` (маленький исходник, soft-fail,
  ещё не прошедшая backfill строка, архивная/пропавшая производная). Поле
  входит в канон JSON [`asset-library-plan-01.md`](asset-library-plan-01.md),
  §6.
- Остальные поля не меняются.
- Если оригинал архивный или пропал, а превью живо, `filePublicId` будет
  `null`, а `previewPublicId` — нет: карточка покажет миниатюру, а
  `width`/`height`/`contentBox` останутся `null`. Это осознанно: превью —
  единственная оставшаяся картинка.

### 2.4 Фронтенд

Объём первого среза — диалог и карточка.

- `Dto/AssetItem.ts` — `previewPublicId?: string | null`.
- `Component/AssetLibraryCard.vue` — превью через
  `item.previewPublicId ?? item.filePublicId`; фолбэк на оригинал обязателен.
- `Mock/mockAssetApi.ts` — поле в фикстурах; тест на проброс поля.
- `AssetLibraryField.vue` и палитра Scene остаются на оригинале: поле хранит
  только `filePublicId` и не знает ассет после перезагрузки; палитра Scene —
  отдельный потребитель, её показ можно перевести на превью позже, не меняя
  выбор (`filePublicId` остаётся ключом рендера).

## 3. Срезы

- **P1 — данные.** `preview_file_id`, `AssetRecord`, `AssetItemRepository`
  (`add`, `updatePreview`, `findWithoutPreviewAfter`).
- **P2 — превью.** `AssetPreviewService`, `AssetPortFactory`, `AssetHttpService`,
  `AssetViewAssembler`, ownership/`isDerived`, `activeFiles`.
- **P3 — backfill.** Порт `IFileDerivedStore` + `FileDerivedService`,
  `AssetModuleSetup` через closure, `BackfillAssetPreviewsStep`, тесты File и
  шага.
- **P4 — фронт.** DTO, карточка, mock, vitest.
- **P5 — доки.** Этот план; `asset-library-plan-01.md` — §5 (владение
  источником), §6 (поле `previewPublicId`) и §10 (превью и N+1-долг
  закрываются `activeFiles`); `file-plan-01.md` и `Core/File/README.md` — порт
  `IFileDerivedStore`; `architecture.md` — ребро Asset → Image и
  PHP-зависимости; карточки модулей через `composer maps`; `composer docs-check`.

## 4. Тесты

- Unit `AssetPreviewService`: рамка сохраняет пропорции; исходник ≤ 320 не
  апскейлится; `MifrialException` (включая `FileStorageException`) даёт `null`
  и не валит создание; прочий `Throwable` не глушится; временные файлы
  убираются.
- Unit/MySQL `BackfillAssetPreviewsStep`:
  - старый ассет без превью получает `preview_file_id` после шага;
  - общий ассет (`owner_id = null`) получает превью с владельцем исходного
    файла;
  - маленькая картинка остаётся без превью;
  - отсутствующий/архивный/`isDerived` источник не валит шаг;
  - повторный `run()` (в обход реестра) не создаёт вторую производную: строка
    уже не попадает в фильтр.
- MySQL `IFileDerivedStore`: `copyForOwner`/`storeDerivedForOwner` с чужим
  `ownerId` → `FILE_DENIED`; архивный источник → `FILE_DENIED`; успех даёт
  производную нужного владельца.
- MySQL `AssetHttpMysqlTest`:
  - существующие `dispatch`-сценарии остаются на фиктивных строках `file`
    (файла на диске нет): с исправленным soft-fail они проходят, а
    `previewPublicId` в ответе `null`;
  - сценарии превью — прямой вызов `AssetHttpService::create()` на сервисе,
    собранном с `FileSettings` на временном корне (по образцу
    `UserHttpMysqlTest::avatarService`); актор ставится в тот же
    `IRequestContext`, что и у `dispatch`. Через `dispatch` это не сделать:
    `ApplicationFactory::boot()` берёт `files.path` из `config/test.php`
    (`var/file`), а переопределения конфига у него нет;
  - проверки:
    - `asset.create` возвращает `previewPublicId`, производная строка
      существует, `is_derived = true`, оригинал не архивный;
    - чужой файл → `ASSET_FILE_INVALID`;
    - `isDerived`-источник → `ASSET_FILE_INVALID`;
    - `asset.findPage` отдаёт `previewPublicId` и не делает N+1;
    - архив ассета не трогает ни оригинал, ни превью.
- Фронт: `mockAssetApi` отдаёт `previewPublicId` в фикстурах и после
  `create`. Фолбэк карточки — `previewPublicId ?? filePublicId`. Отдельного
  компонентного теста нет: в проекте не подключён `@vue/test-utils`. Если он
  нужен, вынести выбор адреса в чистую функцию `assetThumbPublicId()` и
  покрыть её vitest.

## 5. Гейт

- `composer stan`, `composer test:unit`, `composer test:module library`,
  `composer test:module file`, `composer test:module image`.
- MySQL-тесты Asset и File — отдельно, общая `powerscale_test`.
- `php bin/setup.php` на стенде с существующими ассетами — backfill проходит
  один раз; повторный запуск шаг уже не выполняет (реестр setup), поэтому
  производные не дублируются.
- `npx vitest run src/modules/Library/Asset`.
- `composer maps` / `composer maps-check`, `composer docs-check`.
- Полный `bash tools/test-full.sh` — после ручной проверки и отдельного
  подтверждения.

Ручная проверка: загрузить широкий png в личную библиотеку → карточка грузит
webp-превью, оригинал открывается по `filePublicId`; до `bin/setup.php` старая
строка без превью показывает оригинал, после — превью; чужой `publicId` в
`asset.create` → `ASSET_FILE_INVALID`.

## 6. Риски

- **Ужесточение владения.** Клиенты, создававшие ассет из чужого `publicId`,
  получат `ASSET_FILE_INVALID`. UI-сценариев с этим нет; поведение нужно
  зафиксировать в `asset-library-plan-01.md` и тестах.
- **Системный вход в File.** `IFileDerivedStore` обходит актора, поэтому это
  привилегированный порт. Его нельзя вызывать из HTTP; ответственность за
  `$ownerId` лежит на setup-шаге. Отдельный порт (а не методы на `IFiles`)
  держит обычный контракт соседей узким.
- **Длительность backfill.** Шаг читает и перекодирует все старые картинки; на
  большом складе это заметное время setup. Курсор по `id` защищает от
  смещения страниц внутри одного прогона; при падении процесса шаг не
  помечается пройденным и повторится, а уже заполненные строки выпадут из
  фильтра `preview_file_id IS NULL`.
- **Один прогон.** Реестр setup выполняет шаг один раз и больше к нему не
  возвращается. Строка, у которой превью не получилось (soft-fail, битый
  файл), останется с `preview_file_id = null` навсегда — пока не появится
  отдельный retry-путь: новый id шага (`...backfill.previews.v2`) или
  CLI-команда, а не «ещё один `bin/setup.php`».
- **Маленькие картинки без превью.** У них `preview_file_id` остаётся `null`;
  повторно шаг их не смотрит, так как выполняется один раз.
- **Дубли производных.** Один и тот же файл в двух коллекциях даст два превью.
  Дедупликация по `file_id` — отдельная задача (одна производная на файл).
- **Сироты.** Производная создаётся до вставки `asset_item`: если после
  успешного `storeDerived` упадёт `add()`, строка файла останется без
  владельца-ассета. Плюс архив ассета не архивирует превью. Уборка
  архивных/сиротских производных — уже существующий долг File.
- **320 px.** Если карточка вырастет или появится retina-зум, константу можно
  поднять без смены контракта.
- **Soft-fail скрывает сбой Imagick.** Поэтому обязательное предупреждение в
  `ILogger`; иначе «превью нет» будет неотличимо от «маленький исходник».

## 7. Связанные документы

- [`asset-library-plan-01.md`](asset-library-plan-01.md) — библиотека,
  коллекции, JSON (§6) и §10 с долгом по превью и N+1; этот план добавляет
  `previewPublicId` и закрывает оба пункта.
- [`image-plan-01.md`](image-plan-01.md) — порт `IImageTransform` и политика
  входных форматов.
- [`file-plan-01.md`](file-plan-01.md) — `IFiles`, `storeDerived`, `is_derived`,
  выдача байтов.
- [`architecture.md`](architecture.md) — рёбра модулей.
- [`php-coding-standards.md`](php-coding-standards.md) — стиль, исключения,
  контракты Record/JSON.
