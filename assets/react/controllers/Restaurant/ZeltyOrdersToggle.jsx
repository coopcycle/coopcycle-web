import React, { useEffect, useState } from 'react'
import { Switch } from 'antd'
import { CheckCircleFilled, StopFilled } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { AntdConfigProvider } from '../../../../js/app/utils/antd'

function getHttpClient() {
  return window._auth ? new window._auth.httpClient() : null
}

// Deliberately loud: this banner is the only place telling an admin whether
// orders are reaching the POS, so it has to be readable across the room.
const palette = {
  on: { border: '#237804', background: '#f6ffed', text: '#237804' },
  off: { border: '#a8071a', background: '#fff1f0', text: '#a8071a' },
}

// Why the server refused to switch the push on, in words an admin can act on.
const REASONS = {
  missing_api_key: 'ZELTY_ORDERS_TOGGLE_ERROR_MISSING_API_KEY',
  missing_delivery_fee_dish: 'ZELTY_ORDERS_TOGGLE_ERROR_MISSING_DISH',
  unknown_delivery_fee_dish: 'ZELTY_ORDERS_TOGGLE_ERROR_UNKNOWN_DISH',
  zelty_unreachable: 'ZELTY_ORDERS_TOGGLE_ERROR_UNREACHABLE',
}

export default function ZeltyOrdersToggle({
  restaurantId,
  enabled: initialEnabled = true,
  visible: initialVisible = false,
}) {
  const { t } = useTranslation()
  const [enabled, setEnabled] = useState(initialEnabled)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState(null)
  const [visible, setVisible] = useState(initialVisible)

  useEffect(() => {
    // The API key can be saved without a page reload, via the "Connect" button.
    const reveal = () => setVisible(true)
    document.addEventListener('zelty:connected', reveal)
    return () => document.removeEventListener('zelty:connected', reveal)
  }, [])

  if (!visible) {
    return null
  }

  const handleChange = async checked => {
    const client = getHttpClient()
    if (!client) return

    const previous = enabled

    setEnabled(checked)
    setSaving(true)
    setError(null)

    const { response, error } = await client.post(
      `//${window.location.host}/admin/restaurant/${restaurantId}/zelty/orders-enabled`,
      { enabled: checked },
    )

    setSaving(false)

    if (error || typeof response?.enabled !== 'boolean') {
      setEnabled(previous)
      // Turning the push on is refused when the restaurant has no delivery fee
      // dish Zelty recognises. Say which of those it is: the generic message
      // left an admin with nothing to act on. On a 4xx the client hands back
      // the axios error with response: null, so the body is on the error.
      const reason = error?.response?.data?.error
      setError(t(REASONS[reason] ?? 'ZELTY_ORDERS_TOGGLE_ERROR'))
      return
    }

    setEnabled(response.enabled)
  }

  const colors = enabled ? palette.on : palette.off
  const Icon = enabled ? CheckCircleFilled : StopFilled

  return (
    <AntdConfigProvider>
      <div
        style={{
          display: 'flex',
          alignItems: 'center',
          gap: '1rem',
          padding: '1.25rem 1.5rem',
          border: `3px solid ${colors.border}`,
          borderRadius: '6px',
          background: colors.background,
          color: colors.text,
        }}>
        <Icon style={{ fontSize: '2.5rem' }} />
        <div style={{ flex: 1 }}>
          <div
            style={{
              fontSize: '1.5rem',
              fontWeight: 700,
              lineHeight: 1.2,
              textTransform: 'uppercase',
            }}>
            {enabled
              ? t('ZELTY_ORDERS_TOGGLE_ON_TITLE')
              : t('ZELTY_ORDERS_TOGGLE_OFF_TITLE')}
          </div>
          <div style={{ fontSize: '1rem' }}>
            {enabled
              ? t('ZELTY_ORDERS_TOGGLE_ON_HELP')
              : t('ZELTY_ORDERS_TOGGLE_OFF_HELP')}
          </div>
          {error && (
            <div style={{ fontSize: '1rem', fontWeight: 700 }}>{error}</div>
          )}
        </div>
        <Switch
          checked={enabled}
          loading={saving}
          onChange={handleChange}
          checkedChildren={t('ZELTY_ORDERS_TOGGLE_ON_LABEL')}
          unCheckedChildren={t('ZELTY_ORDERS_TOGGLE_OFF_LABEL')}
          style={{ transform: 'scale(1.4)', transformOrigin: 'right center' }}
        />
      </div>
    </AntdConfigProvider>
  )
}
