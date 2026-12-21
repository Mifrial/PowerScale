# Core/Theme

**СГЕНЕРИРОВАНО.** Не редактировать вручную.
Команда: `composer maps` (из `www/mifrial`); сверка — `composer maps-check`.
Источник: `module.config.php`, `Interface/`, импорты модуля; планы — `doc-index.json`.
Карточка небольшая: открывать можно. Детали по планам — `show.php --module=Core/Theme --zone=tr`.

- **Путь:** `modules/Core/Theme`
- **Неймспейс:** `Mifrial\Core\Theme`
- **Контейнер:** `Mifrial\Core\Theme\Container\ThemeContainer`
- **Локатор:** `Mifrial\Core\Theme\Interface\Container\IThemeContainer`
- **Setup:** `Mifrial\Core\Theme\Setup\ThemeModuleSetup`
- **Канон:** не зафиксирован

## Порты

- `Mifrial\Core\Theme\Interface\Service\IThemes`
- `Mifrial\Core\Theme\Service\ThemeHttpService`
- `Mifrial\Core\Theme\Action\GetStateAction`
- `Mifrial\Core\Theme\Action\CreateThemeAction`
- `Mifrial\Core\Theme\Action\UpdateThemeAction`
- `Mifrial\Core\Theme\Action\DeleteThemeAction`
- `Mifrial\Core\Theme\Action\SetDefaultThemeAction`
- `Mifrial\Core\Theme\Action\SetPageThemeAction`
- `Mifrial\Core\Theme\Action\ClearPageThemeAction`

## Маршруты

| Action | Handler | CSRF |
|---|---|---|
| `theme.getState` | `GetStateAction` | да |
| `theme.create` | `CreateThemeAction` | да |
| `theme.update` | `UpdateThemeAction` | да |
| `theme.delete` | `DeleteThemeAction` | да |
| `theme.setDefault` | `SetDefaultThemeAction` | да |
| `theme.setPageTheme` | `SetPageThemeAction` | да |
| `theme.clearPageTheme` | `ClearPageThemeAction` | да |

## Контракты `Interface/`

- `Interface/Container/IThemeContainer.php` — Публичный контейнер модуля Theme.
- `Interface/Service/IThemes.php` — Публичный фасад тем аккаунта.

## Зависимости

- **Зависит от:** [Core/Kernel](Kernel.md), [Core/SmartTable](SmartTable.md), [Core/User](User.md)
- **От него зависят:** —

## События

—

## Планы и документы

| Документ | Тип | Состояние | Дата |
|---|---|---|---|
| [theme-roadmap.md](../../theme-roadmap.md) | план | `~ПЛАН~` | 2026-12-20 |
| [theme-plan-09-final-audit.md](../../theme-plan-09-final-audit.md) | план | `~ЧАСТИЧНО~` | 2026-12-21 |
| [theme-plan-01-tokens-canon.md](../../theme-plan-01-tokens-canon.md) | план | `~СДЕЛАНО~` | 2026-12-20 |
| [theme-plan-02-engine.md](../../theme-plan-02-engine.md) | план | `~СДЕЛАНО~` | 2026-12-20 |
| [theme-plan-03-token-migration.md](../../theme-plan-03-token-migration.md) | план | `~СДЕЛАНО~` | 2026-12-20 |
| [theme-plan-04-builtin-themes.md](../../theme-plan-04-builtin-themes.md) | план | `~СДЕЛАНО~` | 2026-12-20 |
| [theme-plan-05-backend.md](../../theme-plan-05-backend.md) | план | `~СДЕЛАНО~` | 2026-12-21 |
| [theme-plan-06-account-sync.md](../../theme-plan-06-account-sync.md) | план | `~СДЕЛАНО~` | 2026-12-21 |
| [theme-plan-07-page-themes.md](../../theme-plan-07-page-themes.md) | план | `~СДЕЛАНО~` | 2026-12-21 |
| [theme-plan-08-theme-editor.md](../../theme-plan-08-theme-editor.md) | план | `~СДЕЛАНО~` | 2026-12-21 |
| [theme-system.md](../../theme-system.md) | канон | ? | 2026-12-20 |

