<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { BestiarySection } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiarySection';
import { bestiarySectionTreeService } from '@/modules/Roleplay/Bestiary/Service/Instance/bestiarySectionTreeService';

const props = defineProps<{
  modelValue: boolean;
  creatureName: string;
  sections: BestiarySection[];
  currentSectionCode: string | null;
}>();

const emit = defineEmits<{
  'update:modelValue': [value: boolean];
  move: [sectionCode: string | null];
}>();

const open = computed({
  get: () => props.modelValue,
  set: (value: boolean) => emit('update:modelValue', value),
});

const target = ref<string | null>(null);
const items = computed(() => [
  {
    title: '— Корень —',
    value: null,
    props: { disabled: props.currentSectionCode === null },
  },
  ...props.sections.map((section) => ({
    title: bestiarySectionTreeService.path(props.sections, section.code),
    value: section.code,
    props: { disabled: section.code === props.currentSectionCode },
  })),
]);
const canMove = computed(() => target.value !== props.currentSectionCode);

watch(open, (value) => {
  if (!value) return;
  const firstFolder = props.sections.find((section) => section.code !== props.currentSectionCode);
  target.value = props.currentSectionCode === null ? (firstFolder?.code ?? null) : null;
});

function move(): void {
  if (!canMove.value) return;
  emit('move', target.value);
  open.value = false;
}
</script>

<template>
  <v-dialog v-model="open" max-width="480">
    <v-card>
      <v-card-title>Переместить существо</v-card-title>
      <v-card-text>
        <p class="text-body-2 mb-3">«{{ creatureName }}» переедет в выбранную папку. Шаблон существа не меняется.</p>
        <v-select
          v-model="target"
          :items="items"
          item-title="title"
          item-value="value"
          label="Папка"
          variant="outlined"
          density="comfortable"
        />
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="open = false">Отмена</v-btn>
        <v-btn color="primary" :disabled="!canMove" @click="move">Переместить</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
