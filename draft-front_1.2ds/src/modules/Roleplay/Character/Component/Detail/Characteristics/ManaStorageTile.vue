<script setup lang="ts">
import { computed } from 'vue';
import type { ItemStorageValue } from '@/modules/Roleplay/Character/Dto/ItemStorageValue';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import { magicSourcePowerService } from '@/modules/Roleplay/Character/Service/Instance/magicSourcePowerService';

const props = defineProps<{
  source: ItemStorageValue;
  rules: Rule[];
}>();

const name = computed(() => magicSourcePowerService.sourceName(props.source, props.rules));
</script>

<template>
  <v-sheet class="pa-2 rounded border" style="min-height: 32px">
    <div class="d-flex align-center justify-space-between ga-2">
      <span class="text-body-2 text-medium-emphasis text-truncate">{{ name }}</span>
      <span class="text-body-2 font-weight-medium">{{ source.mana }} / {{ source.manaMax }}</span>
    </div>
    <div class="text-caption text-medium-emphasis text-truncate">Накопитель маны</div>
  </v-sheet>
</template>
