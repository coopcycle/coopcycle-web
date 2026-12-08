import React from 'react';
import { useCubeQuery } from '@cubejs-client/react';
import { Empty, Spin } from 'antd';
import {
  BarController,
  BarElement,
  CategoryScale,
  Chart as ChartJS,
  Legend,
  LineController,
  LineElement,
  LinearScale,
  PointElement,
  Tooltip,
} from 'chart.js';
import { Chart } from 'react-chartjs-2';
import { useTranslation } from 'react-i18next';
import { OVERTIME_COLOR, PLANNED_COLOR, WORKED_COLOR } from './colors';
import { CUBE, ReportFilters, hours, num, shiftQuery, shortDate } from './query';
import ReportError from './ReportError';

ChartJS.register(
  BarController,
  BarElement,
  CategoryScale,
  Legend,
  LineController,
  LineElement,
  LinearScale,
  PointElement,
  Tooltip,
);

/**
 * Planned vs worked hours per week, with the overtime (worked - planned) as a
 * line. All three are hours, so they share one axis.
 */
export default function PlannedVsWorkedChart({ filters }: { filters: ReportFilters }) {
  const { t } = useTranslation();

  const { resultSet, isLoading, error } = useCubeQuery(
    shiftQuery(filters, {
      measures: [
        `${CUBE}.planned_hours`,
        `${CUBE}.worked_hours`,
        `${CUBE}.overtime_hours`,
      ],
      granularity: 'week',
    }),
  );

  if (error) {
    return <ReportError error={error} />;
  }

  if (isLoading || !resultSet) {
    return <Spin />;
  }

  const rows = resultSet.tablePivot();

  if (rows.length === 0) {
    return <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} />;
  }

  const labels = rows.map(row =>
    t('SHIFT_REPORTS_WEEK_OF', {
      date: shortDate(row[`${CUBE}.starts_at.week`]),
    }),
  );

  return (
    <Chart
      type="bar"
      data={{
        labels,
        datasets: [
          {
            type: 'line' as const,
            label: t('SHIFT_REPORTS_OVERTIME'),
            data: rows.map(row => num(row[`${CUBE}.overtime_hours`])),
            borderColor: OVERTIME_COLOR,
            backgroundColor: OVERTIME_COLOR,
            borderWidth: 2,
            pointRadius: 4,
            pointHoverRadius: 6,
            pointBorderColor: '#ffffff',
            pointBorderWidth: 2,
          },
          {
            type: 'bar' as const,
            label: t('SHIFT_REPORTS_PLANNED'),
            data: rows.map(row => num(row[`${CUBE}.planned_hours`])),
            backgroundColor: PLANNED_COLOR,
            borderRadius: 4,
            borderSkipped: 'start',
          },
          {
            type: 'bar' as const,
            label: t('SHIFT_REPORTS_WORKED'),
            data: rows.map(row => num(row[`${CUBE}.worked_hours`])),
            backgroundColor: WORKED_COLOR,
            borderRadius: 4,
            borderSkipped: 'start',
          },
        ],
      }}
      options={{
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        scales: {
          x: { grid: { display: false } },
          y: {
            beginAtZero: true,
            grid: { color: '#f0f0f0' },
            ticks: { callback: value => `${value} h` },
          },
        },
        plugins: {
          legend: { position: 'top', labels: { usePointStyle: true } },
          tooltip: {
            callbacks: {
              label: ctx => `${ctx.dataset.label}: ${hours(ctx.parsed.y ?? 0)}`,
            },
          },
        },
      }}
    />
  );
}
