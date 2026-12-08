import type { Filter, Query, TimeDimension } from '@cubejs-client/core';
import { Dayjs } from 'dayjs';
import moment from 'moment';

export const CUBE = 'ShiftSlotExport';

export type ReportFilters = {
  range: [Dayjs, Dayjs];
  activities: string[];
  users: string[];
};

// The exported datetimes are real instants (UTC in ClickHouse): group them in
// the instance's timezone, not the browser's, so that "a week" and "an hour"
// mean the same thing for every dispatcher.
export const timezone: string =
  document.body.dataset.timezone || Intl.DateTimeFormat().resolvedOptions().timeZone;

export function dateRange(filters: ReportFilters): [string, string] {
  return [
    filters.range[0].format('YYYY-MM-DD'),
    filters.range[1].format('YYYY-MM-DD'),
  ];
}

export function startsAt(
  filters: ReportFilters,
  granularity?: TimeDimension['granularity'],
): TimeDimension {
  return {
    dimension: `${CUBE}.starts_at`,
    dateRange: dateRange(filters),
    ...(granularity ? { granularity } : {}),
  };
}

export function cubeFilters(
  filters: ReportFilters,
  { activities = true, users = true } = {},
): Filter[] {
  const result: Filter[] = [];

  if (activities && filters.activities.length > 0) {
    result.push({
      member: `${CUBE}.activity`,
      operator: 'equals',
      values: filters.activities,
    });
  }

  if (users && filters.users.length > 0) {
    result.push({
      member: `${CUBE}.user`,
      operator: 'equals',
      values: filters.users,
    });
  }

  return result;
}

export function shiftQuery(
  filters: ReportFilters,
  query: Omit<Query, 'timeDimensions' | 'filters' | 'timezone'> & {
    granularity?: TimeDimension['granularity'];
  },
): Query {
  const { granularity, ...rest } = query;

  return {
    ...rest,
    timeDimensions: [startsAt(filters, granularity)],
    filters: cubeFilters(filters),
    timezone,
  };
}

// Cube returns numbers as strings
export const num = (value: unknown): number => {
  const n = Number(value);
  return Number.isFinite(n) ? n : 0;
};

export const hours = (value: number): string =>
  `${value.toLocaleString(undefined, { maximumFractionDigits: 1 })} h`;

// Cube returns local timestamps without offset ("2026-12-07T00:00:00.000"):
// keep the calendar date, formatted with the app locale (moment is
// locale-configured, dayjs lacks the localizedFormat plugin here)
export const shortDate = (value: unknown): string =>
  moment(String(value).slice(0, 10)).format('ll');
