import type { UnwrapNestedRefs } from 'vue';
import type { useSceneEditor } from '@/modules/Roleplay/Scene/Composables/useSceneEditor';

/** Реактивное состояние и операции общего редактора сцены. */
export type SceneEditorController = UnwrapNestedRefs<ReturnType<typeof useSceneEditor>>;
