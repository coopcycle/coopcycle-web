import React, { createRef } from 'react'
import { createRoot } from 'react-dom/client'
import { Provider } from 'react-redux'
import lottie from 'lottie-web'
import { I18nextProvider } from 'react-i18next'
import moment from 'moment'

import i18n from '../i18n'

import { createStoreFromPreloadedState } from './redux/store'
import DashboardBody from './components/DashboardBody'
import Navbar from './components/Navbar'
import Modals from './components/Modals'
import { updateRightPanelSize } from './redux/actions'
import { recurrenceRulesAdapter } from './redux/selectors'
import { initialState as settingsInitialState, defaultFilters, defaultSettings, defaultMapFilters } from './redux/settingsReducers'

import 'react-phone-number-input/style.css'
import './dashboard.scss'

import { organizationAdapter, taskAdapter, taskListAdapter, tourAdapter, trailerAdapter, vehicleAdapter, warehouseAdapter } from '../coopcycle-frontend-js/logistics/redux'
import _ from 'lodash'
import { createClient } from './utils/client'
import { RootWithDefaults } from '../utils/react'

const dashboardEl = document.getElementById('dashboard')
const date = moment(dashboardEl.dataset.date)
const jwtToken = dashboardEl.dataset.jwt

async function start(tasksRequest, tasksListsRequest, toursRequest) {

  let allTasks
  let taskLists
  let tours

  await Promise.all([tasksRequest, tasksListsRequest, toursRequest]).then((values) => {
    const [taskRes, taskListRes, toursRes] = values
    allTasks = taskRes // paginatedRequest returns data directly
    taskLists = taskListRes.data['hydra:member']
    tours = toursRes.data['hydra:member']
  })

  const preloadedPositions = JSON.parse(dashboardEl.dataset.positions)
  const positions = preloadedPositions.map(pos => ({
    username: pos.username,
    coords: { lat: pos.latitude, lng: pos.longitude },
    lastSeen: moment(pos.timestamp, 'X'),
  }))

  const initialTask = dashboardEl.dataset.initialTask ? JSON.parse(dashboardEl.dataset.initialTask) : null

  let preloadedState = {
    logistics : {
      date,
      entities: {
        tasks: taskAdapter.upsertMany(
          taskAdapter.getInitialState(),
          allTasks
        ),
        taskLists: taskListAdapter.upsertMany(
          taskListAdapter.getInitialState(),
          taskLists
        ),
        tours: tourAdapter.upsertMany(
          tourAdapter.getInitialState(),
          tours
        ),
        organizations: organizationAdapter.getInitialState(),
        vehicles: vehicleAdapter.getInitialState(),
        trailers: trailerAdapter.getInitialState(),
        warehouses: warehouseAdapter.getInitialState(),
      }
    },
    jwt: jwtToken,
    rrules: recurrenceRulesAdapter.upsertMany(
      recurrenceRulesAdapter.getInitialState(),
      JSON.parse(dashboardEl.dataset.rrules)
    ),
    config: {
      timezone: dashboardEl.dataset.timezone,
      centrifugoToken: dashboardEl.dataset.centrifugoToken,
      centrifugoTrackingChannel: dashboardEl.dataset.centrifugoTrackingChannel,
      centrifugoEventsChannel: dashboardEl.dataset.centrifugoEventsChannel,
      stores: JSON.parse(dashboardEl.dataset.stores),
      tags: JSON.parse(dashboardEl.dataset.tags),
      couriersList: JSON.parse(dashboardEl.dataset.couriersList),
      nav: dashboardEl.dataset.nav,
      pickupClusterAddresses: JSON.parse(dashboardEl.dataset.pickupClusterAddresses),
      exportEnabled: dashboardEl.dataset.exportEnabled,
      initialTask: initialTask,
      precogEnabled: dashboardEl.dataset.precogEnabled === 'true',
      subcontractingEnabled: dashboardEl.dataset.subcontractingEnabled === 'true',
      shiftPlanningEnabled: dashboardEl.dataset.shiftPlanningEnabled === 'true',
    },
    tracking: {
      positions,
    },
    // Carts already in flight when the board opened. Centrifugo only carries
    // what happens from now on, so without this the first minute and a half of
    // a freshly loaded board would be blank for no reason.
    precog: {
      ghosts: Object.fromEntries(
        JSON.parse(dashboardEl.dataset.precog || '[]').map(ghost => [ ghost.id, ghost ])
      ),
      completions: {},
    },
    settings: settingsInitialState,
  }

  const persistedFilters = JSON.parse(window.localStorage.getItem("cpccl__dshbd__fltrs"))
  const persistedMapFilters = JSON.parse(window.localStorage.getItem("cpccl__dshbd__map__fltrs"))
  const persistedSettings = JSON.parse(window.localStorage.getItem("cpccl__dshbd__settings"))

  const initialFilters = {...defaultFilters, ...persistedFilters}
  const initialMapFilters = {...defaultMapFilters, ...persistedMapFilters}
  const initialSettings = {...defaultSettings, ...persistedSettings}

  preloadedState = {
    ...preloadedState,
    settings: {
      ...initialSettings,
      filters: initialFilters,
      mapFilters: initialMapFilters,
      isDefaultFilters: persistedFilters ? _.isEqual(persistedFilters, defaultFilters) : true
    }
  }

  // the empty tour panels are initially open
  let expandedToursIds = []
  tours.forEach((tour) => {if (tour.items.length == 0) {expandedToursIds.push(tour['@id'])}})

  _.merge(preloadedState, {
    logistics: {
      ui: {
        expandedTourPanelsIds: expandedToursIds,
        expandedTaskListPanelsIds: [],
        expandedTasksGroupPanelIds: [],
        loadingTourPanelsIds: [],
        unassignedTasksIdsOrder: [],
        unassignedToursOrGroupsOrderIds: [],
        organizationsLoading: true,
        trailersLoading: true,
        vehiclesLoading: true,
        warehousesLoading: true,
      }
    }
  })

  const store = createStoreFromPreloadedState(preloadedState)

  const mapRef = createRef()

  const root = createRoot(document.getElementById('dashboard'))

  root.render(
    <RootWithDefaults>
      <Provider store={ store }>
        <I18nextProvider i18n={ i18n }>
            <div className="dashboard__toolbar-container">
              <Navbar />
            </div>
            <DashboardBody
              loadingAnim={ loadingAnim }
              mapRef={ mapRef }
              onResize={ sizes => store.dispatch(updateRightPanelSize(sizes[1])) }
            />
            <Modals />
        </I18nextProvider>
      </Provider>
    </RootWithDefaults>
  )

  // hide export modal after button click
  $('#export-modal button').on('click', () => setTimeout(() => $('#export-modal').modal('hide'), 400))
}

