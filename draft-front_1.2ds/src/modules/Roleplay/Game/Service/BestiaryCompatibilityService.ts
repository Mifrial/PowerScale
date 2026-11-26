/** Решения о совместимости вариации пака с ревизией игры. */
export class BestiaryCompatibilityService {
  /** Метки отличаются, если обе стороны известны и не совпадают. */
  labelsDiffer(
    game: { spaceId: number | null; rulesRevision: number | null },
    variation: { spaceId: number; revision: number },
  ): boolean {
    if (game.spaceId === null || game.rulesRevision === null) return false;

    return game.spaceId !== variation.spaceId || game.rulesRevision !== variation.revision;
  }

  /** Есть ли материализованные потери или отказы сборки. */
  hasLosses(changes: string[] | undefined, problems: string[] | undefined): boolean {
    return (changes?.length ?? 0) > 0 || (problems?.length ?? 0) > 0;
  }
}
