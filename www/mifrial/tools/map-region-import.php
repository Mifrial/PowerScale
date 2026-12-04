<?php

declare(strict_types=1);

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Container\IKernelContainer;
use Mifrial\Core\Kernel\Interface\Http\IRequestContext;
use Mifrial\Core\Kernel\Interface\Service\IApplication;
use Mifrial\Tools\MapRegion\RegionTracer;

require_once __DIR__ . '/map-region/RegionTracer.php';

/**
 * Одноразовый импорт региона Аустана из цветного эскиза.
 *
 * Строит площади, реки/дороги и точки, затем публикует карту через обычный
 * `map.save` от имени владельца. По умолчанию ничего не пишет: нужен --commit.
 *
 * Пример:
 *   php tools/map-region-import.php --dry-run
 *   php tools/map-region-import.php --commit
 */
final class MapRegionImport
{
    private const WORLD_WIDTH = 1200;

    private const WORLD_HEIGHT = 900;

    /**
     * Создаёт импорт.
     *
     * @param string $image Путь к эскизу.
     * @param int $ownerId Владелец карты.
     * @param string $folder Папка библиотеки.
     * @param string $name Имя новой карты.
     * @param int|null $linkMapId Карта, на которую ссылается Аустан.
     *
     * @return void
     */
    public function __construct(
        private readonly string $image,
        private readonly int $ownerId,
        private readonly string $folder,
        private readonly string $name,
        private readonly ?int $linkMapId,
    ) {
    }

    /**
     * Собирает снимок и, при необходимости, публикует его.
     *
     * @param bool $commit Публиковать ли карту.
     *
     * @return int|null Id созданной карты или null в режиме проверки.
     *
     * @throws RuntimeException Если импорт отклонён.
     */
    public function run(bool $commit): ?int
    {
        $app = require dirname(__DIR__) . '/init.php';
        if (!$app instanceof IApplication) {
            throw new RuntimeException('Не удалось загрузить приложение');
        }
        $context = $app->getLocator()->get(IKernelContainer::class)->get(IRequestContext::class);
        if (!$context instanceof IRequestContext) {
            throw new RuntimeException('Не удалось получить контекст запроса');
        }
        $context->setActor(new RequestActor($this->ownerId, ['map.edit', 'map.edit_all', 'map.view_all'], false));

        $existing = $this->findExisting($app);
        if ($existing !== null) {
            throw new RuntimeException('Карта «' . $this->name . '» уже есть: id=' . $existing);
        }

        $snapshot = $this->snapshot();
        $this->printSummary($snapshot);
        if (!$commit) {
            fwrite(STDOUT, "Dry-run. Для записи запустите с --commit.\n");

            return null;
        }

        $result = $app->dispatch('map.save', [
            'map' => $snapshot,
            'folderCode' => $this->folder,
        ])->toArray();
        if (($result['success'] ?? false) !== true) {
            $error = $result['error'] ?? [];
            throw new RuntimeException(
                'map.save: ' . ($error['code'] ?? 'UNKNOWN') . ' ' . ($error['message'] ?? ''),
            );
        }
        $id = (int) ($result['data']['id'] ?? 0);
        fwrite(STDOUT, 'Создана карта id=' . $id . ', версия ' . ($result['data']['version'] ?? '?') . "\n");

        return $id;
    }

    /**
     * Ищет карту с тем же именем у владельца.
     *
     * @param IApplication $app Приложение.
     *
     * @return int|null Id существующей карты.
     *
     * @throws RuntimeException Если выборка не удалась.
     */
    private function findExisting(IApplication $app): ?int    {
        $result = $app->dispatch('map.findPage', [
            'ownerId' => $this->ownerId,
            'q' => $this->name,
            'limit' => 200,
            'offset' => 0,
        ])->toArray();
        if (($result['success'] ?? false) !== true) {
            $error = $result['error'] ?? [];
            throw new RuntimeException('map.findPage: ' . ($error['code'] ?? 'UNKNOWN'));
        }
        foreach ($result['data']['items'] ?? [] as $item) {
            if (($item['name'] ?? '') === $this->name) {
                return (int) $item['id'];
            }
        }

        return null;
    }

