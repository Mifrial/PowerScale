# Реестр модулей

**СГЕНЕРИРОВАНО.** Не редактировать вручную.
Команда: `composer maps` (из `www/mifrial`) — обновляет `doc-index` и реестр;
сверка — `composer maps-check`.
Карточки: `<Группа>/<Модуль>.md` рядом с этим файлом; машиночитаемо — `../module-map.json`.
Планы в карточках — из `doc-index.json` (`composer docs-map`).

## Сводка

| Группа | Модуль | Локатор | Портов | Маршрутов | Зависит от | Документов |
|---|---|---|---|---|---|---|
| Cards | [Card](Cards/Card.md) | `ICardContainer` | 12 | 7 | Core/Kernel, Core/SmartTable, Core/User | 0 |
| Cards | [CardDeck](Cards/CardDeck.md) | `ICardDeckContainer` | 9 | 7 | Cards/Card, Cards/CardSet, Core/Kernel, Core/SmartTable, Core/User | 0 |
| Cards | [CardRules](Cards/CardRules.md) | `ICardRulesContainer` | 11 | 7 | Cards/Card, Core/Kernel, Core/SmartTable, Core/User | 0 |
| Cards | [CardSet](Cards/CardSet.md) | `ICardSetContainer` | 16 | 10 | Cards/Card, Core/File, Core/Image, Core/Kernel, Core/SmartTable, Core/User | 0 |
| Cards | [CardTable](Cards/CardTable.md) | `ICardTableContainer` | 60 | 45 | Cards/Card, Cards/CardDeck, Cards/CardSet, Core/File, Core/Kernel, Core/SmartTable, Core/User, Messages/Chat | 0 |
| Core | [Agent](Core/Agent.md) | `IAgentContainer` | 1 | 0 | Core/Kernel, Core/SmartTable | 1 |
| Core | [Auth](Core/Auth.md) | `IAuthContainer` | 15 | 10 | Core/Kernel, Core/Mail, Core/SmartTable, Core/User | 5 |
| Core | [Cache](Core/Cache.md) | `ICacheContainer` | 1 | 0 | Core/Kernel | 0 |
| Core | [Event](Core/Event.md) | `IEventContainer` | 1 | 0 | Core/Kernel | 0 |
| Core | [File](Core/File.md) | `IFileContainer` | 8 | 3 | Core/Image, Core/Kernel, Core/SmartTable, Core/User | 1 |
| Core | [Image](Core/Image.md) | `IImageContainer` | 2 | 0 | Core/Kernel | 0 |
| Core | [Kernel](Core/Kernel.md) | `IKernelContainer` | 1 | 1 | Core/SmartTable | 2 |
| Core | [Logger](Core/Logger.md) | `ILoggerContainer` | 4 | 2 | Core/Kernel, Core/SmartTable, Core/User | 5 |
| Core | [Mail](Core/Mail.md) | `IMailContainer` | 2 | 0 | Core/Agent, Core/Kernel, Core/SmartTable | 2 |
| Core | [SmartTable](Core/SmartTable.md) | `ISmartTableContainer` | 4 | 0 | Core/Cache, Core/Kernel | 22 |
| Core | [Theme](Core/Theme.md) | `IThemeContainer` | 9 | 7 | Core/Kernel, Core/SmartTable, Core/User | 11 |
| Core | [User](Core/User.md) | `IUserContainer` | 20 | 13 | Core/File, Core/Image, Core/Kernel, Core/SmartTable | 10 |
| Library | [Asset](Library/Asset.md) | `IAssetContainer` | 8 | 5 | Core/File, Core/Image, Core/Kernel, Core/SmartTable, Core/User | 2 |
| Messages | [Chat](Messages/Chat.md) | `IChatContainer` | 11 | 7 | Core/Kernel, Core/SmartTable, Core/User | 9 |
| Messages | [Notes](Messages/Notes.md) | `INotesContainer` | 10 | 8 | Core/Kernel, Core/SmartTable, Core/User | 6 |
| Roleplay | [Bestiary](Roleplay/Bestiary.md) | `IBestiaryContainer` | 28 | 19 | Core/Kernel, Core/SmartTable, Core/User, Roleplay/Character, Roleplay/Game, Roleplay/RuleSpace | 0 |
| Roleplay | [Character](Roleplay/Character.md) | `ICharacterContainer` | 16 | 8 | Core/Cache, Core/Kernel, Core/SmartTable, Core/User, Roleplay/Keyword, Roleplay/Mechanic, Roleplay/Rule, Roleplay/RuleSpace | 19 |
| Roleplay | [Game](Roleplay/Game.md) | `IGameContainer` | 129 | 114 | Core/Event, Core/File, Core/Kernel, Core/SmartTable, Core/User, Messages/Chat, Roleplay/Bestiary, Roleplay/Character, Roleplay/Map, Roleplay/Mechanic, Roleplay/Rule, Roleplay/RuleSpace, Roleplay/Scene | 70 |
| Roleplay | [Keyword](Roleplay/Keyword.md) | `IKeywordContainer` | 7 | 5 | Core/Kernel, Core/SmartTable, Core/User | 3 |
| Roleplay | [Lore](Roleplay/Lore.md) | `ILoreContainer` | 15 | 12 | Core/Kernel, Core/SmartTable, Core/User, Roleplay/Keyword | 0 |
| Roleplay | [Map](Roleplay/Map.md) | `IMapContainer` | 15 | 10 | Core/File, Core/Kernel, Core/SmartTable, Core/User, Library/Asset | 6 |
| Roleplay | [Mechanic](Roleplay/Mechanic.md) | `IMechanicContainer` | 8 | 4 | Core/Kernel, Core/SmartTable, Core/User | 8 |
| Roleplay | [Rule](Roleplay/Rule.md) | `IRuleContainer` | 2 | 0 | Core/Kernel, Core/SmartTable, Roleplay/Keyword, Roleplay/Mechanic, Versioning/Space | 69 |
| Roleplay | [RuleSpace](Roleplay/RuleSpace.md) | `IRuleSpaceContainer` | 13 | 11 | Core/Kernel, Core/SmartTable, Core/User, Roleplay/Rule | 8 |
| Roleplay | [Scene](Roleplay/Scene.md) | `ISceneContainer` | 8 | 4 | Core/File, Core/Kernel, Core/SmartTable, Core/User, Library/Asset, Roleplay/Rule | 13 |
| Roleplay | [Standee](Roleplay/Standee.md) | `IStandeeContainer` | 10 | 9 | Core/File, Core/Kernel, Core/SmartTable, Core/User, Library/Asset | 0 |
| Versioning | [Space](Versioning/Space.md) | `ISpaceContainer` | 1 | 0 | Core/Cache, Core/Kernel, Core/SmartTable | 2 |
