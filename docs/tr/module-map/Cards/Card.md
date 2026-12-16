# Cards/Card

**СГЕНЕРИРОВАНО.** Не редактировать вручную.
Команда: `composer maps` (из `www/mifrial`); сверка — `composer maps-check`.
Источник: `module.config.php`, `Interface/`, импорты модуля; планы — `doc-index.json`.
Карточка небольшая: открывать можно. Детали по планам — `show.php --module=Cards/Card --zone=tr`.

- **Путь:** `modules/Cards/Card`
- **Неймспейс:** `Mifrial\Cards\Card`
- **Контейнер:** `Mifrial\Cards\Card\Container\CardContainer`
- **Локатор:** `Mifrial\Cards\Card\Interface\Container\ICardContainer`
- **Setup:** `Closure(IServiceLocator)`
- **Канон:** не зафиксирован

## Порты

- `Mifrial\Cards\Card\Interface\Service\IRuleSetManifests`
- `Mifrial\Cards\Card\Interface\Service\ICardRulesetAdmin`
- `Mifrial\Cards\Card\Interface\Service\ICardHtmlSanitizer`
- `Mifrial\Cards\Card\Service\CardHttpService`
- `Mifrial\Cards\Card\Service\CardRulesetAdminHttpService`
- `Mifrial\Cards\Card\Action\GetRulesetsAction`
- `Mifrial\Cards\Card\Action\GetRulesetByCodeAction`
- `Mifrial\Cards\Card\Action\GetCardRulesetListAction`
- `Mifrial\Cards\Card\Action\GetCardRulesetAction`
- `Mifrial\Cards\Card\Action\CreateCardRulesetAction`
- `Mifrial\Cards\Card\Action\UpdateCardRulesetAction`
- `Mifrial\Cards\Card\Action\SetCardRulesetActiveAction`

## Маршруты

| Action | Handler | CSRF |
|---|---|---|
| `card.getRulesets` | `GetRulesetsAction` | да |
| `card.getRulesetByCode` | `GetRulesetByCodeAction` | да |
| `cardRuleset.getList` | `GetCardRulesetListAction` | да |
| `cardRuleset.get` | `GetCardRulesetAction` | да |
| `cardRuleset.create` | `CreateCardRulesetAction` | да |
| `cardRuleset.update` | `UpdateCardRulesetAction` | да |
| `cardRuleset.setActive` | `SetCardRulesetActiveAction` | да |

## Контракты `Interface/`

- `Interface/Container/ICardContainer.php` — Публичный контейнер модуля Cards/Card.
- `Interface/Service/ICardHtmlSanitizer.php` — Публичный порт безопасной очистки HTML карточек и правил.
- `Interface/Service/ICardRulesetAdmin.php` — Админский порт записи систем правил.
- `Interface/Service/IRuleSetManifests.php` — Публичный порт систем правил и их манифестов.

## Зависимости

- **Зависит от:** [Core/Kernel](../Core/Kernel.md), [Core/SmartTable](../Core/SmartTable.md), [Core/User](../Core/User.md)
- **От него зависят:** [Cards/CardDeck](CardDeck.md), [Cards/CardRules](CardRules.md), [Cards/CardSet](CardSet.md), [Cards/CardTable](CardTable.md)

## События

—

## Планы и документы

нет

