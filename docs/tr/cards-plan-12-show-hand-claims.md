# План шага 12 — показ руки и заявки на показанную карту

**Статус:** ~В РАБОТЕ~ — реализовано, ожидает ручной проверки, 2026-12-18.

**Реализация:** ~PHP~, ~VUE~, ~МОК~.

**Опираться на:** ~PHP~ — фактический контракт `Cards/CardTable`: `CardTableSnapshot`, `CardTableViewAssembler`, `CardTableCommands`, `CardTableMutationRunner`, `CardTableSeatResolver`, `CardTableZoneResolver`, зоны/экземпляры/позиции. ~МОК~ — `Mock/mockCardTableApi`, `mockCardTableBase`, `cardTableStore` и фикстуры `dki` как паритетный UI-сценарий (не контракт бэкенда). ~НЕ ОСНОВА~ — текущая Vue-реализация доски в части показа карт: такого механизма в ней не было.

Цель шага: дать игроку инструмент «Показать руку» (выбранные карты, конкретному стулу или всем, лицом вверх или рубашкой вниз) и механизм заявок оппонентов на показанные карты: «забрать в руку» или «разыграть». Показ и заявки должны работать в обычном столе и в хот-сите, где активный стул определяет, кто сейчас видит показ и кто может заявить.

## 1. Согласованные решения

- **Показ не переносит карту.** Показанная карта остаётся в руке владельца; создаётся отдельная запись показа `card_table_offer` с экземпляром, владельцем, целью (`targetSeatId`: null — всем) и флагом `faceUp`. Повторный показ той же карты заменяет прежний показ.
- **Заявка ждёт подтверждения владельца.** На карту может быть одна ожидающая заявка `take|play`. Владелец подтверждает или отклоняет её. После отклонения заявка снимается, карта снова доступна для заявки. Разрешение заявки выполняет владелец показа. Владелец может завершить показ в любой момент, в том числе с ожидающей заявкой: показ удаляется, заявка снимается.
- **Подтверждённая заявка переносит карту:** `take` — в руку заявителя рубашкой вниз; `play` — в его поле боя. Если карта была показана лицом вверх, розыгрыш идёт лицом вверх; если рубашкой вниз — лицом вниз (слепой розыгрыш). Контроллер карты становится стулом заявителя.
- **Приватность серверная.** Показ видит только владелец и адресаты (конкретный стул или все занятые стулья). При показе рубашкой вниз адресат не получает ни `cardId`, ни определение, ни имя: только запись показа и рубашку. Чужие показы в detail не попадают. Заявку видят только владелец и заявитель; остальные адресаты видят факт «заявка уже оставлена».
- **Хот-сит.** Всё строится от активного стула (`mySeatId`): показ, адресованный стулу N, виден только когда активен стул N; заявку оставляет активный стул; подтверждает активный стул владельца. При переключении стула доска перестраивается, как и вся остальная приватность хот-сита.
- **Попап не теряется.** Диалог показа/заявок открывается автоматически при появлении новых данных, но его можно закрыть. Кнопка «Показ» с бейджем в топбаре всегда доступна, пока есть показы или заявки активного стула, и переоткрывает диалог. Закрытие запоминает текущую подпись состояния; новое событие снова открывает диалог.
- **SSE.** Новые типы ключей доставки не вводятся: показ затрагивает стулья (владельца и адресатов), карту и, при подтверждении, зоны. Проектор приватности уже превращает ключи карт чужих рук в ключи стула.
- **UI остаётся generic.** Никаких `dki`/`hero`/`talents`-веток; показ строится по `detail.offers` и правам стула.

## 2. Backend

### 2.1 Таблица `card_table_offer`

`Table/CardTableOfferTable.php`:

- `table_id` → `card_table` (cascade),
- `instance_id` → `card_instance` (cascade), unique `(table_id, instance_id)`,
- `from_seat_id` (int),
- `target_seat_id` (int, nullable; null — всем),
- `face_up` (bool),
- `claim_seat_id` (int, nullable),
- `claim_kind` (`take|play`, nullable),
- `created_at`, `updated_at`.

`Dto/CardTableOfferRecord.php` и `Repository/CardTableOfferRepository.php` читают/пишут строки; схема добавлена в `CardTableSchema`, снимок и `CardTableSnapshotReader`.

### 2.2 Команды

Новый порт `Interface/Service/ICardTableOffers.php`, реализация `Service/CardTableOffers.php`:

