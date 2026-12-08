import React from 'react';
import { App, Dropdown, Tooltip } from 'antd';
import type { MenuProps } from 'antd';
import {
  CopyOutlined,
  CheckCircleOutlined,
  FieldTimeOutlined,
  WarningFilled,
} from '@ant-design/icons';
import dayjs from 'dayjs';
import { useTranslation } from 'react-i18next';
import { usePostShiftMutation } from '../../../api/slice';
import { Shift, ShiftActivity } from '../../../api/types';
import { activityColor } from '../utils/shiftTypeColor';
import { activityLabel } from '../utils/activityLabel';
import { wallClockTime } from '../utils/date';

const DATETIME_FORMAT = 'YYYY-MM-DDTHH:mm:ss';

type Props = {
  shift: Shift;
  onClick?: (shift: Shift) => void;
  conflictWith?: Shift;
  activities?: ShiftActivity[];
  /** Show assignee usernames on the card, for views where the row doesn't already imply the user (type/calendar views) */
  showAssignees?: boolean;
  /** Right-click quick actions — only where creating shifts makes sense (dispatcher planning grids) */
  allowDuplicate?: boolean;
};

export default function ShiftCard({
  shift,
  onClick,
  conflictWith,
  activities,
  showAssignees,
  allowDuplicate,
}: Props) {
  const { t } = useTranslation();
  const { message } = App.useApp();
  const [postShift] = usePostShiftMutation();

  const duplicateShift = async (offsetDays: number) => {
    try {
      await postShift({
        activity: shift.activity,
        startsAt: dayjs(shift.startsAt)
          .add(offsetDays, 'day')
          .format(DATETIME_FORMAT),
        endsAt: dayjs(shift.endsAt)
          .add(offsetDays, 'day')
          .format(DATETIME_FORMAT),
        slots: shift.slots,
        breakMinutes: shift.breakMinutes,
        comment: shift.comment,
        requiredSkills: shift.requiredSkills.map(s => s['@id']),
        users: shift.assignments.map(a => a.user['@id']),
      }).unwrap();
      message.success(t('SHIFT_PLANNING_DUPLICATE_SUCCESS'));
    } catch {
      message.error(t('SHIFT_PLANNING_ERROR'));
    }
  };

  const contextMenuItems: MenuProps['items'] = [
    {
      key: 'duplicate-day',
      icon: <CopyOutlined />,
      label: t('SHIFT_PLANNING_DUPLICATE_DAY'),
      onClick: () => duplicateShift(1),
    },
    {
      key: 'duplicate-week',
      icon: <CopyOutlined />,
      label: t('SHIFT_PLANNING_DUPLICATE_WEEK'),
      onClick: () => duplicateShift(7),
    },
  ];

  const card = (
    <div
      className="shift-card"
      style={{ backgroundColor: activityColor(shift.activity, activities) }}
      onClick={e => {
        e.stopPropagation();
        onClick && onClick(shift);
      }}>
      <div className="shift-card__type">
        {activityLabel(shift.activity, activities, t)}
        {shift.assignments.some(a => a.adjustment) && (
          <Tooltip
            title={
              shift.assignments.every(a => a.adjustment?.validatedAt)
                ? t('SHIFT_TIME_TRACKING_STATUS_VALIDATED')
                : t('SHIFT_TIME_REPORT_CARD_TOOLTIP')
            }>
            {shift.assignments.every(a => a.adjustment?.validatedAt) ? (
              <CheckCircleOutlined className="shift-card__adjusted" />
            ) : (
              <FieldTimeOutlined className="shift-card__adjusted" />
            )}
          </Tooltip>
        )}
        {conflictWith && (
          <Tooltip
            title={t('SHIFT_PLANNING_OVERLAP_TOOLTIP', {
              type: activityLabel(conflictWith.activity, activities, t),
              start: wallClockTime(conflictWith.startsAt),
              end: wallClockTime(conflictWith.endsAt),
            })}>
            <WarningFilled className="shift-card__conflict" />
          </Tooltip>
        )}
      </div>
      <div className="shift-card__meta">
        <span>
          {wallClockTime(shift.startsAt)}
          {' - '}
          {wallClockTime(shift.endsAt)}
          {shift.breakMinutes > 0 && (
            <Tooltip
              title={t('SHIFT_PLANNING_BREAK_MINUTES_TOOLTIP', {
                minutes: shift.breakMinutes,
              })}>
              {' '}
              <i className="fa fa-coffee" aria-hidden="true"></i>
            </Tooltip>
          )}
        </span>
        <span
          className={
            shift.assignments.length > shift.slots
              ? 'shift-card__count--over'
              : undefined
          }>
          <i className="fa fa-user" aria-hidden="true"></i>{' '}
          {shift.assignments.length}/{shift.slots}
        </span>
      </div>
      {showAssignees && shift.assignments.length > 0 && (
        <div className="shift-card__assignees">
          {shift.assignments.map(a => a.user.username).join(', ')}
        </div>
      )}
      {shift.requiredSkills.length > 0 && (
        <div className="shift-card__skills">
          {shift.requiredSkills.map(s => (
            <span key={s['@id']} className="shift-card__skill">
              {s.name}
            </span>
          ))}
        </div>
      )}
      {shift.comment && (
        <div className="shift-card__comment" title={shift.comment}>
          {shift.comment}
        </div>
      )}
    </div>
  );

  if (!allowDuplicate) {
    return card;
  }

  return (
    <Dropdown menu={{ items: contextMenuItems }} trigger={['contextMenu']}>
      {card}
    </Dropdown>
  );
}
