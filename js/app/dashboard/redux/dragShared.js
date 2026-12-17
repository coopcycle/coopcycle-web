import _ from 'lodash'
import { toast } from 'react-toastify'
import i18next from 'i18next'

import { selectAllTasks } from '../../coopcycle-frontend-js/logistics/redux'
import { selectTaskIdToTourIdMap } from '../../../shared/src/logistics/redux/selectors'
import { selectSelectedTasks } from './selectors'
import { isValidTasksMultiSelect, withOrderTasks } from './utils'

/**
 * The rules a drag has to obey, shared by the two views of the board.
 *
 * The list view (@hello-pangea/dnd, see handleDrag.js) and the timeline view
 * (pointer events, see components/timeline) move the same tasks around for the
 * same reasons, and have to agree on what a drag means: which tasks come along,
 * and which selections are refused. Keeping those rules in one place is what
 * stops the two views from drifting apart.
 *
 * These are plain functions of the state rather than thunks, so that a caller
 * holding a mocked `dispatch` -- which every test of the drag handlers does --
 * still gets a real answer out of them.
 *
 * What is deliberately *not* here is anything shaped like a drop target:
 * @hello-pangea/dnd's droppable ids and indices mean nothing on a time axis,
 * where position is derived from the clock instead.
 */

/**
 * The statuses whose time window a dispatcher may still change.
 *
 * A task that is done, failed or cancelled has already happened, and the
 * window on it is the record of when it was meant to happen. Moving that is
 * rewriting history rather than planning: the courier's proof of delivery and
 * the customer's notifications were all issued against the old window, and
 * nothing downstream is told the dates moved.
 *
 * The server does not stop it -- TaskValidator only guards `type`, so a plain
 * PUT of `after`/`before` goes through whatever the status -- so this is the
 * guard.
 */
export const RETIMEABLE_STATUSES = [ 'TODO', 'DOING' ]

export function canRetime(task) {
  return RETIMEABLE_STATUSES.includes(task.status)
}

/**
 * Whether starting this drag should drop the current selection.
 *
 * Dragging something that is not part of the selection moves what the
 * dispatcher grabbed, not what they happened to have highlighted a minute ago.
 *
 * @param {Object} state
 * @param {string} primaryId - IRI (or `tour:`/`group:` id) of the dragged item
 * @see https://github.com/hello-pangea/dnd/blob/main/docs/patterns/multi-drag.md#dragging
 */
export function shouldClearSelection(state, primaryId) {
  return !selectSelectedTasks(state)
    .map(task => task['@id'])
    .includes(primaryId)
}

/**
 * The tasks a drag moves, worked out without touching anything.
 *
 * A multiple selection moves as a whole; dragging a single task moves just it.
 * `expandToOrder` also brings along the rest of the order the task belongs to.
 *
 * Says nothing to the dispatcher, so that a view wanting to *preview* a drag --
 * the timeline redraws its ghost on every pointer move -- can ask the same
 * question as the one committing it without raising a toast each frame.
 *
 * @param {Object} state
 * @param {string} primaryId - IRI (or `tour:`/`group:` id) of the dragged item
 * @param {?Array.Object} tasks - Overrides the selection (e.g. a whole group)
 * @param {boolean} expandToOrder - Bring in the other tasks of the same order
 * @returns {{ tasks: ?Array.Object, refused: boolean }} `tasks` is null when
 *   there is nothing to move; `refused` distinguishes a selection that may not
 *   move as one from a drag that simply came up empty.
 */
export function dragTaskSet(state, primaryId, { tasks = null, expandToOrder = false } = {}) {

  const allTasks = selectAllTasks(state)
  const isTourDrag = primaryId.startsWith('tour')
  const selected = selectSelectedTasks(state)

  // FIXME : if a tour or a group is selected, selectSelectedTasks yields
  // [ undefined ] so we test > 1 not > 0
  let selectedTasks = tasks ?? (
    selected.length > 1 ? selected : [ _.find(allTasks, t => t['@id'] === primaryId) ]
  )

  if (selectedTasks.length === 0) {
    // Can happen, for example dropping an empty tour
    return { tasks: null, refused: false }
  }

  const taskIdToTourIdMap = selectTaskIdToTourIdMap(state)

  if (!isTourDrag && !isValidTasksMultiSelect(selectedTasks, taskIdToTourIdMap)) {
    return { tasks: null, refused: true }
  }

  if (expandToOrder && !isTourDrag && !primaryId.startsWith('group')) {
    selectedTasks = withOrderTasks(selectedTasks, allTasks, taskIdToTourIdMap)
  }

  return { tasks: selectedTasks, refused: false }
}

/**
 * The same, for a drag being committed: warns the dispatcher about a selection
 * that cannot move as one, and returns null to abandon the drag.
 *
 * @see dragTaskSet
 * @returns {?Array.Object} The tasks to move, or null to abandon the drag
 */
export function resolveDragTasks(state, primaryId, options = {}) {

  const { tasks, refused } = dragTaskSet(state, primaryId, options)

  if (refused) {
    toast.warn(i18next.t('ADMIN_DASHBOARD_INVALID_TASKS_SELECTION'), { autoclose: 15000 })
  }

  return tasks
}
