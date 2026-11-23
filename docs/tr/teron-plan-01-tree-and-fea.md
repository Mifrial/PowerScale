# T0 — Дерево рас и Фэа

**Статус:** ~СДЕЛАНО~ — 2026-11-22: T0 закрыт пользователем; PHP-контракт и ревизия 79 (с исправленной механикой Фэа) опубликованы, игра 1 переведена на 79, проверка в редакторе пройдена. Q1–Q29 закрыты (решения в §10).
**Реализация:** ~PHP~, ~VUE~, ~МОК~ — PHP-контракт, каталог, DTO редактора, сервисы и тесты.
**Опираться на:** ~МОК~ (`mockRaceImport.ts`, `mockRules.ts`, `mockRuleImport.ts`), ~НЕ ОСНОВА~ (тестовые расы `arilet` / `liten` / `truul`, пустые заглушки чувств).

Канон: [`teron-concept.md`](teron-concept.md) §1–3, §7. Нарезка: [`teron-roadmap.md`](teron-roadmap.md) T0.

## 0. Факты кода, определяющие билд

1. `points`-правила **не несут `spec`**: `RuleSpec.ts:21` (перечисление без points) и `Rule.ts:19` (`spec?`). Бюджет и меню нельзя положить в правило `spirit`; они живут в новом поле `AbilitySpecBase.granted_budget`.
2. `ZoneId = string` (`ZoneId.ts:1`), `AbilityCost` не знает зоны; зона — ключ в `AbilitySpecBase.zones`. Покупка хранит зону в `CharacterAbility.zone?: string`.
3. `purchasableZoneOf()` (`KeywordExperienceService.ts:59-69`) берёт первую не-automatic зону. **Одной зоной `spirit` недостаточно**: в `buildBudgets()` (`CharacterEditorService.ts:922-926`) `spec.zones['spirit']` отсутствует → покупка не будет учтена. Нужны именно взносы `costShares`.
4. `buildBudgets()` (`CharacterEditorService.ts:896-1005`) возвращает жёстко `os/ol/or/money`; внутренний `spentByZone` уже `Map<string, number>` (904). В цикле (905-975) `paid` целиком добавляется в `spentByZone` по `ability.zone`; это **итог по зоне, а не доли покупки**. Для `costShares` нужен явный разбор `paid`, а не чтение готового `spentByZone`.
5. `BaseTab.vue:41-46` показывает только способности с зоной `os`. Покупать из другой зоны негде — нужен отдельный шаг.
6. `PurchaseSurchargeHandler.ts:19-33` считает доплату по признаку `common`, не различая зоны; `MechanicState.ts:6-12` не несёт зон. Исключение покупок, оплаченных **целиком** из дополнительного бюджета, делается в `mechanicStateOf()` (`CharacterEditorService.ts:1186-1198`) до записи в `abilityLevels`.
7. `night-vision` (`mockRules.ts:978-995`) — пустая историческая заглушка «в полной темноте», выведена с ревизии 8 (`mockSpaces.ts:34-36`), нужна тестам миграции и NPC. `dark-vision` (`mockRuleImport.ts:616-629`) — **уже существующая карточка «Ночное зрение» за 2 ОС** с `senseModify(SENSE_VISION, 0, undefined, 'minimal')` и источником `perfection`; это и есть low-light vision. Она автоматична у `turim` (`mockRaceImport.ts:342`), но не меняется. `keen-hearing` — пустая заглушка (`mockRules.ts:960-977`, `zones: {os:{kind:'automatic'}}`, `grants: []`), но фикстура ~10 тестов; удалять нельзя. `keen-vision` не существует.
8. Код чувства — **`sense-vision`** (`mockRuleImport.ts:201,841`), а не `vision`; `vision` — это `group_code` (`:500`).
9. Примитив освещения **уже есть**: `sense_modify.treat_as_good_down_to` (`Grant.ts:92-96`) → `CharacterSenseValue.treatAsGoodDownTo` (`buildSenses`, `CharacterEditorService.ts:682-704`) → подпись в `SensePopup.vue:55-58`. Новый grant-тип и новое поле DTO не нужны.
10. `magic-resistance` (`mockRuleImport.ts:350-372`) и `magic-core-capacity` (`mockSpellImport.ts:172-213`) **не имеют `group_code`** — риск `selectLimit 1` для них не актуален.
11. Группы слуха/зрения (`hearing`, `vision`, `selectLimit: 1`, `mockRuleImport.ts:785,792`) при замене участника `applyGroupSelectLimit()` (`CharacterBuildService.ts:1199`) **удаляют старую запись целиком** (`filter`). Её `costShares` исчезают вместе с записью; отдельное снятие взносов не требуется. Для `selectLimit > 1` старая запись остаётся и взносы сохраняются.
12. Узлы дерева сегодня: `elves` — `mockRules.ts:996` (`id 27`, `species`), `wood-elves` — `mockRules.ts:1024` (`id 28`, `species`, `parent_race_code:'elves'`); `verto` — `mockRaceImport.ts:267` (`id 125`, **`species`**, parent `wood-elves`); `arilet`/`liten`/`truul` — `mockRaceImport.ts:268-310` (`id 126/127/128`, **`race`**) с одинаковым пакетом `magic-resistance` auto x1 + доступный до 3 и `magic-core-capacity` до 4. Пакет переносится на `feador`.
13. Секции каталога **не хранятся в правилах**, а выводятся (`MockRuleCatalogMigrationService.ts:28-32`): `species` → `species-<code>`, `race` → секцию родителя. Поэтому `teron` (`type:'race'`, parent `feador`) получил бы `species-feador`, если не задать явное `catalogSection: 'species-teron'` (оно читается в `:16`). Билдеры `speciesRule`/`raceRule` (`mockRaceImport.ts:102-157`) **не принимают** `catalogSection` — `raceRule` надо расширить.
14. Ключевики: id 6 свободен; id 39/40/41 **сейчас заняты** `arilet`/`liten`/`truul` (`mockKeywords.ts:59-61`) и освобождаются после удаления. id 19 `wood-elf` остаётся в каталоге как исторический. id 39/40 **keyword** не путать с rule id 39/40 (`innate`/`mastery`, `mockRules.ts:1084,1095`).
15. `forEachActiveGrant()` (`CharacterEditorService.ts:2088-2140`) обходит гранты выбранных способностей и **автоматических расовых ability-ссылок** (2121-2139). Во втором цикле проверки `entry.level` нет: не-permanent грант срабатывает только на уровне 1 (`!permanent && entry.level !== 1`, 2132), а permanent — на любом. Грант `purchase_extension` делаем permanent (и размещаем на уровне 1), иначе он молча не сработает на других уровнях. Колбэк получает `rule = fea`, `parameterSource.spec = fea.spec`, `parameters = ref.parameters`; целевое правило надо искать отдельно по `grant.ability_code`.
16. `resolveGrant()` (`CharacterEditorService.ts:2176-2198`) — цепочка `if` с `return grant` в конце (2197): неизвестный тип проходит без изменений. Исчерпывающего switch здесь нет.
17. `withAutomaticAbilities()` (`CharacterEditorService.ts:228-246`) вписывает в сохраняемую версию **любую** способность с `zones[].kind === 'automatic'`, без проверки расы. Поэтому у `fea` должны быть `zones: {}`; гранты она получает через расовую ссылку (факт 15). `buildAbilities()` к тому же пропускает способности с пустыми `zones` (`CharacterEditorService.ts:1249`). Это же поведение глобально добавляет `keen-hearing`/`night-vision` в версии; снятие расовой ссылки `keen-hearing` их не убирает — T0 это не меняет.
18. Наследование идёт через `RaceSpecService.collectInheritedAbilities()` (`RaceSpecService.ts:156-174`) и **требует, чтобы каждый промежуточный узел был `type:'species'`** (жёсткая проверка 167). Цепочка `teron → feador → aedo → elves` должна сохранить типы `species` у первых трёх узлов, иначе `fea` не будет виден.
19. `setAbilityLevel` / `setAbilityParameter` (`CharacterBuildService.ts:108-119`, `545-614`) удаляют все записи с тем же `ruleCode`; несколько `.find`/`Map` по коду (`CharacterEditorService.ts:2767`, `SpellSourcePowerService.ts:62`, `MagicStudyUnlockService.ts:49`) сломались бы на двух записях. Поэтому — **одна покупка со взносами**. `setAbilityLevel` сохраняет `parameters` и `zone`, но не `costShares`. `setAbilityParameter` пересобирает запись как `{ruleCode, level, parameters}` (579, 603, 611) и теряет `zone` и `costShares` **во всех ветках** (включая `parameter_sum_tables`). Это надо исправить.
20. `toVersion()` (`CharacterEditorService.ts:200`) сохраняет способности спредом, новое поле переживает запись. Но `CharacterHttpViewService.abilitiesOf()` (343-369) — **whitelist**, туда надо добавить разбор `costShares`. `CharacterDraftPersistService.normalizeBuild()` сохраняет поле спредом.
21. Цена `magic-resistance`: `parameterCostValue()` (`CharacterEditorService.ts:2804`) возвращает `chosen − auto`, `KeywordExperienceService.ts:92-96` умножает на `per_unit`. При `x=4` и авто-`x=1` полная цена = `(4−1)×2 = 6 ОС`. **Базовая часть = 4 (на капе 3), продление = 2.** Наивное сложение `parameterCostValue(4) + продление` даст 8 — двойной счёт.
22. Кап применяется **только** в `editorParameters()` (`CharacterEditorService.ts:1600`) из `racialParameterCaps()` (1964-1987, побеждает максимальное значение = 3). Единственный вызов — `buildAbilities:1491`. Достаточно добавить `extra_levels` в `editorParameters`; менять `racialParameterCaps` не надо (это заденет fallback-значение и `cappedByRace`). `cap` — `DimensionalNumberValue` и может быть `undefined`; сложение с `extra_levels` должно быть размерным и защищённым.
23. `CharacterSheetValidationService` получает только `build`, `model`, `requireRace` (`:9-13`), правил нет. Инвариант «сумма взносов = полная цена» обеспечивается в `buildBudgets()` (правила доступны в :905); в валидаторе листа остаётся только проверка `exceeded` у каждой записи `extra`. Сообщению нужен человекочитаемый `label`, иначе придётся показывать код зоны.
24. У `purchase_extension` нет ни одного читателя. Карту активных грантов `(ability_code, parameter_code) → {extra_levels, per_unit, zoneCode, ruleCode}` надо собрать через `forEachActiveGrant`. `build()`/`toVersion()` видят один и тот же `synced` (140-149 / 171-185); `buildBudgets` вызывается в 148 и 185, `buildAbilities` — только в 149. Проще всего вычислить карту в приватном хелпере и вызывать её и в `buildBudgets`, и в `buildAbilities` — без правки сигнатур публичных методов.
25. Места, которые надо расширить под новый grant-тип: `AbilitySpecService.createEmptyGrant` (229-298, исчерпывающий switch), `RuleViewLabelService.grant` (133-203, исчерпывающий switch), `GRANT_TYPES.ts` (3-22), `RuleValidationService.walkGrant` (1574-1655, цепочка `if`) и `GrantEditor.vue` (70-80, 100-591). Для `purchase_extension` нужны все пять. В `GrantEditor.vue` нет prop-а со списком зон — добавить; `AbilityEditor.vue` должен его передать.
26. Вкладки меняют билд напрямую: `characterBuildService.setAbilityLevel/…` + `draftStore.patchBuild` (`BaseTab.vue:161-164`), эмитов нет. `EditorAbilityRow.vue` параметризован `zoneCode`/`zoneLabel` (33-35, 66-79), но `spentInZone()` (`CharacterEditorService.ts:2877-2890`) читает `zone.levelCosts` — зона должна существовать в модели. Тултипы параметров захардкожили «ОС» (`EditorAbilityRow.vue:572-582`), а цену шага берут из `param.perUnit`, не из `purchase_extension.per_unit`.
27. `EditorStageNav.vue` получает `model` и `rules` (props :11-17), но для нового шага достаточно `model.budgets.extra`: `label`, `sources`, `access` уже посчитаны в `buildBudgets()`. Расширять `CharacterEditorModel` не нужно; читать спеки в навигации не требуется.
28. `extra` должен считаться **только по способностям, доступным выбранной расе** (`racialAbilityRefs`, 1926-1943), иначе бюджет `spirit` появится у всех рас.
29. Отрицательные карточки слуха/зрения в меню Фэа не входят (Q9): они давали бы возврат очков в бюджет 2.
30. Resistance-карточек в каталоге **ровно две**: `magic-resistance` (2 ОС/уровень, урон `arcane`) и `cold-resistance` (1 ОС/уровень, `cold`), обе параметрические и с положительной ценой (`mockRuleImport.ts:350-372, 594-614`). Карточек огня/электричества как способностей нет — они seulement в модификаторах предметов. Не выводить меню из правил типов урона (`arcane` лежит в `mockSpellImport.ts:524-529`).
31. `dark-vision` **не входит** в группу `vision` (нет `group_code`; описание группы прямо говорит об этом, `mockRuleImport.ts:792-798`), поэтому покупка из Фэа не конфликтует с `sharp-vision` через `selectLimit`.
32. Отрицательные ступени слуха/зрения: `deaf` −4, `terrible-*` −2, `weak-*` −1; положительные: `sharp/excellent/incredible-*` +2/+3/+4. Все — члены групп с `selectLimit: 1`.
33. «Стойкость к яду» в каталоге отсутствует — переносится в T1.
34. `buildBudgets()` не различает доли: `spentByZone` — сумма `paid` по `ability.zone`. Для `costShares` нужен второй проход/карта `spentByAbility` (ruleCode → zoneCode → сумма); иначе базовая и дополнительная доли не разделятся.
35. `EditorAbilityRow.nextLevelCost = levelCosts[ability.level]`, `spentOf = spentInZone`. Синтетическая зона с `levelCosts = [текущий взнос]` даёт цену 0 у ещё не купленной array-карточки. Нужна модель «полная цена для шага + отдельный spent».
36. Для параметрических карточек тултипы (`EditorAbilityRow.vue:572-582`) берут цену из `param.perUnit`, а не из `purchase_extension.per_unit`; в T0 они совпадают (2), но это скрытая связка. Нужен явный override цены шага из гранта.
37. `BaseTab.vue` не задаёт `spellRowKind`, поэтому чип `spentOf` видим; новый шаг тоже его покажет.
38. `speciesRule()` и `raceRule()` (`mockRaceImport.ts:102-157`) **не принимают** `catalogSection`; для `teron` поле нужно добавить в возвращаемый объект (расширить `raceRule`).
39. Пакет `magic-resistance` auto x2 / доступно до 5 / `magic-core-capacity` до 3 в текущем коде лежит на **расе `aeron`** (`mockRaceImport.ts:248-265`), а не на `verto`: у `verto` способностей не было. Поэтому `feador` получает пакет `arilet` с нуля, а `aeron` не трогается. `racialAutomaticValues()`/`racialParameterCaps()` берут максимум — проверяем, что у `feador`/`teron` в итоге auto x1, кап 3 и ядро до 4, без наложения на аэроновский пакет.
40. Новое поле `granted_budget` обязано попасть в `ABILITY_SHARED_SPEC_KEYS` (`Rule/Constant/Ability/ABILITY_SHARED_SPEC_KEYS.ts`): иначе `unsupportedKeys()`/`stripUnsupported()` (`AbilitySpecService.ts:47-96`) сочтут его неизвестным и могут выкинуть при смене типа. В `AbilityEditor.vue` нужна секция редактирования, в `RuleViewLabelService` — подпись.
41. `RuleValidationService.walkSpec` (`:1208-1226`) обходит зоны, требования и гранты, но не `granted_budget`; `walkGrant` (`:1574-1655`) не знает `purchase_extension`. Оба места надо дополнить ссылками.
42. `withAutomaticAbilities()` глобально добавляет в версию все способности с automatic-зоной, включая `keen-hearing` и `night-vision`, без проверки расы. Снятие `keen-hearing` из `elves` убирает только расовую ссылку, но не глобальную авто-инъекцию; T0 это поведение не меняет.
43. Удаление трёх рас в `mockRaceImport.ts` сдвигает `nextId` для всех последующих правил. Числовые rule id не являются контрактом (тесты и моки ссылаются по `code`), но это надо проверить; `raceId` в `mockCharacters.ts` — денормализованное legacy-поле, не равно id из `mockRaceImport`.
44. `applyGroupSelectLimit()` при `selectLimit: 1` удаляет старую запись целиком; её `costShares` исчезают вместе с ней. Отдельно «снимать взносы старой карточки» не нужно; для `selectLimit > 1` старая запись и взносы остаются.
45. `CharacterMigrationService` (`:105-119`) при удалённом коде расы пишет `raceRemoved` и не делает alias-маппинга. Решение Q21 B: алиасов нет, старые черновики с `arilet`/`liten`/`truul` теряют расу и требуют ручного выбора; `fromVersion()` при этом снимает покупки с неактивными spirit-взносами (Q20 B).
46. `EditorAbilityRow` для automatic-карточек берёт нижнюю границу `param.freeValue`; «снятие» `magic-resistance` — это возврат к авто-значению 1, а не удаление записи. Для не-automatic параметрических карточек (`cold-resistance`) минимум 0 и снятие возможно.
47. `EditorBudget` (`Dto/Editor/EditorBudget.ts`) не несёт подписи; `CharacterSheetValidationService` не видит правил. Для сообщений и заголовка шага нужен `EditorExtraBudget` с `label`, `sources`, `access`.
48. `mechanicStateOf()` сейчас пишет `abilityLevels` для всех записей. Исключать из доплаты можно только покупку, у которой **базовая доля равна 0** (полностью оплачена из extra). Взнос с нулевой пересчитанной суммой (X вернули к капу) не должен исключать покупку.
49. `buildAbilities()` строит зоны из `spec.zones`; синтетическую зону надо добавлять только для кодов из `extra.access`, а базовую зону `os` оставлять с полной ценой. `spentInZone`/`spentOf` должны читать отдельную карту `spentByZone`, иначе цена и списание смешиваются.
50. `EditorStageNav.vue` список `stages` статичен; новый шаг добавляется в него и в `CharacterSheetEditor.vue` (ветка `v-else-if`), `EditorStageRail.vue` не меняется. `CharacterSheetEditor` уже передаёт вкладкам `build/model/draftKey/keywords/rules`.
51. `EditorAbilityParameter` не хранит расовый кап отдельно от `max`; для generic-шага «добрать выше капа» нужно поле `raceCap` (кап без `extra_levels`), иначе шаг не отличит X=3 от X=4 при `specMax`, меньшем cap+extra.
52. `CharacterHttpViewService.abilitiesOf()` — whitelist; без разбора `costShares` поле теряется при загрузке. `CharacterDraftPersistService` и `CharacterMigrationService` переносят его спредом.

