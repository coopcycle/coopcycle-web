import React from 'react';
import { useCubeQuery } from '@cubejs-client/react';
import { Card, Col, Row, Statistic, Tooltip } from 'antd';
import { InfoCircleOutlined } from '@ant-design/icons';
import { useTranslation } from 'react-i18next';
import { CUBE, ReportFilters, num, shiftQuery } from './query';
import ReportError from './ReportError';

export default function KpiTiles({ filters }: { filters: ReportFilters }) {
  const { t } = useTranslation();

  const { resultSet, isLoading, error } = useCubeQuery(
    shiftQuery(filters, {
      measures: [
        `${CUBE}.worked_hours`,
        `${CUBE}.planned_hours`,
        `${CUBE}.overtime_hours`,
        `${CUBE}.fill_rate`,
        `${CUBE}.active_users`,
      ],
    }),
  );

  if (error) {
    return <ReportError error={error} />;
  }

  const row = resultSet?.tablePivot()[0] ?? {};
  const value = (measure: string) => num(row[`${CUBE}.${measure}`]);

  const tiles = [
    { title: t('SHIFT_REPORTS_WORKED'), value: value('worked_hours'), suffix: 'h', precision: 1 },
    { title: t('SHIFT_REPORTS_PLANNED'), value: value('planned_hours'), suffix: 'h', precision: 1 },
    { title: t('SHIFT_REPORTS_OVERTIME'), value: value('overtime_hours'), suffix: 'h', precision: 1 },
    { title: t('SHIFT_REPORTS_FILL_RATE'), value: value('fill_rate'), suffix: '%', precision: 0 },
    {
      title: (
        <span>
          {t('SHIFT_REPORTS_ACTIVE_USERS')}{' '}
          <Tooltip title={t('SHIFT_REPORTS_ACTIVE_USERS_HELP')}>
            <InfoCircleOutlined />
          </Tooltip>
        </span>
      ),
      value: value('active_users'),
      precision: 0,
    },
  ];

  return (
    <Row gutter={[16, 16]}>
      {tiles.map((tile, index) => (
        <Col key={index} xs={12} md={8} xl={4} flex="auto">
          <Card size="small">
            <Statistic loading={isLoading} {...tile} />
          </Card>
        </Col>
      ))}
    </Row>
  );
}
