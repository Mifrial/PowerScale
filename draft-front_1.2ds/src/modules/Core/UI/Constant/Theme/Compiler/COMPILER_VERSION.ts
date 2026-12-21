// 2: палитра рантайма перешла с legacy-слоя на компилятор; кэш шага 3 хранил legacy background.
// 3: border стал мягкой структурной границей (mix surface/primary, порог 1.4:1),
//    border-strong/focus-ring остались интерактивными ≥ 3:1; кэш версии 2 инвалидируется.
export const COMPILER_VERSION = 3;
