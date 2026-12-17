// A task we sent to a subcontractor coop, as the board shows it.
// While the subcontractor hasn't answered, our dispatchers can still assign it:
// the request is withdrawn first. Once accepted, the task is theirs: read-only.

const DONE_BY_SUBCONTRACTOR = ['accepted', 'completed', 'failed']

export function isAwaitingSubcontractor(task) {
  return task?.subcontract?.state === 'pending'
}

export function isDoneBySubcontractor(task) {
  return DONE_BY_SUBCONTRACTOR.includes(task?.subcontract?.state)
}

// A task we do for a contractor coop: it carries the contractor's reference.
// It is given back to the contractor rather than cancelled, so they know.
export function isForContractor(task) {
  return Boolean(task?.metadata?.subcontract_ref)
}
