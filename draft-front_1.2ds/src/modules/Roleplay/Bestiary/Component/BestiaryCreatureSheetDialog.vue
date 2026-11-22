<script setup lang="ts">
import { computed, onMounted, ref, shallowRef, watch } from 'vue';
import SlidePanel from '@/modules/Core/UI/Component/SlidePanel.vue';
import { CharacterSheetEditor, useCharacterDraft } from '@/modules/Roleplay/Character/init';
import { useSpaceRevision } from '@/modules/Roleplay/RuleSpace/init';
import { getBestiaryApi } from '@/modules/Roleplay/Bestiary/init';
import { BESTIARY_CREATURE_LIMITS } from '@/modules/Roleplay/Bestiary/Constant/BestiaryCreatureLimits';
import { bestiaryCreatureSheetService } from '@/modules/Roleplay/Bestiary/Service/Instance/bestiaryCreatureSheetService';
import type { BestiaryCreature } from '@/modules/Roleplay/Bestiary/Dto/BestiaryCreature';
import type { BestiaryPackVariation } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackVariation';
import type { CharacterBuild } from '@/modules/Roleplay/Character/Dto/Editor/CharacterBuild';

const props = defineProps<{
  modelValue: boolean;
  packId: number;
  variation: BestiaryPackVariation;
  creatureId?: number;
}>();

const emit = defineEmits<{
  'update:modelValue': [value: boolean];
  created: [creatureId: number];
  saved: [creatureId: number];
}>();

const open = computed({
  get: () => props.modelValue,
  set: (value: boolean) => emit('update:modelValue', value),
});

const draftStore = useCharacterDraft();
const spaceRevision = useSpaceRevision();
const draftKey = computed(() =>
  bestiaryCreatureSheetService.draftKey(props.packId, props.variation.id, props.creatureId),
);

const loading = ref(false);
const error = ref<string | null>(null);
const tagsInput = ref<string[]>([]);
const creature = shallowRef<BestiaryCreature | null>(null);

watch(open, (value) => {
  if (value) void initialize();
  else draftStore.discard(draftKey.value);
});
onMounted(() => {
  if (open.value) void initialize();
});

/** Готовит черновик листа: пустой либо скопированный из существа. */
async function initialize(): Promise<void> {
  loading.value = true;
  error.value = null;
  try {
    const revision = await spaceRevision.fetchRevision(props.variation.spaceId, props.variation.revision);
    let build: CharacterBuild;
    if (props.creatureId === undefined) {
      creature.value = null;
      tagsInput.value = [];
      build = bestiaryCreatureSheetService.emptyBuild(props.variation);
    } else {
      const found = await getBestiaryApi().get(props.creatureId);
      creature.value = found;
      tagsInput.value = found.tags.map((tag) => tag.label);
      build = bestiaryCreatureSheetService.buildFromCreature(found, revision.rules);
    }
    draftStore.initDraft(draftKey.value, build, BESTIARY_CREATURE_LIMITS);
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Не удалось открыть редактор существа';
  } finally {
    loading.value = false;
  }
}

/** Сохранение тем же choices-документом, что у персонажа и NPC. */
async function onSave(build: CharacterBuild): Promise<void> {
  const choices = bestiaryCreatureSheetService.choicesDocument(build);
  const tags = bestiaryCreatureSheetService.tagLabels(tagsInput.value);
  if (props.creatureId === undefined) {
    const created = await getBestiaryApi().create({
      name: build.name,
      scope: props.variation.packScope,
      choices,
      baseRaceCode: build.raceRuleCode ?? undefined,
      spaceId: props.variation.spaceId,
      revision: props.variation.revision,
      tags,
    });
    draftStore.discard(draftKey.value);
    emit('created', created.id);

    return;
  }

  const current = creature.value;
  if (current === null) throw new Error('Существо не загружено');
  await getBestiaryApi().update(current.id, current.actualVersion, choices, tags);
  draftStore.discard(draftKey.value);
  emit('saved', current.id);
}
</script>

<template>
  <SlidePanel v-model="open" width="calc(100vw - 120px)" max-width="1400px" :close-on-backdrop="false">
    <template #header>
      <div class="bestiary-sheet-header">
        <span class="text-subtitle-1 font-weight-medium">
          {{ creatureId === undefined ? 'Новое существо' : `Существо: ${creature?.name ?? ''}` }}
        </span>
        <v-spacer />
        <v-combobox
          v-model="tagsInput"
          label="Теги"
          title="Описательные теги для поиска (роль, тип)"
          density="compact"
          hide-details
          multiple
          chips
          closable-chips
          style="min-width: 260px; max-width: 360px"
        />
        <div id="bestiary-sheet-actions" class="d-flex align-center ga-2" />
      </div>
    </template>

    <v-alert v-if="error" type="error" variant="tonal" class="ma-4">{{ error }}</v-alert>
    <div v-else-if="loading" class="d-flex justify-center pa-8">
      <v-progress-circular indeterminate width="2" size="28" color="primary" />
    </div>
    <CharacterSheetEditor
      v-else
      :draft-key="draftKey"
      :require-race="false"
      actions-target="#bestiary-sheet-actions"
      :save-choices="onSave"
    />
  </SlidePanel>
</template>

<style scoped>
.bestiary-sheet-header {
  display: flex;
  align-items: center;
  gap: 12px;
  width: 100%;
  padding: 10px 16px;
}
</style>
