<script setup lang="ts">
import { computed } from 'vue';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';
import { formatStateEffectsService } from '@/modules/Roleplay/Rule/Service/Instance/formatStateEffectsService';

const props = defineProps<{
  rule: Rule;
  rules: Rule[];
}>();

const spec = computed<StateSpec | null>(() => (props.rule.spec as StateSpec) ?? null);

const catalogEntries = computed(() => Object.entries(spec.value?.effects_by_code ?? {}));
const tickCatalogEntries = computed(() => Object.entries(spec.value?.ticks_by_code ?? {}));

const rulesByCode = computed(() => {
  const map = new Map<string, Rule>();
  for (const r of props.rules) map.set(r.code, r);

  return map;
});

const valueTypeLabels: Record<StateSpec['value_type'], string> = {
  flag: 'Флаг (есть/нет)',
  number: 'Целое число',
  dimensional: 'Размерное число',
};

const aggregationLabels: Record<StateSpec['aggregation'], string> = {
  sum: 'повторы суммируются',
  max: 'берётся наибольшее',
  independent: 'повторы действуют отдельно',
  set: 'заменяется последним',
};

function nameByCode(code: string): string {
  return rulesByCode.value.get(code)?.name ?? code;
}

function tickLabel(tick: NonNullable<StateSpec['ticks']>[number]): string {
  if (tick.type === 'state_add') return `Добавляет «${nameByCode(tick.target_state_code)}»`;
  if (tick.type === 'state_remove') return `Снимает с «${nameByCode(tick.target_state_code)}»`;
  if (tick.type === 'state_raise') return `Поднимает «${nameByCode(tick.target_state_code)}» каждые ${tick.every}`;
  if (tick.type === 'state_value_step') return `Шаг ${tick.field === 'value' ? 'значения' : 'срока'}`;
  if (tick.type === 'parameter_check') return `Проверка «${nameByCode(tick.check_code)}» параметра ${tick.parameter}`;
  if (tick.type === 'state_check')
    return `Проверка «${nameByCode(tick.check_code)}» → «${nameByCode(tick.target_state_code)}»`;

  return 'Периодический урон';
}
</script>

<template>
  <div v-if="spec">
    <v-card variant="tonal" class="mb-3">
      <v-card-text>
        <div class="d-flex align-center">
          <v-icon v-if="spec.icon_code" :icon="spec.icon_code" class="mr-2" color="primary" />
          <div class="text-body-2">
            Хранение значения: <strong>{{ valueTypeLabels[spec.value_type] }}</strong>
          </div>
        </div>
        <div class="text-body-2 mt-1">
          Объединение повторов: <strong>{{ aggregationLabels[spec.aggregation] }}</strong>
        </div>
        <div v-if="spec.damage_remainder" class="text-body-2 mt-1">Остаток повреждений</div>
        <div v-if="spec.damage_exhaustion" class="text-body-2 mt-1">Истощение от повреждений</div>
        <div v-if="spec.maim" class="text-body-2 mt-1">Увечье</div>
        <div v-if="spec.lying" class="text-body-2 mt-1">Лежачее положение</div>
        <div v-if="spec.unstable" class="text-body-2 mt-1">Неустойчивость</div>
        <div v-if="typeof spec.value_min === 'number' || typeof spec.value_max === 'number'" class="text-body-2 mt-1">
          Диапазон:
          <strong>{{ spec.value_min ?? '−∞' }} … {{ spec.value_max ?? '+∞' }}</strong>
        </div>
        <div v-if="spec.parameters?.length" class="text-body-2 mt-1">
          Параметры:
          <strong>{{ spec.parameters.map((parameter) => parameter.code).join(', ') }}</strong>
        </div>
        <div v-if="spec.check_code" class="text-body-2 mt-1">
          Проверка: <strong>{{ nameByCode(spec.check_code) }}</strong>
        </div>
        <div v-if="spec.increase_check_code" class="text-body-2 mt-1">
          Проверка прироста: <strong>{{ nameByCode(spec.increase_check_code) }}</strong>
        </div>
        <div v-if="spec.action_codes?.length" class="text-body-2 mt-1">
          Действия с попапа:
          <strong>{{ spec.action_codes.map(nameByCode).join(', ') }}</strong>
        </div>
        <div v-if="spec.suppressed_state_codes?.length" class="text-body-2 mt-1">
          Подавляет:
          <strong>{{ spec.suppressed_state_codes.map(nameByCode).join(', ') }}</strong>
        </div>
      </v-card-text>
    </v-card>

    <v-card v-if="spec.ticks?.length" variant="tonal" class="mb-3">
      <v-card-text>
        <div class="text-subtitle-2 mb-1">Тики</div>
        <div v-for="(tick, index) in spec.ticks" :key="index" class="text-body-2 py-1">
          {{ tickLabel(tick) }}
        </div>
      </v-card-text>
    </v-card>

    <v-card v-if="spec.effects?.length" variant="tonal" class="mb-3">
      <v-card-text>
        <div class="text-subtitle-2 mb-1">Эффекты</div>
        <div v-for="(effect, index) in spec.effects" :key="index" class="text-body-2 py-1">
          <template v-if="effect.type === 'characteristic_modify'">
            Модификатор: <strong>{{ nameByCode(effect.characteristic_code) }}</strong> {{ effect.amount >= 0 ? '+' : ''
            }}{{ effect.amount }}
            <span v-if="effect.per_unit"> за каждую единицу состояния</span>
          </template>
          <template v-else>
            {{ formatStateEffectsService.stateEffectLabel(effect, nameByCode) }}
          </template>
        </div>
      </v-card-text>
    </v-card>

    <v-card v-if="tickCatalogEntries.length" variant="tonal" class="mb-3">
      <v-card-text>
        <div class="text-subtitle-2 mb-1">Тики по кодам</div>
        <div v-for="[code, ticks] in tickCatalogEntries" :key="code" class="mb-2">
          <div class="text-body-2 font-weight-medium">{{ code }}</div>
          <div v-for="(tick, index) in ticks" :key="index" class="text-body-2 py-1">
            {{ tickLabel(tick) }}
          </div>
        </div>
      </v-card-text>
    </v-card>

    <v-card v-if="catalogEntries.length" variant="tonal" class="mb-3">
      <v-card-text>
        <div class="text-subtitle-2 mb-1">Эффекты по кодам</div>
        <div v-for="[code, effects] in catalogEntries" :key="code" class="mb-2">
          <div class="text-body-2 font-weight-medium">{{ code }}</div>
          <div v-for="(effect, index) in effects" :key="index" class="text-body-2 py-1">
            {{ formatStateEffectsService.stateEffectLabel(effect, nameByCode) }}
          </div>
        </div>
      </v-card-text>
    </v-card>
  </div>
</template>
