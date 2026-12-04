import { useEffect, useState } from 'react'

/**
 * Re-renders once a minute, for anything showing where "now" is.
 *
 * One interval shared by every subscriber rather than one each: the board can
 * hold a few hundred of these at once. `subscribeToNowTick` is the same thing
 * for the class components that predate hooks.
 */
let listeners: Array<() => void> = []
let timer: ReturnType<typeof setInterval> | null = null

export function subscribeToNowTick(listener: () => void) {
  listeners.push(listener)

  if (!timer) {
    timer = setInterval(() => listeners.forEach(l => l()), 60 * 1000)
  }

  return () => {
    listeners = listeners.filter(l => l !== listener)

    if (listeners.length === 0 && timer) {
      clearInterval(timer)
      timer = null
    }
  }
}

export function useNowTick(): number {
  const [ tick, setTick ] = useState(0)

  useEffect(() => subscribeToNowTick(() => setTick(t => t + 1)), [])

  return tick
}
