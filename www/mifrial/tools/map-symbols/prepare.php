<?php

declare(strict_types=1);

/**
 * Готовит спрайты символов карты из JPEG на белом фоне.
 *
 * Белый фон снимается заливкой от края: всё, что связано с рамкой кадра и
 * близко к белому, становится прозрачным. Белые просветы внутри силуэта
 * (небо между ветками) гасятся отдельно по порогу. Затем альфа сужается на
 * пиксель — так уходит белая кайма от JPEG, — картинка обрезается по
 * содержимому, ужимается и сохраняется WebP. Ассет с `"alpha": true` уже
 * имеет готовую альфу: фон не снимается, но кайма и кроп остаются.
 *
 * Пример:
 *   php tools/map-symbols/prepare.php \
 *     --in="/home/htea/Изображения/sprite" \
 *     --out=/tmp/opencode/symbols \
 *     --preview=/tmp/opencode/symbols/preview
 */
final class MapSymbolPrepare
{
    /**
     * Насколько пиксель может отличаться от белого, чтобы считаться фоном.
     */
    private const TOLERANCE = 55;

    /**
     * Белее этого (по младшему каналу) просвет внутри силуэта тоже прозрачен.
     */
    private const HOLE = 248;

    /**
     * Насколько сузить альфу, пикселей.
     */
    private const ERODE = 1;

    /**
     * Высота мягкого перехода при срезе основания, пикселей.
     */
    private const CUT_FEATHER = 3;

    /**
     * Качество WebP.
     */
    private const QUALITY = 92;

    /**
     * Сторона превью для проверки глазами.
     */
    private const PREVIEW_SIDE = 360;

    /**
     * Фон превью: типичная охра подложки карты.
     */
    private const PREVIEW_BACKGROUND = '#b98f5e';

    private string $setPath;

    private string $inDir;

    private string $outDir;

    private ?string $previewDir;

    /**
     * Создаёт подготовку.
     *
     * @param string $setPath Путь к `set.json`.
     * @param string $inDir Папка исходников.
     * @param string $outDir Папка готовых файлов.
     * @param string|null $previewDir Папка превью или null.
     *
     * @return void
     */
    public function __construct(string $setPath, string $inDir, string $outDir, ?string $previewDir)
    {
        $this->setPath = $setPath;
        $this->inDir = rtrim($inDir, '/');
        $this->outDir = rtrim($outDir, '/');
        $this->previewDir = $previewDir === null ? null : rtrim($previewDir, '/');
    }

    /**
     * Обрабатывает весь набор.
     *
     * @return int Количество готовых файлов.
     */
    public function run(): int
    {
        $set = json_decode((string) file_get_contents($this->setPath), true, 512, JSON_THROW_ON_ERROR);
        $count = 0;
        foreach ($set['assets'] ?? [] as $asset) {
            if (!isset($asset['source'])) {
                continue;
            }

            // Набор общий, а исходники лежат по папкам: батч готовит только то,
            // что попало в --in, остальное не ошибка.
            if (!is_file($this->inDir . '/' . $asset['source'])) {
                continue;
            }

            $this->prepare($asset);
            $count++;
        }

        return $count;
    }

