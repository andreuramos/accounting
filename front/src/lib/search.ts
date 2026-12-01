/** Lowercase and without accents, so "atomic" finds "Atòmic". */
export const normalize = (text: string) => text.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();

/** Whether any of the fields contains the query, ignoring case and accents. An empty query matches. */
export function matchesQuery(query: string, fields: string[]): boolean {
  const needle = normalize(query.trim());
  return !needle || fields.some((field) => normalize(field).includes(needle));
}
