<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';
import SlidePanel from '@/modules/Core/UI/Component/SlidePanel.vue';
import { gameNpcMassTranslateService } from '@/modules/Roleplay/Game/Service/Instance/gameNpcMassTranslateService';
import type { NpcMassTranslateBatch } from '@/modules/Roleplay/Game/Dto/NpcMassTranslateBatch';
import { NPC_TRANSLATE_REASON_LABELS } from '@/modules/Roleplay/Game/Constant/Npc/NPC_TRANSLATE_REASON_LABELS';

const props = defineProps<{
  gameId: number;
  spaceCode: string | null;
  rulesRevision: number | null;
}>();

const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ finished: [] }>();

const phase = ref<'idle' | 'running' | 'error' | 'done'>('idle');
const progress = ref<NpcMassTranslateBatch | null>(null);
const error = ref<string | null>(null);
let controller: AbortController | null = null;

function emptyProgress(): NpcMassTranslateBatch {
  return {
    processed: 0,
    translated: 0,
    unchanged: 0,
    changed: 0,
    total: 0,
    nextCursorNpcId: 0,
    done: false,
    skipped: [],
  };
}

async function run(): Promise<void> {
  controller?.abort();
  controller = new AbortController();
  const active = controller;
  phase.value = 'running';
  error.value = null;
  progress.value = emptyProgress();
  try {
    const result = await gameNpcMassTranslateService.runAll(
      props.gameId,
      (next) => {
        progress.value = { ...next };
      },
      active.signal,
    );
    progress.value = { ...result };
    phase.value = 'done';
    emit('finished');
  } catch (e) {
    if (active.signal.aborted) return;
    error.value = e instanceof Error ? e.message : 'Не удалось перевести НПС';
    phase.value = 'error';
  }
}

function close(): void {
  controller?.abort();
  open.value = false;
}

watch(open, (value) => {
  controller?.abort();
  if (!value) return;
  progress.value = emptyProgress();
  error.value = null;
  phase.value = 'idle';
});

onBeforeUnmount(() => controller?.abort());
</script>

<template>
  <SlidePanel v-model="open" width="560px">
    <template #header>
      <div class="d-flex flex-column migration-header">
        <span class="font-weight-bold text-body-2">Перевод всех НПС на ревизию {{ rulesRevision }}</span>
        <span class="text-caption text-medium-emphasis">Мир {{ spaceCode }} — только неизменённые листы</span>
      </div>
    </template>

    <div class="pa-4 d-flex flex-column ga-3">
      <v-alert v-if="phase === 'error'" type="error" variant="tonal" density="compact">{{ error }}</v-alert>

      <div v-if="phase === 'running'" class="d-flex align-center ga-2">
        <v-progress-circular indeterminate width="2" size="20" color="primary" />
        <span class="text-body-2">Переводим… {{ progress?.processed ?? 0 }} из {{ progress?.total ?? 0 }}</span>
      </div>
      <span v-else-if="phase === 'done'" class="text-body-2 font-weight-medium">Готово</span>

      <v-progress-linear
        :model-value="progress && progress.total > 0 ? (progress.processed / progress.total) * 100 : 0"
        color="primary"
        height="8"
        rounded
      />

      <v-list density="compact" class="pa-0">
        <v-list-item title="Переведено" :subtitle="String(progress?.translated ?? 0)" />
        <v-list-item title="Не нуждались" :subtitle="String(progress?.unchanged ?? 0)" />
        <v-list-item title="Были изменения — не переведены" :subtitle="String(progress?.changed ?? 0)" />
      </v-list>

      <div v-if="progress && progress.skipped.length > 0" class="d-flex flex-column ga-1">
        <span class="text-caption text-medium-emphasis">Не переведены — что изменилось (было → после перевода):</span>
        <v-list density="compact" class="pa-0">
          <v-list-item v-for="skip in progress.skipped" :key="skip.npcId">
            <v-list-item-title class="text-body-2">{{ skip.name }}</v-list-item-title>
            <v-list-item-subtitle class="text-caption text-wrap">
              {{ NPC_TRANSLATE_REASON_LABELS[skip.reason] ?? skip.reason }}
              <template v-if="skip.details.length > 0"> — {{ skip.details.join('; ') }}</template>
            </v-list-item-subtitle>
          </v-list-item>
        </v-list>
      </div>
    </div>

    <template #footer>
      <div class="d-flex justify-end ga-2 pa-3">
        <v-btn v-if="phase === 'idle'" color="primary" variant="tonal" prepend-icon="mdi-arrow-right-bold" @click="run">
          Начать
        </v-btn>
        <v-btn v-if="phase === 'error'" variant="tonal" prepend-icon="mdi-reload" @click="run">Повторить</v-btn>
        <v-btn variant="text" @click="close">Закрыть</v-btn>
      </div>
    </template>
  </SlidePanel>
</template>

<style scoped>
.migration-header {
  padding: 10px 12px;
}
</style>
