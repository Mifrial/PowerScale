<script setup lang="ts">
import { computed } from 'vue';
import type { CSSProperties } from 'vue';
import type { CardTableCardSize } from '@/modules/Cards/CardTable/Dto/Board/CardTableCardSize';
import { CARD_TABLE_BOARD } from '@/modules/Cards/CardTable/Constant/CardTableBoard';

const props = withDefaults(
  defineProps<{
    rotated?: boolean;
    size?: CardTableCardSize;
  }>(),
  {
    rotated: false,
    size: 'compact',
  },
);

const style = computed(
  () => ({ '--card-back-width': `${CARD_TABLE_BOARD.tileWidths[props.size]}px` }) as CSSProperties,
);
</script>

<template>
  <div
    class="card-back"
    :class="[`card-back--${props.size}`, { 'card-back--rotated': props.rotated }]"
    :style="style"
    aria-hidden="true"
  >
    <div class="card-back__pattern" />
    <span class="card-back__mark">?</span>
  </div>
</template>

<style scoped>
.card-back {
  position: relative;
  display: flex;
  flex: 0 0 auto;
  align-items: center;
  justify-content: center;
  width: var(--card-back-width);
  aspect-ratio: 63 / 88;
  overflow: hidden;
  border: 2px solid #415a77;
  border-radius: 8px;
  background: repeating-linear-gradient(45deg, #1b263b, #1b263b 8px, #274060 8px, #274060 16px);
  color: #e0e1dd;
  transition: transform 0.15s ease;
  user-select: none;
}

.card-back--rotated {
  transform: rotate(9deg) scale(0.9);
}

.card-back__pattern {
  position: absolute;
  inset: 6px;
  border: 1px solid rgba(224, 225, 221, 0.22);
  border-radius: 5px;
}

.card-back__mark {
  position: relative;
  font-size: 26px;
  font-weight: 700;
  opacity: 0.75;
}

.card-back--active .card-back__mark {
  font-size: 30px;
}

.card-back--compact .card-back__mark {
  font-size: 22px;
}

.card-back--hand .card-back__mark {
  font-size: 18px;
}
</style>
