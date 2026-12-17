import { selectLinkedTaskGroups } from '../selectors'
import { storeFixture } from './storeFixture'

const state = storeFixture

describe('selectLinkedTaskGroups', () => {

  it('gives each delivery once, not once per task it holds', () => {
    const groups = selectLinkedTaskGroups(state)
    const keys = groups.map(group => [ ...group ].sort().join('|'))

    expect(new Set(keys).size).toBe(keys.length)
  })

  it('leaves out tasks that are linked to nothing', () => {
    const groups = selectLinkedTaskGroups(state)

    expect(groups.length).toBeGreaterThan(0)
    groups.forEach(group => expect(group.length).toBeGreaterThan(1))
  })

  it('keeps the two halves of a delivery together', () => {
    const groups = selectLinkedTaskGroups(state)
    const delivery = groups.find(group => group.includes('/api/tasks/730'))

    expect(delivery).toBeDefined()
    expect([ ...delivery ].sort()).toEqual([ '/api/tasks/730', '/api/tasks/731' ])
  })
})