const loadingAnim = lottie.loadAnimation({
  container: document.querySelector('#dashboard__loader'),
  renderer: 'svg',
  loop: true,
  autoplay: true,
  path: '/img/loading.json'
})

loadingAnim.addEventListener('DOMLoaded', function() {
  const headers = {
    'Authorization': `Bearer ${jwtToken}`,
    'Accept': 'application/ld+json',
    'Content-Type': 'application/ld+json'
  }

  const client = createClient(() => {}) // do-nothing dispatch function, as we have a fresh token from the initial load + no initialized store yet

  const tasksRequest = client.paginatedRequest({
    method: 'GET',
    url: `${ window.Routing.generate('_api_/tasks{._format}_get_collection') }?date=${date.format('YYYY-MM-DD')}&pagination=true&itemsPerPage=100`,
    headers: headers
  })

  const tasksListsRequest = client.request({
    method: 'GET',
    url: `${ window.Routing.generate('_api_/task_lists/v2_get_collection') }?date=${date.format('YYYY-MM-DD')}`,
    headers: headers
  })

  const toursRequest = client.request({
    method: 'GET',
    url: `${ window.Routing.generate('_api_/tours{._format}_get_collection') }?date=${date.format('YYYY-MM-DD')}`,
    headers: headers
  })

  // the delay is here to avoid a glitch in the animation when there is no tasks to load
  // fire the initial loading requests then wait
  setTimeout(() => start(
    tasksRequest,
    tasksListsRequest,
    toursRequest
  ), 400)
})
