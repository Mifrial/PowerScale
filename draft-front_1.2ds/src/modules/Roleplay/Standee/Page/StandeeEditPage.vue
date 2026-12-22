<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { getFileApi } from '@/modules/Core/File/init';
import { accessService, useCurrentUser } from '@/modules/Core/User/init';
import type { SceneStandeeView } from '@/modules/Roleplay/Scene/Enum/SceneStandeeView';
import StandeePreview from '@/modules/Roleplay/Standee/Component/StandeePreview.vue';
import { STANDEE_BASE_PROFILES } from '@/modules/Roleplay/Standee/Constant/Standee/STANDEE_BASE_PROFILES';
import { STANDEE_ALL_VIEWS } from '@/modules/Roleplay/Standee/Constant/Standee/STANDEE_ALL_VIEWS';
import { STANDEE_MIRROR_VIEWS } from '@/modules/Roleplay/Standee/Constant/Standee/STANDEE_MIRROR_VIEWS';
import { STANDEE_VIEWS, STANDEE_VIEW_TITLES } from '@/modules/Roleplay/Standee/Constant/Standee/STANDEE_VIEWS';
import { useStandeeEdit } from '@/modules/Roleplay/Standee/Composables/useStandeeEdit';

const router = useRouter();
const { currentUser } = useCurrentUser();
const canDisable = computed(() => accessService.hasAnyPermission(currentUser.value, ['standee.disable']));
const showDisableDialog = ref(false);

const {
  pack,
  loading,
  loadError,
  saving,
  uploading,
  actionError,
  saveError,
  title,
  sortOrder,
  isActive,
  isListed,
  geometry,
  mode,
  reference,
  pendingFiles,
  pendingCount,
  previewView,
  baseProfileCode,
  previewBase,
  allFramesMissing,
  load,
  save,
  setPendingFile,
  clearPendingFiles,
  uploadFrames,
  saveViewOverrides,
  unlist,
  publish,
  disable,
} = useStandeeEdit();

const viewOptions = STANDEE_ALL_VIEWS.map((view) => ({ title: STANDEE_VIEW_TITLES[view], value: view }));
const optionalViewSet = new Set<string>(STANDEE_MIRROR_VIEWS);
const overrideDraft = reactive({ enabled: false, offsetX: 0, offsetY: 0, scale: 100 });

const currentFrame = computed(() => pack.value?.views[previewView.value] ?? null);

function syncOverrideDraft(): void {
  const frame = currentFrame.value;
  const geometry = pack.value?.geometry;
  overrideDraft.enabled = frame !== null && (frame.offsetX !== null || frame.offsetY !== null || frame.scale !== null);
  overrideDraft.offsetX = frame?.offsetX ?? geometry?.offsetX ?? 0;
  overrideDraft.offsetY = frame?.offsetY ?? geometry?.offsetY ?? 0;
  overrideDraft.scale = frame?.scale ?? geometry?.scale ?? 100;
}

function isOptionalView(view: SceneStandeeView): boolean {
  return optionalViewSet.has(view);
}

function onFilePicked(view: SceneStandeeView, value: File | File[] | null): void {
  setPendingFile(view, Array.isArray(value) ? (value[0] ?? null) : value);
}

/** Адрес текущего кадра вида. */
function frameUrl(view: SceneStandeeView): string {
  const publicId = pack.value?.views[view]?.publicId;

  return publicId == null ? '' : getFileApi().getViewUrl(publicId);
}

async function saveOverrides(): Promise<void> {
  await saveViewOverrides(previewView.value, {
    offsetX: overrideDraft.enabled ? overrideDraft.offsetX : null,
    offsetY: overrideDraft.enabled ? overrideDraft.offsetY : null,
    scale: overrideDraft.enabled ? overrideDraft.scale : null,
  });
  syncOverrideDraft();
}

async function confirmDisable(): Promise<void> {
  showDisableDialog.value = false;
  await disable();
}

watch([() => pack.value?.revision, previewView], syncOverrideDraft, { immediate: true });
onMounted(load);
</script>

