import moment from 'moment'
import 'moment-timezone'

import { MINUTES_PER_DAY } from './geometry'

/**
 * Where the timeline's day starts.
 *
 * Anchored to the tenant's timezone rather than the browser's, so a dispatcher
 * sitting somewhere else still sees the coop's day. `moment` is pinned to the
 * tenant timezone globally (js/app/common.js -> moment.tz.setDefault), but that
 * runs on DOMContentLoaded while the dashboard parses its date at module scope,
 * and the order of the two bundles is not guaranteed -- so the zone is named
 * here explicitly rather than trusted to be the default. Same reasoning, and
 * the same shape, as isInDateRange in redux/utils.js.
 */
export function dayStartOf(date: moment.Moment | string, timezone: string): moment.Moment {
  return moment.tz(moment(date).format('YYYY-MM-DD'), timezone).startOf('day')
}

/**
 * Minutes from the start of the shown day.
 *
 * Deliberately not clamped: a window may legitimately open before the day or
 * close after it, and the renderer clamps it to the visible range so it shows
 * as running off the edge rather than disappearing.
 */
export function minutesFrom(dayStart: moment.Moment, iso: string): number {
  return moment(iso).diff(dayStart, 'minutes')
}

/** The reverse, as an ISO string carrying its offset, which PHP parses as-is. */
export function minutesToIso(dayStart: moment.Moment, minutes: number): string {
  return dayStart.clone().add(minutes, 'minutes').format()
}

export type Span = { start: number; end: number }

export type TimedTask = {
  after?: string
  before?: string
  doneAfter?: string
  doneBefore?: string
}

/**
 * A task's time window, in minutes from the start of the shown day.
 *
 * `after`/`before` are the canonical names; `doneAfter`/`doneBefore` are the
 * legacy ones the API still emits alongside them, and which some of the older
 * dashboard code reads. Null when the task carries neither, so a malformed task
 * is left off the timeline rather than drawn at midnight.
 */
export function taskSpan(task: TimedTask, dayStart: moment.Moment): Span | null {
  const after = task.after ?? task.doneAfter
  const before = task.before ?? task.doneBefore

  if (!after || !before) {
    return null
  }

  return {
    start: minutesFrom(dayStart, after),
    end: minutesFrom(dayStart, before),
  }
}

/** A shift's hours, in minutes from the start of the shown day. */
export function shiftSpan(
  shift: { startsAt: string; endsAt: string },
  dayStart: moment.Moment,
): Span {
  return {
    start: minutesFrom(dayStart, shift.startsAt),
    end: minutesFrom(dayStart, shift.endsAt),
  }
}

/** The smallest span covering all of them, or null when there are none. */
export function unionSpan(spans: Span[]): Span | null {
  if (spans.length === 0) {
    return null
  }

  return {
    start: Math.min(...spans.map(s => s.start)),
    end: Math.max(...spans.map(s => s.end)),
  }
}

/**
 * Where "now" sits, or null when the day shown is not the day happening.
 *
 * Measured as an offset from the tenant's midnight rather than by comparing
 * calendar days: `isSame(dayStart, 'day')` would compare them in the browser's
 * own zone, so a dispatcher a few hours either side of the coop would lose the
 * cursor for part of the day.
 */
export function nowMinutes(dayStart: moment.Moment): number | null {
  const minutes = moment().diff(dayStart, 'minutes')

  if (minutes < 0 || minutes >= MINUTES_PER_DAY) {
    return null
  }

  return minutes
}

export function formatMinutes(dayStart: moment.Moment, minutes: number): string {
  return dayStart.clone().add(minutes, 'minutes').format('LT')
}

/** Keeps a whole span inside the day when it is dragged about. */
export function clampSpanToDay(span: Span): Span {
  const duration = span.end - span.start
  const start = Math.min(Math.max(0, span.start), MINUTES_PER_DAY - duration)

  return { start, end: start + duration }
}
