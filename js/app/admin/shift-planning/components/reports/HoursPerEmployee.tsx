import React, { useMemo } from 'react';
import { useCubeQuery } from '@cubejs-client/react';
import { Button, Empty, Segmented, Space, Spin, Table } from 'antd';
import { DownloadOutlined } from '@ant-design/icons';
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
import { useGetShiftActivitiesQuery } from '../../../../api/slice';
import { activityLabel } from '../../utils/activityLabel';
import { reportActivityColor } from './colors';
import { CUBE, ReportFilters, hours, num, shiftQuery } from './query';
import ReportError from './ReportError';

ChartJS.register(BarElement, CategoryScale, Legend, LinearScale, Tooltip);

type EmployeeRow = {
  user: string;
  planned: number;
  worked: number;
  overtime: number;
  shifts: number;
};

const ROW_HEIGHT = 28;

function toCsv(rows: EmployeeRow[], headers: string[]): string {
  const escape = (value: string | number) =>
    /[",\n]/.test(String(value)) ? `"${String(value).replace(/"/g, '""')}"` : String(value);

  return [
    headers.map(escape).join(','),
    ...rows.map(row =>
      [row.user, row.planned, row.worked, row.overtime, row.shifts]
        .map(value => escape(typeof value === 'number' ? Math.round(value * 100) / 100 : value))
        .join(','),
    ),
  ].join('\n');
}

export default function HoursPerEmployee({ filters }: { filters: ReportFilters }) {
  const { t } = useTranslation();
  const { data: activities } = useGetShiftActivitiesQuery();
  const [mode, setMode] = React.useState<'chart' | 'table'>('chart');

  const byActivity = useCubeQuery(
    shiftQuery(filters, {
      measures: [`${CUBE}.worked_hours`],
      dimensions: [`${CUBE}.user`, `${CUBE}.activity`, `${CUBE}.activity_label`],
    }),
  );

  const totals = useCubeQuery(
    shiftQuery(filters, {
      measures: [
        `${CUBE}.planned_hours`,
        `${CUBE}.worked_hours`,
        `${CUBE}.overtime_hours`,
        `${CUBE}.shift_count`,
      ],
      dimensions: [`${CUBE}.user`],
      order: { [`${CUBE}.worked_hours`]: 'desc' },
    }),
  );

  const employees: EmployeeRow[] = useMemo(
    () =>
      (totals.resultSet?.tablePivot() ?? [])
        // Open slots have no user
        .filter(row => row[`${CUBE}.user`])
        .map(row => ({
          user: String(row[`${CUBE}.user`]),
          planned: num(row[`${CUBE}.planned_hours`]),
          worked: num(row[`${CUBE}.worked_hours`]),
          overtime: num(row[`${CUBE}.overtime_hours`]),
          shifts: num(row[`${CUBE}.shift_count`]),
        })),
    [totals.resultSet],
  );

  const error = byActivity.error || totals.error;
  if (error) {
    return <ReportError error={error} />;
  }

  if (byActivity.isLoading || totals.isLoading || !byActivity.resultSet || !totals.resultSet) {
    return <Spin />;
  }

  if (employees.length === 0) {
    return <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} />;
  }

  const users = employees.map(e => e.user);

  // One dataset per activity, stacked; in catalog order so that the stack
  // order (and colors) never depend on the filters
  const cells = byActivity.resultSet.tablePivot().filter(row => row[`${CUBE}.user`]);
  const slugs = Array.from(new Set(cells.map(row => String(row[`${CUBE}.activity`]))));
  const catalogIndex = (slug: string) => {
    const index = activities?.findIndex(a => a.slug === slug) ?? -1;
    return index >= 0 ? index : Number.MAX_SAFE_INTEGER;
  };
  slugs.sort((a, b) => catalogIndex(a) - catalogIndex(b));

  const datasets = slugs.map(slug => {
    const label = activities?.some(a => a.slug === slug)
      ? activityLabel(slug, activities, t)
      : String(cells.find(row => row[`${CUBE}.activity`] === slug)?.[`${CUBE}.activity_label`] ?? slug);

    return {
      label,
      data: users.map(user =>
        num(
          cells.find(row => row[`${CUBE}.user`] === user && row[`${CUBE}.activity`] === slug)?.[
            `${CUBE}.worked_hours`
          ],
        ),
      ),
      backgroundColor: reportActivityColor(slug, activities),
      // 2px surface gap between stacked segments
      borderColor: '#ffffff',
      borderWidth: { left: 0, right: 2, top: 0, bottom: 0 },
      borderSkipped: false as const,
    };
  });

  const headers = [
    t('SHIFT_REPORTS_EMPLOYEE'),
    t('SHIFT_REPORTS_PLANNED'),
    t('SHIFT_REPORTS_WORKED'),
    t('SHIFT_REPORTS_OVERTIME'),
    t('SHIFT_REPORTS_SHIFTS'),
  ];

  const download = () => {
    const blob = new Blob([toCsv(employees, headers)], { type: 'text/csv;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `shift-hours-${filters.range[0].format('YYYY-MM-DD')}-${filters.range[1].format('YYYY-MM-DD')}.csv`;
    link.click();
    URL.revokeObjectURL(url);
  };

  return (
    <div>
      <Space className="shift-reports__card-toolbar">
        <Segmented
          size="small"
          value={mode}
          onChange={value => setMode(value as 'chart' | 'table')}
          options={[
            { label: t('SHIFT_REPORTS_VIEW_CHART'), value: 'chart' },
            { label: t('SHIFT_REPORTS_VIEW_TABLE'), value: 'table' },
          ]}
        />
        <Button size="small" icon={<DownloadOutlined />} onClick={download}>
          CSV
        </Button>
      </Space>
      {mode === 'chart' ? (
        <div style={{ height: Math.max(160, users.length * ROW_HEIGHT + 60) }}>
          <Bar
            data={{ labels: users, datasets }}
            options={{
              indexAxis: 'y',
              maintainAspectRatio: false,
              interaction: { mode: 'index', intersect: false, axis: 'y' },
              scales: {
                x: {
                  stacked: true,
                  beginAtZero: true,
                  grid: { color: '#f0f0f0' },
                  ticks: { callback: value => `${value} h` },
                },
                y: { stacked: true, grid: { display: false } },
              },
              plugins: {
                legend: { position: 'top', labels: { usePointStyle: true } },
                tooltip: {
                  filter: item => (item.parsed.x ?? 0) > 0,
                  callbacks: {
                    label: ctx => `${ctx.dataset.label}: ${hours(ctx.parsed.x ?? 0)}`,
                    footer: items => {
                      const employee = employees[items[0]?.dataIndex ?? 0];
                      return employee
                        ? `${t('SHIFT_REPORTS_WORKED')}: ${hours(employee.worked)} · ${t('SHIFT_REPORTS_PLANNED')}: ${hours(employee.planned)}`
                        : '';
                    },
                  },
                },
              },
            }}
          />
        </div>
      ) : (
        <Table<EmployeeRow>
          size="small"
          rowKey="user"
          dataSource={employees}
          pagination={employees.length > 20 ? { pageSize: 20 } : false}
          columns={[
            {
              title: headers[0],
              dataIndex: 'user',
              sorter: (a, b) => a.user.localeCompare(b.user),
            },
            {
              title: headers[1],
              dataIndex: 'planned',
              align: 'right',
              render: hours,
              sorter: (a, b) => a.planned - b.planned,
            },
            {
              title: headers[2],
              dataIndex: 'worked',
              align: 'right',
              render: hours,
              defaultSortOrder: 'descend',
              sorter: (a, b) => a.worked - b.worked,
            },
            {
              title: headers[3],
              dataIndex: 'overtime',
              align: 'right',
              render: (value: number) => (value > 0 ? `+${hours(value)}` : hours(value)),
              sorter: (a, b) => a.overtime - b.overtime,
            },
            {
              title: headers[4],
              dataIndex: 'shifts',
              align: 'right',
              sorter: (a, b) => a.shifts - b.shifts,
            },
          ]}
        />
      )}
    </div>
  );
}
