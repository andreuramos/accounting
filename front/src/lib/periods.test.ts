import { describe, expect, it } from 'vitest';
import { currentQuarter, periodRange, toIsoDate } from './periods';

describe('periodRange', () => {
  it('covers the whole year', () => {
    expect(periodRange({ year: 2026, quarter: null })).toEqual({ from: '2026-01-01', to: '2026-12-31' });
  });

  it.each([
    [1, '2026-01-01', '2026-03-31'],
    [2, '2026-04-01', '2026-06-30'],
    [3, '2026-07-01', '2026-09-30'],
    [4, '2026-10-01', '2026-12-31'],
  ] as const)('covers quarter %s', (quarter, from, to) => {
    expect(periodRange({ year: 2026, quarter })).toEqual({ from, to });
  });
});

describe('currentQuarter', () => {
  it('maps months to quarters', () => {
    expect(currentQuarter(new Date(2026, 0, 15))).toBe(1);
    expect(currentQuarter(new Date(2026, 5, 30))).toBe(2);
    expect(currentQuarter(new Date(2026, 10, 30))).toBe(4);
  });
});

describe('toIsoDate', () => {
  it('uses the local date, not UTC', () => {
    expect(toIsoDate(new Date(2026, 10, 30, 23, 59))).toBe('2026-11-30');
  });
});
