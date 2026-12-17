import { useEffect, useState } from 'react'

// The current time, renewed every `interval` ms: for a countdown that must go
// down between two updates of the data it is based on.
export function useNow(interval) {
  const [now, setNow] = useState(() => Date.now())

  useEffect(() => {
    const timer = setInterval(() => setNow(Date.now()), interval)

    return () => clearInterval(timer)
  }, [interval])

  return now
}
