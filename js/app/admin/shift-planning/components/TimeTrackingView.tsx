import React, { useEffect, useMemo, useState } from 'react';
import {
  Alert,
  App,
  Button,
  Empty,
  Input,
  InputNumber,
  Modal,
  Space,
  Spin,
  Table,
  Tag,
  TimePicker,
  Tooltip,
} from 'antd';
import type { ColumnsType } from 'antd/es/table';
import { CheckOutlined, EditOutlined } from '@ant-design/icons';
import dayjs, { Dayjs } from 'dayjs';
import { useTranslation } from 'react-i18next';
import {
  useGetShiftActivitiesQuery,
  useGetShiftTimeTrackingQuery,
  useValidateShiftTimeMutation,
} from '../../../api/slice';
import { TimeTrackingEntry, TimeTrackingStatus } from '../../../api/types';
import { wallClock, wallClockTime } from '../utils/date';
import { activityLabel } from '../utils/activityLabel';

// Clock-in later than this (minutes) after the planned start is flagged
const LATE_TOLERANCE = 5;

const STATUS_COLORS: Record<TimeTrackingStatus, string> = {
  upcoming: 'default',
  missing: 'red',
  open: 'processing',
  pending: 'orange',
  reported: 'gold',
  validated: 'green',
};

const formatMinutes = (minutes: number): string => {
  const sign = minutes < 0 ? '-' : '';
  const abs = Math.abs(minutes);
  return `${sign}${Math.floor(abs / 60)}h${String(abs % 60).padStart(2, '0')}`;
};

const toPicker = (iso: string): Dayjs => dayjs(wallClock(iso));

type Props = {
  weekStart: Dayjs;
};

/**
 * Planned shifts vs the couriers' clock-in/clock-out (duty sessions from the
 * app), with the validate action that turns the clock times into the worked
 * time used by payroll and compliance.
 */
