import moment from 'moment'

import { commitTimelineDrag } from '../commitTimelineDrag'
import { createClient } from '../../utils/client'
import { createStoreFromPreloadedState } from '../store'
import { selectTasksByIds } from '../actions'
import { dragTaskSet } from '../dragShared'
import { storeFixture } from './storeFixture'

jest.mock('../../utils/client')
jest.mock('react-toastify', () => ({
  toast: { error: jest.fn(), warn: jest.fn() },
}))

// A linked pair in the fixture: one delivery, both halves on `admin`.
const PICKUP = '/api/tasks/730'
const DROPOFF = '/api/tasks/731'

const createStore = () => createStoreFromPreloadedState({
  ...storeFixture,
  logistics: {
    ...storeFixture.logistics,
    date: moment(storeFixture.logistics.date),
  },
})

/** A finished gesture, as useTimelineDrag reports one. */
const moveOf = (overrides = {}) => ({
  subject: { id: PICKUP, start: 0, end: 1439, username: 'admin' },
  mode: 'move',
  // An hour later than it was
  start: 60,
  end: 1499,
  username: 'admin',
  reassigned: false,
  retimed: true,
  alone: false,
  ...overrides,
})

const findTask = (store, iri) =>
  Object.values(store.getState().logistics.entities.tasks.entities)
    .find(task => task['@id'] === iri)

const mockRequest = () => {
  const request = jest.fn(({ url, data }) =>
    Promise.resolve({ data: { '@id': url, ...data } }))

  createClient.mockReturnValue({ request })

  return request
}

describe('dragTaskSet', () => {

  it('takes just the dragged half of a delivery', () => {
    const store = createStore()

    const { tasks } = dragTaskSet(store.getState(), PICKUP, { expandToOrder: false })

    expect(tasks.map(task => task['@id'])).toEqual([ PICKUP ])
  })

  it('takes the whole delivery when asked to', () => {
    const store = createStore()

    const { tasks } = dragTaskSet(store.getState(), PICKUP, { expandToOrder: true })

    expect(tasks.map(task => task['@id']).sort()).toEqual([ PICKUP, DROPOFF ])
  })
})

describe('commitTimelineDrag', () => {

  /*
   * The point of the pair below. A pickup and its dropoff are one delivery,
   * not one appointment: they belong to the same courier, but the gap between
   * them is the dispatcher's to set. Moving one along the clock must leave the
   * other alone; moving one to another courier must not leave half a delivery
   * behind.
   */

  it('retimes only what was dragged, not the rest of the delivery', async () => {
    const store = createStore()
    const request = mockRequest()

    await store.dispatch(commitTimelineDrag(moveOf(), () => null))

    const urls = request.mock.calls.map(([ sent ]) => sent.url)

    expect(urls).toEqual([ PICKUP ])
    expect(urls).not.toContain(DROPOFF)
  })

  /*
   * A finished task keeps the window it was done against. Its own block
   * offers no grab handle, so it only reaches a commit by being carried --
   * inside a selection, or inside the tour it belongs to.
   */

  it('leaves a completed task alone when a selection carries it along', async () => {
    const store = createStore()
    const request = mockRequest()

    // The dropoff is done; the pickup, still to do, is what gets dragged.
    store.dispatch({
      type: 'UPDATE_TASK',
      task: { ...findTask(store, DROPOFF), status: 'DONE' },
    })
    store.dispatch(selectTasksByIds([ PICKUP, DROPOFF ]))

    // The selection really is both halves, or this would pass for the wrong
    // reason: dragging one half alone moves only that half anyway.
    expect(store.getState().selectedTasks).toEqual([ PICKUP, DROPOFF ])

    await store.dispatch(commitTimelineDrag(moveOf(), () => null))

    const urls = request.mock.calls.map(([ sent ]) => sent.url)

    expect(urls).toEqual([ PICKUP ])
    expect(urls).not.toContain(DROPOFF)
  })

  it('does nothing when everything dragged is already finished', async () => {
    const store = createStore()
    const request = mockRequest()

    store.dispatch({
      type: 'UPDATE_TASK',
      task: { ...findTask(store, PICKUP), status: 'CANCELLED' },
    })

    await store.dispatch(commitTimelineDrag(moveOf(), () => null))

    expect(request).not.toHaveBeenCalled()
  })

  it('refuses to resize a completed task', async () => {
    const store = createStore()
    const request = mockRequest()

    store.dispatch({
      type: 'UPDATE_TASK',
      task: { ...findTask(store, PICKUP), status: 'DONE' },
    })

    await store.dispatch(commitTimelineDrag(
      moveOf({ mode: 'resize-end', start: 0, end: 1379 }),
      () => null,
    ))

    expect(request).not.toHaveBeenCalled()
  })

  it('moves the dragged window by the distance travelled', async () => {
    const store = createStore()
    const request = mockRequest()

    await store.dispatch(commitTimelineDrag(moveOf(), () => null))

    const [ sent ] = request.mock.calls[0]

    expect(moment(sent.data.after).format('HH:mm')).toBe('01:00')
  })

  it('leaves the clock alone when only the courier changed', async () => {
    const store = createStore()
    const request = mockRequest()

    // Straight down: same hours, a different row. There is no task list for
    // `bot_1` in the fixture, so the assignment cannot go through -- which is
    // exactly the case that must not retime anything on its way out.
    await store.dispatch(commitTimelineDrag(moveOf({
      start: 0,
      end: 1439,
      username: 'bot_1',
      reassigned: true,
      retimed: false,
    }), () => null))

    expect(request).not.toHaveBeenCalled()
  })

  it('does not retime when a move changed nothing but the row', async () => {
    const store = createStore()
    const request = mockRequest()

    await store.dispatch(commitTimelineDrag(moveOf({
      start: 0,
      end: 1439,
      retimed: false,
    }), () => null))

    expect(request).not.toHaveBeenCalled()
  })

  it('resizes one bound of one task, whatever else is linked to it', async () => {
    const store = createStore()
    const request = mockRequest()

    await store.dispatch(commitTimelineDrag(moveOf({
      mode: 'resize-end',
      start: 0,
      // An hour earlier. The fixture's windows close at 23:59:59, so the
      // result reads 22:59 rather than a round 23:00.
      end: 1379,
    }), () => null))

    expect(request).toHaveBeenCalledTimes(1)

    const [ sent ] = request.mock.calls[0]

    expect(sent.url).toBe(PICKUP)
    // The opening hour is untouched; only the closing one moved
    expect(moment(sent.data.after).format('HH:mm')).toBe('00:00')
    expect(moment(sent.data.before).format('HH:mm')).toBe('22:59')
  })
})
