<?php

declare(strict_types=1);

use Mifrial\Core\File\Dto\FileRecord;
use Mifrial\Core\File\Dto\FileSettings;
use Mifrial\Core\File\Repository\FileRepository;
use Mifrial\Core\File\Service\FileIntake;
use Mifrial\Core\File\Service\FileStorageFactory;
use Mifrial\Core\File\Table\FileTable;
use Mifrial\Core\Image\Service\ImagePortFactory;
use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Container\IKernelContainer;
use Mifrial\Core\Kernel\Interface\Http\IRequestContext;
use Mifrial\Core\Kernel\Interface\Service\IApplication;
use Mifrial\Core\Kernel\Interface\Service\IRuntimeConfig;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Library\Asset\Interface\Container\IAssetContainer;
use Mifrial\Library\Asset\Interface\Service\IAssetCollections;
use Mifrial\Library\Asset\Table\AssetItemTable;
use Mifrial\Roleplay\Map\Value\MapAssetCollections;

/**
 * Заливает подготовленные спрайты в коллекцию символов карты.
 *
 * Читает `set.json` и готовые WebP из папки `--out` подготовки, кладёт файл
 * через Core/File и создаёт ассет через обычный `asset.create` от имени
 * владельца с обходом прав. Повторный запуск не дублирует ассеты: код из
 * `meta.code` сверяется с уже залитыми. С `--update` существующий ассет
 * получает новый файл и новую мету: так пересборка спрайта не плодит копии.
 *
 * Пример:
 *   php tools/map-symbols/import.php --dir=/tmp/opencode/symbols --owner=1
 *   php tools/map-symbols/import.php --dir=/tmp/opencode/symbols --update
 */
final class MapSymbolImport
{
    private string $setPath;

    private string $dir;

    private int $ownerId;

    private bool $update;

    /**
     * Коды, которые нужно обработать; пусто — весь набор.
     *
     * @var array<int, string>
     */
    private array $codes;

    /**
     * Создаёт импорт.
     *
     * @param string $setPath Путь к `set.json`.
     * @param string $dir Папка с готовыми WebP.
     * @param int $ownerId Владелец личной части библиотеки.
     * @param bool $update Заменять файл и мету уже залитых ассетов.
     * @param array<int, string> $codes Коды для точечного обновления; пусто — весь набор.
     *
     * @return void
     */
    public function __construct(string $setPath, string $dir, int $ownerId, bool $update = false, array $codes = [])
    {
        $this->setPath = $setPath;
        $this->dir = rtrim($dir, '/');
        $this->ownerId = $ownerId;
        $this->update = $update;
        $this->codes = $codes;
    }

    /**
     * Импортирует набор.
     *
     * @return void
     *
     * @throws RuntimeException Если импорт отклонён.
     */
    public function run(): void
    {
        $app = require dirname(__DIR__, 2) . '/init.php';
        if (!$app instanceof IApplication) {
            throw new RuntimeException('Не удалось загрузить приложение');
        }

        $context = $app->getLocator()->get(IKernelContainer::class)->get(IRequestContext::class);
        if (!$context instanceof IRequestContext) {
            throw new RuntimeException('Не удалось получить контекст запроса');
        }

        $context->setActor(new RequestActor($this->ownerId, [], true));
        $this->collections($app->getLocator())->ensure(
            MapAssetCollections::MODULE,
            MapAssetCollections::SYMBOLS,
            MapAssetCollections::getTitles()[MapAssetCollections::SYMBOLS],
        );

        $existing = $this->existingCodes($app);
        $intake = $this->intake($app->getLocator());
        $set = json_decode((string) file_get_contents($this->setPath), true, 512, JSON_THROW_ON_ERROR);
        foreach ($set['assets'] ?? [] as $asset) {
            $code = (string) $asset['code'];
            if ($this->codes !== [] && !in_array($code, $this->codes, true)) {
                continue;
            }

            if (isset($existing[$code]) && !$this->update) {
                printf("%-22s уже есть: id=%d\n", $code, $existing[$code]);
                continue;
            }

            $fileRecord = $intake->insert(
                $this->ownerId,
                $this->dir . '/' . $code . '.webp',
                $code . '.webp',
            );
            // Файл создан от имени CLI-пользователя, а байты отдаёт веб-сервер:
            // без общей читаемости картинка отвечает 500.
            @chmod($this->storageRoot($app->getLocator()) . '/' . $fileRecord->getStoragePath(), 0644);

            if (isset($existing[$code])) {
                $this->replaceAsset($app, $existing[$code], $fileRecord, $asset);
                printf("%-22s обновлён: id=%d\n", $code, $existing[$code]);
                continue;
            }

            $created = $this->createAsset($app, $fileRecord->getPublicId(), $asset);
            $this->allowPreview($app->getLocator(), $created);
            printf("%-22s создан: id=%d\n", $code, (int) ($created['id'] ?? 0));
        }
    }

