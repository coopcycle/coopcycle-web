import React, { useState } from 'react'
import { useDispatch, useSelector } from 'react-redux'
import { useTranslation } from 'react-i18next'
import moment from 'moment'
import {
  Layout,
  DatePicker,
  Button,
  Dropdown,
  Space,
  Drawer,
  Tag,
  Tooltip,
  Grid,
} from 'antd'
import {
  MenuOutlined,
  LeftOutlined,
  RightOutlined,
  SettingOutlined,
  PlusOutlined,
  EllipsisOutlined,
  ClockCircleOutlined,
} from '@ant-design/icons'

import {
  openFiltersModal,
  resetFilters,
  openSettings,
  openExportModal,
  openNewTaskModal,
  openNewRecurrenceRuleModal,
} from '../redux/actions';
import { selectSelectedDate } from '../../coopcycle-frontend-js/logistics/redux'
import DeliveryCreateNewButton from '../../components/DeliveryCreateNewButton'
import { selectHiddenTasksCount, selectNav, selectStores } from '../redux/selectors';
import SearchInput from './SearchInput'
import PrecogCounter from './PrecogCounter'
import ViewSwitcher from './ViewSwitcher'

const { Header } = Layout
const { useBreakpoint } = Grid

const DateNavigation = () => {
  const selectedDate = useSelector(selectSelectedDate)
  const nav = useSelector(selectNav)

  const prevUrl = window.Routing.generate('admin_dashboard_fullscreen', {
    date: moment(selectedDate).subtract(1, 'days').format('YYYY-MM-DD'),
    nav: nav,
  })
  const nextUrl = window.Routing.generate('admin_dashboard_fullscreen', {
    date: moment(selectedDate).add(1, 'days').format('YYYY-MM-DD'),
    nav: nav,
  })

  const handleDateChange = date => {
    if (date) {
      queueMicrotask(() => {
        window.location.href = window.Routing.generate(
          'admin_dashboard_fullscreen',
          {
            date: date.format('YYYY-MM-DD'),
            nav: nav,
          },
        )
      })
    }
  }

  return (
    <Space.Compact>
      <Button
        icon={<LeftOutlined />}
        onClick={() => (window.location.href = prevUrl)}
      />
      <DatePicker
        format="ll"
        value={moment(selectedDate)}
        onChange={handleDateChange}
        style={{ width: 140 }}
      />
      <Button
        icon={<RightOutlined />}
        onClick={() => (window.location.href = nextUrl)}
      />
    </Space.Compact>
  )
}

const ExportButton = ({ onClick }) => {
  const { t } = useTranslation()
  const dispatch = useDispatch()

  const exportEnabled = useSelector(
    state => state.config.exportEnabled === 'on',
  )

  if (!exportEnabled) return null

  return (
    <Button
      type="text"
      icon={<i className="fa fa-download mr-2" aria-hidden="true" />}
      onClick={() => {
        dispatch(openExportModal())
        if (onClick) {
          onClick()
        }
      }}>
      {t('ADMIN_DASHBOARD_NAV_EXPORT')}
    </Button>
  )
}

/**
 * Importing happens on /admin/deliveries, where the import can be followed, stopped and
 * undone. A tab of its own: the board is what the dispatcher was doing, and an import is
 * a few minutes of watching a progress bar.
 */
const ImportButton = ({ onClick }) => {
  const { t } = useTranslation()

  return (
    <Button
      type="text"
      icon={<i className="fa fa-upload mr-2" aria-hidden="true" />}
      href={window.Routing.generate('admin_deliveries', { upload: 'tasks' })}
      target="_blank"
      rel="noopener"
      onClick={onClick}>
      {t('ADMIN_DASHBOARD_NAV_IMPORT')}
    </Button>
  )
}