    /**
     * Собирает снимок карты.
     *
     * @return array<string, mixed> Снимок для `map.save`.
     *
     * @throws RuntimeException Если эскиз не читается.
     */
    private function snapshot(): array
    {
        $tracer = new RegionTracer($this->image);
        $scaleX = self::WORLD_WIDTH / $tracer->getWidth();
        $scaleY = self::WORLD_HEIGHT / $tracer->getHeight();
        $groups = $this->groups();
        $groupByKey = [];
        foreach ($groups as $group) {
            $groupByKey[$group['key']] = $group['id'];
        }

        $areaId = -1000;
        $areas = [[
            'id' => $areaId--,
            'layer' => 'surface',
            'color' => '#6f9b52',
            'stroke' => '',
            'strokeWidth' => 1,
            'decor' => ['fillOpacity' => 100],
            'speed' => 5000,
            'label' => '',
            'nodeId' => null,
            'groupId' => $groupByKey['meadow'],
            'sortOrder' => 0,
            'shapes' => [[
                'variantId' => -1,
                'path' => [[0, 0], [self::WORLD_WIDTH, 0], [self::WORLD_WIDTH, self::WORLD_HEIGHT], [0, self::WORLD_HEIGHT]],
                'handles' => [],
                'isPresent' => true,
            ]],
        ]];

        foreach ($this->zones() as $zone) {
            $contours = $tracer->trace($zone['hex'], 16, $zone['minArea'], 2);
            foreach ($contours as $contour) {
                $path = $this->scalePath($contour['points'], $scaleX, $scaleY);
                if ($path === []) {
                    continue;
                }
                $areas[] = [
                    'id' => $areaId--,
                    'layer' => 'surface',
                    'color' => $zone['hex'],
                    'stroke' => $this->shade($zone['hex'], 0.72),
                    'strokeWidth' => 1,
                    'decor' => [
                        'set' => $zone['set'],
                        'density' => $zone['density'],
                        'jitter' => 90,
                        'scale' => 100,
                        'fillOpacity' => 100,
                        'seed' => 0,
                    ],
                    'speed' => $zone['speed'],
                    'label' => $contour['area'] >= $zone['labelArea'] ? $zone['title'] : '',
                    'nodeId' => null,
                    'groupId' => $groupByKey[$zone['group']],
                    'sortOrder' => $zone['order'] + count($areas),
                    'shapes' => [[
                        'variantId' => -1,
                        'path' => $path,
                        'handles' => [],
                        'isPresent' => true,
                    ]],
                ];
            }
        }

        return [
            'name' => $this->name,
            'description' => 'Участок долины десяти тысяч рек в зоне прямого влияния Аустана.',
            'visibility' => 'private',
            'fillOpacity' => 55,
            'variants' => [[
                'id' => -1,
                'label' => 'Основная',
                'fromMinutes' => null,
                'sortOrder' => 0,
                'filePublicId' => null,
                'millimetersPerPixel' => null,
                'isDefault' => true,
            ]],
            'nodes' => $this->nodes($scaleX, $scaleY),
            'groups' => array_map(
                static fn (array $group): array => ['id' => $group['id'], 'label' => $group['label']],
                $groups,
            ),
            'areas' => $areas,
            'lines' => $this->lines($scaleX, $scaleY),
        ];
    }

    /**
     * Группы площадей.
     *
     * @return array<int, array{key: string, id: int, label: string}> Группы.
     */
    private function groups(): array
    {
        return [
            ['key' => 'meadow', 'id' => -1, 'label' => 'Луга'],
            ['key' => 'field', 'id' => -2, 'label' => 'Поля'],
            ['key' => 'forest', 'id' => -3, 'label' => 'Лес'],
            ['key' => 'thicket', 'id' => -4, 'label' => 'Чаща'],
            ['key' => 'felling', 'id' => -5, 'label' => 'Вырубки'],
            ['key' => 'burnt', 'id' => -6, 'label' => 'Гарь'],
        ];
    }