    /**
     * Подменяет файл и мету существующего ассета.
     *
     * @param IApplication $app Приложение.
     * @param int $assetId Ассет.
     * @param FileRecord $fileRecord Новый файл.
     * @param array<string, mixed> $asset Описание из набора.
     *
     * @return void
     *
     * @throws RuntimeException Если таблица недоступна или запись отклонена.
     */
    private function replaceAsset(IApplication $app, int $assetId, FileRecord $fileRecord, array $asset): void
    {
        $gateway = $app->getLocator()->get(ISmartTableContainer::class)->get(ISmartTableGateway::class);
        if (!$gateway instanceof ISmartTableGateway) {
            throw new RuntimeException('Нет шлюза таблиц');
        }

        $gateway->open(AssetItemTable::class)->records()->update($assetId, [
            'file_id' => $fileRecord->getId(),
            // Старое превью показывает прежний спрайт: пусть FileImage возьмёт файл.
            'preview_file_id' => null,
            'meta' => $this->metaOf($asset),
        ]);
    }

    /**
     * Мета, которую потребитель читает из ассета.
     *
     * @param array<string, mixed> $asset Описание из набора.
     *
     * @return array<string, mixed> Мета.
     */
    private function metaOf(array $asset): array
    {
        $meta = [
            'code' => (string) $asset['code'],
            'kind' => (string) $asset['kind'],
            'size' => (int) $asset['size'],
            'mirror' => (string) ($asset['mirror'] ?? 'none'),
        ];
        $brush = $asset['brush'] ?? null;
        if (is_string($brush) && $brush !== '') {
            $meta['brush'] = $brush;
        }
        // Утоптанная земля включается только у выбранного спрайта: это вид
        // площадки, а не свойство всех поселений.
        if (($asset['trampled'] ?? false) === true) {
            $meta['trampled'] = true;
        }
        // Контуры и ручки Безье — шаблон ассета: новые штампы наследуют их.
        $contourKeys = [
            'footprint',
            'footprintHandles',
            'front',
            'frontHandles',
            'trampledFootprint',
            'trampledHandles',
            'shadowFootprint',
            'shadowHandles',
        ];
        foreach ($contourKeys as $key) {
            $contour = $asset[$key] ?? null;
            if (is_array($contour) && $contour !== []) {
                $meta[$key] = $contour;
            }
        }

        return $meta;
    }

    /**
     * Создаёт ассет через действие библиотеки.
     *
     * @param IApplication $app Приложение.
     * @param string $filePublicId Внешний id файла.
     * @param array<string, mixed> $asset Описание из набора.
     *
     * @return array<string, mixed> JSON-вид ассета.
     *
     * @throws RuntimeException Если библиотека отклонила ассет.
     */
    private function createAsset(IApplication $app, string $filePublicId, array $asset): array
    {
        $result = $app->dispatch('asset.create', [
            'collectionModule' => MapAssetCollections::MODULE,
            'collectionCode' => MapAssetCollections::SYMBOLS,
            'filePublicId' => $filePublicId,
            'scope' => 'shared',
            'name' => (string) $asset['name'],
            'meta' => $this->metaOf($asset),
        ])->toArray();
        if (($result['success'] ?? false) !== true) {
            $error = $result['error'] ?? [];
            throw new RuntimeException(
                'asset.create: ' . ($error['code'] ?? 'UNKNOWN') . ' ' . ($error['message'] ?? ''),
            );
        }

        return (array) ($result['data'] ?? []);
    }

    /**
     * Открывает превью для веб-сервера.
     *
     * Превью пишет CLI-пользователь с правами 640, а отдаёт веб-сервер из-под
     * другого пользователя: без общей читаемости картинка отвечает 500.
     *
     * @param IServiceLocator $locator Каталог.
     * @param array<string, mixed> $created JSON-вид созданного ассета.
     *
     * @return void
     */
    private function allowPreview(IServiceLocator $locator, array $created): void
    {
        $publicId = $created['previewPublicId'] ?? null;
        if (!is_string($publicId) || strlen($publicId) < 5) {
            return;
        }

        $path = $this->storageRoot($locator)
            . '/'
            . substr($publicId, 0, 2)
            . '/'
            . substr($publicId, 2, 2)
            . '/'
            . $publicId;
        if (is_file($path)) {
            @chmod($path, 0644);
        }
    }

