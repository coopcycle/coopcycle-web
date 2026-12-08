import React, { useMemo, useState } from 'react';
import cube from '@cubejs-client/core';
import { CubeProvider, useCubeQuery } from '@cubejs-client/react';
import { Alert, Card, Col, DatePicker, Row, Select, Space } from 'antd';
import dayjs, { Dayjs } from 'dayjs';
import { useTranslation } from 'react-i18next';
import { useGetShiftActivitiesQuery } from '../../../../api/slice';
import { activityDisplayLabel } from '../../utils/activityLabel';
import { CUBE, ReportFilters, cubeFilters, startsAt, timezone } from './query';
import KpiTiles from './KpiTiles';
import HoursByActivityPie from './HoursByActivityPie';
import PlannedVsWorkedChart from './PlannedVsWorkedChart';
import HoursPerEmployee from './HoursPerEmployee';
import FillRateChart from './FillRateChart';
import OpenSlotsHeatmap from './OpenSlotsHeatmap';
import DeliveriesPerHourChart from './DeliveriesPerHourChart';

// The Cube.js token and URL are rendered on the React root by the controller
const root = document.getElementById('react-root');
const cubeApiUrl = root?.dataset.cubeApiUrl;
const cubeToken = root?.dataset.cubeToken;

function EmployeeSelect({
  filters,
  value,
  onChange,
}: {
  filters: ReportFilters;
  value: string[];
  onChange: (value: string[]) => void;
}) {
  const { t } = useTranslation();

  // Employees who worked in the range: the options follow the data rather
  // than the user list, so every option yields a non-empty report
  const { resultSet, isLoading } = useCubeQuery({
    dimensions: [`${CUBE}.user`],
    timeDimensions: [startsAt(filters)],
    filters: [
      ...cubeFilters(filters, { users: false }),
      { member: `${CUBE}.user`, operator: 'set' },
    ],
    order: { [`${CUBE}.user`]: 'asc' },
    timezone,
  });

  const options = (resultSet?.tablePivot() ?? []).map(row => ({
    value: String(row[`${CUBE}.user`]),
    label: String(row[`${CUBE}.user`]),
  }));

  return (
    <Select
      mode="multiple"
      allowClear
      loading={isLoading}
      style={{ minWidth: 220 }}
      placeholder={t('SHIFT_REPORTS_ALL_EMPLOYEES')}
      value={value}
      onChange={onChange}
      options={options}
      maxTagCount="responsive"
    />
  );
}

function Reports() {
  const { t } = useTranslation();
  const { data: activities } = useGetShiftActivitiesQuery();

  const [filters, setFilters] = useState<ReportFilters>(() => ({
    // The last four full weeks
    range: [
      dayjs().startOf('isoWeek').subtract(4, 'week'),
      dayjs().startOf('isoWeek').subtract(1, 'day'),
    ],
    activities: [],
    users: [],
  }));

  return (
    <div className="shift-reports">
      <Space wrap className="shift-reports__filters">
        <DatePicker.RangePicker
          allowClear={false}
          value={filters.range}
          onChange={range => {
            if (range?.[0] && range?.[1]) {
              setFilters({ ...filters, range: [range[0], range[1]] as [Dayjs, Dayjs] });
            }
          }}
          presets={[
            {
              label: t('SHIFT_REPORTS_PRESET_LAST_4_WEEKS'),
              value: [dayjs().startOf('isoWeek').subtract(4, 'week'), dayjs().startOf('isoWeek').subtract(1, 'day')],
            },
            {
              label: t('SHIFT_REPORTS_PRESET_THIS_MONTH'),
              value: [dayjs().startOf('month'), dayjs().endOf('month')],
            },
            {
              label: t('SHIFT_REPORTS_PRESET_LAST_MONTH'),
              value: [dayjs().subtract(1, 'month').startOf('month'), dayjs().subtract(1, 'month').endOf('month')],
            },
            {
              label: t('SHIFT_REPORTS_PRESET_LAST_3_MONTHS'),
              value: [dayjs().subtract(3, 'month').startOf('month'), dayjs().subtract(1, 'month').endOf('month')],
            },
          ]}
        />
        <Select
          mode="multiple"
          allowClear
          style={{ minWidth: 220 }}
          placeholder={t('SHIFT_REPORTS_ALL_ACTIVITIES')}
          value={filters.activities}
          onChange={value => setFilters({ ...filters, activities: value })}
          options={(activities ?? []).map(activity => ({
            value: activity.slug,
            label: activityDisplayLabel(activity, t),
          }))}
          maxTagCount="responsive"
        />
        <EmployeeSelect
          filters={filters}
          value={filters.users}
          onChange={users => setFilters({ ...filters, users })}
        />
      </Space>

      <KpiTiles filters={filters} />

      <Row gutter={[16, 16]} className="shift-reports__grid">
        <Col xs={24} xl={10}>
          <Card size="small" title={t('SHIFT_REPORTS_HOURS_BY_ACTIVITY')}>
            <div className="shift-reports__chart">
              <HoursByActivityPie filters={filters} />
            </div>
          </Card>
        </Col>
        <Col xs={24} xl={14}>
          <Card size="small" title={t('SHIFT_REPORTS_PLANNED_VS_WORKED')}>
            <div className="shift-reports__chart">
              <PlannedVsWorkedChart filters={filters} />
            </div>
          </Card>
        </Col>
        <Col xs={24}>
          <Card size="small" title={t('SHIFT_REPORTS_HOURS_PER_EMPLOYEE')}>
            <HoursPerEmployee filters={filters} />
          </Card>
        </Col>
        <Col xs={24} xl={12}>
          <Card size="small" title={t('SHIFT_REPORTS_FILL_RATE_BY_WEEK')}>
            <div className="shift-reports__chart">
              <FillRateChart filters={filters} />
            </div>
          </Card>
        </Col>
        <Col xs={24} xl={12}>
          <Card size="small" title={t('SHIFT_REPORTS_OPEN_SLOTS_HEATMAP')}>
            <OpenSlotsHeatmap filters={filters} />
          </Card>
        </Col>
        <Col xs={24}>
          <Card
            size="small"
            title={t('SHIFT_REPORTS_DELIVERIES_PER_HOUR')}
            extra={<span className="shift-reports__muted">{t('SHIFT_REPORTS_DELIVERIES_PER_HOUR_HELP')}</span>}>
            <div className="shift-reports__chart">
              <DeliveriesPerHourChart filters={filters} />
            </div>
          </Card>
        </Col>
      </Row>

      <p className="shift-reports__muted">{t('SHIFT_REPORTS_FRESHNESS')}</p>
    </div>
  );
}

export default function ReportsView() {
  const { t } = useTranslation();

  const cubeApi = useMemo(
    () => (cubeApiUrl && cubeToken ? cube(cubeToken, { apiUrl: cubeApiUrl }) : null),
    [],
  );

  if (!cubeApi) {
    return <Alert type="warning" showIcon message={t('SHIFT_REPORTS_UNAVAILABLE')} />;
  }

  return (
    <CubeProvider cubeApi={cubeApi}>
      <Reports />
    </CubeProvider>
  );
}
