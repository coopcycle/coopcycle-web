import React from 'react';
import { useTranslation } from 'react-i18next';
import { HolidayRequest } from '../../../api/types';

type Props = {
  holidayRequest: HolidayRequest;
};

export default function HolidayBar({ holidayRequest }: Props) {
  const { t } = useTranslation();

  const isSickLeave = holidayRequest.type === 'sick_leave';
  const isPending = holidayRequest.status === 'pending';

  let label = t('SHIFT_PLANNING_HOLIDAY');
  if (isSickLeave) {
    label = t('SHIFT_PLANNING_SICK_LEAVE');
  } else if (isPending) {
    label = t('SHIFT_PLANNING_HOLIDAY_PENDING');
  }

  const className = [
    'holiday-bar',
    isSickLeave ? 'holiday-bar--sick-leave' : '',
    isPending ? 'holiday-bar--pending' : '',
  ]
    .filter(Boolean)
    .join(' ');

  return (
    <div className={className} title={holidayRequest.comment || undefined}>
      {label}
    </div>
  );
}
