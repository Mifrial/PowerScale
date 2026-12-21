<script setup lang="ts">
import { computed } from 'vue';
import type { CSSProperties } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardTableCardActionId } from '@/modules/Cards/CardTable/Dto/Board/CardTableCardActionId';
import type { CardTableZoneEntry } from '@/modules/Cards/CardTable/Dto/Board/CardTableZoneEntry';
import { cardTableCardTileService } from '@/modules/Cards/CardTable/Service/Instance/cardTableCardTileService';
import CardTableCardTile from '@/modules/Cards/CardTable/Component/Board/CardTableCardTile.vue';

const props = withDefaults(
  defineProps<{
    detail: CardTableDetail;
    zone: CardTableZone;
    entry: CardTableZoneEntry;
    expanded: boolean;
    currentUserId: number | null;
    readonly?: boolean;
  }>(),
  { readonly: false },
);

const emit = defineEmits<{
  preview: [card: CardInstanceView, zone: CardTableZone];
  action: [id: CardTableCardActionId, card: CardInstanceView, zone: CardTableZone];
  toggle: [];
}>();

const memberIds = computed(() => props.entry.members.map((member) => member.id).join(' '));
const badgeLabel = computed(() =>
  props.entry.kind === 'tokens' ? `×${props.entry.members.length + 1}` : `+${props.entry.members.length}`,
);
const badgeTitle = computed(() =>
  props.entry.kind === 'tokens'
    ? `Токенов в стопке: ${props.entry.members.length + 1}`
    : `Карт в группе: ${props.entry.members.length + 1}`,
);
const toggleTitle = computed(() => (props.expanded ? 'Свернуть группу' : 'Развернуть группу'));
const groupTitle = computed(() => {
  const model = cardTableCardTileService.getTileModelForZone(props.detail, props.zone, props.entry.card);
  const prefix = props.entry.kind === 'tokens' ? 'Стопка' : 'Группа';

  return `${prefix}: сверху ${model.name}, всего ${props.entry.members.length + 1}`;
});
const layers = computed(() => Array.from({ length: Math.min(props.entry.members.length, 2) }, (_, index) => index + 1));

function getLayerStyle(layer: number): CSSProperties {
  return { transform: `translate(${layer * 4}px, ${layer * 4}px)` };
}
</script>

<template>
  <div class="card-group" :data-group-members="memberIds || undefined" :title="groupTitle">
    <span
      v-for="layer in layers"
      :key="layer"
      class="card-group__layer"
      :style="getLayerStyle(layer)"
      aria-hidden="true"
    />
    <CardTableCardTile
      :detail="props.detail"
      :zone="props.zone"
      :card="props.entry.card"
      :current-user-id="props.currentUserId"
      size="compact"
      :readonly="props.readonly"
      @preview="(card, zone) => emit('preview', card, zone)"
      @action="(id, card, zone) => emit('action', id, card, zone)"
    />
    <button
      type="button"
      class="card-group__badge"
      :title="badgeTitle"
      :aria-label="badgeTitle"
      @click.stop="emit('toggle')"
    >
      {{ badgeLabel }}
    </button>
    <button
      type="button"
      class="card-group__toggle"
      :title="toggleTitle"
      :aria-label="toggleTitle"
      :aria-expanded="props.expanded"
      @click.stop="emit('toggle')"
    >
      <i :class="props.expanded ? 'mdi mdi-chevron-up' : 'mdi mdi-chevron-down'" aria-hidden="true" />
    </button>
  </div>
</template>

<style scoped>
.card-group {
  position: relative;
  min-width: 0;
}

.card-group__layer {
  position: absolute;
  inset: 0;
  z-index: 0;
  border: 1px solid rgba(231, 236, 232, 0.28);
  border-radius: 8px;
  background: rgba(24, 32, 29, 0.9);
  pointer-events: none;
}

.card-group :deep(.card-tile) {
  position: relative;
  z-index: 1;
}

.card-group__badge,
.card-group__toggle {
  position: absolute;
  z-index: 2;
  display: flex;
  align-items: center;
  justify-content: center;
  min-width: 22px;
  height: 20px;
  padding: 0 5px;
  border: 1px solid rgba(231, 236, 232, 0.35);
  border-radius: 999px;
  background: rgba(16, 22, 20, 0.92);
  color: rgba(231, 236, 232, 0.95);
  font-size: 11px;
  font-weight: 700;
  cursor: pointer;
}

.card-group__badge {
  top: 26px;
  left: 4px;
}

.card-group__toggle {
  top: 4px;
  left: 4px;
  padding: 0;
  font-size: 14px;
}
</style>
