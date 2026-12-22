<?php

declare(strict_types=1);

use Mifrial\Core\File\Service\FilePortFactory;
use Mifrial\Core\Image\Service\ImagePortFactory;
use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Container\IKernelContainer;
use Mifrial\Core\Kernel\Interface\Http\IRequestContext;
use Mifrial\Core\Kernel\Interface\Service\IApplication;

// phpcs:disable PSR1.Files.SideEffects

require_once dirname(__DIR__) . '/vendor/autoload.php';

$options = getopt('', ['pack:', 'title::', 'dir::', 'owner:', 'design-height::', 'commit', 'help']);
if (isset($options['help'])) {
    fwrite(STDOUT, <<<TEXT
Импорт нормализованных кадров моделек.

  php tools/standee-import.php --pack=dragonborn --owner=1 [--commit]

Параметры:
  --pack           код набора; он же префикс файлов
  --title          название; по умолчанию — код
  --dir            папка с <pack>_front.png и остальными видами; кадры
                   front34Mirror/sideMirror/back34Mirror необязательны
  --owner          id пользователя-владельца файлов
  --design-height  высота фигуры в кадре, px; по умолчанию — по видимой рамке
  --commit         записать в БД; без флага — только проверка

По умолчанию папка — draft-front_1.2ds/src/assets/standee/<pack>.
TEXT . PHP_EOL);
    exit(0);
}

$pack = isset($options['pack']) && is_string($options['pack']) ? trim($options['pack']) : '';
$owner = isset($options['owner']) ? (int) $options['owner'] : 0;
if ($pack === '' || $owner <= 0) {
    fwrite(STDERR, "Нужны --pack и --owner\n");
    exit(1);
}

$root = dirname(__DIR__, 3);
$dir = isset($options['dir']) && is_string($options['dir']) && $options['dir'] !== ''
    ? $options['dir']
    : $root . '/draft-front_1.2ds/src/assets/standee/' . $pack;
$views = ['front', 'front34', 'side', 'back34', 'back'];
foreach (['front34Mirror', 'sideMirror', 'back34Mirror'] as $view) {
    if (is_file($dir . '/' . $pack . '_' . $view . '.png')) {
        $views[] = $view;
    }
}
$title = isset($options['title']) && is_string($options['title']) && $options['title'] !== ''
    ? $options['title']
    : $pack;
$designHeightOption = isset($options['design-height']) ? (int) $options['design-height'] : 0;
$commit = isset($options['commit']);

$frameService = (new ImagePortFactory())->createFrame();
$files = [];
foreach ($views as $view) {
    $path = $dir . '/' . $pack . '_' . $view . '.png';
    if (!is_file($path)) {
        fwrite(STDERR, "Нет кадра {$view}: {$path}\n");
        exit(1);
    }

    $size = getimagesize($path);
    if ($size === false) {
        fwrite(STDERR, "Не читается картинка: {$path}\n");
        exit(1);
    }

    $frame = $frameService->frame($path);
    $files[$view] = [
        'path' => $path,
        'width' => $size[0],
        'height' => $size[1],
        'frame' => $frame->toArray(),
    ];
}

$width = $files['front']['width'];
$height = $files['front']['height'];
foreach ($files as $view => $file) {
    if ($file['width'] !== $width || $file['height'] !== $height) {
        fwrite(
            STDERR,
            "Кадр {$view} другого размера: {$file['width']}×{$file['height']}, ожидался {$width}×{$height}\n",
        );
        exit(1);
    }
}

$frontFrame = $files['front']['frame'];
$anchorX = (int) round($frontFrame['x'] + $frontFrame['width'] / 2);
$anchorY = (int) min($height, $frontFrame['y'] + $frontFrame['height']);
$designHeight = $designHeightOption > 0
    ? $designHeightOption
    : max(array_map(static fn (array $file): int => $file['frame']['height'], $files));

$framesJson = $dir . '/frames.json';
if (is_file($framesJson)) {
    $meta = json_decode((string) file_get_contents($framesJson), true);
    if (is_array($meta) && isset($meta['anchor']) && is_array($meta['anchor'])) {
        $anchorX = (int) ($meta['anchor'][0] ?? $anchorX);
        $anchorY = (int) ($meta['anchor'][1] ?? $anchorY);
    }
}

