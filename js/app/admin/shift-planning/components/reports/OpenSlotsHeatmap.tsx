import React from 'react';
import { useCubeQuery } from '@cubejs-client/react';
import { Empty, Spin } from 'antd';
import moment from 'moment';
import { useTranslation } from 'react-i18next';
import { CUBE, ReportFilters, cubeFilters, num, timezone } from './query';
import ReportError from './ReportError';

// Sequential: one hue (the palette's blue), light to dark
const STOPS = [
  [0xee, 0xf5, 0xfd],
  [0x25, 0x7d, 0xe0],
  [0x0b, 0x3d, 0x75],
];

function scale(t: number): string {
  const position = Math.min(1, Math.max(0, t)) * (STOPS.length - 1);
  const index = Math.min(STOPS.length - 2, Math.floor(position));
  const ratio = position - index;
  const [from, to] = [STOPS[index], STOPS[index + 1]];
  const channels = from.map((c, i) => Math.round(c + (to[i] - c) * ratio));

  return `rgb(${channels.join(', ')})`;
}

const HOURS = Array.from({ length: 24 }, (_, hour) => hour);
// ISO order, Monday first
const DAYS = [1, 2, 3, 4, 5, 6, 0];

/**
 * Where understaffing concentrates: for each weekday × hour, the average
 * number of open places over the selected weeks. An open slot counts in every
 * hour its shift covers, not only in the hour it starts.
 */
export default function OpenSlotsHeatmap({ filters }: { filters: ReportFilters }) {
  const { t } = useTranslation();

  const { resultSet, isLoading, error } = useCubeQuery({
    measures: [`${CUBE}.open_slots`],
    dimensions: [`${CUBE}.shift_id`, `${CUBE}.duration_minutes`],
    timeDimensions: [
      {
        dimension: `${CUBE}.starts_at`,
        granularity: 'minute',
        dateRange: [
          filters.range[0].format('YYYY-MM-DD'),
          filters.range[1].format('YYYY-MM-DD'),
        ],
      },
    ],
    // Open slots have no user: an employee filter makes no sense here
    filters: [
      ...cubeFilters(filters, { users: false }),
      { member: `${CUBE}.open_slots`, operator: 'gt', values: ['0'] },
    ],
    timezone,
    limit: 10000,
  });

  if (error) {
    return <ReportError error={error} />;
  }

  if (isLoading || !resultSet) {
    return <Spin />;
  }

  // cells[day][hour] = open place-hours, summed over the range
  const cells: number[][] = Array.from({ length: 7 }, () => new Array<number>(24).fill(0));

  for (const row of resultSet.tablePivot()) {
    const open = num(row[`${CUBE}.open_slots`]);
    const duration = num(row[`${CUBE}.duration_minutes`]);
    // Local wall-clock time, already in the instance timezone
    const start = moment(String(row[`${CUBE}.starts_at.minute`]).slice(0, 19));
    const end = start.clone().add(duration, 'minutes');

    const cursor = start.clone().startOf('hour');
    while (cursor.isBefore(end)) {
      const next = cursor.clone().add(1, 'hour');
      // Fraction of this hour covered by the shift
      const covered =
        (Math.min(end.valueOf(), next.valueOf()) - Math.max(start.valueOf(), cursor.valueOf())) /
        3_600_000;
      cells[cursor.day()][cursor.hour()] += open * covered;
      cursor.add(1, 'hour');
    }
  }

  const weeks = Math.max(1, filters.range[1].diff(filters.range[0], 'day') / 7);
  const averages = cells.map(day => day.map(value => value / weeks));
  const max = Math.max(...averages.flat());

  if (max === 0) {
    return <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description={t('SHIFT_REPORTS_NO_OPEN_SLOTS')} />;
  }

  const weekdays = moment.weekdaysShort();
  const format = (value: number) => value.toLocaleString(undefined, { maximumFractionDigits: 1 });

  return (
    <div className="shift-reports__heatmap">
      <table>
        <thead>
          <tr>
            <th />
            {HOURS.map(hour => (
              <th key={hour} scope="col">
                {hour % 3 === 0 ? hour : ''}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {DAYS.map(day => (
            <tr key={day}>
              <th scope="row">{weekdays[day]}</th>
              {HOURS.map(hour => {
                const value = averages[day][hour];
                const background = value > 0 ? scale(value / max) : undefined;
                return (
                  <td
                    key={hour}
                    style={{ background }}
                    title={t('SHIFT_REPORTS_HEATMAP_CELL', {
                      day: weekdays[day],
                      hour: `${hour}h–${hour + 1}h`,
                      value: format(value),
                    })}
                  />
                );
              })}
            </tr>
          ))}
        </tbody>
      </table>
      <div className="shift-reports__heatmap-legend">
        <span>0</span>
        <span
          className="shift-reports__heatmap-ramp"
          style={{
            background: `linear-gradient(to right, ${scale(0)}, ${scale(0.5)}, ${scale(1)})`,
          }}
        />
        <span>{format(max)}</span>
        <span className="shift-reports__muted">{t('SHIFT_REPORTS_HEATMAP_LEGEND')}</span>
      </div>
    </div>
  );
}
