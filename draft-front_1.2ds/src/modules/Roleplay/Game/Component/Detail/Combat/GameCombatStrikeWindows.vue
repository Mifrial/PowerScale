<script setup lang="ts">
import type { GameCombatPanelModel } from '@/modules/Roleplay/Game/Dto/CombatPanel/GameCombatPanelModel';
import type { GameCombatPanelActions } from '@/modules/Roleplay/Game/Dto/CombatPanel/GameCombatPanelActions';

const props = defineProps<{
  model: GameCombatPanelModel;
  actions: GameCombatPanelActions;
}>();
</script>

<template>
  <v-dialog :model-value="props.model.actualTargetWindow !== null" max-width="440" persistent>
    <v-card v-if="props.model.actualTargetWindow">
      <v-card-title class="text-body-1 py-2 px-4">Куда направлен удар?</v-card-title>
      <v-card-text class="pt-0">
        <div class="text-body-2 mb-2">Все прикрытия провалились. Выберите фактическую цель.</div>
        <v-alert
          v-if="props.model.actualTargetWindow.covererNames.length"
          type="info"
          variant="tonal"
          density="compact"
          class="mb-2"
        >
          Прикрывали: {{ props.model.actualTargetWindow.covererNames.join(', ') }}.
        </v-alert>
        <v-alert v-if="props.model.reactionError" type="error" variant="tonal" density="compact" class="mb-2">
          {{ props.model.reactionError }}
        </v-alert>
        <div class="d-flex flex-column ga-2">
          <v-btn
            v-for="option in props.model.actualTargetWindow.options"
            :key="option.key"
            variant="tonal"
            :loading="props.model.reactionBusy"
            @click="props.actions.chooseActualTarget(option.key ?? '')"
          >
            {{ props.model.strikeActorName(option.actor?.type ?? '', option.actor?.id ?? 0) }}
          </v-btn>
        </div>
        <v-btn
          variant="text"
          size="small"
          :disabled="props.model.reactionBusy"
          class="mt-2"
          @click="props.actions.refreshStrikeWindow()"
        >
          Обновить удар
        </v-btn>
      </v-card-text>
    </v-card>
  </v-dialog>

  <v-dialog :model-value="props.model.maneuverWindow !== null" max-width="520" persistent>
    <v-card v-if="props.model.maneuverWindow">
      <v-card-title class="text-body-1 py-2 px-4">Обманный манёвр</v-card-title>
      <v-card-text class="pt-0">
        <template v-if="props.model.maneuverWindow.entry.phase === 'check'">
          <div class="text-body-2 mb-2">
            Атакующий раскрыл обман. Проходит одна проверка Проницательности против его Обмана; вариант ниже выбирает,
            какая характеристика заменит обычное Общение.
          </div>
          <v-select
            :model-value="props.model.maneuverOption"
            :items="props.model.maneuverWindow.entry.options"
            :item-title="props.model.maneuverOptionLabel"
            return-object
            density="compact"
            hide-details
            class="mb-3"
            @update:model-value="props.actions.setManeuverOption($event)"
          />
          <v-btn variant="tonal" :loading="props.model.reactionBusy" @click="props.actions.submitManeuver()"
            >Бросить</v-btn
          >
        </template>
        <template v-else>
          <div class="text-body-2 mb-3">
            Вы распознали обман и можете отказаться от реакции. Иначе останетесь с меткой до конца хода атакующего.
          </div>
          <div class="d-flex ga-2">
            <v-btn variant="tonal" :loading="props.model.reactionBusy" @click="props.actions.submitManeuver('keep')">
              Оставить реакцию
            </v-btn>
            <v-btn
              variant="flat"
              color="primary"
              :loading="props.model.reactionBusy"
              @click="props.actions.submitManeuver('refuse')"
            >
              Отказаться
            </v-btn>
          </div>
        </template>
        <v-alert v-if="props.model.reactionError" type="error" variant="tonal" density="compact" class="mt-2">
          {{ props.model.reactionError }}
        </v-alert>
      </v-card-text>
    </v-card>
  </v-dialog>
</template>
