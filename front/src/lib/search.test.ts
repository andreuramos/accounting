import { describe, expect, it } from 'vitest';
import { matchesQuery } from './search';

describe('matchesQuery', () => {
  it('matches any field, ignoring case and accents', () => {
    expect(matchesQuery('cafe', ['Jaume Pons', 'Cafè Riutort'])).toBe(true);
    expect(matchesQuery('RIUT', ['Cafè Riutort'])).toBe(true);
  });

  it('does not match when no field contains the query', () => {
    expect(matchesQuery('atomic', ['Cafè Riutort', 'Riutort SL'])).toBe(false);
  });

  it('matches everything with an empty query', () => {
    expect(matchesQuery('  ', ['anything'])).toBe(true);
  });
});