    /**
     * Готовит один спрайт.
     *
     * @param array<string, mixed> $asset Описание из набора.
     *
     * @return void
     */
    private function prepare(array $asset): void
    {
        if (!isset($asset['source'])) {
            return;
        }

        $image = new Imagick($this->inDir . '/' . $asset['source']);
        $image->setImageFormat('png32');
        $image->setImageAlphaChannel(Imagick::ALPHACHANNEL_ACTIVATE);

        $width = $image->getImageWidth();
        $height = $image->getImageHeight();
        $cutBottom = (float) ($asset['cutBottom'] ?? 0.0);
        if (($asset['alpha'] ?? false) === true) {
            $alpha = $this->existingAlpha($image, $width, $height);
        } else {
            $alpha = $this->backgroundAlpha($image, $width, $height);
            if ($cutBottom > 0.0) {
                $alpha = $this->cutBottom($alpha, $width, $height, $cutBottom);
            }
        }

        $alpha = $this->erode($alpha, $width, $height);
        $image->importImagePixels(0, 0, $width, $height, 'A', Imagick::PIXEL_CHAR, $alpha);
        $image->trimImage(0);

        $side = (int) $asset['side'];
        // Вписываем в квадрат, а не растягиваем: высокий кипарис иначе
        // превращается в широкую крону.
        $image->resizeImage($side, $side, Imagick::FILTER_LANCZOS, 1, true);

        $target = $this->outDir . '/' . $asset['code'] . '.webp';
        $image->setImageFormat('webp');
        $image->setImageCompressionQuality(self::QUALITY);
        $image->writeImage($target);
        $image->clear();

        $this->preview($target, (string) $asset['code']);
        printf("%-22s %s\n", (string) $asset['code'], $target);
    }

    /**
     * Считает альфу: фон заливкой от края и белые просветы внутри силуэта.
     *
     * @param Imagick $image Картинка.
     * @param int $width Ширина.
     * @param int $height Высота.
     *
     * @return array<int, int> Альфа-канал.
     */
    private function backgroundAlpha(Imagick $image, int $width, int $height): array
    {
        /** @var array<int, int> $rgb */
        $rgb = $image->exportImagePixels(0, 0, $width, $height, 'RGB', Imagick::PIXEL_CHAR);
        $count = $width * $height;
        $alpha = array_fill(0, $count, 255);
        $visited = array_fill(0, $count, false);
        $stack = [];

        for ($x = 0; $x < $width; $x++) {
            $this->seed($stack, $visited, $rgb, $x);
            $this->seed($stack, $visited, $rgb, ($height - 1) * $width + $x);
        }

        for ($y = 0; $y < $height; $y++) {
            $this->seed($stack, $visited, $rgb, $y * $width);
            $this->seed($stack, $visited, $rgb, $y * $width + $width - 1);
        }

        while ($stack !== []) {
            $index = (int) array_pop($stack);
            $alpha[$index] = 0;
            $x = $index % $width;
            $y = intdiv($index, $width);
            if ($x > 0) {
                $this->seed($stack, $visited, $rgb, $index - 1);
            }

            if ($x < $width - 1) {
                $this->seed($stack, $visited, $rgb, $index + 1);
            }

            if ($y > 0) {
                $this->seed($stack, $visited, $rgb, $index - $width);
            }

            if ($y < $height - 1) {
                $this->seed($stack, $visited, $rgb, $index + $width);
            }
        }

        // Просветы внутри силуэта: заливка до них не достаёт, а на карте они
        // дают белые дырки. Гаснет только почти чистый белый.
        for ($index = 0; $index < $count; $index++) {
            if ($visited[$index]) {
                continue;
            }

            $red = $rgb[$index * 3];
            $green = $rgb[$index * 3 + 1];
            $blue = $rgb[$index * 3 + 2];
            if (min($red, $green, $blue) >= self::HOLE) {
                $alpha[$index] = 0;
            }
        }

        return $alpha;
    }

    /**
     * Берёт готовую альфу источника: спрайт уже очищен от фона.
     *
     * @param Imagick $image Картинка.
     * @param int $width Ширина.
     * @param int $height Высота.
     *
     * @return array<int, int> Альфа-канал.
     */
    private function existingAlpha(Imagick $image, int $width, int $height): array
    {
        /** @var array<int, int> $alpha */
        $alpha = $image->exportImagePixels(0, 0, $width, $height, 'A', Imagick::PIXEL_CHAR);

        return $alpha;
    }

