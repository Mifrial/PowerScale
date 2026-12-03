<?php

declare(strict_types=1);

use Mifrial\Roleplay\Keyword\Exception\KeywordNotFoundException;
use Mifrial\Roleplay\Keyword\Interface\Container\IKeywordContainer;
use Mifrial\Roleplay\Keyword\Interface\Service\IKeywords;
use Mifrial\Roleplay\Rule\Dto\RuleCommitEntry;
use Mifrial\Roleplay\Rule\Dto\RuleVersionBody;
use Mifrial\Roleplay\Rule\Interface\Container\IRuleContainer;
use Mifrial\Roleplay\Rule\Interface\Service\IRules;
use Mifrial\Roleplay\Rule\Spec\RuleSpecs;
use Mifrial\Roleplay\RuleSpace\Interface\Container\IRuleSpaceContainer;
use Mifrial\Roleplay\RuleSpace\Interface\Service\IRuleSpaces;
use Mifrial\Roleplay\RuleSpace\Service\RuleRevisionSpecGuard;

// phpcs:disable PSR1.Files.SideEffects

$options = getopt('', ['space::', 'from::', 'show::', 'commit', 'help']);
if (isset($options['help'])) {
    fwrite(STDOUT, "php tools/rule-migrate-102.php [--space=13] [--from=101] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 101);
$to = $from + 1;
$commit = isset($options['commit']);

/**
 * Признак по коду или созданная запись.
 *
 * @param IKeywords $keywords Каталог.
 * @param string $code Код.
 * @param string $name Название.
 *
 * @return int Id.
 */
function keywordId102(IKeywords $keywords, string $code, string $name): int
{
    try {
        return $keywords->getByCode($code)->getId();
    } catch (KeywordNotFoundException) {
        return $keywords->add($code, $name);
    }
}

/**
 * Размерное значение.
 *
 * @param int $base База.
 * @param int $size Размер.
 *
 * @return array<string, int> Пара.
 */
function dimension102(int $base, int $size = 0): array
{
    return ['base' => $base, 'size' => $size];
}

/**
 * Формула «характеристика действия» с поправкой.
 *
 * @param string $characteristic Код характеристики.
 * @param int $delta Поправка.
 *
 * @return array<string, mixed> Формула.
 */
function actionFormula102(string $characteristic, int $delta): array
{
    return [
        'type' => 'actionCharacteristic',
        'action' => 'strike',
        'characteristic' => $characteristic,
        'modifier' => [['delta' => $delta, 'source_code' => null, 'source_label' => null]],
    ];
}

/**
 * Профиль удара природного оружия.
 *
 * @param string $damageType Тип урона.
 * @param array<string, mixed> $damage Формула урона.
 * @param array<string, mixed> $penetration Формула пробития.
 * @param int $accuracy Точность.
 * @param int $dodgeBenefit Польза уклонения.
 * @param int $maxDistanceBase База максимальной дистанции.
 * @param int $maxDistanceSize Размер максимальной дистанции.
 * @param array<int, array<string, mixed>> $actionCharacteristics Базы действия.
 *
 * @return array<string, mixed> Профиль.
 */
function strikeProfile102(
    string $damageType,
    array $damage,
    array $penetration,
    int $accuracy,
    int $dodgeBenefit,
    int $maxDistanceBase = 0,
    int $maxDistanceSize = 0,
    array $actionCharacteristics = [],
): array {
    $profile = [
        'type' => 'strike',
        'distance' => [
            'min' => ['type' => 'ipari', 'value' => ['type' => 'fixed', 'value' => 0]],
            'max' => [
                'type' => 'ipari',
                'value' => ['type' => 'dimensional', 'base' => $maxDistanceBase, 'size' => $maxDistanceSize],
            ],
        ],
        'damage' => ['formula' => $damage, 'damage_type_code' => $damageType],
        'penetration' => $penetration,
        'accuracy' => dimension102($accuracy),
        'dodge_benefit' => $dodgeBenefit,
    ];
    if ($actionCharacteristics !== []) {
        $profile['action_characteristics'] = $actionCharacteristics;
    }

    return $profile;
}

/**
 * Спека врождённого природного оружия.
 *
 * @param string $family Семья владения.
 * @param array<string, int> $minStrength Минимальная Сила.
 * @param array<string, mixed> $profile Профиль удара.
 * @param array<string, mixed>|null $blockProfile Блокирование или null.
 *
 * @return array<string, mixed> Спека.
 */
function innateWeapon102(string $family, array $minStrength, array $profile, ?array $blockProfile): array
{
    $spec = [
        'category' => 'equipment',
        'cost_gm' => null,
        'weight' => null,
        'innate' => true,
        'special_rule_codes' => [],
        'proficiency_family_code' => $family,
        'weapon' => [
            'min_strength' => $minStrength,
            'durability' => dimension102(5, 2),
            'weapon_profiles' => [$profile],
        ],
    ];
    if ($blockProfile !== null) {
        $spec['block_profile'] = $blockProfile;
    }

    return $spec;
}

/**
 * Семья владения.
 *
 * @param string $name Название.
 * @param array<int, int> $costs Лестница.
 *
 * @return array<string, mixed> Карточка.
 */
function family102(string $name, array $costs): array
{
    return [
        'type' => 'weapon_family',
        'name' => $name,
        'description' => 'Семья оружия — группа владения «Владения оружием».',
        'keywords' => [],
        'spec' => ['costs' => $costs],
    ];
}

/**
 * Карточки природного оружия Грогхаара.
 *
 * @param array<string, int> $keywords Id признаков по коду.
 *
 * @return array<string, array<string, mixed>> Код => карточка.
 */
function naturalWeaponRules102(array $keywords): array
{
    $common = [$keywords['item-section-natural'], $keywords['weapon']];
    $mawActionBase = [
        ['characteristic' => 'strength', 'value' => ['type' => 'dimensional', 'base' => 3, 'size' => 1]],
    ];

    return [
        'claws' => [
            'type' => 'item',
            'name' => 'Когти',
            'description' => 'Природное оружие руки: пока когти целы, удар когтями ничего не стоит и не требует '
                . 'отдельного предмета.'
                . "\n\n" . 'Не реализовано в механике: помеха на попадание оружием, удерживаемым в руке с когтями, '
                . 'и доплата 1 ОД за каждый 1 кг груза в этой руке (с поправкой на размер Силы). Сломанные когти '
                . 'не запрещают удар, хотя по правилам это увечье на 4+d6 дней.',
            'keywords' => [...$common, $keywords['claws'], $keywords['one-handed']],
            'spec' => innateWeapon102(
                'fam-kogti-ruki',
                dimension102(3),
                strikeProfile102(
                    'cutting',
                    ['type' => 'dimensional', 'base' => 1, 'size' => 0],
                    actionFormula102('strength', -3),
                    4,
                    -6,
                ),
                ['efficiency' => dimension102(3), 'defense' => dimension102(2), 'resistances' => []],
            ),
        ],
        'maw' => [
            'type' => 'item',
            'name' => 'Пасть',
            'description' => 'Природное оружие головы: укус пастью. Руку не занимает, владение — отдельная семья '
                . '«Пасть».'
                . "\n\n" . 'Не реализовано в механике: для преодоления защиты урон пасти считается дробящим, хотя '
                . 'базовый тип — колющий. Пока цель в захвате, укус получает +2 к точности. Укус-захват требует '
                . 'проверки Силы против [Сила удара пасти], а при попытке вырваться цель получает урон. Выпадение '
                . 'или поломка пасти — увечье на 1 месяц / 2d3 недель.',
            'keywords' => [...$common, $keywords['maw']],
            'spec' => innateWeapon102(
                'fam-past',
                dimension102(5, -1),
                strikeProfile102(
                    'piercing',
                    actionFormula102('strength', -1),
                    actionFormula102('strength', -5),
                    3,
                    -1,
                    0,
                    0,
                    $mawActionBase,
                ),
                null,
            ),
        ],
        'horns' => [
            'type' => 'item',
            'name' => 'Рога',
            'description' => 'Природное оружие головы: прямые рога, один предмет на пару. Руку не занимает, '
                . 'владение — семья «Рога».'
                . "\n\n" . 'Не реализовано в механике: при результате 3 РУ рога наносят урон дважды, а при разнице '
                . 'размеров попаданий — больше. Опасное блокирование: при провале РУ атаки удваивается. Поломка — '
                . 'увечье на 2d6 недель; двойное попадание после неё отключается.',
            'keywords' => [...$common, $keywords['horns']],
            'spec' => innateWeapon102(
                'fam-roga',
                dimension102(3),
                strikeProfile102(
                    'piercing',
                    actionFormula102('strength', -3),
                    actionFormula102('strength', -3),
                    2,
                    -4,
                ),
                null,
            ),
        ],
        'tail' => [
            'type' => 'item',
            'name' => 'Тяжёлый хвост',
            'description' => 'Природное оружие хвоста: широкий размашистый удар. Руку не занимает, владение — '
                . 'семья «Хвост».'
                . "\n\n" . 'Не реализовано в механике: обратная арка позволяет бить во фланг или из фланга без '
                . 'разворота. «Удар по ногам» хвостом не получает помех. В блокировании защита равна '
                . '[2 + Защита от тела], и прочность растёт от Защиты от тела; в карточке показана база 2. '
                . 'Поломка — увечье на 2d6 недель.',
            'keywords' => [...$common, $keywords['tail']],
            'spec' => innateWeapon102(
                'fam-hvost',
                dimension102(4),
                strikeProfile102(
                    'blunt',
                    actionFormula102('strength', -1),
                    ['type' => 'fixed', 'value' => 0],
                    4,
                    -1,
                    1,
                    -1,
                ),
                ['efficiency' => dimension102(4), 'defense' => dimension102(2), 'resistances' => []],
            ),
        ],
        'wing' => [
            'type' => 'item',
            'name' => 'Крыло',
            'description' => 'Природное оружие крыла: удар широкой плоскостью. Руку не занимает, крыльев два — '
                . 'по предмету на каждое; владение — семья «Крыло».'
                . "\n\n" . 'Не реализовано в механике: полёт, безопасное падение и рост Крепкости и Силы крыльев '
                . 'на Магию при черте «Тело дракона» — полёта в механике нет, а рост от Магии живёт в черте, '
                . 'не в базовом предмете.',
            'keywords' => [...$common, $keywords['wing']],
            'spec' => innateWeapon102(
                'fam-krylo',
                dimension102(4),
                strikeProfile102(
                    'blunt',
                    actionFormula102('strength', -2),
                    ['type' => 'fixed', 'value' => 0],
                    4,
                    -3,
                    1,
                    -1,
                ),
                ['efficiency' => dimension102(3), 'defense' => dimension102(2), 'resistances' => []],
            ),
        ],
        'fam-past' => family102('Пасть', [1, 2, 3]),
        'fam-roga' => family102('Рога', [1, 2, 3]),
        'fam-hvost' => family102('Хвост', [1, 2, 4]),
        'fam-krylo' => family102('Крыло', [1, 2, 4]),
    ];
}

$app = require dirname(__DIR__) . '/init.php';
$locator = $app->getLocator();
$spaces = $locator->get(IRuleSpaceContainer::class)->get(IRuleSpaces::class);
if (!$spaces instanceof IRuleSpaces) {
    fwrite(STDERR, "Не удалось получить сервис миров\n");
    exit(1);
}

$keywords = $locator->get(IKeywordContainer::class)->get(IKeywords::class);
if (!$keywords instanceof IKeywords) {
    fwrite(STDERR, "Не удалось получить сервис признаков\n");
    exit(1);
}

$keywordIds = [];
foreach (
    [
        'weapon' => 'Оружие',
        'one-handed' => 'Одноручный',
        'item-section-natural' => 'Естественное',
        'claws' => 'Когти',
        'horns' => 'Рога',
        'maw' => 'Пасть',
        'tail' => 'Хвост',
        'wing' => 'Крыло',
    ] as $code => $name
) {
    $keywordIds[$code] = keywordId102($keywords, $code, $name);
}

$slice = $spaces->getRevision($spaceId, $from);
$entries = [];
$codes = [];
$stats = ['changed' => [], 'added' => [], 'renamed' => [], 'errors' => []];

foreach ($slice->getItems() as $record) {
    $codes[$record->getCode()] = true;
    $entries[] = RuleCommitEntry::keep($record->getVersionId());
}

$notes = [
    'claws' => 'Сложные свойства когтей описаны текстом: помеха оружию в руке, доплата ОД за груз, сломанные когти.',
    'maw' => 'Сложные свойства пасти описаны текстом: дробящий урон против защиты, захват, выпадение.',
    'horns' => 'Сложные свойства рогов описаны текстом: двойное попадание, опасное блокирование, поломка.',
    'tail' => 'Сложные свойства хвоста описаны текстом: обратная арка, блокирование от Защиты от тела, поломка.',
    'wing' => 'Сложные свойства крыла описаны текстом: полёт и рост от Магии при черте «Тело дракона».',
];

foreach (naturalWeaponRules102($keywordIds) as $code => $rule) {
    if (isset($codes[$code])) {
        $stats['errors'][] = $code . ': карточка уже существует в ревизии';
        continue;
    }

    $read = RuleSpecs::read($rule['type'], $rule['spec']);
    if ($read->isBroken()) {
        $stats['errors'][] = $code . ': ' . $read->getShapeKey();
    }

    $stats['added'][] = $code;
    if ($show === $code) {
        fwrite(STDOUT, json_encode($rule['spec'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    $entries[] = RuleCommitEntry::put($code, new RuleVersionBody(
        $rule['type'],
        $rule['name'],
        $rule['description'],
        $rule['spec'],
        $rule['keywords'],
        [],
        'needs_work',
        $notes[$code] ?? 'Карточка природного оружия линии Грогхаар (G1a).',
    ));
}

$catalog = $spaces->getCatalog($spaceId, $from);

fwrite(STDOUT, json_encode([
    'space' => $spaceId,
    'from' => $from,
    'to' => $to,
    'commit' => $commit,
    'stats' => $stats,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);

if ($stats['errors'] !== []) {
    fwrite(STDERR, "Есть ошибки; публикация остановлена.\n");
    exit(2);
}

$guard = new RuleRevisionSpecGuard($locator->get(IRuleContainer::class)->get(IRules::class));
try {
    $guard->assertEntries($spaceId, $entries, $from);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Состав не проходит проверку: ' . $exception->getMessage() . PHP_EOL);
    if (method_exists($exception, 'getErrorDetails')) {
        $details = $exception->getErrorDetails();
        fwrite(STDOUT, json_encode($details, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    exit(3);
}

if (!$commit) {
    fwrite(STDOUT, "Dry-run: состав проходит проверку ревизии.\n");
    exit(0);
}

$revision = $spaces->commit($spaceId, $entries, $catalog, $from);
fwrite(STDOUT, 'Опубликована ревизия ' . $revision->getRevision() . PHP_EOL);
