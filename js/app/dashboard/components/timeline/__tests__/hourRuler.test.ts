import { labelledHours } from '../HourRuler'

describe('labelledHours', () => {

  it('names every hour when there is room', () => {
    expect([ ...labelledHours(6, 10, 72) ]).toEqual([ 6, 7, 8, 9, 10 ])
  })

  it('thins out to every other hour when there is not', () => {
    expect([ ...labelledHours(6, 10, 36) ]).toEqual([ 6, 8, 10 ])
  })

  it('always names both ends of the chart', () => {
    for (const pxPerHour of [ 36, 48, 72, 108, 160 ]) {
      const labelled = labelledHours(6, 23, pxPerHour)

      expect(labelled.has(6)).toBe(true)
      expect(labelled.has(23)).toBe(true)
    }
  })

  it('drops the neighbour the closing hour would collide with', () => {
    // 6..23 does not divide by 2, so 23 lands off the grid next to 22
    const labelled = labelledHours(6, 23, 36)

    expect(labelled.has(23)).toBe(true)
    expect(labelled.has(22)).toBe(false)
    expect(labelled.has(20)).toBe(true)
  })

  it('never puts two thinned labels next to each other', () => {
    for (const [ start, end ] of [ [ 0, 24 ], [ 6, 22 ], [ 6, 23 ], [ 5, 18 ] ]) {
      const sorted = [ ...labelledHours(start, end, 36) ].sort((a, b) => a - b)
      const gaps = sorted.slice(1).map((hour, i) => hour - sorted[i])

      expect(Math.min(...gaps)).toBeGreaterThan(1)
    }
  })

  it('still names both ends of a range too short to thin', () => {
    expect([ ...labelledHours(9, 10, 36) ]).toEqual([ 9, 10 ])
  })
})
