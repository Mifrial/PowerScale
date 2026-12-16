<script setup lang="ts">
import { computed } from 'vue';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { CardDeckEntryView } from '@/modules/Cards/CardDeck/Dto/CardDeckEntryView';
import { CardPreview } from '@/modules/Cards/CardSet/init';
import { cardDeckCompositionService } from '@/modules/Cards/CardDeck/Service/Instance/cardDeckCompositionService';

const props = defineProps<{
  modelValue: boolean;
  entry: CardDeckEntryView | null;
  manifest: RuleSetManifest | null;
}>();

const emit = defineEmits<{
  'update:modelValue': [value: boolean];
}>();

const definition = computed(() => (props.entry ? cardDeckCompositionService.getPreviewDefinition(props.entry) : null));
const isStale = computed(() => (props.entry ? cardDeckCompositionService.isStale(props.entry) : false));
</script>

<template>
  <v-dialog :model-value="props.modelValue" max-width="720" @update:model-value="emit('update:modelValue', $event)">
    <v-card>
      <v-card-title class="d-flex align-center ga-2">
        <span>{{ props.entry?.definition.name ?? 'Карта' }}</span>
        <v-chip v-if="isStale" size="x-small" color="warning" variant="tonal">Выключенная карта</v-chip>
      </v-card-title>
      <v-card-text>
        <CardPreview v-if="definition && props.manifest" :definition="definition" :manifest="props.manifest" />
        <div v-if="props.entry" class="text-caption text-medium-emphasis mt-2">
          Набор: {{ props.entry.setName || '—' }} · Количество: {{ props.entry.count }}
        </div>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="emit('update:modelValue', false)">Закрыть</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
