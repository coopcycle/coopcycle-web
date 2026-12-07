import { DragSubject, movedWindow } from '../useTimelineDrag'

const subject: DragSubject = {
  id: '/api/tasks/1',
  start: 600,
  end: 720,
  username: 'bot_1',
}

describe('movedWindow', () => {

  it('follows the pointer along the block own row', () => {
    expect(movedWindow(subject, 45, 'bot_1')).toEqual({ start: 645, end: 765 })
  })

  it('keeps the window when the block is over another rider row', () => {
    expect(movedWindow(subject, 45, 'bot_2')).toEqual({ start: 600, end: 720 })
  })

  it('keeps the window on the way to the unassigned row', () => {
    expect(movedWindow(subject, -300, null)).toEqual({ start: 600, end: 720 })
  })

  it('keeps the window when an unassigned task is given to a rider', () => {
    const unassigned = { ...subject, username: null }

    expect(movedWindow(unassigned, 120, 'bot_1')).toEqual({ start: 600, end: 720 })
  })

  it('picks the horizontal up again on the way back to the original row', () => {
    expect(movedWindow(subject, 45, 'bot_2')).toEqual({ start: 600, end: 720 })
    expect(movedWindow(subject, 45, 'bot_1')).toEqual({ start: 645, end: 765 })
  })

  it('keeps the window inside the day, and its length with it', () => {
    expect(movedWindow(subject, -900, 'bot_1')).toEqual({ start: 0, end: 120 })
    expect(movedWindow(subject, 900, 'bot_1')).toEqual({ start: 1320, end: 1440 })
  })
})