## 1. Цель

Собрать дерево `elves → aedo → feador → teron`, убрать тестовый мусор и ввести способность **Фэа** с отдельным бюджетом 2 ОС и меню из спеки. Критерий — в редакторе можно выбрать Терона, увидеть шаг Фэа, купить `magic-resistance x=3` в BaseTab, **добрать x=4** через Фэа (4 ОС + 2 ОС Фэа), купить чувство/зрение и в любой момент перераспределить очки.

## 2. Дерево рас

- `elves` (`mockRules.ts:996`) остаётся видом (`species`). Снимается авто-`keen-hearing` (строка 1006); `humanoid-body` остаётся. В `abilities` добавляется `fea` с `automatic: true`.
- `wood-elves` (`mockRules.ts:1024`) → **`aedo`** (Аэдо, `species`, parent `elves`); секция `species-wood-elves` → `species-aedo`; ключевики `[17,18,6]`. Принятое название узла — «Аэдо», а не описательное «Лесной эльф»; последнее остаётся только у исторического ключевика `wood-elf` (19).
- `verto` (`mockRaceImport.ts:267`) → **`feador`** (Фэадор, `species`, parent `aedo`); секция `species-verto` → `species-feador`; ключевики `[17,18,6,39]` (без `wood-elf`). Принятое название узла — «Фэадор».
- `feador` получает **только resistance-часть** пакета `arilet`/`liten`/`truul`: `magic-resistance` automatic x1 и доступный до 3. `magic-core-capacity` доступный до 4 переходит **`teron`** (Q24), чтобы в карточке расы не было двух копий способностей от разных узлов дерева. У старого `verto` способностей не было (пакет auto x2 / до 5 / ядро до 3 лежит на human-расе `aeron`, которая не трогается — факт 39), поэтому ничего «снимать» не нужно; проверяем только, что максимум от соседних рас не наложился.
- Новая раса `teron`: `type:'race'`, `parent_race_code = feador`, **явное `catalogSection: 'species-teron'`** (иначе секция выведется как `species-feador`, факт 13). Для этого `raceRule()` получает необязательный `catalogSection`. Секция `species-teron` добавляется в `mockAbilitySectionTree.ts` с `parentCode: 'species-feador'`. Наследует resistance-пакет `feador`, собственная способность — `magic-core-capacity` до 4. Описание **лорное**, без технических цифр: «Эльфийский род Терон ведёт свою историю от великого древа Терондил, унаследовав от него стойкость и магические способности» (Q25).
- `teron` создаётся новым `raceRule` (новый id из `nextId`, не переиспользует 126/127/128): **`cost_os: 2`, `overrides: { endurance: { base: 4 } }`** — 2 ОС и Стойкость 4 (Q22; `endurance` — код «Стойкости», `mockRules.ts:1107-1112`, база человека 3). Числовые id не контракт (факт 43).
- Удалить `arilet` / `liten` / `truul` (rules id 126/127/128) и все ссылки на эти коды: права в `mockRaceImport.ts:268-310`, keyword-признаки id 39/40/41; в `mockCharacters.ts:235,241,380,387` и статичном `raceLabel: 'Лесной эльф'` (`mockCharacters.ts:133`), а также в ожиданиях `mockCharacterApi.test.ts:80,85` старые коды **заменяются** на `teron` / «Терон» (следующий пункт).
- `mockCharacters.ts`: оба мок-персонажа (Элиандра, Серафина) переводятся на **`teron`** (Q21 B) — `raceRuleCode`, `modifiers[].sourceRuleCode` и `raceLabel: 'Терон'`; `raceId` — legacy-денормализация, не трогается, если тесты на неё не опираются. `aedo`/`feador` — species и не могут быть `raceRuleCode`: `RaceTab` выбирает только `kind: 'race'`, `racialAbilityRefs` требует `type: 'race'`.
- Ключевики: **id 6 — новый `aedo`**; id 39 → `feador`, id 40 → `teron`; id 41 освобождается и не переиспользуется. Списки: `elves [17,18]`, `aedo [17,18,6]`, `feador [17,18,6,39]`, `teron [17,18,6,39,40]`. `wood-elf` (19) остаётся в каталоге, но с узлов дерева снимается.
- `keen-hearing`, `night-vision` и `dark-vision` **остаются без изменений**; `keen-vision` не создаётся. `dark-vision` включается в меню Фэа (см. §4). Снятие расовой ссылки `keen-hearing` не убирает глобальную авто-инъекцию `withAutomaticAbilities()` (факт 42).
- Критерий «нигде не осталось» применяется к исходникам `draft-front_1.2ds/src` (включая тесты) в части **каталога, мок-персонажей и Review-фикстур рас**. Локальные абстрактные фикстуры `wood-elves` в `ruleValidation.test.ts:335,1460,1464` и `ruleCatalogMigration.test.ts:29` переименовываются или явно помечаются; документация и собранный `dist/` в объём T0 не входят.
- Алиасы старых кодов рас **не добавляются** (Q21 B): `CharacterMigrationService` покажет `raceRemoved` (факт 45), пользователь выберет `teron` вручную. Зато `fromVersion()` снимает покупки с неактивными spirit-взносами (Q20 B).

