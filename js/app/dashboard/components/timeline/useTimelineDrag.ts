import { useCallback, useRef, useState } from 'react'

import {
  Geometry,
  MINUTES_PER_DAY,
  MIN_DURATION,
  clamp,
  snapMinutes,
  xToMinute,
} from './geometry'

export type DragMode = 'move' | 'resize-start' | 'resize-end'

export type DragSubject = {
  /** IRI of the task, or `tour:<iri>` */
  id: string
  /** Minutes from the start of the day */
  start: number
  end: number
  /** Username of the row it started on, or null when unassigned */
  username: string | null
}

export type DragState = {
  mode: DragMode
  subject: DragSubject
  pointerId: number
  /** Live values, updated as the pointer moves */
  start: number
  end: number
  /** The row under the pointer: a username, or null for the unassigned row */
  username: string | null
  /** Whether anything has actually changed yet */
  moved: boolean
  /** Alt held: fine snapping, and this task alone */
  fine: boolean
}

export type DragResult = {
  subject: DragSubject
  mode: DragMode
  start: number
  end: number
  username: string | null
  /** The row changed */
  reassigned: boolean
  /** The window changed */
  retimed: boolean
  /** Alt was held on release */
  alone: boolean
}

type Options = {
  geometry: Geometry
  /** Which row a client y lands on; null for the unassigned row */
  rowAt: (clientY: number) => string | null | undefined
  /** Left edge of the row body, in client coordinates */
  bodyLeft: () => number
  onCommit: (result: DragResult) => void
  disabled?: boolean
}

/**
 * Where a `move` gesture puts a block.
 *
 * On the block's own row it follows the pointer along the day. Over anyone
 * else's row the window is pinned to the one it started with, and only the
 * rider changes.
 *
 * Handing work to another rider is not the same gesture as moving it in the
 * day, and reaching a row two above means dragging across the ones in between
 * -- a path with plenty of sideways in it. Carrying that horizontal along
 * would retime the task by however far the pointer happened to wander, which
 * is a silent change to a promise made to a customer. Retiming after a
 * reassignment is a second drag, on the row it landed on.
 *
 * Nothing is lost by changing one's mind: the offset is measured from the
 * pointer on every move rather than accumulated, so dragging back onto the
 * original row picks the horizontal up again where it would have been.
 */
export function movedWindow(
  subject: DragSubject,
  delta: number,
  username: string | null,
): { start: number; end: number } {

  if (username !== subject.username) {
    return { start: subject.start, end: subject.end }
  }

  const duration = subject.end - subject.start
  const start = clamp(subject.start + delta, 0, MINUTES_PER_DAY - duration)

  return { start, end: start + duration }
}

/**
 * Move and resize blocks on the timeline, with the pointer.
 *
 * Pointer events rather than a drag-and-drop library: a block has to land on an
 * arbitrary minute, not at an index in a list, and the same gesture has to be
 * able to resize an edge -- neither of which @hello-pangea/dnd can express.
 * `setPointerCapture` guarantees the move stream and the release even when the
 * pointer leaves the block, and touch and pen work without extra code.
 *
 * Nothing is persisted unless something actually changed, so a plain click
 * still selects and a double-click still opens the task.
 */
export function useTimelineDrag({ geometry, rowAt, bodyLeft, onCommit, disabled }: Options) {

  const [ drag, setDrag ] = useState<DragState | null>(null)

  // The gesture also lives in a ref, so that a pointer handler can read where
  // it got to without closing over a render's worth of stale state, and so
  // that committing on release is not a side effect inside a state updater --
  // React may call one of those more than once.
  const dragRef = useRef<DragState | null>(null)

  const put = useCallback((next: DragState | null) => {
    dragRef.current = next
    setDrag(next)
  }, [])

  // The gesture reads the geometry it started with: recomputing the visible
  // hours mid-drag would move every block out from under the pointer.
  const frozen = useRef<Geometry>(geometry)
  const grabMinute = useRef(0)
  // Set for the length of the click that ends a drag, so the click handler
  // underneath can tell a drag from a plain click.
  const didDrag = useRef(false)

  const start = useCallback((
    e: React.PointerEvent,
    mode: DragMode,
    subject: DragSubject,
  ) => {
    if (disabled || e.button !== 0) {
      return
    }

    e.stopPropagation()
    ;(e.currentTarget as HTMLElement).setPointerCapture(e.pointerId)

    frozen.current = geometry
    grabMinute.current = xToMinute(geometry, e.clientX - bodyLeft())

    put({
      mode,
      subject,
      pointerId: e.pointerId,
      start: subject.start,
      end: subject.end,
      username: subject.username,
      moved: false,
      fine: e.altKey,
    })
  }, [ disabled, geometry, bodyLeft, put ])

  const move = useCallback((e: React.PointerEvent) => {
    const current = dragRef.current

    if (!current || e.pointerId !== current.pointerId) {
      return
    }

    const { subject } = current
    const fine = e.altKey
    // Follow the pointer, not the block's edge, so grabbing a block halfway
    // along does not snap it to the cursor.
    const delta = snapMinutes(
      xToMinute(frozen.current, e.clientX - bodyLeft()) - grabMinute.current,
      fine,
    )

    let start = current.start
    let end = current.end
    let username = current.username

    if (current.mode === 'move') {
      const row = rowAt(e.clientY)

      if (row !== undefined) {
        username = row
      }

      ;({ start, end } = movedWindow(subject, delta, username))
    } else if (current.mode === 'resize-start') {
      start = Math.min(Math.max(0, subject.start + delta), subject.end - MIN_DURATION)
    } else {
      end = Math.max(
        Math.min(MINUTES_PER_DAY, subject.end + delta),
        subject.start + MIN_DURATION,
      )
    }

    const moved = current.moved
      || start !== subject.start
      || end !== subject.end
      || username !== subject.username

    put({ ...current, start, end, username, moved, fine })
  }, [ rowAt, bodyLeft, put ])

  const end = useCallback((e: React.PointerEvent) => {
    const current = dragRef.current

    if (!current || e.pointerId !== current.pointerId) {
      return
    }

    put(null)

    if (!current.moved) {
      return
    }

    didDrag.current = true
    // Cleared after the click that follows this release has gone past.
    setTimeout(() => { didDrag.current = false }, 0)

    onCommit({
      subject: current.subject,
      mode: current.mode,
      start: current.start,
      end: current.end,
      username: current.username,
      reassigned: current.username !== current.subject.username,
      retimed: current.start !== current.subject.start
        || current.end !== current.subject.end,
      alone: e.altKey || current.fine,
    })
  }, [ onCommit, put ])

  const cancel = useCallback((e: React.PointerEvent) => {
    const current = dragRef.current

    if (current && e.pointerId === current.pointerId) {
      put(null)
    }
  }, [ put ])

  return {
    drag,
    /** Whether a drag just ended, so a click should be ignored */
    didDrag,
    handlers: { start, move, end, cancel },
  }
}
