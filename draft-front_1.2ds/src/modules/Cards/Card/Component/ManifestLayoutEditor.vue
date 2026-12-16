<script setup lang="ts">
import { computed } from 'vue';
import { CARD_LAYOUT_SLOTS } from '@/modules/Cards/Card/Constant/Manifest/CARD_LAYOUT_SLOTS';
import { CARD_LAYOUT_SLOT_TITLES } from '@/modules/Cards/Card/Constant/Manifest/CARD_LAYOUT_SLOT_TITLES';
import type { CardLayoutSlot } from '@/modules/Cards/Card/Enum/CardLayoutSlot';
import type { ManifestType } from '@/modules/Cards/Card/Dto/ManifestType';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import { manifestMutationService } from '@/modules/Cards/Card/Service/Instance/manifestMutationService';

const props = defineProps<{
  manifest: RuleSetManifest;
  savedManifest: RuleSetManifest;
  type: ManifestType;
}>();

const emit = defineEmits<{
  'update:manifest': [manifest: RuleSetManifest];
}>();

const slotItems = CARD_LAYOUT_SLOTS.map((slot) => ({ title: CARD_LAYOUT_SLOT_TITLES[slot], value: slot }));
const fieldSlot = computed(() => {
  const map: Record<string, CardLayoutSlot> = {};
  for (const slot of props.type.layout) {
    for (const code of slot.fields) map[code] = slot.slot;
  }

  return map;
});

function assignField(fieldCode: string, slot: CardLayoutSlot): void {
  emit('update:manifest', manifestMutationService.assignFieldToSlot(props.manifest, props.type.code, fieldCode, slot));
}

function move(fieldCode: string, delta: number): void {
  const slotKind = fieldSlot.value[fieldCode];
  if (!slotKind) return;
  const layoutSlot = props.type.layout.find((entry) => entry.slot === slotKind);
  if (!layoutSlot) return;
  const from = layoutSlot.fields.indexOf(fieldCode);
  if (from < 0) return;
  emit(
    'update:manifest',
    manifestMutationService.moveFieldInSlot(props.manifest, props.type.code, slotKind, from, from + delta),
  );
}
</script>

<template>
  <div class="manifest-layout-editor">
    <div class="text-caption text-medium-emphasis mb-1">Раскладка по слотам</div>
    <div v-for="field in props.type.fields" :key="field.code" class="d-flex flex-wrap ga-2 align-center mb-2">
      <v-chip size="small" variant="tonal">{{ field.code }}</v-chip>
      <v-select
        :model-value="fieldSlot[field.code] ?? null"
        :items="slotItems"
        label="Слот"
        density="compact"
        hide-details
        class="manifest-layout-editor__slot"
        @update:model-value="assignField(field.code, $event as CardLayoutSlot)"
      />
      <v-btn
        icon="mdi-arrow-up"
        size="small"
        variant="text"
        :disabled="!fieldSlot[field.code]"
        title="Выше"
        @click="move(field.code, -1)"
      />
      <v-btn
        icon="mdi-arrow-down"
        size="small"
        variant="text"
        :disabled="!fieldSlot[field.code]"
        title="Ниже"
        @click="move(field.code, 1)"
      />
    </div>
    <div v-for="slot in props.type.layout" :key="slot.slot" class="text-caption text-medium-emphasis">
      {{ CARD_LAYOUT_SLOT_TITLES[slot.slot] }}: {{ slot.fields.join(', ') || '—' }}
    </div>
  </div>
</template>

<style scoped>
.manifest-layout-editor__slot {
  min-width: 180px;
  max-width: 240px;
}
</style>