## 3. Фэа

### 3.1. Спека и грант

- Ability `fea` на узле `elves` (`mockRules.ts`, новый id 53): `spec.type: 'trait'`, **`zones: {}`** (не `automatic` — иначе факт 17), `requirements: []`, `parent_ability_code: null`, в `elves.abilities` — `automatic: true`, грант на уровне 1 и permanent (факт 15).
- Новое поле `AbilitySpecBase.granted_budget`:
  - `zone_code: 'spirit'`;
  - `total: 2`;
  - `access: string[]` — коды ability с **положительной** базовой ценой, доступных покупке из этой зоны.
- `granted_budget` добавляется в `ABILITY_SHARED_SPEC_KEYS`; в `AbilityEditor.vue` — секция «Дополнительный бюджет» (зона, total, access); в `RuleViewLabelService` — подпись. Иначе поле считается неизвестным при смене типа (факт 40).
- Points-правило `spirit` в `mockRules.ts` (новый id 52, имя «Фэа») — только для адресации зоны и подписи шага; `spec` у points-правил нет. Ссылку из нового гранта собирает `walkGrant`, а не только проверка ключей `ability.zones` (`RuleValidationService.ts:1218`).
- Грант `purchase_extension` лежит **на `fea`**:
  `{ type:'purchase_extension', ability_code:'magic-resistance', parameter_code:'x', zone_code:'spirit', per_unit:2, permanent:true }`.
  Он является маркером «зона может платить вне расового потолка»; поле `extra_levels` теперь **необязательно** и в Фэа не задаётся — предела нет, потолок берётся из `max` карточки правила (`magic-resistance` — 10). Расовый кап 3 действует только на покупки за ОС в Основе (Q27). Базовая цена остаётся в спеке `magic-resistance`.
