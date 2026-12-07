import moment from 'moment'

import { retimeTasks } from '../actions'
import { storeFixture } from './storeFixture'
import { createStoreFromPreloadedState } from '../store'
import { selectTaskById } from '../../../../shared/src/logistics/redux/selectors'
import { createClient } from '../../utils/client'

jest.mock('../../utils/client')
jest.mock('react-toastify', () => ({
  toast: { error: jest.fn(), warn: jest.fn() },
}))

const { toast } = require('react-toastify')

// Both assigned to admin in the fixture, which is the point: retiming must not
// disturb that.
const TASK = '/api/tasks/729'
const OTHER_TASK = '/api/tasks/737'

// The fixture's day is 2024-01-09 (its tasks run 00:00 to 23:59 that day, at
// +01:00). Keep the new window inside it: updateTask drops a task whose window
// no longer overlaps the day shown, which is right, but is not what these are
// testing.
const AFTER = '2024-01-09T10:00:00+01:00'
const BEFORE = '2024-01-09T12:00:00+01:00'

const createStore = () => createStoreFromPreloadedState({
  ...storeFixture,
  logistics: {
    ...storeFixture.logistics,
    date: moment(storeFixture.logistics.date),
  },
})

const mockRequest = request => {
  createClient.mockReturnValue({ request })
}

const taskIn = (store, id) => selectTaskById(store.getState(), id)

describe('retimeTasks', () => {

  it('does nothing when given nothing', async () => {
    const request = jest.fn()
    mockRequest(request)
    const store = createStore()

    await expect(store.dispatch(retimeTasks([]))).resolves.toBe(true)
    expect(request).not.toHaveBeenCalled()
  })

  it('PUTs the task itself, never the reschedule endpoint', async () => {
    const store = createStore()
    const task = taskIn(store, TASK)

    const request = jest.fn().mockResolvedValue({
      data: { ...task, after: AFTER, before: BEFORE },
    })
    mockRequest(request)

    await store.dispatch(retimeTasks([{ task, after: AFTER, before: BEFORE }]))

    expect(request).toHaveBeenCalledTimes(1)

    const [ sent ] = request.mock.calls[0]
    expect(sent.method).toBe('put')
    expect(sent.url).toBe(TASK)
    expect(sent.url).not.toMatch(/reschedule/)
  })

  it('sends only the time window, under its canonical names', async () => {
    const store = createStore()
    const task = taskIn(store, TASK)

    const request = jest.fn().mockResolvedValue({ data: task })
    mockRequest(request)

    await store.dispatch(retimeTasks([{ task, after: AFTER, before: BEFORE }]))

    const [ sent ] = request.mock.calls[0]
    expect(sent.data).toEqual({ after: AFTER, before: BEFORE })
  })

  it('moves the task in the store', async () => {
    const store = createStore()
    const task = taskIn(store, TASK)

    mockRequest(jest.fn().mockResolvedValue({
      data: { ...task, after: AFTER, before: BEFORE },
    }))

    await store.dispatch(retimeTasks([{ task, after: AFTER, before: BEFORE }]))

    expect(taskIn(store, TASK).after).toBe(AFTER)
    expect(taskIn(store, TASK).before).toBe(BEFORE)
  })

  it('leaves the rider alone', async () => {
    const store = createStore()
    const task = taskIn(store, TASK)
    const assignedTo = task.assignedTo

    expect(assignedTo).toBeTruthy()

    mockRequest(jest.fn().mockResolvedValue({
      data: { ...task, after: AFTER, before: BEFORE },
    }))

    await store.dispatch(retimeTasks([{ task, after: AFTER, before: BEFORE }]))

    expect(taskIn(store, TASK).assignedTo).toBe(assignedTo)
    expect(taskIn(store, TASK).isAssigned).toBe(true)
    expect(taskIn(store, TASK).status).toBe(task.status)
  })

  it('shows the move straight away, before the request settles', async () => {
    const store = createStore()
    const task = taskIn(store, TASK)

    let resolve
    mockRequest(jest.fn().mockReturnValue(new Promise(r => { resolve = r })))

    const pending = store.dispatch(retimeTasks([{ task, after: AFTER, before: BEFORE }]))

    expect(taskIn(store, TASK).after).toBe(AFTER)

    resolve({ data: { ...task, after: AFTER, before: BEFORE } })
    await pending
  })

  it('puts the task back where it was when the API refuses', async () => {
    const store = createStore()
    const task = taskIn(store, TASK)
    const { after, before } = task

    mockRequest(jest.fn().mockRejectedValue(new Error('nope')))

    await expect(
      store.dispatch(retimeTasks([{ task, after: AFTER, before: BEFORE }]))
    ).resolves.toBe(false)

    expect(taskIn(store, TASK).after).toBe(after)
    expect(taskIn(store, TASK).before).toBe(before)
    expect(toast.error).toHaveBeenCalled()
  })

  it('does not undo the rider when it rolls a failed move back', async () => {
    const store = createStore()
    const task = taskIn(store, TASK)
    const assignedTo = task.assignedTo

    mockRequest(jest.fn().mockRejectedValue(new Error('nope')))

    await store.dispatch(retimeTasks([{ task, after: AFTER, before: BEFORE }]))

    expect(taskIn(store, TASK).assignedTo).toBe(assignedTo)
  })

  it('moves several tasks in one go', async () => {
    const store = createStore()
    const tasks = [ taskIn(store, TASK), taskIn(store, OTHER_TASK) ]

    const request = jest.fn(({ url }) => Promise.resolve({
      data: { ...tasks.find(t => t['@id'] === url), after: AFTER, before: BEFORE },
    }))
    mockRequest(request)

    await store.dispatch(retimeTasks(
      tasks.map(task => ({ task, after: AFTER, before: BEFORE }))
    ))

    expect(request).toHaveBeenCalledTimes(2)
    expect(taskIn(store, TASK).after).toBe(AFTER)
    expect(taskIn(store, OTHER_TASK).after).toBe(AFTER)
  })

  it('rolls back only the ones that failed', async () => {
    const store = createStore()
    const task = taskIn(store, TASK)
    const other = taskIn(store, OTHER_TASK)
    const otherAfter = other.after

    mockRequest(jest.fn(({ url }) =>
      url === TASK
        ? Promise.resolve({ data: { ...task, after: AFTER, before: BEFORE } })
        : Promise.reject(new Error('nope'))
    ))

    await expect(store.dispatch(retimeTasks([
      { task, after: AFTER, before: BEFORE },
      { task: other, after: AFTER, before: BEFORE },
    ]))).resolves.toBe(false)

    // The one the API accepted keeps its new window
    expect(taskIn(store, TASK).after).toBe(AFTER)
    // The one it refused goes back
    expect(taskIn(store, OTHER_TASK).after).toBe(otherAfter)
  })
})
