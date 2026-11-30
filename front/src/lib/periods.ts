export type Quarter = 1 | 2 | 3 | 4;

export interface Period {
  year: number;
  /** null means the whole year */
  quarter: Quarter | null;
}

const pad = (n: number) => String(n).padStart(2, '0');

/** First and last day of the period, as the API's from/to filters (both inclusive). */
export function periodRange({ year, quarter }: Period): { from: string; to: string } {
  if (quarter === null) return { from: `${year}-01-01`, to: `${year}-12-31` };
  const firstMonth = (quarter - 1) * 3 + 1;
  const lastMonth = firstMonth + 2;
  const lastDay = new Date(Date.UTC(year, lastMonth, 0)).getUTCDate();
  return { from: `${year}-${pad(firstMonth)}-01`, to: `${year}-${pad(lastMonth)}-${pad(lastDay)}` };
}

export function currentQuarter(date = new Date()): Quarter {
  return (Math.floor(date.getMonth() / 3) + 1) as Quarter;
}

export function toIsoDate(date: Date): string {
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}