- `showHand(actor, tableId, cardIds[], targetSeatId?, faceUp, expectedVersion, seatId?)` — только свои карты из зоны `kind=hand`; цель — занятый стул, не свой, или все; лимит `CardTableLimits::SHOW_HAND_MAX`.
- `claimOffer(actor, tableId, offerId, kind, expectedVersion, seatId?)` — только адресат, не владелец; одна заявка на показ.
- `resolveOfferClaim(actor, tableId, offerId, accept, expectedVersion, seatId?)` — только владелец показа; при подтверждении переносит карту в руку или поле боя заявителя.
- `cancelOffer(actor, tableId, offerId, expectedVersion, seatId?)` — только владелец; удаляет показ.
- `cancelOffers(actor, tableId, expectedVersion, seatId?)` — только владелец; одним запросом удаляет все показы активного стула вместе с заявками.

Все команды идут через `CardTableMutationRunner` (версия, стул, статус `running`, транзакция, outbox), пишут ключи доставки для стула/карты/зон и попадают в журнал через `CardTableJournalFormatter`.

HTTP: `Dto/Action/{ShowCardTableHand,ClaimCardTableOffer,ResolveCardTableOfferClaim,CancelCardTableOffer,CancelCardTableOffers}Input`, пять action-классов, маршруты `cardTable.showHand`, `cardTable.claimOffer`, `cardTable.resolveOfferClaim`, `cardTable.cancelOffer`, `cardTable.cancelOffers` с CSRF, сценарии в `CardTableToolsHttpService`.

### 2.3 Проекция detail

`CardTableSnapshot` получает `offerRecords`. `CardTableViewAssembler::assemble` добавляет верхнеуровневый `offers`:

```json
{
  "id": 1,
  "fromSeatId": 2,
  "targetSeatId": 5,
  "faceUp": true,
  "mine": false,
  "card": { "...CardInstanceView..." },
  "claim": { "seatId": 5, "kind": "take" },
  "claimPending": true
}
```

- `card` есть только у владельца или при `faceUp=true`; иначе `null`, без id и определения.
- `claim` есть только у владельца и заявителя; остальным — `claimPending`.
- Показ, чья карта уже не в руке владельца, в проекцию не попадает.
- Лица показанных карт включаются в загрузку определений, счётчиков и оверрайдов; ссылки строятся по видимым картам.

## 3. Frontend

- `Dto/CardTableOffer.ts`, `offers?: CardTableOffer[]` в `CardTableDetail`.
- `Dto/Request/CardTable*Offer*Request.ts`; методы `ICardTableApi`: `showHand`, `claimOffer`, `resolveOfferClaim`, `cancelOffer`, `cancelOffers` (реальный API и мок).
- `CardTableViewService`: `canShowHand`, `getShowTargets`, `getClaimableOffers`, `getOwnedOffers`, `getPendingClaims`, `canClaimOffer`, `canResolveOfferClaim`, `canCancelOffer`.
- `CardTableCommandService`: сборщики пяти запросов.
- `useCardTableBoard`: состояние диалогов, подпись показа для переоткрытия, действия.
- `CardTableShowHandDialog.vue`: выбор карт руки, цель «Всем»/стул, «В открытую»/«Рубашкой», отправка.
- `CardTableOffersDialog.vue`: «Вам показали» (взять/разыграть), «Ваши показы» (подтвердить/отклонить заявку, завершить показ); карты идут горизонтальной лентой с горизонтальной прокруткой, высота карты занимает свободное место попапа, подпись и действия — под картой; клик по карте открывает полноэкранный просмотр без подложки — карта занимает максимум вьюпорта и закрывается кликом или Escape; «Завершить показ» доступен владельцу и при ожидающей заявке, кнопка в шапке «Завершить все показы» закрывает все показы активного стула.
- `CardTableActionBar.vue`: пункт «Показать руку…» в инструментах и кнопка «Показ» с бейджем для переоткрытия.
- `CardTableBoard.vue`: проводка диалогов и действий.

## 4. Проверки

- PHP: `composer stan`, `composer test:unit`; `CardTableOffersMysqlTest` на двух акторах и на хот-сите (показ конкретному стулу, приватность, заявка, подтверждение/отклонение, перенос в руку, показ рубашкой).
- Vue: `vue-tsc --noEmit`, `vitest` Cards + Core/UI, eslint/prettier; мок-сценарий показа/заявки/подтверждения на трёх стульях хот-сита.
- Ручная проверка: обычный стол и хот-сит, переключение стульев, переоткрытие попапа из топбара, показ рубашкой вниз.

## 5. Вне шага

- Очередь нескольких заявок на одну карту и выбор владельцем из очереди.
- Уведомления в чат/вне стола и автоматическое разрешение показа по таймеру.
- Перенос показанной карты без подтверждения владельца.