- Валидация `purchase_extension`: `ability_code` — ability, `zone_code` — points, `parameter_code` существует у целевой способности; `per_unit > 0`; `extra_levels` проверяется на `> 0` только если задан. `walkGrant` добавляет ссылки; `walkSpec` добавляет `granted_budget.zone_code` и `access`.
- Любая механика определяет «дополнительный бюджет» по `granted_budget`, а не по коду правила. Строк `fea` / `spirit` в движке, валидаторе и generic-шаге нет.

### 3.2. Бюджет вычисляется, не сохраняется

- `EditorBudgets` получает **generic-карту** `extra?: Record<string, EditorExtraBudget>`; ключ — `zone_code` из `granted_budget`. Поле необязательное с дефолтом `{}`: существующие фикстуры из четырёх бюджетов продолжают компилироваться, потребители читают `extra ?? {}`.
- `EditorExtraBudget` (`Dto/Editor/EditorExtraBudget.ts`) расширяет `EditorBudget`:
  - `label: string` — имя points-правила зоны (для заголовка шага и сообщения валидатора);
  - `sources: string[]` — коды активных правил, давших `granted_budget`;
  - `access: string[]` — объединённый доступный список;
  - `total`, `spent`, `exceeded` — как у `EditorBudget`.
- `buildBudgets()` формирует `extra` **только по способностям выбранной расы** (`racialAbilityRefs`): первый проход собирает `granted_budget` (total/sources/access/label), второй — раскладывает `paid` покупок по долям. `spent` суммируется по активным взносам; при нескольких грантах на одну зону `total` суммируется.
- `CharacterPointsState` и `CharacterVersion.budgets` **не меняются** — новых полей нет. `toVersion()` читает только `os/ol/or/money`; `extra` в версию не попадает.
- `CharacterSheetValidationService` проверяет `exceeded` у всех записей `extra`; сообщение берёт `label`, а не код зоны. Инвариант «сумма взносов = полная цена» обеспечивается в `buildBudgets()`.
- Перераспределение: снятие покупки убирает её взносы, очки возвращаются. Для automatic-карточки «снятие» — возврат к авто-значению (факт 46), а не удаление записи.
- Покупка с неактивным взносом (зона/источник больше не доступны выбранной расе, либо нет активного `granted_budget`/`purchase_extension`) **снимается** в `applyRace()` и `fromVersion()` (Q20 B). В `buildBudgets()` остаётся защитный пересчёт для несогласованных данных: неактивный взнос не даёт долю в `extra`, его сумма падает в базовую зону — бесплатной покупки не бывает ни при каком порядке вызовов.

### 3.3. Взносы и продление капа

**Форма.** `CharacterAbility` получает поле (camelCase, как все поля DTO — Q12):

```ts
costShares?: { zoneCode: string; ruleCode?: string }[];
```

- Запись **без `ruleCode`** — базовая зона покупки; запись **с `ruleCode`** — зона, выданная правилом-источником (в T0 это `fea`).
- Поле хранит **намерение, не суммы** (Q18). Суммы каждой доли пересчитываются в `buildBudgets()` из спеки и активного гранта. Поэтому изменение X в любом шаге не делает взносы устаревшими.
- `CharacterHttpViewService.abilitiesOf()` (343-369) — whitelist: добавить разбор массива с полями `zoneCode` / `ruleCode`. `toVersion()`, `CharacterDraftPersistService` и `CharacterMigrationService` переносят поле спредом.

**Активность взноса.** Взнос с `ruleCode` активен, только если одновременно:
1. `extra[share.zoneCode]` существует (у выбранной расы есть активный `granted_budget`);
2. `extra[share.zoneCode].sources.includes(share.ruleCode)`;
3. `extra[share.zoneCode].access.includes(ability.ruleCode)`;
4. для параметрической покупки с расовым капом найден активный `purchase_extension` с теми же `ability_code`/`parameter_code`/`zone_code` и `source rule.code === share.ruleCode`. `parameter_code` берётся из спеки целевой способности (`purchasableZoneOf` → `kind:'parameter'` → `parameter_code`), а не из `costShares` — в поле хранится только намерение. Без гранта параметрическая доля не активна (обход капа запрещён).

Для не-параметрической карточки или параметрической без капа (например `cold-resistance`) достаточно пп. 1–3: это покупка целой карточки из extra.

**Расчёт в `buildBudgets()` (общий для всех зон, без кодов правил):**

1. Полная цена покупки считается существующим кодом (`totalCostAtLevel` → `parameterCostValue`, gifted/free-скидки — как сейчас). `paid` — итог после скидок.
2. Для каждой активной записи `costShares` с `ruleCode`:
   - если гранта нет (целая карточка) — сумма = остаток `paid`;
   - если найден `purchase_extension` и `chosen > cap` — сумма = `grant.per_unit × (chosen − cap)`, где `cap` — расовый потолок из `racialParameterCaps()`; `extra_levels`, если задан, ограничивает число ступеней;
   - если грант найден, но `chosen <= cap` — сумма = весь `paid` (покупка целиком за дополнительную зону).
3. Суммы продлений/целых карточек ограничиваются `paid`; базовая доля = `paid − сумма активных взносов`.
4. Базовая доля списывается в зону `ability.zone` (обычно `os`), даже если в `costShares` нет отдельной записи без `ruleCode`: запись без `ruleCode` — необязательное пояснение, а не обязательный элемент.
5. Если у покупки есть параметр выше капа, но активного взноса с `ruleCode` нет — вся цена списывается в базовую зону (обход оплаты Фэа невозможен).
6. Неактивные взносы не создают долю в `extra`; их сумма входит в базовую. Это страховка `buildBudgets()` от несогласованных данных; основной обработчик смены расы/загрузки — снятие покупки в `applyRace()`/`fromVersion()` (Q20 B).
7. Проверка «сумма долей = полная цена» выполняется над **пересчитанными** суммами.
8. Результат раскладывается в `spentByZone` (итоги `os/ol/or` и `extra`) и в новую карту `spentByAbility` (ruleCode → zoneCode → сумма) для модели строк.

