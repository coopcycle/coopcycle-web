import React, { useEffect, useState } from 'react'
import moment from 'moment'
import { Button, Input, Space } from 'antd'
import { useTranslation } from 'react-i18next'
import { toast } from 'react-toastify'

import {
  useGetPendingSubcontractRequestsQuery,
  useAcceptSubcontractRequestMutation,
  useRejectSubcontractRequestMutation,
} from '../../api/slice'
import { money } from '../../utils/format'

// Requests expire within minutes: keep the list and the time left fresh
const POLLING_INTERVAL = 30000

function _timeWindow({ after, before }) {
  if (!after) {
    return moment(before).calendar()
  }

  return `${moment(after).calendar()} – ${moment(before).format('LT')}`
}

const RequestedTask = ({ task }) => (
  <div className="d-flex">
    <i
      className={`fa fa-fw mt-1 mr-1 ${task.type === 'PICKUP' ? 'fa-cube' : 'fa-arrow-down'}`}></i>
    <div className="flex-grow-1">
      <div>{task.streetAddress}</div>
      <div className="text-muted small">{_timeWindow(task)}</div>
      {task.comments ? (
        <div className="text-muted small font-italic">{task.comments}</div>
      ) : null}
    </div>
  </div>
)

const RejectForm = ({ isLoading, onReject, onCancel }) => {
  const { t } = useTranslation()
  const [reason, setReason] = useState('')

  return (
    <div className="mt-2">
      <Input.TextArea
        autoFocus
        rows={2}
        maxLength={255}
        value={reason}
        placeholder={t('SUBCONTRACT_REQUEST_REJECT_REASON')}
        onChange={e => setReason(e.target.value)}
      />
      <Space className="mt-2">
        <Button
          danger
          size="small"
          loading={isLoading}
          disabled={reason.trim().length === 0}
          onClick={() => onReject(reason.trim())}>
          {t('SUBCONTRACT_REQUEST_REJECT')}
        </Button>
        <Button size="small" onClick={onCancel}>
          {t('CANCEL')}
        </Button>
      </Space>
    </div>
  )
}

const SubcontractRequest = ({ request }) => {
  const { t } = useTranslation()
  const [isRejecting, setIsRejecting] = useState(false)

  const [accept, { isLoading: isAccepting }] = useAcceptSubcontractRequestMutation()
  const [reject, { isLoading: isRejectLoading }] = useRejectSubcontractRequestMutation()

  const onAccept = async () => {
    const { data, error } = await accept(request['@id'])

    if (error) {
      toast.error(t(error.status === 409 ? 'SUBCONTRACT_REQUEST_ALREADY_ANSWERED' : 'SUBCONTRACT_REQUEST_ERROR'))
      return
    }

    if (data.state === 'expired') {
      toast.warn(t('SUBCONTRACT_REQUEST_EXPIRED', { name: request.contractorName }))
      return
    }

    toast.success(t('SUBCONTRACT_REQUEST_ACCEPTED', { name: request.contractorName }))
  }

  const onReject = async reason => {
    const { error } = await reject({ '@id': request['@id'], reason })

    if (error) {
      toast.error(t(error.status === 409 ? 'SUBCONTRACT_REQUEST_ALREADY_ANSWERED' : 'SUBCONTRACT_REQUEST_ERROR'))
    }
  }

  return (
    <div className="list-group-item" data-testid="subcontract-request">
      <div className="d-flex justify-content-between align-items-baseline mb-1">
        <strong>{request.contractorName}</strong>
        <span className="text-warning small">
          <i className="fa fa-clock-o mr-1"></i>
          {t('SUBCONTRACT_REQUEST_EXPIRES', { time: moment(request.expiresAt).fromNow() })}
        </span>
      </div>
      {request.requestedTasks.map((task, index) => (
        <RequestedTask key={index} task={task} />
      ))}
      <div className="text-muted small mt-1">
        {request.price === null
          ? t('SUBCONTRACT_REQUEST_PRICED_BY_US')
          : t('SUBCONTRACT_REQUEST_PRICE', { price: money(request.price) })}
      </div>
      {isRejecting ? (
        <RejectForm
          isLoading={isRejectLoading}
          onReject={onReject}
          onCancel={() => setIsRejecting(false)}
        />
      ) : (
        <Space className="mt-2">
          <Button type="primary" size="small" loading={isAccepting} onClick={onAccept}>
            {t('SUBCONTRACT_REQUEST_ACCEPT')}
          </Button>
          <Button size="small" disabled={isAccepting} onClick={() => setIsRejecting(true)}>
            {t('SUBCONTRACT_REQUEST_REJECT')}
          </Button>
        </Space>
      )}
    </div>
  )
}

/**
 * Deliveries other coops ask us to do, waiting for a dispatcher.
 * Accepting one creates its delivery, which then shows up as unassigned.
 */
export const SubcontractRequests = () => {
  const { t } = useTranslation()

  const { data: requests = [] } = useGetPendingSubcontractRequestsQuery(undefined, {
    pollingInterval: POLLING_INTERVAL,
  })

  // Re-render now and then, so the time left goes down between two polls
  const [, setNow] = useState(Date.now())
  useEffect(() => {
    const interval = setInterval(() => setNow(Date.now()), POLLING_INTERVAL / 2)

    return () => clearInterval(interval)
  }, [])

  const pending = requests.filter(request => moment(request.expiresAt).isAfter())

  if (pending.length === 0) {
    return null
  }

  return (
    <div className="mb-3" data-testid="subcontract-requests">
      <h5 className="text-muted mb-2">
        {t('SUBCONTRACT_REQUESTS', { count: pending.length })}
      </h5>
      <div className="list-group">
        {pending.map(request => (
          <SubcontractRequest key={request['@id']} request={request} />
        ))}
      </div>
    </div>
  )
}
