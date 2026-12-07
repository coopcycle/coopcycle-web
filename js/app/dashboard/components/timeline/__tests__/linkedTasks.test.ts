import { STUB, elbowPoints } from '../LinkedTasks'

describe('elbowPoints', () => {

  it('runs straight across between two marks on the same lane', () => {
    expect(elbowPoints({ x: 10, y: 50 }, { x: 80, y: 50 })).toEqual([
      { x: 10, y: 50 },
      { x: 80, y: 50 },
    ])
  })

  it('turns once when the next mark starts well after this one ends', () => {
    const points = elbowPoints({ x: 10, y: 50 }, { x: 200, y: 90 })

    expect(points).toEqual([
      { x: 10, y: 50 },
      { x: 10 + STUB, y: 50 },
      { x: 10 + STUB, y: 90 },
      { x: 200, y: 90 },
    ])
  })

  it('doubles back when the next mark starts before this one ends', () => {
    const points = elbowPoints({ x: 200, y: 50 }, { x: 120, y: 90 })

    expect(points).toEqual([
      { x: 200, y: 50 },
      { x: 210, y: 50 },
      { x: 210, y: 70 },
      { x: 110, y: 70 },
      { x: 110, y: 90 },
      { x: 120, y: 90 },
    ])
  })

  it('doubles back when the two are too close to turn between', () => {
    const points = elbowPoints({ x: 100, y: 50 }, { x: 115, y: 90 })

    expect(points).toHaveLength(6)
    expect(points[2].y).toBe(70)
  })

  it('never runs off the left edge of the chart', () => {
    const points = elbowPoints({ x: 4, y: 50 }, { x: 2, y: 90 })

    expect(Math.min(...points.map(p => p.x))).toBe(0)
  })

  it('goes up as readily as down', () => {
    const points = elbowPoints({ x: 10, y: 90 }, { x: 200, y: 50 })

    expect(points[points.length - 1]).toEqual({ x: 200, y: 50 })
    expect(points[1].y).toBe(90)
  })
})
