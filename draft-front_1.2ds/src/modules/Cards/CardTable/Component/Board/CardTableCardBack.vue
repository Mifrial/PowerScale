<script setup lang="ts">
const props = withDefaults(defineProps<{ rotated?: boolean; compact?: boolean }>(), {
  rotated: false,
  compact: false,
});
</script>

<template>
  <div class="card-back" :class="{ 'card-back--rotated': props.rotated, 'card-back--compact': props.compact }">
    <span class="card-back__mark">?</span>
    <span class="card-back__title">Рубашка</span>
  </div>
</template>

<style scoped>
.card-back {
  width: 120px;
  min-height: 160px;
  border-radius: 8px;
  border: 2px solid #415a77;
  background: repeating-linear-gradient(45deg, #1b263b, #1b263b 8px, #274060 8px, #274060 16px);
  color: #e0e1dd;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 4px;
  padding: 8px;
  transition: transform 0.15s ease;
  user-select: none;
}

.card-back--rotated {
  transform: rotate(90deg);
}

.card-back--compact {
  width: 80px;
  min-height: 110px;
}

.card-back__mark {
  font-size: 28px;
  font-weight: 700;
}
</style>
