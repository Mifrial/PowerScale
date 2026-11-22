/** Типизированный отказ Roleplay/Bestiary с кодом конверта. */
export class BestiaryApiError extends Error {
  constructor(
    public readonly code: string,
    message: string,
    public readonly details?: unknown,
  ) {
    super(message);
    this.name = 'BestiaryApiError';
  }
}
