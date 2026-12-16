# Cards/CardRules

**СГЕНЕРИРОВАНО.** Не редактировать вручную.
Команда: `composer maps` (из `www/mifrial`); сверка — `composer maps-check`.
Источник: `module.config.php`, `Interface/`, импорты модуля; планы — `doc-index.json`.
Карточка небольшая: открывать можно. Детали по планам — `show.php --module=Cards/CardRules --zone=tr`.

- **Путь:** `modules/Cards/CardRules`
- **Неймспейс:** `Mifrial\Cards\CardRules`
- **Контейнер:** `Mifrial\Cards\CardRules\Container\CardRulesContainer`
- **Локатор:** `Mifrial\Cards\CardRules\Interface\Container\ICardRulesContainer`
- **Setup:** `Closure(IServiceLocator)`
- **Канон:** не зафиксирован

## Порты

- `Mifrial\Cards\CardRules\Interface\Service\ICardGuides`
- `Mifrial\Cards\CardRules\Interface\Service\ICardGuideAdmin`
- `Mifrial\Cards\CardRules\Service\CardGuideHttpService`
- `Mifrial\Cards\CardRules\Service\CardGuideAdminHttpService`
- `Mifrial\Cards\CardRules\Action\ListCardGuideSectionsAction`
- `Mifrial\Cards\CardRules\Action\AdminListCardGuideSectionsAction`
- `Mifrial\Cards\CardRules\Action\GetCardGuideSectionAction`
- `Mifrial\Cards\CardRules\Action\CreateCardGuideSectionAction`
- `Mifrial\Cards\CardRules\Action\UpdateCardGuideSectionAction`
- `Mifrial\Cards\CardRules\Action\SetCardGuideSectionActiveAction`
- `Mifrial\Cards\CardRules\Action\ReorderCardGuideSectionsAction`

## Маршруты

| Action | Handler | CSRF |
|---|---|---|
| `cardGuide.list` | `ListCardGuideSectionsAction` | да |
| `cardGuide.adminList` | `AdminListCardGuideSectionsAction` | да |
| `cardGuide.get` | `GetCardGuideSectionAction` | да |
| `cardGuide.create` | `CreateCardGuideSectionAction` | да |
| `cardGuide.update` | `UpdateCardGuideSectionAction` | да |
| `cardGuide.setActive` | `SetCardGuideSectionActiveAction` | да |
| `cardGuide.reorder` | `ReorderCardGuideSectionsAction` | да |

## Контракты `Interface/`

- `Interface/Container/ICardRulesContainer.php` — Публичный контейнер модуля Cards/CardRules.
- `Interface/Service/ICardGuideAdmin.php` — Админский порт разделов справочника правил игр.
- `Interface/Service/ICardGuides.php` — Публичный порт чтения справочника правил игр.

## Зависимости

- **Зависит от:** [Cards/Card](Card.md), [Core/Kernel](../Core/Kernel.md), [Core/SmartTable](../Core/SmartTable.md), [Core/User](../Core/User.md)
- **От него зависят:** —

## События

—

## Планы и документы

нет