    /**
     * Цветовые зоны эскиза.
     *
     * @return array<int, array<string, mixed>> Зоны.
     */
    private function zones(): array
    {
        return [
            [
                'hex' => '#cfbf57', 'group' => 'field', 'title' => 'Поля', 'set' => 'field',
                'speed' => 6000, 'density' => 35, 'minArea' => 800, 'labelArea' => 20000, 'order' => 10,
            ],
            [
                'hex' => '#25983b', 'group' => 'forest', 'title' => 'Лес', 'set' => 'mixed',
                'speed' => 2000, 'density' => 28, 'minArea' => 800, 'labelArea' => 20000, 'order' => 20,
            ],
            [
                'hex' => '#057d33', 'group' => 'thicket', 'title' => 'Чаща', 'set' => 'thicket',
                'speed' => 1000, 'density' => 45, 'minArea' => 1200, 'labelArea' => 30000, 'order' => 30,
            ],
            [
                'hex' => '#1e652b', 'group' => 'thicket', 'title' => 'Чаща', 'set' => 'thicket',
                'speed' => 1000, 'density' => 45, 'minArea' => 2000, 'labelArea' => 30000, 'order' => 31,
            ],
            [
                'hex' => '#5e9955', 'group' => 'felling', 'title' => 'Вырубка', 'set' => 'felling',
                'speed' => 4000, 'density' => 22, 'minArea' => 220, 'labelArea' => 1500, 'order' => 40,
            ],
            [
                'hex' => '#585a4f', 'group' => 'burnt', 'title' => 'Погорелый лес', 'set' => 'burnt',
                'speed' => 3000, 'density' => 14, 'minArea' => 600, 'labelArea' => 1200, 'order' => 50,
            ],
        ];
    }

    /**
     * Узлы: города, сёла, крепости и Аустан со ссылкой на старую карту.
     *
     * @param float $scaleX Масштаб X.
     * @param float $scaleY Масштаб Y.
     *
     * @return array<int, array<string, mixed>> Узлы.
     */
    private function nodes(float $scaleX, float $scaleY): array
    {
        $definitions = [
            ['name' => 'Аустан', 'x' => 397, 'y' => 495, 'icon' => 'mdi-city', 'short' => 'Город, 42 тыс. жителей', 'link' => true],
            ['name' => 'Наримонбад', 'x' => 490, 'y' => 432, 'icon' => 'mdi-home-city-outline', 'short' => 'Городок, 4,5 тыс. жителей'],
            ['name' => 'Шарчам', 'x' => 272, 'y' => 41, 'icon' => 'mdi-city', 'short' => 'Город, 11,5 тыс. жителей. На карте — Абканда.'],
            ['name' => 'Путёвое', 'x' => 270, 'y' => 286, 'icon' => 'mdi-home-group', 'short' => 'Село'],
            ['name' => 'Форт Джизак', 'x' => 350, 'y' => 371, 'icon' => 'mdi-castle', 'short' => 'Крепость'],
            ['name' => 'Городок 1', 'x' => 290, 'y' => 215, 'icon' => 'mdi-home-city-outline', 'short' => 'Городок'],
            ['name' => 'Городок 2', 'x' => 575, 'y' => 383, 'icon' => 'mdi-home-city-outline', 'short' => 'Городок'],
            ['name' => 'Городок 3', 'x' => 735, 'y' => 321, 'icon' => 'mdi-home-city-outline', 'short' => 'Городок'],
            ['name' => 'Городок 4', 'x' => 1147, 'y' => 59, 'icon' => 'mdi-home-city-outline', 'short' => 'Городок'],
            ['name' => 'Городок 5', 'x' => 1002, 'y' => 782, 'icon' => 'mdi-home-city-outline', 'short' => 'Городок'],
            ['name' => 'Село 1', 'x' => 516, 'y' => 541, 'icon' => 'mdi-home-group', 'short' => 'Село'],
            ['name' => 'Крепость 1', 'x' => 37, 'y' => 548, 'icon' => 'mdi-castle', 'short' => 'Крепость'],
            ['name' => 'Крепость 2', 'x' => 72, 'y' => 629, 'icon' => 'mdi-castle', 'short' => 'Крепость'],
        ];

        $nodes = [];
        $nodeId = -2000;
        foreach ($definitions as $definition) {
            $point = $this->scalePoint([$definition['x'], $definition['y']], $scaleX, $scaleY);
            $nodes[] = [
                'id' => $nodeId--,
                'name' => $definition['name'],
                'shortInfo' => $definition['short'],
                'publicInfo' => '',
                'gmInfo' => '',
                'linkedMapId' => ($definition['link'] ?? false) && $this->linkMapId !== null ? $this->linkMapId : null,
                'icon' => $definition['icon'],
                'placements' => [[
                    'variantId' => -1,
                    'x' => $point[0],
                    'y' => $point[1],
                    'isPresent' => true,
                    'labelOverride' => '',
                ]],
            ];
        }

        return $nodes;
    }