const Filters = ({
  withOpenLabel = false,
  withClearLabel = false,
  withHiddenCount = false,
}) => {
  const { t } = useTranslation()
  const dispatch = useDispatch()

  const isDefaultFilters = useSelector(state => state.settings.isDefaultFilters)
  const isActive = !isDefaultFilters
  const hiddenTasksCount = useSelector(selectHiddenTasksCount)

  return (
    <Space>
      {withHiddenCount && hiddenTasksCount > 0 && (
        <Tooltip title={t('ADMIN_DASHBOARD_NAV_FILTERS_HIDDEN_TASKS_HELP')}>
          <Tag color="warning" className="m-0">
            {t('ADMIN_DASHBOARD_NAV_FILTERS_HIDDEN_TASKS', {
              count: hiddenTasksCount,
            })}
          </Tag>
        </Tooltip>
      )}
      <Tooltip title={t('ADMIN_DASHBOARD_NAV_FILTERS')}>
        <Button
          type={isActive ? 'primary' : 'text'}
          icon={<i className="fa fa-sliders mr-2" aria-hidden="true" />}
          onClick={() => dispatch(openFiltersModal())}>
          {withOpenLabel ? t('ADMIN_DASHBOARD_NAV_FILTERS') : null}
        </Button>
      </Tooltip>
      {!isDefaultFilters && (
        <Tooltip title={t('ADMIN_DASHBOARD_NAV_FILTERS_CLEAR')}>
          <Button
            type="text"
            icon={<i className="fa fa-times-circle mr-2" aria-hidden="true" />}
            onClick={() => dispatch(resetFilters())}>
            {withClearLabel ? t('ADMIN_DASHBOARD_NAV_FILTERS_CLEAR') : null}
          </Button>
        </Tooltip>
      )}
    </Space>
  )
}

const CreateNewOrderButton = ({ withLabel = false }) => {
  const { t } = useTranslation()
  const stores = useSelector(selectStores)

  return (
    <DeliveryCreateNewButton
      stores={stores}
      routes={{
        store_new: 'admin_store_delivery_new',
      }}
      openInNewTab
      buttonComponent={
        // `title` rather than an antd Tooltip: DeliveryCreateNewButton clones
        // this element to attach its own onClick, so a wrapper would take the
        // handler and the button would stop opening anything.
        <Button
          type="text"
          icon={<PlusOutlined />}
          title={withLabel ? undefined : t('CREATE_NEW_ORDER')}
          aria-label={t('CREATE_NEW_ORDER')}>
          {withLabel ? t('CREATE_NEW_ORDER') : null}
        </Button>
      }
    />
  )
}

const LegacyCreateNewButtons = () => {
  const { t } = useTranslation()
  const dispatch = useDispatch()

  const menuItems = [
    {
      key: 'create-task',
      label: t('ADMIN_DASHBOARD_CREATE_TASK'),
      icon: <PlusOutlined />,
      onClick: () => dispatch(openNewTaskModal()),
    },
    {
      key: 'create-recurrence-rule',
      label: t('ADMIN_DASHBOARD_CREATE_RECURRENCE_RULE'),
      icon: <ClockCircleOutlined />,
      onClick: () => dispatch(openNewRecurrenceRuleModal()),
    },
  ]

  return (
    <Tooltip title={t('MORE')}>
      <Dropdown
        menu={{ items: menuItems }}
        trigger={['click']}
        placement="bottomRight">
        <Button
          data-testid="more-button"
          type="text"
          icon={<EllipsisOutlined />}
        />
      </Dropdown>
    </Tooltip>
  )
}

const SettingsButton = ({ withLabel = false, onClick }) => {
  const { t } = useTranslation()
  const dispatch = useDispatch()

  return (
    <Tooltip title={t('ADMIN_DASHBOARD_NAV_SETTINGS')}>
      <Button
        type="text"
        data-testid="settings-button"
        icon={<SettingOutlined />}
        onClick={() => {
          dispatch(openSettings())
          if (onClick) {
            onClick()
          }
        }}>
        {withLabel ? t('ADMIN_DASHBOARD_NAV_SETTINGS') : null}
      </Button>
    </Tooltip>
  )
}

const LiveUpdatesStatus = () => {
  return (
    <div className="d-flex align-items-center">
      <span className="pulse" id="pulse"></span>
      <PrecogCounter />
    </div>
  )
}

const OverflowButton = ({ setIsOverflowMenuVisible }) => {
  const { t } = useTranslation()

  return (
    <Tooltip title={t('MORE')}>
      <Button
        type="text"
        icon={<MenuOutlined />}
        onClick={() => setIsOverflowMenuVisible(true)}
      />
    </Tooltip>
  )
}

