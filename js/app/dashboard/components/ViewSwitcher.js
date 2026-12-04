import React from 'react'
import { useDispatch, useSelector } from 'react-redux'
import { useTranslation } from 'react-i18next'
import { Segmented, Tooltip } from 'antd'
import { BarsOutlined, EnvironmentOutlined } from '@ant-design/icons'

import { setGeneralSettings } from '../redux/actions'
import { selectDashboardView } from '../redux/selectors'

/**
 * Map or timeline.
 *
 * The choice is a setting rather than component state, so it is persisted
 * alongside the rest of them: changing the date reloads the whole page, and a
 * dispatcher working in the timeline should not be dropped back onto the map
 * every time they step to the next day.
 */
export default function ViewSwitcher({ withLabels = true }) {

  const dispatch = useDispatch()
  const { t } = useTranslation()
  const view = useSelector(selectDashboardView)

  const options = [
    {
      value: 'map',
      icon: <EnvironmentOutlined />,
      label: withLabels ? t('ADMIN_DASHBOARD_VIEW_MAP') : null,
      title: t('ADMIN_DASHBOARD_VIEW_MAP'),
    },
    {
      value: 'timeline',
      icon: <BarsOutlined />,
      label: withLabels ? t('ADMIN_DASHBOARD_VIEW_TIMELINE') : null,
      title: t('ADMIN_DASHBOARD_VIEW_TIMELINE'),
    },
  ]

  return (
    <Segmented
      data-testid="view-switcher"
      value={ view }
      onChange={ value => dispatch(setGeneralSettings({ dashboardView: value })) }
      options={ options.map(({ value, icon, label, title }) => ({
        value,
        label: (
          <Tooltip title={ title }>
            <span>{ icon }{ label ? <span className="ml-1">{ label }</span> : null }</span>
          </Tooltip>
        ),
      })) }
    />
  )
}