    /**
     * Реки и дороги: осевые линии по эскизу.
     *
     * @param float $scaleX Масштаб X.
     * @param float $scaleY Масштаб Y.
     *
     * @return array<int, array<string, mixed>> Ленты.
     */
    private function lines(float $scaleX, float $scaleY): array
    {
        $rivers = [
            [[275, 0], [280, 50], [278, 100], [270, 150], [278, 200], [290, 240], [305, 280], [325, 320], [345, 355], [365, 385], [385, 420], [395, 455], [397, 495], [392, 540], [390, 590], [400, 640], [415, 700], [435, 760], [460, 820], [485, 870], [500, 907]],
            [[0, 680], [60, 665], [120, 645], [180, 615], [240, 585], [300, 560], [350, 535], [397, 495]],
        ];
        $roads = [
            [[397, 495], [500, 450], [600, 410], [700, 370], [800, 330], [900, 290], [1000, 230], [1100, 150], [1147, 59]],
            [[397, 495], [390, 450], [380, 410], [360, 370], [350, 340], [335, 300], [320, 260], [305, 220], [290, 180], [280, 140], [272, 90], [272, 41]],
            [[397, 495], [400, 550], [410, 610], [425, 670], [445, 730], [465, 790], [490, 850], [510, 907]],
            [[397, 495], [360, 515], [320, 535], [280, 550], [240, 565], [200, 580], [160, 595], [120, 610], [80, 625], [40, 640], [0, 650]],
            [[397, 495], [450, 530], [520, 565], [600, 600], [680, 640], [760, 680], [840, 720], [920, 755], [1002, 782], [1080, 810], [1160, 835], [1200, 850]],
        ];

        $lines = [];
        $lineId = -3000;
        foreach ($rivers as $points) {
            $lines[] = $this->line($lineId--, $points, $scaleX, $scaleY, '#3F6F8F', 10, 400, ['water' => true, 'depth' => 30, 'depthWidth' => 85], 12);
        }
        foreach ($roads as $points) {
            $lines[] = $this->line($lineId--, $points, $scaleX, $scaleY, '#9C7B4A', 7, 7000, [], 0);
        }

        return $lines;
    }

    /**
     * Одна лента снимка.
     *
     * @param int $id Id снимка.
     * @param array<int, array{0: int, 1: int}> $points Осевая.
     * @param float $scaleX Масштаб X.
     * @param float $scaleY Масштаб Y.
     * @param string $color Цвет.
     * @param int $width Ширина.
     * @param int $speed Проходимость.
     * @param array<string, int|bool> $decor Декор.
     * @param int $colorBlend Переход цвета.
     *
     * @return array<string, mixed> Лента.
     */
    private function line(
        int $id,
        array $points,
        float $scaleX,
        float $scaleY,
        string $color,
        int $width,
        int $speed,
        array $decor,
        int $colorBlend,
    ): array {
        $scaled = [];
        foreach ($points as $point) {
            $scaled[] = $this->scalePoint($point, $scaleX, $scaleY);
        }

        return [
            'id' => $id,
            'variantId' => -1,
            'color' => $color,
            'speed' => $speed,
            'points' => $scaled,
            'widths' => array_fill(0, count($scaled), $width),
            'handles' => [],
            'segments' => [],
            'colorBlend' => $colorBlend,
            'decor' => $decor,
            'label' => '',
            'isPresent' => true,
            'sortOrder' => 0,
        ];
    }

