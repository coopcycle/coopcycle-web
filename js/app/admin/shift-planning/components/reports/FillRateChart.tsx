import React from 'react';
import { useCubeQuery } from '@cubejs-client/react';
import { Empty, Spin } from 'antd';
import {
  BarElement,
  CategoryScale,
  Chart as ChartJS,
  Legend,
  LinearScale,
  Tooltip,
} from 'chart.js';
import { Bar } from 'react-chartjs-2';
import { useTranslation } from 'react-i18next';
import { FILLED_COLOR, OPEN_COLOR } from './colors';
import { CUBE, ReportFilters, num, shiftQuery, shortDate } from './query';
import ReportError from './ReportError';

ChartJS.register(BarElement, CategoryScale, Legend, LinearScale, Tooltip);

/**
 * Filled vs open slots per week, stacked, so that the bar height is the
 * staffing need and the grey cap what was left uncovered.
 */
export default function FillRateChart({ filters }: { filters: ReportFilters }) {
  const { t } = useTranslation();

  const { resultSet, isLoading, error } = useCubeQuery(
    shiftQuery(filters, {
      measures: [`${CUBE}.filled_slots`, `${CUBE}.open_slots`, `${CUBE}.fill_rate`],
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
    t('SHIFT_REPORTS_WEEK_OF', { date: shortDate(row[`${CUBE}.starts_at.week`]) }),
  );

  return (
    <Bar
      data={{
        labels,
        datasets: [
          {
            label: t('SHIFT_REPORTS_FILLED_SLOTS'),
            data: rows.map(row => num(row[`${CUBE}.filled_slots`])),
            backgroundColor: FILLED_COLOR,
            borderColor: '#ffffff',
            borderWidth: { top: 2, bottom: 0, left: 0, right: 0 },
            borderSkipped: false,
          },
          {
            label: t('SHIFT_REPORTS_OPEN_SLOTS'),
            data: rows.map(row => num(row[`${CUBE}.open_slots`])),
            backgroundColor: OPEN_COLOR,
            borderRadius: { topLeft: 4, topRight: 4 },
            borderSkipped: false,
          },
        ],
      }}
      options={{
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        scales: {
          x: { stacked: true, grid: { display: false } },
          y: { stacked: true, beginAtZero: true, grid: { color: '#f0f0f0' }, ticks: { precision: 0 } },
        },
        plugins: {
          legend: { position: 'top', labels: { usePointStyle: true } },
          tooltip: {
            callbacks: {
              footer: items => {
                const rate = rows[items[0]?.dataIndex ?? 0]?.[`${CUBE}.fill_rate`];
                return rate === null || rate === undefined
                  ? ''
                  : String(t('SHIFT_REPORTS_FILL_RATE_VALUE', { rate: Math.round(num(rate)) }));
              },
            },
          },
        },
      }}
    />
  );
}