export default function TimeTrackingView({ weekStart }: Props) {
  const { t } = useTranslation();
  const { message } = App.useApp();

  const week = weekStart.format('YYYY-MM-DD');
  const { data, isFetching } = useGetShiftTimeTrackingQuery(
    { week },
    // Clock-ins happen while the dispatcher looks at the page
    { pollingInterval: 60000 },
  );
  const { data: activities } = useGetShiftActivitiesQuery();
  const [validateShiftTime, { isLoading: isValidating }] =
    useValidateShiftTimeMutation();

  const [selected, setSelected] = useState<number[]>([]);
  const [editing, setEditing] = useState<TimeTrackingEntry | null>(null);

  useEffect(() => setSelected([]), [week]);

  const entries = useMemo(() => data?.entries ?? [], [data]);

  const validate = async (
    lines: Parameters<typeof validateShiftTime>[0]['entries'],
  ) => {
    try {
      await validateShiftTime({ entries: lines }).unwrap();
      message.success(
        t('SHIFT_TIME_TRACKING_VALIDATED_COUNT', { count: lines.length }),
      );
      setSelected([]);
      return true;
    } catch (e) {
      message.error(t('SHIFT_PLANNING_ERROR'));
      return false;
    }
  };

  const canValidateAsIs = (entry: TimeTrackingEntry) =>
    entry.status === 'pending';

  const columns: ColumnsType<TimeTrackingEntry> = [
    {
      title: t('SHIFT_TIME_TRACKING_DAY'),
      key: 'day',
      render: (_, entry) =>
        dayjs(wallClock(entry.plannedStartsAt)).format('ddd D MMM'),
    },
    {
      title: t('SHIFT_TIME_TRACKING_COURIER'),
      key: 'courier',
      render: (_, entry) => (
        <>
          <strong>{entry.username}</strong>
          {entry.fullName && entry.fullName.trim() && (
            <div className="text-muted">{entry.fullName}</div>
          )}
        </>
      ),
    },
    {
      title: t('SHIFT_TIME_TRACKING_ACTIVITY'),
      key: 'activity',
      render: (_, entry) => activityLabel(entry.activity, activities, t),
    },
    {
      title: t('SHIFT_TIME_TRACKING_PLANNED'),
      key: 'planned',
      render: (_, entry) =>
        `${wallClockTime(entry.plannedStartsAt)} – ${wallClockTime(entry.plannedEndsAt)}`,
    },
    {
      title: t('SHIFT_TIME_TRACKING_CLOCK_IN'),
      key: 'clockIn',
      render: (_, entry) =>
        entry.clockIn ? (
          <Space size={4}>
            {wallClockTime(entry.clockIn)}
            {entry.startDeltaMinutes !== null &&
              entry.startDeltaMinutes !== 0 && (
                <Tag
                  color={
                    entry.startDeltaMinutes > LATE_TOLERANCE ? 'red' : undefined
                  }
                  bordered={false}>
                  {entry.startDeltaMinutes > 0 ? '+' : ''}
                  {entry.startDeltaMinutes} min
                </Tag>
              )}
          </Space>
        ) : (
          '—'
        ),
    },
    {
      title: t('SHIFT_TIME_TRACKING_CLOCK_OUT'),
      key: 'clockOut',
      render: (_, entry) =>
        entry.clockOut ? (
          <Space size={4}>
            {wallClockTime(entry.clockOut)}
            {entry.endDeltaMinutes !== null && entry.endDeltaMinutes !== 0 && (
              <Tag bordered={false}>
                {entry.endDeltaMinutes > 0 ? '+' : ''}
                {entry.endDeltaMinutes} min
              </Tag>
            )}
          </Space>
        ) : entry.status === 'open' ? (
          <Tag color="processing">{t('SHIFT_TIME_TRACKING_ON_DUTY')}</Tag>
        ) : (
          '—'
        ),
    },
    {
      title: t('SHIFT_TIME_TRACKING_WORKED'),
      key: 'worked',
      render: (_, entry) => {
        const worked = entry.adjustment
          ? dayjs(wallClock(entry.adjustment.endsAt)).diff(
              dayjs(wallClock(entry.adjustment.startsAt)),
              'minute',
            ) - entry.adjustment.breakMinutes
          : entry.workedMinutes;
        const delta = worked - entry.plannedMinutes;
        return (
          <Tooltip
            title={
              entry.gapMinutes > 0
                ? t('SHIFT_TIME_TRACKING_OFF_DUTY_GAP', {
                    minutes: entry.gapMinutes,
                  })
                : undefined
            }>
            <span>
              {formatMinutes(worked)} / {formatMinutes(entry.plannedMinutes)}
              {entry.status !== 'missing' &&
                entry.status !== 'upcoming' &&
                delta !== 0 && (
                  <Tag
                    style={{ marginLeft: 4 }}
                    color={delta > 0 ? 'orange' : 'blue'}
                    bordered={false}>
                    {delta > 0 ? '+' : ''}
                    {formatMinutes(delta)}
                  </Tag>
                )}
            </span>
          </Tooltip>
        );
      },
    },
    {
      title: t('SHIFT_TIME_TRACKING_STATUS'),
      key: 'status',
      render: (_, entry) => (
        <Tooltip
          title={
            entry.status === 'validated' && entry.adjustment?.validatedBy
              ? t('SHIFT_TIME_TRACKING_VALIDATED_BY', {
                  username: entry.adjustment.validatedBy,
                })
              : undefined
          }>
          <Tag color={STATUS_COLORS[entry.status]}>
            {t(`SHIFT_TIME_TRACKING_STATUS_${entry.status.toUpperCase()}`)}
          </Tag>
        </Tooltip>
      ),
    },
    {
      key: 'actions',
      align: 'right',
      render: (_, entry) => (
        <Space>
          {canValidateAsIs(entry) && (
            <Button
              size="small"
              type="primary"
              icon={<CheckOutlined />}
              loading={isValidating}
              onClick={() => validate([{ assignment: entry.assignment }])}>
              {t('SHIFT_TIME_TRACKING_VALIDATE')}
            </Button>
          )}
          {entry.status !== 'upcoming' && (
            <Tooltip title={t('SHIFT_TIME_TRACKING_EDIT_VALIDATE')}>
              <Button
                size="small"
                icon={<EditOutlined />}
                aria-label={t('SHIFT_TIME_TRACKING_EDIT_VALIDATE')}
                onClick={() => setEditing(entry)}
              />
            </Tooltip>
          )}
        </Space>
      ),
    },
  ];

  const pendingCount = entries.filter(canValidateAsIs).length;

  return (
    <div className="shift-planning__time-tracking">
      {data && !data.enabled && (
        <Alert
          type="info"
          showIcon
          style={{ marginBottom: 12 }}
          message={t('SHIFT_TIME_TRACKING_DISABLED')}
        />
      )}
      <div className="shift-planning__toolbar">
        <span className="text-muted">
          {t('SHIFT_TIME_TRACKING_PENDING_COUNT', { count: pendingCount })}
        </span>
        <Button
          type="primary"
          icon={<CheckOutlined />}
          disabled={selected.length === 0}
          loading={isValidating}
          onClick={() =>
            validate(selected.map(assignment => ({ assignment })))
          }>
          {t('SHIFT_TIME_TRACKING_VALIDATE_SELECTED', {
            count: selected.length,
          })}
        </Button>
      </div>
      <Spin spinning={isFetching && !data}>
        <Table<TimeTrackingEntry>
          rowKey="assignment"
          size="small"
          pagination={false}
          dataSource={entries}
          columns={columns}
          locale={{
            emptyText: <Empty description={t('SHIFT_TIME_TRACKING_EMPTY')} />,
          }}
          rowSelection={{
            selectedRowKeys: selected,
            onChange: keys => setSelected(keys as number[]),
            getCheckboxProps: entry => ({ disabled: !canValidateAsIs(entry) }),
          }}
        />
      </Spin>
      <ValidateTimeModal
        entry={editing}
        loading={isValidating}
        onClose={() => setEditing(null)}
        onValidate={async line => {
          if (await validate([line])) {
            setEditing(null);
          }
        }}
      />
    </div>
  );
}

