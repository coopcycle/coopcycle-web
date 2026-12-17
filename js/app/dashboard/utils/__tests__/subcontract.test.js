import { isReturnedToUs, subcontractingErrorMessage, subcontractNotice } from '../subcontract'

describe('subcontractNotice', () => {
  it('tells when a partner takes the delivery', () => {
    expect(subcontractNotice({ state: 'accepted' })).toEqual({
      type: 'success',
      key: 'ADMIN_DASHBOARD_SUBCONTRACT_ACCEPTED',
    })
  })

  it.each(['rejected', 'expired', 'released', 'unreachable'])('warns when the tasks come back (%s)', state => {
    expect(subcontractNotice({ state }).type).toBe('warning')
    expect(isReturnedToUs({ state })).toBe(true)
  })

  it.each(['pending', 'withdrawn', 'cancelled', 'completed', 'failed'])(
    'says nothing for what we did ourselves or what follows (%s)',
    state => {
      expect(subcontractNotice({ state })).toBeNull()
      expect(isReturnedToUs({ state })).toBe(false)
    },
  )

  it('says nothing without a subcontract', () => {
    expect(subcontractNotice(undefined)).toBeNull()
  })
})

describe('subcontractingErrorMessage', () => {
  const error = (status, description) => ({
    message: `Request failed with status code ${status}`,
    response: { status, data: { 'hydra:description': description } },
  })

  it('keeps the explanation of a refusal the backend expects', () => {
    expect(subcontractingErrorMessage(error(409, 'Coop B is closed on Sundays'), 'fallback'))
      .toBe('Coop B is closed on Sundays')
    expect(subcontractingErrorMessage(error(400, 'One delivery at a time'), 'fallback'))
      .toBe('One delivery at a time')
  })

  it('uses our own words for anything else', () => {
    expect(subcontractingErrorMessage(error(500, 'An error occurred'), 'fallback')).toBe('fallback')
    expect(subcontractingErrorMessage(error(404, 'Subcontractor not found'), 'fallback')).toBe('fallback')
    expect(subcontractingErrorMessage(new Error('Network Error'), 'fallback')).toBe('fallback')
  })
})
