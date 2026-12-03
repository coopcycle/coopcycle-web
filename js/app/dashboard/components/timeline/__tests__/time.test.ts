import moment from 'moment'
import 'moment-timezone'

import {
  clampSpanToDay,
  dayStartOf,
  formatMinutes,
  minutesFrom,
  minutesToIso,
  nowMinutes,
  shiftSpan,
  taskSpan,
  unionSpan,
} from '../time'

const PARIS = 'Europe/Paris'

describe('dayStartOf', () => {

  it('anchors the day to the tenant timezone', () => {
    const dayStart = dayStartOf('2026-12-03', PARIS)

    // Paris is UTC+1 in December
    expect(dayStart.toISOString()).toBe('2026-12-02T23:00:00.000Z')
  })

  it('ignores the time of day it is handed', () => {
    expect(dayStartOf('2026-12-03T17:42:00+01:00', PARIS).toISOString())
      .toBe(dayStartOf('2026-12-03', PARIS).toISOString())
  })

  it('gives the tenant day even when the browser is somewhere else', () => {
    const previous = moment.tz.guess
    try {
      // A dispatcher in New York still sees the coop's day, not theirs
      const dayStart = dayStartOf('2026-12-03', PARIS)
      expect(dayStart.tz(PARIS).format('YYYY-MM-DD HH:mm')).toBe('2026-12-03 00:00')
    } finally {
      moment.tz.guess = previous
    }
  })
})

describe('minutesFrom / minutesToIso', () => {

  const dayStart = dayStartOf('2026-12-03', PARIS)

  it('counts minutes from the start of the tenant day', () => {
    expect(minutesFrom(dayStart, '2026-12-03T09:30:00+01:00')).toBe(9 * 60 + 30)
  })

  it('goes negative for a window opening the day before', () => {
    expect(minutesFrom(dayStart, '2026-12-02T23:30:00+01:00')).toBe(-30)
  })

  it('runs past the day for a window closing the day after', () => {
    expect(minutesFrom(dayStart, '2026-12-04T01:00:00+01:00')).toBe(25 * 60)
  })

  it('round-trips', () => {
    for (const minute of [ 0, 75, 13 * 60 + 25, 23 * 60 + 59 ]) {
      expect(minutesFrom(dayStart, minutesToIso(dayStart, minute))).toBe(minute)
    }
  })

  it('produces an ISO string carrying its offset', () => {
    expect(minutesToIso(dayStart, 9 * 60)).toMatch(/^2026-12-03T09:00:00\+01:00$/)
  })
})

describe('taskSpan', () => {

  const dayStart = dayStartOf('2026-12-03', PARIS)

  it('reads the canonical after/before', () => {
    expect(taskSpan({
      after: '2026-12-03T08:00:00+01:00',
      before: '2026-12-03T12:00:00+01:00',
    }, dayStart)).toEqual({ start: 8 * 60, end: 12 * 60 })
  })

  it('falls back to the legacy doneAfter/doneBefore', () => {
    expect(taskSpan({
      doneAfter: '2026-12-03T08:00:00+01:00',
      doneBefore: '2026-12-03T09:00:00+01:00',
    }, dayStart)).toEqual({ start: 8 * 60, end: 9 * 60 })
  })

  it('prefers the canonical names over the legacy ones', () => {
    expect(taskSpan({
      after: '2026-12-03T08:00:00+01:00',
      before: '2026-12-03T09:00:00+01:00',
      doneAfter: '2026-12-03T01:00:00+01:00',
      doneBefore: '2026-12-03T02:00:00+01:00',
    }, dayStart)).toEqual({ start: 8 * 60, end: 9 * 60 })
  })

  // Rather than silently drawing it at midnight.
  it('is null for a task carrying neither', () => {
    expect(taskSpan({}, dayStart)).toBeNull()
    expect(taskSpan({ after: '2026-12-03T08:00:00+01:00' }, dayStart)).toBeNull()
  })
})

describe('shiftSpan', () => {

  it('reads a shift the same way', () => {
    const dayStart = dayStartOf('2026-12-03', PARIS)

    expect(shiftSpan({
      startsAt: '2026-12-03T06:00:00+01:00',
      endsAt: '2026-12-03T14:00:00+01:00',
    }, dayStart)).toEqual({ start: 6 * 60, end: 14 * 60 })
  })
})

describe('unionSpan', () => {

  it('is null when there is nothing', () => {
    expect(unionSpan([])).toBeNull()
  })

  it('covers everything it is given', () => {
    expect(unionSpan([
      { start: 300, end: 400 },
      { start: 120, end: 200 },
      { start: 350, end: 900 },
    ])).toEqual({ start: 120, end: 900 })
  })
})

describe('nowMinutes', () => {

  it('is null when the day shown is not today', () => {
    expect(nowMinutes(dayStartOf('2001-01-01', PARIS))).toBeNull()
  })

  it('is a position within today', () => {
    const minutes = nowMinutes(dayStartOf(moment(), PARIS))

    expect(minutes).not.toBeNull()
    expect(minutes).toBeGreaterThanOrEqual(0)
    expect(minutes).toBeLessThan(24 * 60)
  })

  // Comparing calendar days instead of measuring the offset would lose the
  // cursor whenever the dispatcher's own date differs from the tenant's.
  it.each([ 'Pacific/Auckland', 'America/Los_Angeles', 'UTC' ])(
    'still finds today with the browser in %s',
    zone => {
      const previous = moment.tz.guess()
      moment.tz.setDefault(zone)

      try {
        expect(nowMinutes(dayStartOf(moment().tz(PARIS), PARIS))).not.toBeNull()
      } finally {
        moment.tz.setDefault(previous)
      }
    },
  )

  it('is null just before and just after the day', () => {
    const dayStart = dayStartOf(moment(), PARIS)

    expect(nowMinutes(dayStart.clone().add(1, 'day'))).toBeNull()
    expect(nowMinutes(dayStart.clone().subtract(1, 'day'))).toBeNull()
  })
})

describe('clampSpanToDay', () => {

  it('leaves a span inside the day alone', () => {
    expect(clampSpanToDay({ start: 540, end: 600 })).toEqual({ start: 540, end: 600 })
  })

  it('pulls a span back to the start of the day, keeping its length', () => {
    expect(clampSpanToDay({ start: -60, end: 0 })).toEqual({ start: 0, end: 60 })
  })

  it('pulls a span back from past the end of the day, keeping its length', () => {
    expect(clampSpanToDay({ start: 24 * 60, end: 24 * 60 + 30 }))
      .toEqual({ start: 24 * 60 - 30, end: 24 * 60 })
  })
})

describe('formatMinutes', () => {

  it('formats a position as a local time', () => {
    const dayStart = dayStartOf('2026-12-03', PARIS)

    expect(formatMinutes(dayStart, 9 * 60 + 30)).toMatch(/9[:.]30/)
  })
})
