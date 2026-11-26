/** Подпись числа существ с русским склонением. */
export function creatureCountLabel(count: number): string {
  const mod10 = count % 10;
  const mod100 = count % 100;
  const word =
    mod10 === 1 && mod100 !== 11
      ? 'существо'
      : mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)
        ? 'существа'
        : 'существ';

  return `${count} ${word}`;
}