const OverflowMenu = ({
  isOverflowMenuVisible,
  setIsOverflowMenuVisible,
  children,
}) => {
  const { t } = useTranslation()
  return (
    <Drawer
      title={t('MORE')}
      placement="right"
      onClose={() => setIsOverflowMenuVisible(false)}
      open={isOverflowMenuVisible}
      width={300}>
      <div
        style={{
          display: 'flex',
          flexDirection: 'column',
          gap: '8px',
        }}>
        {children}
      </div>
    </Drawer>
  )
}

const Bar = ({ children }) => {
  return (
    <div
      style={{
        height: '50px',
        padding: '0 16px',
        background: '#f8f8f8',
        borderBottom: '1px solid #e7e7e7',
        display: 'flex',
        alignItems: 'center',
        justifyContent: 'space-between',
      }}>
      {children}
    </div>
  )
}

const NavbarAntd = () => {
  const { t } = useTranslation()
  const dispatch = useDispatch()
  const screens = useBreakpoint()
  const [isOverflowMenuVisible, setIsOverflowMenuVisible] = useState(false)

  if (screens.xl) {
    return (
      <Bar>
        <Space>
          <DateNavigation />

          <ViewSwitcher withLabels={screens.xxl} />

          <Space>
            <ExportButton />
            <ImportButton />
          </Space>

          <SearchInput />

          <Filters
            withOpenLabel
            withClearLabel={screens.xxl}
            withHiddenCount={screens.xxl}
          />
        </Space>

        <Space>
          <CreateNewOrderButton withLabel={screens.xxl} />
          <LegacyCreateNewButtons />
        </Space>

        <Space>
          <SettingsButton withLabel={screens.xxl} />
          <LiveUpdatesStatus />
        </Space>
      </Bar>
    )
  } else if (screens.md) {
    return (
      <>
        <Bar>
          <Space>
            <DateNavigation />

            <ViewSwitcher withLabels={false} />

            <SearchInput />

            <Filters />
          </Space>

          <Space>
            <CreateNewOrderButton />
            <LegacyCreateNewButtons />
          </Space>

          <Space>
            <LiveUpdatesStatus />
            <OverflowButton
              setIsOverflowMenuVisible={setIsOverflowMenuVisible}
            />
          </Space>
        </Bar>
        <OverflowMenu
          isOverflowMenuVisible={isOverflowMenuVisible}
          setIsOverflowMenuVisible={setIsOverflowMenuVisible}>
          <>
            <ExportButton onClick={() => setIsOverflowMenuVisible(false)} />
            <ImportButton onClick={() => setIsOverflowMenuVisible(false)} />
            <SettingsButton
              withLabel
              onClick={() => setIsOverflowMenuVisible(false)}
            />
          </>
        </OverflowMenu>
      </>
    )
  }

  return (
    <>
      <Bar>
        <Space>
          <DateNavigation />

          <ViewSwitcher withLabels={false} />

          <SearchInput />

          <Filters />
        </Space>

        <Space>
          <LiveUpdatesStatus />
          <OverflowButton setIsOverflowMenuVisible={setIsOverflowMenuVisible} />
        </Space>
      </Bar>
      <OverflowMenu
        isOverflowMenuVisible={isOverflowMenuVisible}
        setIsOverflowMenuVisible={setIsOverflowMenuVisible}>
        <>
          <ExportButton onClick={() => setIsOverflowMenuVisible(false)} />
          <ImportButton onClick={() => setIsOverflowMenuVisible(false)} />
          <CreateNewOrderButton withLabel />
          <Button
            type="text"
            block
            icon={<PlusOutlined />}
            onClick={() => {
              setIsOverflowMenuVisible(false)
              dispatch(openNewTaskModal())
            }}>
            {t('ADMIN_DASHBOARD_CREATE_TASK')}
          </Button>
          <Button
            type="text"
            block
            icon={<ClockCircleOutlined />}
            onClick={() => {
              setIsOverflowMenuVisible(false)
              dispatch(openNewRecurrenceRuleModal())
            }}>
            {t('ADMIN_DASHBOARD_CREATE_RECURRENCE_RULE')}
          </Button>
          <SettingsButton
            withLabel
            onClick={() => setIsOverflowMenuVisible(false)}
          />
        </>
      </OverflowMenu>
    </>
  )
}

export default NavbarAntd