- `magic-resistance x=4`: взносы `[{zoneCode:'os'}, {zoneCode:'spirit', ruleCode:'fea'}]`; ступени сверх капа `2×(4−3)=2`, база `6−2=4`. Итог 6. Двойного счёта 8 нет.
- `magic-resistance x=2` с тем же взносом: `chosen <= cap`, поэтому весь `paid = 2` оплачивается Фэа, основная зона — 0. Это сценарий «потратил ОС на характеристики, взял X=2 за Фэа поверх бесплатного X=1».
- Поток пользователя: в Основе X растёт до капа 3 (4 ОС); шаг Фэа добавляет взнос и позволяет X до 10 из карточки правила, но платит только ступени сверх капа (2 Фэа за уровень). Шаг в Фэа при `chosen <= cap` ставит взнос при любом X > 0 — лестницы «сначала купи 3 в Основе» больше нет. BaseTab явно передаёт `costShares: []`, снимая намерение Фэа при покупке за ОС.
- Шаг **не мутирует билд при открытии**: взносы добавляются только при явном действии «взять из Фэа». Уже выставленный в BaseTab `X=4` без взноса остаётся за 6 ОС; шаг не добавляет взнос задним числом.
- Расовый кап остаётся в `parameter.max` только для Основы: `max = min(specMax, cap)`. Для зоны с грантом `editorParameters` дополнительно заполняет `EditorAbilityParameter.unrestrictedMax = specMax` — потолок из карточки правила без расового капа. Таб Фэа подменяет `max` на `unrestrictedMax` и скрывает подпись «до N»; `raceCap` сохраняется как справка. `racialParameterCaps` не трогается.
- `CharacterBuildService`: опция `{ zone?: string; costShares?: CharacterAbility['costShares'] }` добавляется в `setAbilityLevel` и `setAbilityParameter`. Оба метода **сохраняют** существующие `zone` и `costShares`, если опция не передана; `setAbilityParameter` сохраняет их **во всех ветках**, включая `parameter_sum_tables` (факт 19). Одна запись на `ruleCode` сохраняется.
- **Снятие покупок с неактивными взносами (Q20 B).** Общий хелпер на входе `(raceRuleCode, abilities, rules)` возвращает множество активных `(zoneCode, ruleCode, abilityCode)` и пар `(ability_code, parameter_code, zone_code)` из `purchase_extension`. Источник — те же расовые references, что у `racialAbilityRefs`, плюс поддержка species-узла как стартового; `config`/`keywords` не нужны (есть и в `applyRace`, и в `fromVersion`). Далее:
  - `applyRace()` (`CharacterBuildService.ts:923-964`) расширяет `compatible()`: покупка отбрасывается, если у неё есть взнос с `ruleCode`, не найденный в активном множестве.Уже существующая проверка доступности и диапазона параметра остаётся.
  - `fromVersion()` (`:975-1010`) применяет тот же фильтр к `version.abilities` до `applyInnateGear`.
  - Возврат X к капу в самом шаге Фэа снимает взнос обычным `setParameter` без `costShares` — покупка **остаётся** и становится обычной os-покупкой; снятие по Q20 B касается только перехода расы/загрузки версии.
- Доплата «Общие черты»: покупка исключается из `abilityLevels` в `mechanicStateOf()`, **только если её базовая доля равна 0** (вся цена покрыта активными взносами). Смешанная покупка (os + spirit) и покупка с нулевым взносом в доплате участвуют как обычная os-покупка (факт 48). Для этого `mechanicStateOf()` получает `spentByAbility` или пересчитывает активные доли тем же хелпером.
- Замена в группе `selectLimit: 1`: `applyGroupSelectLimit` удаляет старую запись целиком, её взносы исчезают; отдельное снятие не нужно (факт 44). Шаг не должен вручную чистить взносы старой карточки — это могло бы задеть запись, которая остаётся при `selectLimit > 1`.

### 3.4. Меню

- Resistance-карточки с грантом `resistance` и положительной базовой ценой — сегодня ровно `magic-resistance` и `cold-resistance` (факт 30).
- Все карточки групп `hearing` / `vision` с положительной ценой (6 штук) и существующая `dark-vision` (в группу не входит).
- `keen-hearing` в меню не входит; `keen-vision` и `low-light-vision` не создаются.
- Покупка целой карточки из Фэа — полная цена **одной активной записью** `costShares` с `ruleCode` правила-источника; разница при апгрейде не считается.
- Параметрическая карточка с расовым капом (`magic-resistance`) в шаге работает **только в режиме «добрать выше капа»**: если `chosen < raceCap`, строка показывает подсказку «сначала возьмите в Основе до X=raceCap» и шаг вверх заблокирован; если `chosen === raceCap`, шаг вверх добавляет взнос; если `chosen > raceCap` без взноса (уровень куплен за ОС), шаг вверх блокируется **явной проверкой шага** — потолок `max` уже расширен грантом и сам по себе шаг не остановит (факт 22) — и взнос задним числом не добавляется. Так шаг не списывает базовые уровни в os молча.
- Параметрическая карточка без капа (`cold-resistance`) покупается целой из extra на любом X в пределах спеки.
- Апгрейд внутри группы слуха/зрения: `applyGroupSelectLimit` удаляет старую карточку; новая записывается с полной ценой из extra. Для `selectLimit > 1` старая карточка остаётся со своими взносами.
- Доступность карточек +3/+4 при бюджете 2 (Q23 A): карточка **показывается**, но шаг вверх заблокирован, если `spent + цена шага > total`; подсказка называет нехватку. `exceeded` остаётся страховкой (например, для несогласованных данных после загрузки), но обычный путь не создаёт невалидного состояния.

## 4. Ночное зрение — переиспользование

- Новый код не создаётся. В `granted_budget.access` добавляется существующая карточка **`dark-vision`** («Ночное зрение», 2 ОС, `mockRuleImport.ts:616-629`).
- Её грант — `senseModify(SENSE_VISION, 0, undefined, 'minimal')`: `treat_as_good_down_to: 'minimal'` на чувстве `sense-vision` с источником `perfection`. Поле `CharacterSenseValue.treatAsGoodDownTo` и подпись в `SensePopup.vue` уже работают.
- Никаких новых grant-типов, rule-источников (`lighting`), полей `CharacterSenseValue`, правок `toVersion` и `CharacterHttpViewService` для чувств **не требуется**.
- Эффект декоративен: движок/сцена Game освещение не читают (уже указано в `contentNote` карточки).
- `night-vision` и сам `dark-vision` не изменяются; меняется только меню Фэа.

## 5. Generic-шаг покупки

- Шаг перечисляет `model.budgets.extra ?? {}` и для каждого ключа берёт `label`, `sources`, `access` из `EditorExtraBudget`. Карточки — `model.abilities`, у которых `ruleCode` входит в `access`; меню уже отфильтровано по положительной базовой цене при сборке `access`.
- В коде шага нет строк `fea` / `spirit`: только `Object.entries(extra)`, `granted_budget`, `access`, `sources` и `purchase_extension`. Подпись зоны — `budget.label`; код источника для взноса — из `sources`/гранта.
- Добавление шага — правка `EditorStageNav.vue` (список `stages`, ключ `extra`, заголовок из `label`, подпись `spent / total`, `warned` при `exceeded`) и `CharacterSheetEditor.vue` (ветка `v-else-if` + новый `ExtraBudgetTab.vue`). `EditorStageRail.vue` не меняется.
- `CharacterAbility.zone` у всех покупок шага остаётся **базовой** зоной карточки (обычно `os`); код дополнительного бюджета пишется только в `costShares`. Если передать `zone` ключа `extra`, `CharacterEditorService.ts:920-926` не найдёт `spec.zones[zoneCode]` и покупка не попадёт ни в один бюджет.
- **Синтетическая зона (Q14):** в `buildAbilities()` для ability из `extra.access` добавляется в `EditorAbility.zones` запись с `zoneCode` = ключу, `kind` из базовой зоны, `maxLevel: 1` и `levelCosts: [полная цена базовой зоны]`. Цена уровня остаётся полной, а фактическое списание берётся из новой карты `EditorAbility.spentByZone` (из `spentByAbility`), поэтому:
  - у ещё не купленной array-карточки видна полная цена (не 0);
  - у купленной из extra карточки чип `spentOf` показывает фактическую долю;
  - базовая зона `os` остаётся с полной ценой, её чип в BaseTab не превращается в «0 ОС».
