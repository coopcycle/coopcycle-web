import {
  DEFAULT_ZOOM,
  LANE_HEIGHT,
  MIN_BLOCK_WIDTH,
  MIN_ROW_HEIGHT,
  ROW_PADDING_Y,
  clamp,
  hourRangeFor,
  makeGeometry,
  minuteToX,
  minutesToWidth,
  rowHeight,
  snapMinutes,
  xToMinute,
} from '../geometry'

const geometry = makeGeometry({ startHour: 6, endHour: 22 }, DEFAULT_ZOOM)

describe('geometry', () => {

  it('spans the shown hours at the given zoom', () => {
    expect(geometry.contentWidth).toBe(16 * 72)
  })

  it('puts the start of the range at x = 0', () => {
    expect(minuteToX(geometry, 6 * 60)).toBe(0)
  })

  it('maps minutes to x and back', () => {
    for (const minute of [ 6 * 60, 9 * 60 + 35, 13 * 60, 21 * 60 + 55 ]) {
      expect(xToMinute(geometry, minuteToX(geometry, minute))).toBeCloseTo(minute)
    }
  })

  it('round-trips at every zoom step', () => {
    for (const pxPerHour of [ 36, 48, 72, 108, 160 ]) {
      const g = makeGeometry({ startHour: 0, endHour: 24 }, pxPerHour)
      expect(xToMinute(g, minuteToX(g, 11 * 60 + 20))).toBeCloseTo(11 * 60 + 20)
    }
  })

  it('places minutes before the range at a negative x, so they can be clamped', () => {
    expect(minuteToX(geometry, 5 * 60)).toBeLessThan(0)
  })

  it('keeps a very short window grabbable', () => {
    expect(minutesToWidth(geometry, 1)).toBe(MIN_BLOCK_WIDTH)
    expect(minutesToWidth(geometry, 60)).toBe(72)
  })

  it('snaps to five minutes, or to one when asked', () => {
    expect(snapMinutes(63)).toBe(65)
    expect(snapMinutes(62)).toBe(60)
    expect(snapMinutes(62, true)).toBe(62)
  })

  it('clamps', () => {
    expect(clamp(5, 0, 24)).toBe(5)
    expect(clamp(-3, 0, 24)).toBe(0)
    expect(clamp(99, 0, 24)).toBe(24)
  })

  describe('rowHeight', () => {
    it('never goes below the minimum', () => {
      expect(rowHeight(0)).toBe(MIN_ROW_HEIGHT)
      expect(rowHeight(1)).toBe(MIN_ROW_HEIGHT)
    })

    it('grows with the lanes', () => {
      expect(rowHeight(3)).toBe(ROW_PADDING_Y * 2 + 3 * LANE_HEIGHT)
      expect(rowHeight(4)).toBeGreaterThan(rowHeight(3))
    })
  })

  describe('hourRangeFor', () => {
    it('falls back to working hours on an empty day', () => {
      expect(hourRangeFor([])).toEqual({ startHour: 6, endHour: 22 })
    })

    it('leaves an hour of air either side of the work', () => {
      expect(hourRangeFor([{ start: 9 * 60, end: 17 * 60 }]))
        .toEqual({ startHour: 8, endHour: 18 })
    })

    it('never runs past the day', () => {
      expect(hourRangeFor([{ start: 0, end: 24 * 60 }]))
        .toEqual({ startHour: 0, endHour: 24 })
    })

    it('covers every span it is given', () => {
      const range = hourRangeFor([
        { start: 7 * 60 + 30, end: 9 * 60 },
        { start: 18 * 60, end: 20 * 60 + 45 },
      ])

      expect(range.startHour).toBeLessThanOrEqual(7)
      expect(range.endHour).toBeGreaterThanOrEqual(21)
    })

    it('shows the whole day when asked', () => {
      expect(hourRangeFor([{ start: 9 * 60, end: 10 * 60 }], true))
        .toEqual({ startHour: 0, endHour: 24 })
    })

    it('always leaves at least one hour on screen', () => {
      const range = hourRangeFor([{ start: 23 * 60 + 50, end: 24 * 60 }])
      expect(range.endHour).toBeGreaterThan(range.startHour)
    })
  })
})
