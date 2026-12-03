/**
 * The timeline's time <-> pixel mapping.
 *
 * Pixels per hour rather than percentages of the row: a resize handle needs a
 * hit area that does not change with the window size, snapping needs a stable
 * px-per-minute scale, the content has to be able to be wider than the viewport
 * so it can scroll, and zooming is meaningless in percentages.
 */

export const ZOOM_STEPS = [36, 48, 72, 108, 160]
export const DEFAULT_ZOOM = 72

// Fits an avatar, a username and the "0.0 / 4.0 h · 0 kg · 0 km" summary.
export const GUTTER_WIDTH = 220
export const RULER_HEIGHT = 28

// A row is read along, not just glanced at: the dispatcher follows one
// rider's day across the chart, and at 16px a block was shorter than the text
// in it and the rows ran together into a stripe. Height is what separates one
// rider from the next, so it is worth the scrolling it costs.
export const LANE_HEIGHT = 28
export const BLOCK_HEIGHT = 22
export const ROW_PADDING_Y = 8
export const MIN_ROW_HEIGHT = 52

// Painted width of the grab strip; the hit area is padded out in CSS.
export const RESIZE_HANDLE_WIDTH = 6
// A five-minute window at the smallest zoom is 3px -- keep it grabbable.
export const MIN_BLOCK_WIDTH = 8

export const SNAP_MINUTES = 5
export const FINE_SNAP_MINUTES = 1
// Matches the shift planning calendar, so the two time grids in the product
// behave the same way under the pointer.
export const MIN_DURATION = 15

export const MINUTES_PER_DAY = 24 * 60

export type HourRange = {
  startHour: number
  endHour: number
}

export type Geometry = HourRange & {
  pxPerHour: number
  contentWidth: number
}

export function makeGeometry(range: HourRange, pxPerHour: number): Geometry {
  return {
    ...range,
    pxPerHour,
    contentWidth: (range.endHour - range.startHour) * pxPerHour,
  }
}

/** Minutes from midnight -> x, in px from the left edge of the row body. */
export function minuteToX(geometry: Geometry, minute: number): number {
  return ((minute - geometry.startHour * 60) / 60) * geometry.pxPerHour
}

/** x, in px from the left edge of the row body -> minutes from midnight. */
export function xToMinute(geometry: Geometry, x: number): number {
  return geometry.startHour * 60 + (x / geometry.pxPerHour) * 60
}

/** A width in px for a span of minutes. Never narrower than MIN_BLOCK_WIDTH. */
export function minutesToWidth(geometry: Geometry, minutes: number): number {
  return Math.max(MIN_BLOCK_WIDTH, (minutes / 60) * geometry.pxPerHour)
}

export function snapMinutes(minutes: number, fine = false): number {
  const step = fine ? FINE_SNAP_MINUTES : SNAP_MINUTES

  return Math.round(minutes / step) * step
}

export function clamp(value: number, min: number, max: number): number {
  return Math.min(Math.max(value, min), max)
}

export function rowHeight(lanes: number): number {
  return Math.max(MIN_ROW_HEIGHT, ROW_PADDING_Y * 2 + Math.max(1, lanes) * LANE_HEIGHT)
}

/**
 * The hours worth showing.
 *
 * A fixed 00:00-24:00 is 1728px of mostly empty canvas at the default zoom, so
 * the range follows the day's work, with an hour of air either side. An empty
 * day falls back to the usual working window rather than to midnight.
 *
 * Must not be recomputed while a drag is in flight -- every block would jump
 * under the pointer -- so callers hold it still for the length of a gesture.
 */
export function hourRangeFor(
  spans: Array<{ start: number; end: number }>,
  fullDay = false,
): HourRange {
  if (fullDay) {
    return { startHour: 0, endHour: 24 }
  }

  if (spans.length === 0) {
    return { startHour: 6, endHour: 22 }
  }

  const earliest = Math.min(...spans.map(s => s.start))
  const latest = Math.max(...spans.map(s => s.end))

  const startHour = clamp(Math.floor(earliest / 60) - 1, 0, 23)
  const endHour = clamp(Math.ceil(latest / 60) + 1, startHour + 1, 24)

  return { startHour, endHour }
}