- `EditorAbility.spentByZone?: Record<string, number>` — модель строки; `EditorAbilityRow.spentOf` читает `ability.spentByZone?.[zoneCode] ?? spentInZone(...)`. `spentInZone` остаётся fallback для фикстур и старых вызовов. `EditorAbilityZone` не меняется.
- `EditorAbilityParameter` получает `raceCap?: DimensionalNumberValue` (кап без `extra_levels`); `editorParameters` заполняет его из `racialParameterCaps`. Шаг сравнивает `chosen > raceCap`, а не угадывает кап из `max`.
- В `EditorAbilityRow.vue`:
  - литерал «ОС» в тултипах параметров (`:572-582`) заменяется на `zoneLabelOf()`;
  - цена шага параметра берётся из `param.perUnit`, но при наличии `purchase_extension` шаг передаёт необязательный `unitCost` из гранта; `stepPrice`/`stepUpCost`/`stepUpTitle` используют его вместо `param.perUnit` (факт 36);
  - шаг передаёт необязательный `stepUpDisabledReason`, и `canStepUp` возвращает `false` с подсказкой: режим «сначала в Основе» для параметрической карточки с капом и нехватка бюджета из Q23 A. BaseTab проп не передаёт — там блокировки нет.
- `BaseTab.vue` не задаёт `spellRowKind`, поэтому чип `spentOf` видим; новый шаг тоже его покажет. Для карточки, купленной из extra, базовая строка в BaseTab показывает `spent 0` из `spentByZone`, но полную цену уровня — это ожидаемо.
- Вкладка следует паттерну `BaseTab.vue:161-164`: `characterBuildService.setAbilityLevel/…` + `draftStore.patchBuild`, без эмитов. `setLevel`/`setParameter` передают `zone` базовой зоны и `costShares` с `ruleCode` источника только когда доля положительна; при возврате к капу/снятию — без взноса.
- Шаг показывает `total/spent/exceeded`; при нехватке дополнительного бюджета кнопка шага неактивна с подсказкой (Q23 A); `exceeded` остаётся в модели и проверяется валидатором листа.

## 6. Затрагиваемые файлы

```text
Rule/Dto/Ability/AbilitySpecBase.ts                 (granted_budget)
Rule/Dto/Ability/Grant.ts                            (purchase_extension)
Rule/Constant/Ability/ABILITY_SHARED_SPEC_KEYS.ts    (granted_budget в общих ключах)
Rule/Constant/Ability/GRANT_TYPES.ts                 (пункт меню редактора)
Rule/Mock/mockRaceImport.ts                          (feador/teron, замена пакета verto, удаление arilet/liten/truul, catalogSection)
Rule/Mock/mockRules.ts                               (spirit id 52, fea id 53: automatic:true + zones:{}, снятие keen-hearing, aedo)
Rule/Mock/mockRuleImport.ts                          (access включает dark-vision; новая карточка не создаётся)
RuleSpace/Mock/mockAbilitySectionTree.ts             (species-aedo / species-feador / species-teron)
Keyword/Mock/mockKeywords.ts                         (id 6 aedo, 39 feador, 40 teron, удаление 39/40/41 старых)
Character/Mock/mockCharacters.ts                     (raceRuleCode, modifiers, raceLabel)
Character/Dto/CharacterAbility.ts                    (costShares: намерение + ruleCode)
Character/Dto/Editor/EditorAbility.ts                (spentByZone)
Character/Dto/Editor/EditorAbilityParameter.ts       (raceCap)
Character/Dto/Editor/EditorBudgets.ts                (extra?: Record<string, EditorExtraBudget>)
Character/Dto/Editor/EditorExtraBudget.ts            (новый: label, sources, access)
Character/Service/CharacterEditorService.ts          (buildBudgets: extra/spentByAbility, mechanicStateOf, editorParameters, карта грантов, синтетическая зона)
Character/Service/CharacterBuildService.ts           (costShares/zone в setAbilityLevel/setAbilityParameter, сохранение полей во всех ветках; снятие покупок с неактивными взносами в applyRace/fromVersion)
Character/Service/CharacterSheetValidationService.ts (exceeded у extra, label)
Character/Service/CharacterHttpViewService.ts        (разбор costShares в whitelist)
Character/Component/Editor/BaseTab.vue               (остаётся os-каталогом)
Character/Component/Editor/EditorStageNav.vue        (generic-перечисление extra)
Character/Component/Editor/CharacterSheetEditor.vue  (ветка нового шага)
Character/Component/Editor/ExtraBudgetTab.vue        (новый generic-шаг)
Character/Component/Editor/EditorAbilityRow.vue      (spentByZone, zoneLabelOf(), unitCost, stepUpDisabledReason)
Rule/Service/Spec/AbilitySpecService.ts              (createEmptyGrant: purchase_extension)
Rule/Service/RuleValidationService.ts                (walkGrant: purchase_extension; walkSpec: granted_budget)
Rule/Service/RuleViewLabelService.ts                 (подпись purchase_extension и granted_budget)
Rule/Component/Editors/GrantEditor.vue               (поля purchase_extension + prop зон)
Rule/Component/Editors/AbilityEditor.vue             (секция granted_budget; передача зон в GrantEditor)
```

`CharacterVersion.ts`, `CharacterPointsState.ts`, `CharacterSenseValue.ts`, `MiscItemOverview.ts`, `CharacterOverviewService.ts`, `SensePopup.vue`, `FormulaValidationService.ts`, `EditorAbilityZone.ts` и прочие файлы чувств **не меняются**. `toVersion()` меняется только в части вызова `buildBudgets` — сериализация способностей идёт спредом. `CharacterMigrationService.ts` **не меняется**: алиасы старых кодов рас отклонены (Q21 B), поэтому старые черновики получают `raceRemoved`. Показ зоны в общем обзоре персонажа — вне объёма T0.

## 7. Тесты

Правятся/дописываются:

```text
Rule/__tests__/Mock/mockRaceImport.test.ts              (дерево, замена пакета feador, отсутствие старого verto-пакета)
Rule/__tests__/Mock/mockRuleImport.test.ts              (dark-vision: цена 2 и treat_as_good_down_to 'minimal')
Rule/__tests__/Service/ruleValidation.test.ts           (ссылки purchase_extension и granted_budget; локальные фикстуры wood-elves)
Rule/__tests__/Service/ruleCatalogMigration.test.ts     (локальная фикстура wood-elves)
Character/__tests__/Mock/mockCharacterApi.test.ts       (raceLabel 'Терон', raceRuleCode 'teron' у обоих мок-персонажей)
Character/__tests__/Service/characterEditorCatalog.test.ts (27 ссылок на arilet/liten/truul/verto/wood-elves; дерево, automatic, пакет feador, кап 3→4, отсутствие auto 2/капа 5, cost_os 2 и Стойкость 4 у teron)
Character/__tests__/Service/characterBuild.test.ts      (costShares, setAbilityLevel/setAbilityParameter сохраняют zone/costShares во всех ветках, сумма = полная цена; applyRace/fromVersion снимают покупки с неактивными взносами)
Character/__tests__/Service/characterEditor.test.ts     (бюджеты extra, spentByAbility/spentByZone, raceCap, mechanicStateOf по базовой доле 0, двойной счёт 6≠8, синтетическая зона, X=4 без взноса остаётся за 6 ОС, неактивный взнос при смене расы)
Character/__tests__/Service/characterSheetValidation.test.ts (exceeded у extra, label)
Character/__tests__/Service/characterHttpViewService.test.ts (costShares, raceLabel)
```

`requirementEvaluator.test.ts` и `characterEditor.test.ts` используют `keen-hearing` как фикстуру — `keen-hearing` не удаляется, но если тест полагается на авто-дарование от `elves`, ожидание меняется. `night-vision` не трогается — тесты миграции и NPC остаются как есть. Алиасов нет (Q21 B): тесты `characterMigration` на старые коды не добавляются, ожидание — `raceRemoved`. Отдельно проверяется, что `fromVersion` не сохраняет покупки с взносом удалённой расы.

