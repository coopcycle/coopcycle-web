import React, { StrictMode } from 'react'
import { render } from 'react-dom'
import { createRoot } from 'react-dom/client'
import _ from 'lodash'
import axios from 'axios'

import stripe from './stripe'
import mercadopago from './mercadopago'
import paygreen from './paygreen'
import pawapay from './pawapay'
import { Disclaimer } from './cashOnDelivery'

import { disableBtn, enableBtn } from '../../widgets/button'
import PaymentMethodPicker from './PaymentMethodPicker'
import {
  selectOrderNodeId,
  selectShippingTimeRange,
} from '../../entities/order/reduxSlice'
import { selectPersistedTimeRange } from '../order/timeRange/reduxSlice'
import { checkTimeRange } from '../../utils/order/helpers'
import { apiSlice } from '../../api/slice'
import { notification } from 'antd'

import './paygreen.scss'

class CreditCard {
  constructor(config) {
    this.config = config
  }
}

const containsMethod = (methods, method) => !!_.find(methods, m => m.type === method)

export default function(formSelector, options) {

  const form = document.querySelector(formSelector)

  if (!form) {
    return
  }

  const submitButton = form.querySelector('input[type="submit"],button[type="submit"]')

  const orderErrorContainerEl = document.getElementById('order-error-container')
  const orderErrorContainerRoot = orderErrorContainerEl
    ? createRoot(orderErrorContainerEl)
    : null

  function setLoading(isLoading) {
    if (isLoading) {
      document.querySelector('[data-payment-button] > .loading').classList.remove('hidden')
      disableBtn(submitButton)
    } else {
      document.querySelector('[data-payment-button] > .loading').classList.add('hidden')
      enableBtn(submitButton)
    }
  }

  const methods = Array
    .from(form.querySelectorAll('input[name="checkout_payment[method]"]'))
    .map((el) => ({
      type: el.value,
      data: { ...el.dataset }
    }))

  disableBtn(submitButton)

  // When navigating back (e.g. from a hosted payment page), the browser may restore
  // this page from the back/forward cache, with the button still in loading state
  window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
      setLoading(false)
    }
  })

  const showCardSkeleton = () => {
    document.getElementById('card-element').innerHTML = `
      <div id="card-element-skeleton" class="space-y-3">
        <fieldset class="fieldset mb-3">
          <div class="skeleton h-4 w-52 mb-2 rounded"></div>
          <div class="skeleton h-10 w-64 rounded-md"></div>
        </fieldset>
        <div class="border border-base-300 rounded-md p-3 mb-3">
          <div class="skeleton h-6 w-full rounded"></div>
        </div>
        <div class="flex items-center gap-2">
          <div class="skeleton size-5 rounded"></div>
          <div class="skeleton h-4 w-52 rounded"></div>
        </div>
      </div>`
  }

  /**
   * A gift card covering the whole order leaves nothing to charge, so there
   * is no card payment and no reason to ask for a card -- collecting card
   * details we will never use is a good way to lose a customer at the last
   * step. What the gift card paid is rendered server-side with the rest of
   * the order summary, so an empty card area here is honest, not broken.
   */
  const clearCardElement = () => {
    cc && cc.unmount()
    document.getElementById('card-element').innerHTML = ''
  }

  let cc
  let payments = []
  let gatewayForCard = 'stripe'

  if (containsMethod(methods, 'card')) {

    gatewayForCard = options.card || 'stripe'
    const gatewayConfig = options.gatewayConfigs ? options.gatewayConfigs[gatewayForCard] : { publishableKey: options.publishableKey }

    switch (gatewayForCard) {
      case 'mercadopago':
        Object.assign(CreditCard.prototype, mercadopago)
        break
      case 'paygreen':
        Object.assign(CreditCard.prototype, paygreen)
        break
      case 'pawapay':
        Object.assign(CreditCard.prototype, pawapay)
        break
      case 'stripe':
      default:
        Object.assign(CreditCard.prototype, stripe)
    }

    cc = new CreditCard({
      gatewayConfig,
      amount: options.amount,
      onChange: (event) => {
        event.complete ? enableBtn(submitButton) : disableBtn(submitButton)
        if (event.error) {
          document.getElementById('card-errors').textContent = event.error.message
        } else {
          document.getElementById('card-errors').textContent = ''
        }
      },
      onSavedCreditCardSelected: (card) => {
        if (!card) {
          // used to blanck field when the card form is enabled
          document.querySelector(options.savedPaymentMethodElement).removeAttribute('value')
        } else {
          document.querySelector(options.savedPaymentMethodElement).setAttribute('value', card.id)
        }

      }
    })

    cc.init(form)
  }

  const handleCardPayment = (savedPaymentMethodId = null) => {
    cc.createToken(savedPaymentMethodId)
      .then(token => {
        if (token) {
          document.querySelector(options.tokenElement).setAttribute('value', token)
          form.submit()
        } else {
          setLoading(false)
        }
      })
      .catch(e => {
        setLoading(false)
        document.getElementById('card-errors').textContent = e.message
      })
  }

  const handlePayment = () => {
    let savedPaymentMethod = null
    if (options.savedPaymentMethodElement) {
      savedPaymentMethod = document.querySelector(options.savedPaymentMethodElement).getAttribute('value')
    }

    // Nothing left to charge: a gift card covered the order, or it is being
    // paid on delivery. There is no card element to read, so reaching for
    // one throws and the customer is left on a page that will not submit.
    // Hand it to the server and let it finish the checkout.
    const hasCard = !!_.find(payments, p => p.method.code === 'CARD')

    if (!hasCard) {
      form.submit()

      return
    }

    if (methods.length === 1 && containsMethod(methods, 'card')) {
      handleCardPayment(savedPaymentMethod)
    } else {

      const selectedMethod =
        form.querySelector('input[name="checkout_payment[method]"]:checked').value

      switch (selectedMethod) {
        // Both of these have a card complement to charge; the cases without
        // one were handled above.
        case 'edenred':
        case 'card':
          handleCardPayment(savedPaymentMethod)
          break
        case 'cash_on_delivery':
          form.submit()
          break
      }
    }
  }

  form.addEventListener('submit', async function(event) {
    event.preventDefault()

    setLoading(true)

    //FIXME: only /order/payment route is tested to provide redux store; add to other routes when needed
    const store = window._rootStore
    if (store) {
      const orderNodeId = selectOrderNodeId(store.getState())

      const shippingTimeRange = selectShippingTimeRange(store.getState())
      const persistedTimeRange = selectPersistedTimeRange(store.getState())

      // if the customer has already selected the time range, it will be checked on the server side
      if (!shippingTimeRange && persistedTimeRange) {
        try {
          await checkTimeRange(
            persistedTimeRange,
            store.getState,
            store.dispatch,
          )
        } catch (error) {
          setLoading(false)
          return
        }
      }

      let violations = null
      try {
        const { error } = await store.dispatch(
          apiSlice.endpoints.getOrderValidate.initiate(orderNodeId, {
            forceRefetch: true,
          }),
        )
        violations = error?.data?.violations
      } catch (error) {
        // ignore the request error and continue without the validation
        setLoading(false)
      }

      if (orderErrorContainerRoot && violations) {
        setLoading(false)
        orderErrorContainerRoot.render(
          <StrictMode>
            <div className="alert alert-danger">
              {violations.map((violation, index) => (
                <p key={index}>{violation.message}</p>
              ))}
            </div>
          </StrictMode>,
        )
        return
      }
    }

    handlePayment()
  })

  const onSelect = value => {
    form.querySelector(`input[name="checkout_payment[method]"][value="${value}"]`).checked = true
    document.getElementById('card-errors').textContent = ''
    axios
      .post(options.selectPaymentMethodURL, { method: value })
      .then(response => {

        // This will be used later in handlePayment function
        payments = response.data.payments

        switch (value) {

          case 'restoflash':
          case 'swile':
          case 'conecs':

            // When using a meal voucher, we use Paygreen hosted page
            // https://developers.paygreen.fr/docs/how-to-use-paygreen#hosted-page
            const url = response.data.paygreen.paygreen_hosted_payment_url;
            if (!url) {
              notification.error({ message: "Something went wrong" });
              break
            }
            window.location.href = url

            break

          case 'card':
          case 'edenred':

            const cashDisclaimer = document.getElementById('cash_on_delivery_disclaimer')
            if (cashDisclaimer) {
              // remove disclaimer for cash method if it was previously selected
              cashDisclaimer.remove()
            }

            const hasCard = !!_.find(response.data.payments, p => p.method.code === 'CARD')

            if (hasCard) {
              if (gatewayForCard === 'stripe') showCardSkeleton()
              cc.mount(document.getElementById('card-element'), value, response.data, options)
                .then((shouldEnableBtn = true) => {
                  document.getElementById('card-onmount-focus').scrollIntoView()
                  shouldEnableBtn && enableBtn(submitButton)
                })
                .catch(e => {
                  document.getElementById('card-errors').textContent = e.message
                })
            } else {
              // Nothing left to charge: a gift card covered the order.
              clearCardElement()
              enableBtn(submitButton)
            }

            break
          case 'cash_on_delivery':
            if (document.getElementById('card-element').children.length) {
              // remove cc form if it was previously mounted
              cc && cc.unmount()
            }

            enableBtn(submitButton)

            const disclaimer = document.getElementById('cash_on_delivery_disclaimer')

            if (!disclaimer) {
              // without this condition the disclaimer is rendered every time cash is selected
              const el = document.createElement('div')
              document.querySelector('#checkout_payment_method').appendChild(el)
              render(<Disclaimer />, el)
            }

            break
          default:
            cc && cc.unmount()
            document.getElementById('card-errors').textContent = ''
            enableBtn(submitButton)
        }
      })
      .catch(error => {
        // The server can refuse a method outright -- a gift card and a meal
        // voucher cannot be combined, and this page may predate the card
        // being applied. Without this the button simply stayed dead and the
        // customer was given no reason at all.
        clearCardElement()
        disableBtn(submitButton)
        document.getElementById('card-errors').textContent =
          error.response?.data?.message || error.message
      })
  }

  // Replace radio buttons

  document
    .querySelectorAll('#checkout_payment_method input[type="radio"]')
    .forEach(el => el.parentElement.classList.add('hidden'))

  if (methods.length === 1 && containsMethod(methods, 'card')) {
    if (gatewayForCard === 'stripe') showCardSkeleton()
    axios
      .post(options.selectPaymentMethodURL, { method: 'CARD' })
      .then(response => {

        // This will be used later in handlePayment function
        payments = response.data.payments

        // Same check onSelect makes. Without it, an order already paid for
        // in full by a gift card still puts a card form in front of the
        // customer -- and leaves the skeleton up forever if they ignore it.
        const hasCard = !!_.find(response.data.payments, p => p.method.code === 'CARD')

        if (!hasCard) {
          clearCardElement()
          enableBtn(submitButton)

          return
        }

        cc.mount(document.getElementById('card-element'), 'card', response.data, options).then((shouldEnableBtn = true) => {
          shouldEnableBtn && enableBtn(submitButton)
        })

      })
  } else {

    const el = document.createElement('div')
    document.querySelector('#checkout_payment_method').appendChild(el)

    render(
      <PaymentMethodPicker methods={methods} onSelect={onSelect} />,
      el
    )
  }
}
