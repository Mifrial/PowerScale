<script setup lang="ts">
import { computed } from 'vue';
import { CARD_LAYOUT_BLOCKS } from '@/modules/Cards/Card/Constant/Manifest/CARD_LAYOUT_BLOCKS';
import type { CardLayoutBlock } from '@/modules/Cards/Card/Enum/CardLayoutBlock';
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

const fieldBlock = computed(() => {
  const map: Record<string, CardLayoutBlock> = {};
  for (const block of props.type.layout) {
    for (const code of block.fields) map[code] = block.block;
  }

  return map;
});

function assignField(fieldCode: string, block: CardLayoutBlock): void {
  emit(
    'update:manifest',
    manifestMutationService.assignFieldToBlock(props.manifest, props.type.code, fieldCode, block),
  );
}

function move(fieldCode: string, delta: number): void {
  const block = fieldBlock.value[fieldCode];
  if (!block) return;
  const layoutBlock = props.type.layout.find((entry) => entry.block === block);
  if (!layoutBlock) return;
  const from = layoutBlock.fields.indexOf(fieldCode);
  if (from < 0) return;
  emit(
    'update:manifest',
    manifestMutationService.moveFieldInBlock(props.manifest, props.type.code, block, from, from + delta),
  );
}
</script>

<template>
  <div class="manifest-layout-editor">
    <div class="text-caption text-medium-emphasis mb-1">Раскладка по блокам</div>
    <div v-for="field in props.type.fields" :key="field.code" class="d-flex flex-wrap ga-2 align-center mb-2">
      <v-chip size="small" variant="tonal">{{ field.code }}</v-chip>
      <v-select
        :model-value="fieldBlock[field.code] ?? null"
        :items="CARD_LAYOUT_BLOCKS"
        label="Блок"
        density="compact"
        hide-details
        class="manifest-layout-editor__block"
        @update:model-value="assignField(field.code, $event as CardLayoutBlock)"
      />
      <v-btn
        icon="mdi-arrow-up"
        size="small"
        variant="text"
        :disabled="!fieldBlock[field.code]"
        title="Выше"
        @click="move(field.code, -1)"
      />
      <v-btn
        icon="mdi-arrow-down"
        size="small"
        variant="text"
        :disabled="!fieldBlock[field.code]"
        title="Ниже"
        @click="move(field.code, 1)"
      />
    </div>
    <div v-for="block in props.type.layout" :key="block.block" class="text-caption text-medium-emphasis">
      {{ block.block }}: {{ block.fields.join(', ') || '—' }}
    </div>
  </div>
</template>

<style scoped>
.manifest-layout-editor__block {
  min-width: 180px;
  max-width: 240px;
}
</style>