## 8. Критерии готовности

1. В `draft-front_1.2ds/src` не осталось кодов `arilet` / `liten` / `truul` / `verto` / `wood-elves` в каталоге, моках и фикстурах рас; дерево `elves → aedo → feador → teron`, все промежуточные узлы `species`.
2. У `teron` явная секция `species-teron`; ключевики id 6/39/40; `feador` несёт пакет `magic-resistance x1` + доступ до 3 и `magic-core-capacity` до 4 (без наложения аэроновского пакета auto x2 / кап 5); Терон наследует всё.
3. Фэа даёт ровно 2 ОС **только эльфам**; `fea` имеет `zones: {}` и не вписывается в версии других рас; `granted_budget` переживает редактор и валидацию.
4. `magic-resistance x=4` — одна запись со взносами `[{zoneCode:'os'}, {zoneCode:'spirit',ruleCode:'fea'}]`; пересчитанные суммы 4 + 2 = 6; двойного счёта 8 нет; X=3 в `.os` стоит 4.
5. Изменение X и в BaseTab, и в шаге Фэа сохраняет/пересчитывает взносы; обход оплаты Фэа через X>cap даёт полную цену ОС; уже оплаченный X=4 без взноса не конвертируется задним числом.
6. Кап 3→4 поднимается только при активном гранте на `fea`; без него потолок 3; `raceCap` и `max` различаются.
7. Меню — только коды `granted_budget.access` с положительной ценой; отрицательные карточки и `keen-hearing` не входят; resistance-карточек сегодня две; при нехватке бюджета карточка видна, но шаг заблокирован с подсказкой (Q23 A).
8. В меню есть существующая `dark-vision`; её `treatAsGoodDownTo: 'minimal'` уже показывается во всплывающей подсказке чувства. Новых grant-типов (кроме `purchase_extension`) и rule-источников нет.
9. Покупки слуха/зрения оплачиваются полной ценой из `spirit`; снятие возвращает очки; замена в группе не оставляет старых взносов.
10. В коде generic-шага нет `fea` / `spirit`; шаг добавлен через `EditorStageNav.vue` и `CharacterSheetEditor.vue`; цена показывается полной, списание — через `spentByZone`/синтетическую зону.
11. `purchase_extension` CREATE/подпись/валидация/редактор работают; `granted_budget` редактируется и валидируется; `costShares` переживают сохранение и загрузку.
12. При смене расы и загрузке версии покупка с неактивным spirit-взносом снимается (Q20 B); страховка `buildBudgets()` не даёт бесплатной покупки и для несогласованных данных. Оба мок-персонажа — `teron`, алиасов нет (Q21 B).
13. vitest затронутых файлов, `vue-tsc`, lint зелёные.

## 9. Вне объёма

Эффекты способностей Терона, Process/State, модификаторы характеристик, врождённые предметы — T1–T4. «Стойкость к яду» — T1. Показ бюджета Фэа в общем обзоре персонажа — отдельный шаг. PHP и Game не трогаются. Алиасы миграции старых кодов рас отклонены (Q21 B), удаление мок-слоя — отдельная задача.

## 10. Решения шестой сверки (Q19–Q23), коррекции после публикации (Q24–Q26) и проверки Фэа (Q27–Q29)

Все вопросы закрыты ответами пользователя; альтернативы ниже оставлены для истории.

**Q19. Модель `spent` для синтетической зоны → вариант A.** `EditorAbility.spentByZone` — явная карта фактических списаний; цена уровня остаётся полной, базовая зона в BaseTab не показывает «0 ОС». Отклонено: уменьшение `levelCosts` (цена и списание смешиваются) и поле `spent` внутри `EditorAbilityZone` (лишняя правка общеупотребительного DTO).

**Q20. Судьба spirit-взносов при смене расы → вариант B.** `applyRace()` и `fromVersion()` снимают покупки с неактивными взносами. В `buildBudgets()` остаётся защитный пересчёт: такой взнос не даёт долю в `extra`, его сумма уходит в базовую зону, поэтому бесплатной покупки не бывает и при несогласованных данных. Отклонено: оставить покупку с неактивным взносом (Q20 A) и оставить взнос без бюджета (C).

**Q21. Бывшие `arilet`/`liten` мок-персонажи → вариант B.** Оба переводятся на `teron`; алиасов в `CharacterMigrationService` нет, старые черновики получают `raceRemoved`. Species-узлы `aedo`/`feador` не могут быть `raceRuleCode`. Удаление мок-персонажей (28 файлов, включая Game-моки) и тем более удаление мок-режима вынесены за рамки T0.

**Q22. `teron`: `cost_os` и профиль → `2 ОС`, Стойкость 4.** `cost_os: 2`, `overrides: { endurance: { base: 4 } }`. `endurance` — код «Стойкости» (`mockRules.ts:1107-1112`), остальные характеристики — база человека 3.

**Q23. Карточки +3/+4 при бюджете 2 → вариант A.** Карточка показывается, но шаг заблокирован, если `spent + цена шага > total`, с подсказкой о нехватке. `exceeded` остаётся страховкой и проверяется валидатором листа. Отклонено: разрешить перерасход (невалидное состояние, которое надо чинить перед сохранением) и скрывать карточки.

**Q24. Раскладка пакета по узлам → resistance у `feador`, ядро у `teron`.** `magic-resistance` auto x1 и доступ до 3 остаются на подвиде `feador`; `magic-core-capacity` до 4 переходит на расу `teron`. Иначе карточка расы показывает по две копии каждой способности — от подвида и от самой расы.

**Q25. Описание `teron` → лорное.** Техническая строка «2 ОС, Стойкость 4; …» убрана. Утверждён временный текст: «Эльфийский род Терон ведёт свою историю от великого древа Терондил, унаследовав от него стойкость и магические способности» (пользователь заменит на окончательный позже).

**Q26. Старые расы в ревизии 77 → удалить из состава в 78.** Tombstone (`active = 0`) всё равно попадает в срез `spaceRevision` и редактор показывает «Лесные эльфы», «Литен», «Труул», «ВЕРТО», «Арилет». В ревизии 78 коды `wood-elves`/`verto`/`arilet`/`liten`/`truul` вообще не включаются в состав (полный `commit` без этих строк), а не помечаются неактивными.

**Q27. Кап расы и потолок Фэа → кап 3 только в Основе.** «Доступно до 3» у Фэадора — ограничение покупок за обычные ОС. Фэа — просто альтернативная зона оплаты со своим списком из `granted_budget.access`; расовые ограничения на неё не действуют. Предел — `max` из карточки правила (`magic-resistance` = 10; на практике недостижим из-за бюджета). Отклонено: потолок 3→4 через `extra_levels: 1` и лестница «сначала X=3 в Основе».

**Q28. Смешивание зон → разрешено.** X=3 за 4 ОС + X=4 ещё за 2 Фэа — допустимо. Сплит сохраняется: основная зона оплачивает ступени до капа, дополнительная — сверху. При `chosen <= cap` и активном взносе вся покупка оплачивается дополнительной зоной (X=2 за 2 Фэа без ОС).

**Q29. Примитив `purchase_extension` → оставить общим.** Это маркер «зона может платить вне расового потолка», а не частная логика Фэа. Разница с Алиерецем в источнике списка: у Фэа — `granted_budget.access`, у обычной расы — обычная доступность каталога с обычными ограничениями. Поле `extra_levels` стало необязательным; без него потолка нет.

## Журнал

