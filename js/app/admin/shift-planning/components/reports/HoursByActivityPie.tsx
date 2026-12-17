import React from 'react';
import { useCubeQuery } from '@cubejs-client/react';
import { Empty, Spin } from 'antd';
import { ArcElement, Chart as ChartJS, Legend, Tooltip } from 'chart.js';
import { Doughnut } from 'react-chartjs-2';
import { useTranslation } from 'react-i18next';
import { useGetShiftActivitiesQuery } from '../../../../api/slice';
import { activityLabel } from '../../utils/activityLabel';
import { reportActivityColor } from './colors';
import { CUBE, ReportFilters, hours, num, shiftQuery } from './query';
import ReportError from './ReportError';

ChartJS.register(ArcElement, Tooltip, Legend);

export default function HoursByActivityPie({ filters }: { filters: ReportFilters }) {
  const { t } = useTranslation();
  const { data: activities } = useGetShiftActivitiesQuery();

  const { resultSet, isLoading, error } = useCubeQuery(
    shiftQuery(filters, {
      measures: [`${CUBE}.worked_hours`],
      dimensions: [`${CUBE}.activity`, `${CUBE}.activity_label`],
      order: { [`${CUBE}.worked_hours`]: 'desc' },
    }),
  );

  if (error) {
    return <ReportError error={error} />;
  }

  if (isLoading || !resultSet) {
    return <Spin />;
  }

  const rows = resultSet
    .tablePivot()
    .map(row => {
      const slug = String(row[`${CUBE}.activity`] ?? '');
      // Prefer the live catalog (translated, renamed), fall back to the label
      // captured at export time for activities that have since been deleted
      const label = activities?.some(a => a.slug === slug)
        ? activityLabel(slug, activities, t)
        : String(row[`${CUBE}.activity_label`] ?? slug);

      return {
        slug,
        label,
        value: num(row[`${CUBE}.worked_hours`]),
        color: reportActivityColor(slug, activities),
      };
    })
    .filter(row => row.value > 0);

  if (rows.length === 0) {
    return <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} />;
  }

  const total = rows.reduce((sum, row) => sum + row.value, 0);
  const share = (value: number) => Math.round((100 * value) / total);

  return (
    <div className="shift-reports__pie">
      <Doughnut
        data={{
          labels: rows.map(row => row.label),
          datasets: [
            {
              data: rows.map(row => row.value),
              backgroundColor: rows.map(row => row.color),
              // 2px surface gap between slices
              borderColor: '#ffffff',
              borderWidth: 2,
            },
          ],
        }}
        options={{
          maintainAspectRatio: false,
          cutout: '55%',
          plugins: {
            legend: {
              position: 'right',
              labels: {
                usePointStyle: true,
                // Identity is never color alone: name, hours and share
                generateLabels: chart =>
                  rows.map((row, index) => ({
                    text: `${row.label} — ${hours(row.value)} (${share(row.value)} %)`,
                    fillStyle: row.color,
                    strokeStyle: row.color,
                    hidden: !chart.getDataVisibility(index),
                    index,
                    pointStyle: 'circle',
                  })),
              },
              onClick: (_event, item, legend) => {
                legend.chart.toggleDataVisibility(item.index!);
                legend.chart.update();
              },
            },
            tooltip: {
              callbacks: {
                label: ctx =>
                  `${ctx.label}: ${hours(ctx.parsed)} (${share(ctx.parsed)} %)`,
              },
            },
          },
        }}
      />
      <div className="shift-reports__pie-total">
        <strong>{hours(total)}</strong>
        <span>{t('SHIFT_REPORTS_TOTAL')}</span>
      </div>
    </div>
  );
}