    /**
     * Корень шардов файлов из настроек.
     *
     * @param IServiceLocator $locator Каталог.
     *
     * @return string Абсолютный путь.
     *
     * @throws RuntimeException Если настроек нет.
     */
    private function storageRoot(IServiceLocator $locator): string
    {
        $runtimeConfig = $locator->get(IKernelContainer::class)->get(IRuntimeConfig::class);
        if (!$runtimeConfig instanceof IRuntimeConfig) {
            throw new RuntimeException('Нет настроек приложения');
        }

        $section = $runtimeConfig->section('files');

        return (string) ($section['path'] ?? dirname(__DIR__, 2) . '/var/file');
    }

    /**
     * Уже залитые коды и их id.
     *
     * @param IApplication $app Приложение.
     *
     * @return array<string, int> Код → id ассета.
     *
     * @throws RuntimeException Если выборка отклонена.
     */
    private function existingCodes(IApplication $app): array
    {
        $result = $app->dispatch('asset.findPage', [
            'collectionModule' => MapAssetCollections::MODULE,
            'collectionCode' => MapAssetCollections::SYMBOLS,
            'scope' => 'shared',
            'hasMeta' => true,
            'limit' => 100,
            'offset' => 0,
        ])->toArray();
        if (($result['success'] ?? false) !== true) {
            $error = $result['error'] ?? [];
            throw new RuntimeException('asset.findPage: ' . ($error['code'] ?? 'UNKNOWN'));
        }

        $codes = [];
        foreach ($result['data']['items'] ?? [] as $item) {
            $code = $item['meta']['code'] ?? null;
            if (is_string($code) && $code !== '') {
                $codes[$code] = (int) ($item['id'] ?? 0);
            }
        }

        return $codes;
    }

    /**
     * Порт коллекций библиотеки.
     *
     * @param IServiceLocator $locator Каталог.
     *
     * @return IAssetCollections Порт.
     *
     * @throws RuntimeException Если порт не нашёлся.
     */
    private function collections(IServiceLocator $locator): IAssetCollections
    {
        $collections = $locator->get(IAssetContainer::class)->get(IAssetCollections::class);
        if (!$collections instanceof IAssetCollections) {
            throw new RuntimeException('Нет порта коллекций библиотеки');
        }

        return $collections;
    }

    /**
     * Приём файлов от имени владельца.
     *
     * @param IServiceLocator $locator Каталог.
     *
     * @return FileIntake Приём.
     *
     * @throws RuntimeException Если настройки или шлюз недоступны.
     */
    private function intake(IServiceLocator $locator): FileIntake
    {
        $runtimeConfig = $locator->get(IKernelContainer::class)->get(IRuntimeConfig::class);
        if (!$runtimeConfig instanceof IRuntimeConfig) {
            throw new RuntimeException('Нет настроек приложения');
        }

        $gateway = $locator->get(ISmartTableContainer::class)->get(ISmartTableGateway::class);
        if (!$gateway instanceof ISmartTableGateway) {
            throw new RuntimeException('Нет шлюза таблиц');
        }

        $settings = FileSettings::fromSection($runtimeConfig->section('files'), dirname(__DIR__, 2) . '/var/file');

        return new FileIntake(
            new FileRepository($gateway->open(FileTable::class)->records()),
            (new FileStorageFactory())->create($settings),
            $settings,
            (new ImagePortFactory())->createFrame(),
        );
    }
}

$options = getopt('', ['dir:', 'owner::', 'update', 'code:']);
if (!isset($options['dir'])) {
    fwrite(STDERR, "usage: php tools/map-symbols/import.php --dir=DIR [--owner=1] [--update] [--code=a,b]\n");
    exit(1);
}

$codes = isset($options['code'])
    ? array_values(
        array_filter(
            array_map('trim', explode(',', (string) $options['code'])),
            static fn (string $code): bool => $code !== '',
        ),
    )
    : [];

(new MapSymbolImport(
    __DIR__ . '/set.json',
    (string) $options['dir'],
    isset($options['owner']) ? (int) $options['owner'] : 1,
    isset($options['update']),
    $codes,
))->run();
