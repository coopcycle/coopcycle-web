import { TimedTask } from './time'

/**
 * The board's entities, as the timeline reads them.
 *
 * Deliberately not the types in js/app/api/types.ts: the dispatch store is
 * plain JavaScript, and its entities carry fields the API types do not --
 * `doneAfter` and `doneBefore` among them. These name only what the timeline
 * actually touches, and leave the rest to be whatever it is.
 */

export type Task = TimedTask & {
  '@id': string
  '@type'?: string
  id?: number
  type: string
  status: string
  address?: unknown
  assignedTo?: string
}

export type Tour = {
  '@id': string
  '@type'?: string
  name: string
  items?: string[]
}

export type TaskList = {
  '@id': string
  username: string
  items?: string[]
  distance?: number | null
  duration?: number | null
}

/** Either of the two things a row holds, for the handlers the two share. */
export type RowItem = Task | Tour

/** The dispatch store is created in a JavaScript module and carries no type. */
export type DispatchState = Record<string, unknown>

/** It takes thunks as well as plain actions, so it promises nothing of either. */
export type Dispatch = (action: unknown) => unknown
