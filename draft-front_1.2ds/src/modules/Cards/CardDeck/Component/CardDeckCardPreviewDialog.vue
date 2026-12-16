<script setup lang="ts">
import { computed } from 'vue';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import { CardPreview } from '@/modules/Cards/CardSet/init';

const props = defineProps<{
  modelValue: boolean;
  definition: CardDefinition | null;
  manifest: RuleSetManifest | null;
}>();

const emit = defineEmits<{
  'update:modelValue': [value: boolean];
}>();

const open = computed({
  get: () => props.modelValue,
  set: (value: boolean) => emit('update:modelValue', value),
});
</script>

<template>
  <v-dialog v-model="open" width="360" max-width="calc(100vw - 32px)">
    <div v-if="props.definition && props.manifest" class="card-deck-card-preview-dialog">
      <CardPreview :definition="props.definition" :manifest="props.manifest" />
    </div>
  </v-dialog>
</template>

<style scoped>
.card-deck-card-preview-dialog {
  width: 100%;
  max-height: calc(100vh - 32px);
  overflow-y: auto;
}
</style>