    /**
     * Кладёт пиксель в очередь заливки, если он похож на белый фон.
     *
     * @param array<int, int> $stack Очередь.
     * @param array<int, bool> $visited Посещённые.
     * @param array<int, int> $rgb Каналы.
     * @param int $index Пиксель.
     *
     * @return void
     */
    private function seed(array &$stack, array &$visited, array $rgb, int $index): void
    {
        if ($visited[$index]) {
            return;
        }

        $limit = 255 - self::TOLERANCE;
        if ($rgb[$index * 3] < $limit || $rgb[$index * 3 + 1] < $limit || $rgb[$index * 3 + 2] < $limit) {
            return;
        }

        $visited[$index] = true;
        $stack[] = $index;
    }

    /**
     * Сужает альфу: убирает белую кайму вокруг контура.
     *
     * @param array<int, int> $alpha Альфа.
     * @param int $width Ширина.
     * @param int $height Высота.
     *
     * @return array<int, int> Альфа.
     */
    private function erode(array $alpha, int $width, int $height): array
    {
        for ($pass = 0; $pass < self::ERODE; $pass++) {
            $next = $alpha;
            for ($y = 0; $y < $height; $y++) {
                for ($x = 0; $x < $width; $x++) {
                    $index = $y * $width + $x;
                    if ($alpha[$index] === 0) {
                        continue;
                    }

                    $value = 255;
                    if ($x > 0) {
                        $value = min($value, $alpha[$index - 1]);
                    }

                    if ($x < $width - 1) {
                        $value = min($value, $alpha[$index + 1]);
                    }

                    if ($y > 0) {
                        $value = min($value, $alpha[$index - $width]);
                    }

                    if ($y < $height - 1) {
                        $value = min($value, $alpha[$index + $width]);
                    }

                    $next[$index] = $value;
                }
            }
            $alpha = $next;
        }

        return $alpha;
    }

    /**
     * Срезает основание: снизу часто остаётся насыпанная земля.
     *
     * @param array<int, int> $alpha Альфа.
     * @param int $width Ширина.
     * @param int $height Высота.
     * @param float $percent Доля высоты, 0–1.
     *
     * @return array<int, int> Альфа.
     */
    private function cutBottom(array $alpha, int $width, int $height, float $percent): array
    {
        $cut = (int) round($height * (1 - $percent));
        for ($y = $cut; $y < $height; $y++) {
            $fade = 1 - (($y - $cut) / self::CUT_FEATHER);
            $factor = max(0.0, min(1.0, $fade));
            for ($x = 0; $x < $width; $x++) {
                $index = $y * $width + $x;
                $alpha[$index] = (int) round($alpha[$index] * $factor);
            }
        }

        return $alpha;
    }

    /**
     * Кладёт превью поверх охры: так видно кайму и прозрачность.
     *
     * @param string $path Готовый WebP.
     * @param string $code Код ассета.
     *
     * @return void
     */
    private function preview(string $path, string $code): void
    {
        if ($this->previewDir === null) {
            return;
        }

        $sprite = new Imagick($path);
        $sprite->resizeImage(self::PREVIEW_SIDE, self::PREVIEW_SIDE, Imagick::FILTER_LANCZOS, 1, true);
        $canvas = new Imagick();
        $canvas->newImage($sprite->getImageWidth(), $sprite->getImageHeight(), self::PREVIEW_BACKGROUND);
        $canvas->setImageFormat('jpg');
        $canvas->compositeImage($sprite, Imagick::COMPOSITE_OVER, 0, 0);
        $canvas->writeImage($this->previewDir . '/' . $code . '.jpg');
        $canvas->clear();
        $sprite->clear();
    }
}

$options = getopt('', ['in:', 'out:', 'preview::']);
if (!isset($options['in'], $options['out'])) {
    fwrite(STDERR, "usage: php tools/map-symbols/prepare.php --in=DIR --out=DIR [--preview=DIR]\n");
    exit(1);
}

$prepare = new MapSymbolPrepare(
    __DIR__ . '/set.json',
    (string) $options['in'],
    (string) $options['out'],
    isset($options['preview']) ? (string) $options['preview'] : null,
);
printf("готово: %d\n", $prepare->run());