fwrite(STDOUT, json_encode([
    'pack' => $pack,
    'title' => $title,
    'dir' => $dir,
    'canvas' => [$width, $height],
    'anchor' => [$anchorX, $anchorY],
    'designHeight' => $designHeight,
    'files' => array_map(static fn (array $file): string => $file['path'], $files),
    'commit' => $commit,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . PHP_EOL);

if (!$commit) {
    fwrite(STDOUT, "Dry-run. Для записи запустите с --commit.\n");
    exit(0);
}

$app = require dirname(__DIR__) . '/init.php';
if (!$app instanceof IApplication) {
    fwrite(STDERR, "Не удалось загрузить приложение\n");
    exit(1);
}

$locator = $app->getLocator();
$context = $locator->get(IKernelContainer::class)->get(IRequestContext::class);
if (!$context instanceof IRequestContext) {
    fwrite(STDERR, "Не удалось получить контекст запроса\n");
    exit(1);
}

$context->setActor(new RequestActor($owner, [], true));
$intake = (new FilePortFactory())->createIntake($locator);
$fileRoot = $root . '/www/mifrial/var/file';

/**
 * Даёт веб-серверу прочитать файл и каталоги шарда.
 *
 * CLI работает под другим пользователем, чем Apache; иначе байты кадра
 * создаются с 0640/0770 и браузер получает 403.
 */
$makeWebReadable = static function (string $storagePath) use ($fileRoot): void {
    $absolute = $fileRoot . '/' . $storagePath;
    $directory = dirname($absolute);
    while ($directory !== $fileRoot && str_starts_with($directory, $fileRoot)) {
        if (is_dir($directory)) {
            chmod($directory, 0755);
        }

        $parent = dirname($directory);
        if ($parent === $directory) {
            break;
        }

        $directory = $parent;
    }
    if (is_file($absolute)) {
        chmod($absolute, 0644);
    }
};

$dispatch = static function (string $action, mixed $payload) use ($app): array {
    $result = $app->dispatch($action, $payload)->toArray();
    if (($result['success'] ?? false) !== true) {
        $error = $result['error'] ?? [];
        throw new RuntimeException($action . ': ' . ($error['code'] ?? 'UNKNOWN') . ' ' . ($error['message'] ?? ''));
    }

    return is_array($result['data'] ?? null) ? $result['data'] : [];
};

try {
    $page = $dispatch('standee.findPage', ['q' => $pack, 'limit' => 200, 'offset' => 0]);
    $packId = null;
    foreach ($page['items'] ?? [] as $item) {
        if (($item['code'] ?? null) === $pack) {
            $packId = (int) $item['id'];
            break;
        }
    }

    if ($packId === null) {
        $created = $dispatch('standee.create', ['code' => $pack, 'title' => $title]);
        $packId = (int) $created['id'];
        fwrite(STDOUT, "Создан набор id={$packId}\n");
    } else {
        fwrite(STDOUT, "Найден набор id={$packId}\n");
    }

    $dispatch('standee.update', [
        'id' => $packId,
        'title' => $title,
        'canvasWidth' => $width,
        'canvasHeight' => $height,
        'anchorX' => $anchorX,
        'anchorY' => $anchorY,
        'designHeight' => $designHeight,
    ]);
    foreach ($views as $view) {
        $temporary = tempnam(sys_get_temp_dir(), 'standee-');
        if ($temporary === false || !copy($files[$view]['path'], $temporary)) {
            throw new RuntimeException('Не удалось скопировать ' . $files[$view]['path']);
        }

        $file = $intake->insert($owner, $temporary, $pack . '_' . $view . '.png');
        $makeWebReadable($file->getStoragePath());
        $dispatch('standee.replaceFrame', [
            'packId' => $packId,
            'view' => $view,
            'filePublicId' => $file->getPublicId(),
            'meta' => ['mode' => 'prepared', 'source' => basename($files[$view]['path'])],
        ]);
        fwrite(STDOUT, "Кадр {$view}: {$file->getPublicId()}\n");
    }

    $dispatch('standee.update', [
        'id' => $packId,
        'isActive' => true,
        'isListed' => true,
    ]);
    fwrite(STDOUT, "Набор {$pack} опубликован.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(2);
}
