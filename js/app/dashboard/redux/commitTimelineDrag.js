import _ from 'lodash'
import moment from 'moment'

import {
  selectItemAssignedTo,
  selectTaskIdToTourIdMap,
  selectTaskListByUsername,
  selectTourById,
} from '../../../shared/src/logistics/redux/selectors'
import { selectAllTasks } from '../../coopcycle-frontend-js/logistics/redux'
import {
  addTaskListItems,
  removePreviouslyAssignedTasks,
  removeTasksFromTour,
  retimeTasks,
  unassignTasks,
} from './actions'
import { canRetime, dragTaskSet, resolveDragTasks } from './dragShared'

const parseTourId = id => id.replace('tour:', '')

/**
 * Where a block dropped at `minute` belongs among a list's existing items.
 *
 * The timeline has no drop index to read -- position comes from the clock. The
 * item lands after everything that may already have started by then, which is
 * the order a rider would work them in.
 */
function positionAt(items, minute, startMinuteOf, moving) {
  const moved = new Set(moving)

  return items
    .filter(iri => !moved.has(iri))
    .filter(iri => {
      const start = startMinuteOf(iri)

      return start !== null && start <= minute
    })
    .length
}

/**
 * Turn a finished timeline gesture into the changes it means.
 *
 * Reassigning and retiming are two different operations on two different
 * endpoints, and a diagonal drag is both. The assignment goes first and is
 * waited on: if it fails it has already been rolled back and the block has
 * snapped back to the rider it came from, so retiming it afterwards would move
 * a window the dispatcher can no longer see. The other order is worse -- the
 * task list rollback knows nothing about time, so a failed assignment would
 * leave the task retimed with nothing to undo it.
 *
 * @param {Object} result - from useTimelineDrag
 * @param {Function} startMinuteOf - IRI -> minute its window opens, or null
 */
export function commitTimelineDrag(result, startMinuteOf) {

  return async function(dispatch, getState) {

    const { subject, username, reassigned, retimed, alone } = result
    const isTourDrag = subject.id.startsWith('tour:')
    const delta = result.start - subject.start

    const tour = isTourDrag
      ? selectTourById(getState(), parseTourId(subject.id))
      : null

    if (isTourDrag && !tour) {
      return
    }

    // What moves in time: the block that was dragged, or the whole selection
    // if there is one. NOT the rest of its order -- a pickup and its dropoff
    // are one delivery, not one appointment, and the gap between them is the
    // dispatcher's to set. Dragging a pickup an hour later must not silently
    // drag the dropoff an hour later with it.
    const tasks = isTourDrag
      ? (tour.items ?? [])
        .map(iri => _.find(selectAllTasks(getState()), t => t['@id'] === iri))
        .filter(Boolean)
      : resolveDragTasks(getState(), subject.id, { expandToOrder: false })

    if (!tasks || tasks.length === 0) {
      return
    }

    if (reassigned) {
      // Changing courier is the other story: a delivery split between two
      // riders is almost always a mistake, and the list view has always moved
      // an order as a unit. Alt is the escape hatch for when it is meant.
      const assigned = isTourDrag || alone
        ? tasks
        : dragTaskSet(getState(), subject.id, { expandToOrder: true }).tasks ?? tasks

      const items = isTourDrag ? [ tour ] : assigned
      const moving = items.map(item => item['@id'])

      if (username === null) {
        // Taking a task out of a tour is not the same as unassigning it: the
        // tour holds it, and the rider follows from the tour.
        const tourId = isTourDrag
          ? null
          : selectTaskIdToTourIdMap(getState()).get(subject.id)

        const done = tourId
          ? await dispatch(removeTasksFromTour(selectTourById(getState(), tourId), assigned))
          : await dispatch(unassignTasks(
            selectItemAssignedTo(getState(), moving[0]) ?? subject.username,
            items,
          ))

        if (!done) {
          return
        }
      } else {
        const taskList = selectTaskListByUsername(getState(), { username })

        if (!taskList) {
          return
        }

        const position = positionAt(taskList.items, result.start, startMinuteOf, moving)
        const removed = dispatch(removePreviouslyAssignedTasks(username, items)) ?? []
        const updated = await dispatch(addTaskListItems(username, items, position, removed))

        // The API refused the move and it has been rolled back; the block is
        // back where it started, so there is nothing left to retime.
        if (!updated) {
          return
        }
      }
    }

    if (!retimed) {
      return
    }

    // What is already done keeps the window it was done against, even when it
    // is carried along by a selection or by the tour it belongs to. Those two
    // are the ways a finished task reaches this point at all: a block of its
    // own is not draggable and has no resize handles.
    const movable = tasks.filter(canRetime)

    if (movable.length === 0) {
      return
    }

    if (result.mode === 'move') {
      // Nothing to do when the block only changed rows. `delta` is the whole
      // story for a move -- it is not for a resize, where the right handle
      // leaves `start` alone and so would read as no change at all.
      if (delta === 0) {
        return
      }

      await dispatch(retimeTasks(movable.map(task => ({
        task,
        after: moveIso(task.after ?? task.doneAfter, delta),
        before: moveIso(task.before ?? task.doneBefore, delta),
      }))))

      return
    }

    // Resizing changes one bound of one window; it never ranges over a
    // selection or an order.
    const task = _.find(selectAllTasks(getState()), t => t['@id'] === subject.id)

    if (!task || !canRetime(task)) {
      return
    }

    await dispatch(retimeTasks([ {
      task,
      after: result.mode === 'resize-start'
        ? moveIso(task.after ?? task.doneAfter, result.start - subject.start)
        : (task.after ?? task.doneAfter),
      before: result.mode === 'resize-end'
        ? moveIso(task.before ?? task.doneBefore, result.end - subject.end)
        : (task.before ?? task.doneBefore),
    } ]))
  }
}

/** Same instant, moved by so many minutes, keeping the offset it came with. */
function moveIso(iso, minutes) {
  return moment(iso).add(minutes, 'minutes').format()
}