type ValidateLine = {
  assignment: number;
  startsAt: string;
  endsAt: string;
  breakMinutes: number;
  comment: string | null;
};

/**
 * Correct the clock times (forgotten clock-out, …) then validate.
 */
function ValidateTimeModal({
  entry,
  loading,
  onClose,
  onValidate,
}: {
  entry: TimeTrackingEntry | null;
  loading: boolean;
  onClose: () => void;
  onValidate: (line: ValidateLine) => void;
}) {
  const { t } = useTranslation();

  const [start, setStart] = useState<Dayjs | null>(null);
  const [end, setEnd] = useState<Dayjs | null>(null);
  const [breakMinutes, setBreakMinutes] = useState(0);
  const [comment, setComment] = useState('');

  useEffect(() => {
    if (!entry) {
      return;
    }
    // Prefill: existing worked time, else clock times, else the plan
    const adj = entry.adjustment;
    setStart(toPicker(adj?.startsAt ?? entry.clockIn ?? entry.plannedStartsAt));
    setEnd(toPicker(adj?.endsAt ?? entry.clockOut ?? entry.plannedEndsAt));
    setBreakMinutes(
      adj?.breakMinutes ??
        Math.max(entry.gapMinutes, entry.plannedBreakMinutes),
    );
    setComment(adj?.comment ?? '');
  }, [entry]);

  if (!entry) {
    return null;
  }

  const date = entry.plannedStartsAt.slice(0, 10);
  const startAt = start ? dayjs(`${date}T${start.format('HH:mm')}:00`) : null;
  // A clock-out earlier than the clock-in means after midnight
  let endAt = end ? dayjs(`${date}T${end.format('HH:mm')}:00`) : null;
  if (startAt && endAt && !endAt.isAfter(startAt)) {
    endAt = endAt.add(1, 'day');
  }

  return (
    <Modal
      open
      title={t('SHIFT_TIME_TRACKING_EDIT_TITLE', {
        username: entry.username,
        date: dayjs(date).format('ddd D MMM'),
      })}
      onCancel={onClose}
      footer={[
        <Button key="cancel" onClick={onClose}>
          {t('SHIFT_PLANNING_CANCEL')}
        </Button>,
        <Button
          key="validate"
          type="primary"
          icon={<CheckOutlined />}
          disabled={!startAt || !endAt}
          loading={loading}
          onClick={() =>
            startAt &&
            endAt &&
            onValidate({
              assignment: entry.assignment,
              startsAt: startAt.format('YYYY-MM-DDTHH:mm:00'),
              endsAt: endAt.format('YYYY-MM-DDTHH:mm:00'),
              breakMinutes,
              comment: comment || null,
            })
          }>
          {t('SHIFT_TIME_TRACKING_VALIDATE')}
        </Button>,
      ]}>
      <p className="text-muted">
        {t('SHIFT_TIME_REPORT_PLANNED', {
          start: wallClockTime(entry.plannedStartsAt),
          end: wallClockTime(entry.plannedEndsAt),
          break: entry.plannedBreakMinutes,
        })}
      </p>
      {entry.sessions.length > 0 && (
        <p className="text-muted">
          {t('SHIFT_TIME_TRACKING_SESSIONS')}{' '}
          {entry.sessions
            .map(
              s =>
                `${wallClockTime(s.startedAt)} – ${
                  s.endedAt ? wallClockTime(s.endedAt) : '…'
                }`,
            )
            .join(', ')}
        </p>
      )}
      <div className="report-time-modal__row">
        <span>{t('SHIFT_TIME_REPORT_WORKED')}</span>
        <span>
          <TimePicker
            format="HH:mm"
            minuteStep={1}
            allowClear={false}
            value={start}
            onChange={setStart}
          />
          {' — '}
          <TimePicker
            format="HH:mm"
            minuteStep={1}
            allowClear={false}
            value={end}
            onChange={setEnd}
          />
        </span>
      </div>
      <div className="report-time-modal__row">
        <span>{t('SHIFT_PLANNING_BREAK_MINUTES')}</span>
        <InputNumber
          min={0}
          step={5}
          value={breakMinutes}
          onChange={v => setBreakMinutes(v ?? 0)}
          addonAfter={t('SHIFT_COMPLIANCE_UNIT_min')}
        />
      </div>
      <Input.TextArea
        rows={2}
        placeholder={t('SHIFT_TIME_REPORT_COMMENT_PLACEHOLDER')}
        value={comment}
        onChange={e => setComment(e.target.value)}
      />
    </Modal>
  );
}