    /**
     * Масштабирует и округляет контур в мир карты.
     *
     * @param array<int, array{0: int, 1: int}> $points Контур.
     * @param float $scaleX Масштаб X.
     * @param float $scaleY Масштаб Y.
     *
     * @return array<int, array{0: int, 1: int}> Контур мира.
     */
    private function scalePath(array $points, float $scaleX, float $scaleY): array
    {
        $result = [];
        foreach ($points as $point) {
            $scaled = $this->scalePoint($point, $scaleX, $scaleY);
            $last = $result[count($result) - 1] ?? null;
            if ($last !== null && $last[0] === $scaled[0] && $last[1] === $scaled[1]) {
                continue;
            }
            $result[] = $scaled;
        }
        $first = $result[0] ?? null;
        $last = $result[count($result) - 1] ?? null;
        if ($first !== null && $last !== null && $first[0] === $last[0] && $first[1] === $last[1]) {
            array_pop($result);
        }

        return count($result) >= 3 ? $result : [];
    }

    /**
     * Точка в мире карты.
     *
     * @param array{0: int, 1: int} $point Исходная точка.
     * @param float $scaleX Масштаб X.
     * @param float $scaleY Масштаб Y.
     *
     * @return array{0: int, 1: int} Точка мира.
     */
    private function scalePoint(array $point, float $scaleX, float $scaleY): array
    {
        return [
            max(0, min(self::WORLD_WIDTH, (int) round($point[0] * $scaleX))),
            max(0, min(self::WORLD_HEIGHT, (int) round($point[1] * $scaleY))),
        ];
    }

    /**
     * Затемняет цвет для обводки.
     *
     * @param string $hex Цвет.
     * @param float $factor Множитель.
     *
     * @return string Цвет.
     */
    private function shade(string $hex, float $factor): string
    {
        $value = ltrim($hex, '#');
        $channels = [];
        for ($index = 0; $index < 3; $index++) {
            $channels[] = max(0, min(255, (int) round(hexdec(substr($value, $index * 2, 2)) * $factor)));
        }

        return sprintf('#%02x%02x%02x', $channels[0], $channels[1], $channels[2]);
    }

    /**
     * Печатает сводку перед записью.
     *
     * @param array<string, mixed> $snapshot Снимок.
     *
     * @return void
     */
    private function printSummary(array $snapshot): void
    {
        $areas = $snapshot['areas'];
        $points = 0;
        foreach ($areas as $area) {
            foreach ($area['shapes'] as $shape) {
                $points += count($shape['path']);
            }
        }
        $labels = [];
        foreach ($areas as $area) {
            if ($area['label'] !== '') {
                $labels[$area['label']] = ($labels[$area['label']] ?? 0) + 1;
            }
        }
        fwrite(STDOUT, 'Карта: ' . $snapshot['name'] . ' (владелец ' . $this->ownerId . ', папка ' . $this->folder . ")\n");
        fwrite(STDOUT, 'Площадей: ' . count($areas) . ', точек: ' . $points . "\n");
        fwrite(STDOUT, 'Подписано площадей: ' . json_encode($labels, JSON_UNESCAPED_UNICODE) . "\n");
        fwrite(STDOUT, 'Узлов: ' . count($snapshot['nodes']) . ', лент: ' . count($snapshot['lines']) . "\n");
        $link = $this->linkMapId === null ? 'нет' : (string) $this->linkMapId;
        fwrite(STDOUT, 'Ссылка Аустана на карту: ' . $link . "\n");
    }
}

$options = getopt('', ['image::', 'owner::', 'folder::', 'name::', 'link-map::', 'commit', 'dry-run', 'help']);
if (isset($options['help'])) {
    fwrite(STDOUT, "php tools/map-region-import.php [--dry-run|--commit] [--image=...] [--owner=1]\n");
    fwrite(STDOUT, "  --folder=dolina-desyati-tysyach-rek  папка библиотеки\n");
    fwrite(STDOUT, "  --name=Окрестности Аустана           имя карты\n");
    fwrite(STDOUT, "  --link-map=1                         карта, на которую ссылается Аустан\n");
    exit(0);
}

$import = new MapRegionImport(
    (string) ($options['image'] ?? '/home/htea/Изображения/subregion.jpg'),
    (int) ($options['owner'] ?? 1),
    (string) ($options['folder'] ?? 'dolina-desyati-tysyach-rek'),
    (string) ($options['name'] ?? 'Окрестности Аустана'),
    isset($options['link-map']) ? (int) $options['link-map'] : 1,
);

try {
    $import->run(isset($options['commit']));
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");
    exit(1);
}