| Дата | Изменение |
| --- | --- |
| 2026-11-21 | План открыт. |
| 2026-11-21 | Сверка с кодом: коды чувств, история `night-vision`, отсутствие spec у points-правил, жёсткие бюджеты, фильтр `os`, доплата common; открыты Q1–Q4. |
| 2026-11-21 | Q1–Q4 закрыты: `granted_budget`, `purchase_extension`, generic-шаг, полная цена, один кошелёк. |
| 2026-11-21 | Повторная сверка: две записи `ruleCode` заменены на `costShares`, бюджет вычисляется, грант на `fea`, исправлены `raceLabel`, `sense-vision`, список шагов, whitelist HttpView. Q5–Q8 закрыты. |
| 2026-11-21 | Третья сверка: цена базы на капе 3 (иначе 8 вместо 6), проверка взносов перенесена в `buildBudgets`, `fea` получил `zones: {}`, `extra` ограничен расовыми способностями, добавлены `GRANT_TYPES` и читатели гранта. Q9: отрицательные карточки вне меню. Q10/Q11: `modifier_reduction` и `lighting` отменены — переиспользуется `dark-vision`. |
| 2026-11-22 | Четвёртая сверка: `costShares` переведён в camelCase и стал хранить только намерение — суммы пересчитываются в `buildBudgets` (Q12/Q18); найдены и исправлены потери полей в `setAbilityParameter`, отсутствие цены в `EditorAbilityRow` (синтетическая зона, Q14), зависимость секции от типа правила (явный `catalogSection` для `teron`), новый ключевик `aedo` id 6 (Q16), неполный список тестов и ссылок на удаляемые расы, ровно две resistance-карточки, не-участие `dark-vision` в группе зрения, отсутствие проверки `entry.level` у авто-грантов, цепочка `species` для наследования. Q13/Q15/Q17 закрыты формулировками. |
| 2026-11-22 | Пятая сверка переписанного плана: добавлен fallback для взноса без гранта (целая карточка из Фэа по полной цене), базовая зона `os` считается из пересчитанных долей против мнимого 8, явно зафиксировано `zone = os` для покупок шага и отсутствие мутации при открытии, исправлены ссылка `mockRules.ts:1084,1095` и список файлов (новый `ExtraBudgetTab.vue`). |
| 2026-11-22 | Шестая сверка: `spentByZone` нельзя брать как готовые доли — нужен второй проход и `spentByAbility`; `cap` размерный и может быть `undefined`, добавлен `raceCap`; синтетическая зона должна показывать полную цену, а списание — из `spentByZone`; цена шага параметра берётся из гранта (`unitCost`), а не только из `param.perUnit`; выяснено, что пакет auto x2/кап 5 лежит на `aeron`, а не на `verto`, поэтому `feador` получает пакет с нуля; `granted_budget` обязан попасть в `ABILITY_SHARED_SPEC_KEYS` и редактор; `walkSpec` не обходит `granted_budget`; `withAutomaticAbilities` глобально добавляет `keen-hearing`; удаление рас сдвигает `nextId`; `applyGroupSelectLimit` сам удаляет старую запись; `setAbilityParameter` теряет поля во всех ветках; `mechanicStateOf` должен исключать только полностью extra-оплаченные покупки; неактивные взносы при смене расы нельзя оставлять бесплатными. Открыты Q19–Q23. |
| 2026-11-22 | Ответы на Q19–Q23: `spentByZone` в DTO; покупки с неактивными взносами снимаются в `applyRace`/`fromVersion`; оба мок-персонажа → `teron` без алиасов (удаление мок-слоя вне T0); `teron` — 2 ОС и Стойкость 4; карточки +3/+4 видны, но шаг блокируется при нехватке бюджета. Уточнены permanent-грант в `forEachActiveGrant`, явная блокировка шага при `chosen > raceCap` и источник данных навигации. |
| 2026-11-22 | Реализация T0: моки, DTO, сервисы, generic-шаг и тесты. `vue-tsc`/lint зелёные; последовательный `npx vitest run` — 3051/3051. Найдено и исправлено обнуление отрицательной цены в `buildBudgets`; уточнено, что пакет auto x2 лежит на `aeron`. Полный гейт `bash tools/test-full.sh` не запускался. |
| 2026-11-22 | Уточнение scop'а: пользователь работает в real, мок-контур для проверки не используется. T0 переоткрыт до реальной публикации. |
| 2026-11-22 | Проверка живой БД (space 13, rev 76): старые эльфийские расы активны, но персонажей и NPC на них нет; игра 1 на rev 76 без сессии. Принято удалять `wood-elves`/`verto`/`arilet`/`liten`/`truul` в новой ревизии. |
| 2026-11-22 | PHP-контракт: `granted_budget` в манифесте (генератор обновил TS и PHP), грант `purchase_extension` + DTO, `costShares` в whitelist сохранения с проверкой формы. `composer stan`, `cs-check`, `test:unit` (1319) зелёные. |
| 2026-11-22 | Подготовлен `tools/rule-migrate-77.php`: переименование секций, новые `aedo`/`feador`/`teron`/`spirit`/`fea`, tombstone старых рас, каталог. Dry-run (`--from=76`) без ошибок. |
| 2026-11-22 | По подтверждению пользователя опубликована **ревизия 77** (`--space=13 --from=76 --commit`). Проверено: активных карточек 776 (было 776), добавлены `aedo`/`feador`/`teron`/`spirit`/`fea`, сняты `wood-elves`/`verto`/`arilet`/`liten`/`truul`, `cost_os=2`, Стойкость 4, `elves → humanoid-body + fea`, у `fea` бюджет `spirit/2` и грант `purchase_extension` 2/ур., каталог `section_version=4`. Игру и персонажей не трогали — это делает пользователь. |
| 2026-11-22 | Редакторская проверка real выявила ошибки: tombstone-расы видны в дереве, имена «Лесной эльф»/«Древесный эльф» вместо Аэдо/Фэадор, ключевик `wood-elf` на узлах, дубли resistance и ядра, техническое описание Терона. Q24–Q26 закрыты. |
| 2026-11-22 | Подготовлен `tools/rule-migrate-78.php`: полный состав из 773 keep + 3 put (`aedo`/`feador`/`teron`) без пяти старых кодов, секции `species-aedo`/`species-feador` переименованы, каталог пересобран. Dry-run (`--space=13 --from=77`) без ошибок. |
| 2026-11-22 | По подтверждению пользователя опубликована **ревизия 78** (`--space=13 --from=77 --commit`). Проверено: карточек 776 (773 keep + 3 put), старых кодов в составе нет вообще (не tombstone), `aedo`=«Аэдо», `feador`=«Фэадор», у всех трёх узлов ключевик `aedo` вместо `wood-elf`, у `feador` только resistance (auto x1 + до 3), у `teron` только `magic-core-capacity` до 4, описание лорное, каталог `section_version=5` с names Аэдо/Фэадор/Терон. Игра 1 осталась на 77 — пользователь переводит её на 78. |
| 2026-11-22 | Моки и тесты синхронизированы: имена Аэдо/Фэадор, resistance у Фэадора, ядро у Терона, лорное описание; `vue-tsc` и 110 тестов затронутых файлов зелёные. |
| 2026-11-22 | Проверка NPC «Эльфотест»: найдены два неверных ограничения — потолок X=4 и требование сначала купить X=3 в Основе. Q27–Q29 закрыты; грант `purchase_extension` становится без потолка, `max` в Основе = 3, в Фэа = 10 из карточки, смешивание зон сохранено. |
| 2026-11-22 | Реализация Q27–Q29: `extra_levels` необязателен в PHP/TS, `extraShareAmount` платит всю цену при `chosen <= cap`, `EditorAbilityParameter.unrestrictedMax`, таб Фэа без лестницы, BaseTab снимает `costShares`; `applyRace` уважает unrestrictedMax при активном взносе. `lint`/`vue-tsc`, 228 точечных и 1102 теста Character+Rule зелёные; `stan`/`cs-check`/`test:unit` (1325)/`manifest-check` зелёные. |
| 2026-11-22 | По подтверждению пользователя опубликована **ревизия 79** (`--space=13 --from=78 --commit`): 775 keep + 1 put (`fea`), карточек 776. У гранта нет `extra_levels`, описание обновлено, `granted_budget` и каталог (`section_version=5`) без изменений. Игра 1 была на 78 — пользователь переводит её на 79. |
| 2026-11-22 | Пользователь подтвердил проверку в real и перевод игры 1 на ревизию 79; T0 закрыт, статус переведён в ~СДЕЛАНО~. |
