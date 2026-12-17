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

// What the board says when a delivery we sent comes back, or is taken.
// The tasks are back in "unassigned" on their own: this says why, and that
// someone has to assign them again. No toast for our own sending or withdrawal.
const RETURNED_STATES = ['rejected', 'expired', 'released', 'unreachable']

export function subcontractNotice(subcontract) {
  switch (subcontract?.state) {
    case 'accepted':
      return { type: 'success', key: 'ADMIN_DASHBOARD_SUBCONTRACT_ACCEPTED' }
    case 'rejected':
      return { type: 'warning', key: 'ADMIN_DASHBOARD_SUBCONTRACT_REJECTED' }
    case 'expired':
      return { type: 'warning', key: 'ADMIN_DASHBOARD_SUBCONTRACT_EXPIRED' }
    case 'released':
      return { type: 'warning', key: 'ADMIN_DASHBOARD_SUBCONTRACT_RELEASED' }
    case 'unreachable':
      return { type: 'warning', key: 'ADMIN_DASHBOARD_SUBCONTRACT_UNREACHABLE' }
    default:
      return null
  }
}

export function isReturnedToUs(subcontract) {
  return RETURNED_STATES.includes(subcontract?.state)
}

// The backend explains a refusal it expects (400, 409) in the dispatcher's
// language. Anything else (a crash, the network) gets our own words.
export function subcontractingErrorMessage(error, fallback) {
  const status = error?.response?.status
  const description = error?.response?.data?.['hydra:description']

  if ([400, 409].includes(status) && description) {
    return description
  }

  return fallback
}