<template>
  <v-container>
    <div v-if="loading && pack === null" class="d-flex justify-center pa-8">
      <v-progress-circular indeterminate size="28" color="primary" />
    </div>

    <div v-else-if="pack === null" class="text-center pa-8">
      <v-icon icon="mdi-alert-circle" size="64" color="error" class="mb-4" />
      <p class="text-body-1 mb-4">{{ loadError ?? 'Набор не найден' }}</p>
      <v-btn color="primary" @click="load">Попробовать снова</v-btn>
    </div>

    <template v-else>
      <div class="d-flex flex-wrap align-center ga-3 mb-4">
        <h1 class="text-h5">{{ pack.title }}</h1>
        <v-chip size="small" variant="tonal">{{ pack.code }}</v-chip>
        <v-chip v-if="pack.isBroken" size="small" color="error" variant="tonal">неполный</v-chip>
        <v-chip v-if="!pack.isActive" size="small" color="on-surface-variant" variant="tonal">не рисуется</v-chip>
        <v-spacer />
        <v-btn variant="text" prepend-icon="mdi-arrow-left" @click="router.push('/admin/standees')">К списку</v-btn>
        <v-btn color="primary" variant="tonal" :loading="saving" @click="save">Сохранить</v-btn>
      </div>

      <v-alert v-if="saveError" type="error" variant="tonal" class="mb-4">
        {{ saveError }}
        <template #append>
          <v-btn size="small" variant="text" :loading="saving" @click="save">Повторить</v-btn>
        </template>
      </v-alert>
      <v-alert v-if="actionError" type="error" variant="tonal" class="mb-4" closable @click:close="actionError = null">
        {{ actionError }}
      </v-alert>

      <v-row>
        <v-col cols="12" lg="7">
          <v-card class="mb-4">
            <v-card-title>Основное</v-card-title>
            <v-card-text>
              <v-text-field v-model="title" label="Название" :rules="[(v) => !!v.trim() || 'Обязательное поле']" />
              <v-text-field
                :model-value="pack.code"
                label="Код"
                disabled
                hint="Код неизменен"
                persistent-hint
                class="mt-4"
              />
              <v-text-field v-model.number="sortOrder" type="number" label="Порядок" class="mt-4" />
              <div class="d-flex flex-wrap ga-6 mt-2">
                <v-switch v-model="isActive" label="Рисуется на карте" color="success" hide-details />
                <v-switch v-model="isListed" label="Показывать в выборе внешности" color="primary" hide-details />
              </div>
              <p v-if="allFramesMissing" class="text-body-2 text-medium-emphasis mt-2">
                Пока нет пяти кадров, набор нельзя включить или показать в выборе.
              </p>
            </v-card-text>
            <v-card-actions>
              <v-btn variant="text" :disabled="uploading" @click="publish">Опубликовать</v-btn>
              <v-btn v-if="pack.isListed" variant="text" :disabled="uploading" @click="unlist">Снять с выбора</v-btn>
              <v-spacer />
              <v-btn
                v-if="canDisable && pack.isActive"
                variant="text"
                color="error"
                prepend-icon="mdi-power"
                @click="showDisableDialog = true"
              >
                Отключить
              </v-btn>
            </v-card-actions>
          </v-card>

          <v-card class="mb-4">
            <v-card-title>Геометрия</v-card-title>
            <v-card-text>
              <v-row dense>
                <v-col cols="6" sm="3">
                  <v-text-field v-model.number="geometry.canvasWidth" type="number" label="Холст, ш" min="1" />
                </v-col>
                <v-col cols="6" sm="3">
                  <v-text-field v-model.number="geometry.canvasHeight" type="number" label="Холст, в" min="1" />
                </v-col>
                <v-col cols="6" sm="3">
                  <v-text-field v-model.number="geometry.anchorX" type="number" label="Якорь X" />
                </v-col>
                <v-col cols="6" sm="3">
                  <v-text-field v-model.number="geometry.anchorY" type="number" label="Якорь Y" />
                </v-col>
                <v-col cols="6" sm="3">
                  <v-text-field
                    v-model.number="geometry.designHeight"
                    type="number"
                    label="Высота фигуры, px"
                    min="1"
                  />
                </v-col>
                <v-col cols="6" sm="3">
                  <v-text-field v-model.number="geometry.scale" type="number" label="Масштаб, %" min="25" max="400" />
                </v-col>
                <v-col cols="6" sm="3">
                  <v-text-field v-model.number="geometry.offsetX" type="number" label="Сдвиг X" min="-64" max="64" />
                </v-col>
                <v-col cols="6" sm="3">
                  <v-text-field v-model.number="geometry.offsetY" type="number" label="Сдвиг Y" min="-64" max="64" />
                </v-col>
              </v-row>
              <v-slider
                v-model="geometry.scale"
                :min="25"
                :max="400"
                :step="1"
                label="Масштаб набора"
                thumb-label
                class="mt-2"
              />
              <v-slider v-model="geometry.offsetX" :min="-64" :max="64" :step="1" label="Сдвиг по X" thumb-label />
              <v-slider v-model="geometry.offsetY" :min="-64" :max="64" :step="1" label="Сдвиг по Y" thumb-label />
            </v-card-text>
          </v-card>

          <v-card>
            <v-card-title class="d-flex align-center ga-3">
              <span>Кадры</span>
              <v-chip size="small" variant="tonal">
                {{ STANDEE_VIEWS.length - pack.missingViews.length }}/{{ STANDEE_VIEWS.length }}
              </v-chip>
            </v-card-title>
            <v-card-text>
              <v-row dense>
                <v-col cols="12" sm="6">
                  <v-select
                    v-model="mode"
                    :items="[
                      { title: 'Из исходников', value: 'source' },
                      { title: 'Готовые кадры', value: 'prepared' },
                    ]"
                    label="Режим"
                  />
                </v-col>
                <v-col v-if="mode === 'source'" cols="12" sm="6">
                  <v-select
                    v-model="reference"
                    :items="[
                      { title: 'По шее', value: 'neck' },
                      { title: 'По габариту', value: 'bbox' },
                    ]"
                    label="Опора масштаба"
                  />
                </v-col>
              </v-row>

              <v-alert type="info" variant="tonal" density="compact" class="mb-4">
                <template v-if="mode === 'source'">
                  Исходники обрезаются по альфе, масштабируются по опоре и сажаются ступнями на якорь. Исходные файлы не
                  сохраняются: на сервер уходит только нормализованный PNG.
                </template>
                <template v-else>
                  Готовые кадры не меняются: проверяется только общий размер холста и видимая фигура. Размеры берутся из
                  файлов.
                </template>
              </v-alert>

              <v-row dense>
                <v-col v-for="view in STANDEE_ALL_VIEWS" :key="view" cols="12" sm="6">
                  <v-card variant="outlined" class="pa-3 h-100">
                    <div class="d-flex align-center ga-2 mb-2">
                      <strong>{{ STANDEE_VIEW_TITLES[view] }}</strong>
                      <v-chip v-if="isOptionalView(view)" size="x-small" variant="tonal">необязательный</v-chip>
                      <v-chip v-if="pack.views[view]?.publicId" size="x-small" color="success" variant="tonal"
                        >есть</v-chip
                      >
                      <v-chip
                        v-else
                        size="x-small"
                        :color="isOptionalView(view) ? undefined : 'warning'"
                        variant="tonal"
                      >
                        {{ isOptionalView(view) ? 'зеркало' : 'нет' }}
                      </v-chip>
                      <v-chip v-if="pendingFiles[view]" size="x-small" color="primary" variant="tonal">новый</v-chip>
                    </div>
                    <div class="standee-slot">
                      <img
                        v-if="pack.views[view]?.publicId"
                        :src="frameUrl(view)"
                        :alt="`Кадр ${view}`"
                        class="standee-slot__image"
                        draggable="false"
                      />
                      <div v-else class="standee-slot__empty">нет кадра</div>
                      <div class="text-body-2 text-medium-emphasis">
                        {{ pendingFiles[view]?.name ?? pack.views[view]?.width ?? '—' }}
                        <template v-if="pack.views[view]?.height">× {{ pack.views[view]?.height }}</template>
                      </div>
                    </div>
                    <v-file-input
                      :model-value="null"
                      accept="image/png"
                      label="PNG"
                      density="compact"
                      variant="outlined"
                      prepend-icon=""
                      prepend-inner-icon="mdi-image-outline"
                      hide-details
                      class="mt-2"
                      @update:model-value="onFilePicked(view, $event)"
                    />
                  </v-card>
                </v-col>
              </v-row>

              <v-alert type="info" variant="tonal" density="compact" class="mt-4">
                Зеркальные кадры нужны только для асимметричной экипировки (щит, оружие, кантеле за спиной): они
                заменяют отражение в трёх секторах. Без них набор работает на пяти кадрах, как раньше.
              </v-alert>

              <div class="d-flex flex-wrap align-center ga-3 mt-4">
                <v-btn
                  color="primary"
                  :loading="uploading"
                  :disabled="pendingCount < STANDEE_VIEWS.length"
                  @click="uploadFrames"
                >
                  Собрать и загрузить
                </v-btn>
                <span class="text-body-2 text-medium-emphasis">
                  Выбрано {{ pendingCount }} из {{ STANDEE_VIEWS.length }} обязательных
                </span>
                <v-btn variant="text" :disabled="uploading || pendingCount === 0" @click="clearPendingFiles"
                  >Очистить выбор</v-btn
                >
              </div>
            </v-card-text>
          </v-card>
        </v-col>

        <v-col cols="12" lg="5">
          <v-card class="mb-4">
            <v-card-title>Превью</v-card-title>
            <v-card-text>
              <StandeePreview
                :pack="pack"
                :view="previewView"
                :geometry="geometry"
                :view-override="{
                  offsetX: overrideDraft.enabled ? overrideDraft.offsetX : null,
                  offsetY: overrideDraft.enabled ? overrideDraft.offsetY : null,
                  scale: overrideDraft.enabled ? overrideDraft.scale : null,
                }"
                :base="previewBase"
                :label="title || pack.title"
              />
              <v-row dense class="mt-4">
                <v-col cols="12" sm="6">
                  <v-select v-model="previewView" :items="viewOptions" label="Вид" />
                </v-col>
                <v-col cols="12" sm="6">
                  <v-select
                    v-model="baseProfileCode"
                    :items="STANDEE_BASE_PROFILES.map((profile) => ({ title: profile.title, value: profile.code }))"
                    label="База"
                  />
                </v-col>
              </v-row>
            </v-card-text>
          </v-card>

          <v-card>
            <v-card-title>Поправки вида</v-card-title>
            <v-card-text>
              <v-alert v-if="currentFrame === null" type="warning" variant="tonal" density="compact">
                У вида нет кадра: сначала загрузите PNG для этого слота.
              </v-alert>
              <template v-else>
                <v-switch v-model="overrideDraft.enabled" label="Свой сдвиг и масштаб для вида" hide-details />
                <v-slider v-model="overrideDraft.offsetX" :min="-64" :max="64" :step="1" label="Сдвиг X" thumb-label />
                <v-slider v-model="overrideDraft.offsetY" :min="-64" :max="64" :step="1" label="Сдвиг Y" thumb-label />
                <v-slider v-model="overrideDraft.scale" :min="25" :max="400" :step="1" label="Масштаб, %" thumb-label />
                <v-btn variant="tonal" color="primary" :loading="saving" @click="saveOverrides"
                  >Сохранить поправки</v-btn
                >
              </template>
            </v-card-text>
          </v-card>
        </v-col>
      </v-row>

      <v-dialog v-model="showDisableDialog" max-width="420">
        <v-card>
          <v-card-title>Отключить набор?</v-card-title>
          <v-card-text>
            Набор «{{ pack.title }}» перестанет рисоваться: старые листы с этим кодом покажут силуэт. Строка и кадры
            сохранятся.
          </v-card-text>
          <v-card-actions>
            <v-spacer />
            <v-btn variant="text" @click="showDisableDialog = false">Отмена</v-btn>
            <v-btn color="error" @click="confirmDisable">Отключить</v-btn>
          </v-card-actions>
        </v-card>
      </v-dialog>
    </template>
  </v-container>
</template>

<style scoped>
.standee-slot {
  display: flex;
  align-items: center;
  gap: 12px;
  min-height: 100px;
}

.standee-slot .standee-slot__image {
  width: 96px;
  height: 96px;
  object-fit: contain;
}

.standee-slot__empty {
  display: grid;
  place-items: center;
  width: 96px;
  height: 96px;
  border: 1px dashed rgb(var(--v-theme-divider));
  border-radius: 6px;
  color: rgb(var(--v-theme-on-surface-variant));
  font-size: 12px;
}
</style>
