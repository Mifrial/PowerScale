<script setup lang="ts">
import { computed, inject, ref, watch } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardLinkView } from '@/modules/Cards/CardTable/Dto/CardLinkView';
import type { CardLinkKind } from '@/modules/Cards/CardTable/Enum/CardLinkKind';
import { getCardTableApi } from '@/modules/Cards/CardTable/init';
import { useCardTableMutation } from '@/modules/Cards/CardTable/Composables/useCardTableMutation';
import { cardTableCommandService } from '@/modules/Cards/CardTable/Service/Instance/cardTableCommandService';
import { cardTableLinkService } from '@/modules/Cards/CardTable/Service/Instance/cardTableLinkService';
import { cardTableViewService } from '@/modules/Cards/CardTable/Service/Instance/cardTableViewService';
import { CARD_TABLE_SWITCHING_KEY } from '@/modules/Cards/CardTable/Constant/CardTableSwitchingKey';
import CardTableLinkDialog from '@/modules/Cards/CardTable/Component/Board/CardTableLinkDialog.vue';

const props = withDefaults(
  defineProps<{
    detail: CardTableDetail;
    zone: CardTableZone;
    card: CardInstanceView;
    currentUserId: number | null;
    showCreate?: boolean;
  }>(),
  { showCreate: true },
);

const emit = defineEmits<{ updated: [detail: CardTableDetail] }>();
const mutation = useCardTableMutation(
  (detail) => emit('updated', detail),
  undefined,
  () => props.detail.table.version,
  () => props.detail,
);
const dialogOpen = ref(false);
const dialogKind = ref<CardLinkKind>('attach');
const switching = inject(CARD_TABLE_SWITCHING_KEY, null);
const isSwitching = computed(() => switching?.value === true);

watch(isSwitching, (value) => {
  if (value) dialogOpen.value = false;
});
const links = computed(() => cardTableLinkService.getVisibleLinksForCard(props.detail, props.card.id));
const canLink = computed(
  () =>
    props.detail.table.status === 'running' &&
    !props.zone.hidden &&
    !props.card.hidden &&
    cardTableViewService.canActOnCard(props.detail, props.card, props.zone, props.currentUserId),
);
function canUnlinkLink(link: CardLinkView): boolean {
  return cardTableLinkService.canUnlink(props.detail, link, props.currentUserId);
}

function cardTitle(cardId: number): string {
  for (const zone of props.detail.zones) {
    const card = zone.cards.find((entry) => entry.id === cardId);
    if (card) return cardTableLinkService.getCardTitle(card);
  }

  return `Карта #${cardId}`;
}

function linkLabel(link: CardLinkView): string {
  const other = link.parentInstanceId === props.card.id ? link.childInstanceId : link.parentInstanceId;
  const direction = link.parentInstanceId === props.card.id ? '→' : '←';

  return `${cardTableLinkService.getKindLabel(link.kind)} ${direction} ${cardTitle(other)}`;
}

function openDialog(kind: CardLinkKind): void {
  dialogKind.value = kind;
  dialogOpen.value = true;
}

async function unlink(link: CardLinkView): Promise<void> {
  const request = cardTableCommandService.buildUnlinkRequest(props.detail, link.id);
  await mutation.run(props.detail.table.id, () => getCardTableApi().unlinkCard(request));
}
</script>

<template>
  <div class="card-links d-flex flex-column ga-1">
    <div v-for="link in links" :key="link.id" class="d-flex align-center ga-1">
      <v-chip size="x-small" variant="tonal">{{ linkLabel(link) }}</v-chip>
      <v-btn
        v-if="canUnlinkLink(link)"
        size="x-small"
        variant="text"
        :disabled="mutation.busy.value"
        @click="unlink(link)"
      >
        Открепить
      </v-btn>
    </div>
    <div v-if="props.showCreate && canLink" class="d-flex flex-wrap ga-1">
      <v-btn size="x-small" variant="text" @click="openDialog('attach')">Прикрепить к…</v-btn>
      <v-btn size="x-small" variant="text" @click="openDialog('embed')">Вложить под…</v-btn>
    </div>
    <v-alert v-if="mutation.error.value" type="error" density="compact">
      {{ mutation.error.value }}
      <template #append>
        <v-btn v-if="mutation.canRetry.value" size="small" variant="tonal" @click="mutation.retry">Повторить</v-btn>
      </template>
    </v-alert>
    <CardTableLinkDialog
      v-if="props.showCreate"
      v-model="dialogOpen"
      :detail="props.detail"
      :card="props.card"
      :zone="props.zone"
      :current-user-id="props.currentUserId"
      :initial-kind="dialogKind"
      @updated="emit('updated', $event)"
    />
  </div>
</template>
