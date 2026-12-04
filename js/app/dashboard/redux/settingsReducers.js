import _ from 'lodash'

import {
  SET_FILTER_VALUE,
  RESET_FILTERS,
  SHOW_RECURRENCE_RULES,
  SET_TOURS_ENABLED,
  setGeneralSettings,
  setMapFilterValue,
} from './actions'

export const defaultFilters = {
  showFinishedTasks: true,
  showCancelledTasks: false,
  showIncidentReportedTasks: true,
  alwaysShowUnassignedTasks: false,
  tags: [],
  excludedTags: [],
  excludedOrgs: [],
  includedOrgs: [],
  hiddenCouriers: [],
  timeRange: [0, 24],
  onlyFilter: null,
  unassignedTasksFilters: {
    excludedTags: [],
    includedTags: [],
    excludedOrgs: [],
    includedOrgs: []
  }
}

export const defaultSettings = {
  clustersEnabled: false,
  polylineStyle: 'normal',
  isRecurrenceRulesVisible: true,
  useAvatarColors: false,
  showDistanceAndTime: true,
  showWeightAndVolumeUnit: true,
  // Only ever consulted when the deployment has the layer turned on at all,
  // so defaulting to true means enabling it for a tenant actually shows it.
  precogEnabled: true,
  toursEnabled: false, // is the tour column expanded
  // Which view of the board is shown: the map and its lists, or the timeline.
  // Changing the date is a full page navigation, so this has to survive a
  // reload or the dispatcher is thrown back to the map on every day change.
  dashboardView: 'map', // 'map' | 'timeline'
  timelineZoom: 72, // px per hour
  timelineFullDay: false, // show 00:00-24:00 rather than just the hours in use
  timelineLocked: false, // block dragging, for reading the board without editing it
}

export const defaultMapFilters = {
  showUnassignedTours: true,
  showAssigned: true
}

export const initialState = {
  ...defaultSettings,
  filters: defaultFilters,
  isDefaultFilters: true,
  mapFilters: defaultMapFilters
}

export default (state = initialState, action) => {
  switch (action.type) {

  case SHOW_RECURRENCE_RULES:
    return {
      ...state,
      isRecurrenceRulesVisible: action.isChecked
    }

  case SET_FILTER_VALUE:

    const newFilters = {
      ...state.filters,
      [action.key]: action.value
    }

    return {
      ...state,
      filters: newFilters,
      isDefaultFilters: _.isEqual(newFilters, defaultFilters)
    }

  case setMapFilterValue.type:
    const newMapFilters = {
      ...state.mapFilters,
      [action.payload.key]: action.payload.value
    }

    return {
      ...state,
      mapFilters: newMapFilters
    }

  case RESET_FILTERS:

    return {
      ...state,
      filters: defaultFilters,
      isDefaultFilters: true
    }

  case setGeneralSettings.type:
    return {
      ...state,
      ...action.payload
    }

  case SET_TOURS_ENABLED:

    return {
      ...state,
      toursEnabled: action.enabled
    }
  }

  let isDefaultFilters = initialState.isDefaultFilters

  return {
    ...state,
    filters: Object.prototype.hasOwnProperty.call(state, 'filters') ? state.filters : initialState.filters,
    isDefaultFilters: Object.prototype.hasOwnProperty.call(state, 'isDefaultFilters') ? state.isDefaultFilters : isDefaultFilters,
  }
}
