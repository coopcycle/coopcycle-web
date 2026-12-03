import React from 'react'
import { Tooltip } from 'antd'
import clsx from 'clsx'
import { useTranslation } from 'react-i18next'

type Props = {
  /** Seconds of routed work on the list, or null when it has not been routed */
  duration?: number | null
  /** Metres */
  distance?: number | null
  /** Grams */
  weight?: number | null
  /** Hours the rider is rostered for today, or null when there is no roster */
  rosteredHours: number | null
}

const hours = (seconds: number) => (seconds / 3600).toFixed(1)

/**
 * The one-line read on a rider's day: work against roster, load, distance.
 *
 * Showing both halves of the ratio is the whole point -- an assigned figure on
 * its own says nothing about whether the day is full.
 */
export default function RowSummary({ duration, distance, weight, rosteredHours }: Props) {

  const { t } = useTranslation()

  const assigned = duration ?? 0
  const over = rosteredHours !== null && assigned / 3600 > rosteredHours

  return (
    <span className="dashboard__timeline__row__summary">
      <Tooltip title={ t('ADMIN_DASHBOARD_TIMELINE_SUMMARY_HOURS') }>
        <span className={ clsx({ 'dashboard__timeline__row__summary--over': over }) }>
          { hours(assigned) }
          { rosteredHours !== null ? ` / ${rosteredHours.toFixed(1)}` : '' }
          { ' h' }
        </span>
      </Tooltip>
      <span className="mx-1">·</span>
      <span>{ ((weight ?? 0) / 1000).toFixed(0) } kg</span>
      <span className="mx-1">·</span>
      <span>{ ((distance ?? 0) / 1000).toFixed(1) } km</span>
    </span>
  )
}
