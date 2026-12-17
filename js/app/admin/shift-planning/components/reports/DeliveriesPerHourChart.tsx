import React from 'react';
import { useCubeQuery } from '@cubejs-client/react';
import { Empty, Spin } from 'antd';
import {
  CategoryScale,
  Chart as ChartJS,
  LineElement,
  LinearScale,
  PointElement,
  Tooltip,
} from 'chart.js';
import { Line } from 'react-chartjs-2';
import { useTranslation } from 'react-i18next';
import { SERIES } from './colors';
import { CUBE, ReportFilters, dateRange, hours, num, shortDate, timezone } from './query';
import ReportError from './ReportError';

ChartJS.register(CategoryScale, LineElement, LinearScale, PointElement, Tooltip);

const COLOR = SERIES[2];

/**
 * Productivity: dropoffs completed per hour worked on delivery activities
 * (those added to the dispatch), per week. Two datasets, joined here by week.
 *
 * The employee filter applies to both sides (a task's courier is the same
 * username); the activity filter does not, the hours side being by definition
 * the delivery activities.
 */
export default function DeliveriesPerHourChart({ filters }: { filters: ReportFilters }) {
  const { t } = useTranslation();

  const userFilter = filters.users.length > 0;

  const tasks = useCubeQuery({
    measures: ['TaskExport.count'],
    timeDimensions: [
      { dimension: 'TaskExport.finished', granularity: 'week', dateRange: dateRange(filters) },
    ],
    filters: [
      { member: 'TaskExport.status', operator: 'equals', values: ['DONE'] },
      { member: 'TaskExport.type', operator: 'equals', values: ['DROPOFF'] },
      ...(userFilter
        ? [{ member: 'TaskExport.courier', operator: 'equals' as const, values: filters.users }]
        : []),
    ],
    timezone,
  });

  const shifts = useCubeQuery({
    measures: [`${CUBE}.worked_hours`],
    timeDimensions: [
      { dimension: `${CUBE}.starts_at`, granularity: 'week', dateRange: dateRange(filters) },
    ],
    filters: [
      { member: `${CUBE}.is_delivery`, operator: 'equals', values: ['true'] },
      ...(userFilter
        ? [{ member: `${CUBE}.user`, operator: 'equals' as const, values: filters.users }]
        : []),
    ],
    timezone,
  });

  const error = tasks.error || shifts.error;
  if (error) {
    return <ReportError error={error} />;
  }

  if (tasks.isLoading || shifts.isLoading || !tasks.resultSet || !shifts.resultSet) {
    return <Spin />;
  }

  const dropoffsByWeek = new Map<string, number>();
  for (const row of tasks.resultSet.tablePivot()) {
    dropoffsByWeek.set(String(row['TaskExport.finished.week']).slice(0, 10), num(row['TaskExport.count']));
  }

  const weeks = shifts.resultSet.tablePivot().map(row => {
    const week = String(row[`${CUBE}.starts_at.week`]).slice(0, 10);
    const worked = num(row[`${CUBE}.worked_hours`]);
    const dropoffs = dropoffsByWeek.get(week) ?? 0;

    return {
      week,
      worked,
      dropoffs,
      // No ratio for a week without delivery hours, rather than a misleading 0
      ratio: worked > 0 ? dropoffs / worked : null,
    };
  });

  if (weeks.every(week => week.ratio === null)) {
    return <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} />;
  }

  return (
    <Line
      data={{
        labels: weeks.map(week => t('SHIFT_REPORTS_WEEK_OF', { date: shortDate(week.week) })),
        datasets: [
          {
            label: t('SHIFT_REPORTS_DELIVERIES_PER_HOUR'),
            data: weeks.map(week => week.ratio),
            borderColor: COLOR,
            backgroundColor: COLOR,
            borderWidth: 2,
            pointRadius: 4,
            pointHoverRadius: 6,
            pointBorderColor: '#ffffff',
            pointBorderWidth: 2,
            spanGaps: false,
          },
        ],
      }}
      options={{
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        scales: {
          x: { grid: { display: false } },
          y: { beginAtZero: true, grid: { color: '#f0f0f0' } },
        },
        plugins: {
          tooltip: {
            callbacks: {
              label: ctx => {
                const week = weeks[ctx.dataIndex];
                return [
                  t('SHIFT_REPORTS_DELIVERIES_PER_HOUR_VALUE', {
                    value: (week.ratio ?? 0).toLocaleString(undefined, { maximumFractionDigits: 2 }),
                  }),
                  t('SHIFT_REPORTS_DROPOFFS_VALUE', { count: week.dropoffs }),
                  `${t('SHIFT_REPORTS_WORKED')}: ${hours(week.worked)}`,
                ];
              },
            },
          },
        },
      }}
    />
  );
}
