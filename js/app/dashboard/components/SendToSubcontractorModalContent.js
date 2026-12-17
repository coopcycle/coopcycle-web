import React, { useEffect, useMemo, useState } from 'react'
import { useDispatch, useSelector } from 'react-redux'
import { useTranslation } from 'react-i18next'
import moment from 'moment'
import { Alert, Button, Form, Select } from 'antd'

import { sendToSubcontractor } from '../redux/actions'
import { selectSelectedTasks } from '../redux/selectors'
import { selectAllTasks, taskUtils } from '../../coopcycle-frontend-js/logistics/redux'
import { useGetSubcontractorsQuery } from '../../api/slice'
import { formatTaskNumber } from '../../utils/taskUtils'

function _timeWindow({ after, before }) {
  if (!after) {
    return moment(before).calendar()
  }

  return `${moment(after).calendar()} – ${moment(before).format('LT')}`
}

// The whole delivery of the selected tasks is sent: show all of it, not only the selection
function useDeliveryTasks(selectedTasks) {
  const allTasks = useSelector(selectAllTasks)

  return useMemo(() => {
    const groups = taskUtils.groupLinkedTasks(allTasks)
    const ids = new Set(selectedTasks.flatMap(task => groups[task['@id']] ?? [task['@id']]))

    return allTasks.filter(task => ids.has(task['@id']))
  }, [allTasks, selectedTasks])
}

const DeliveryTask = ({ task }) => (
  <li className="d-flex mb-1">
    <i className={`fa fa-fw mt-1 mr-1 ${task.type === 'PICKUP' ? 'fa-cube' : 'fa-arrow-down'}`}></i>
    <div>
      <span className="text-monospace font-weight-bold mr-1">{formatTaskNumber(task)}</span>
      {task.address?.streetAddress}
      <div className="text-muted small">{_timeWindow(task)}</div>
    </div>
  </li>
)

// What the chosen partner is paid and how long it has to answer.
// A line is left out rather than shown with a hole, should a value be missing.
function _priceTerm(subcontractor, t) {
  if (subcontractor.priceMode === 'subcontractor_pricing') {
    return t('ADMIN_DASHBOARD_SEND_TO_SUBCONTRACTOR_PRICED_BY_THEM', { name: subcontractor.name })
  }

  if (subcontractor.priceMode === 'share' && Number.isFinite(subcontractor.sharePercent)) {
    return t('ADMIN_DASHBOARD_SEND_TO_SUBCONTRACTOR_SHARE', { percent: subcontractor.sharePercent })
  }

  return null
}

const SubcontractorTerms = ({ subcontractor }) => {
  const { t } = useTranslation()

  const price = _priceTerm(subcontractor, t)
  const hasTimeout = Number.isFinite(subcontractor.acceptTimeout)

  if (!price && !hasTimeout) {
    return null
  }

  return (
    <ul className="list-unstyled small mb-3" data-testid="subcontractor-terms">
      {price ? (
        <li>
          <i className="fa fa-fw fa-eur mr-1"></i>
          {price}
        </li>
      ) : null}
      {hasTimeout ? (
        <li>
          <i className="fa fa-fw fa-clock-o mr-1"></i>
          {t('ADMIN_DASHBOARD_SEND_TO_SUBCONTRACTOR_TIMEOUT', {
            name: subcontractor.name,
            count: subcontractor.acceptTimeout,
          })}
        </li>
      ) : null}
    </ul>
  )
}

const SendToSubcontractorModalContent = () => {
  const { t } = useTranslation()
  const dispatch = useDispatch()
  const [form] = Form.useForm()
  const selectedTasks = useSelector(selectSelectedTasks)
  const deliveryTasks = useDeliveryTasks(selectedTasks)
  const { data: subcontractors = [], isLoading: isLoadingSubcontractors } = useGetSubcontractorsQuery()

  const [subcontractor, setSubcontractor] = useState(null)
  const [isSending, setIsSending] = useState(false)
  const [error, setError] = useState(null)

  // Only one partner: nothing to choose
  useEffect(() => {
    if (subcontractors.length === 1 && !subcontractor) {
      setSubcontractor(subcontractors[0])
      form.setFieldsValue({ subcontractor: subcontractors[0]['@id'] })
    }
  }, [subcontractors, subcontractor, form])

  const handleFinish = async () => {
    if (!subcontractor || isSending) {
      return
    }

    setIsSending(true)
    setError(null)
    try {
      await dispatch(sendToSubcontractor(selectedTasks, subcontractor))
    } catch (e) {
      setError(e.message)
    } finally {
      setIsSending(false)
    }
  }

  return (
    <div className="px-5 pt-5" data-testid="send-to-subcontractor">
      <h5>{t('ADMIN_DASHBOARD_SEND_TO_SUBCONTRACTOR_DELIVERY', { count: deliveryTasks.length })}</h5>
      <ul className="list-unstyled mb-3">
        {deliveryTasks.map(task => (
          <DeliveryTask key={task['@id']} task={task} />
        ))}
      </ul>
      {error ? (
        <Alert type="error" showIcon message={error} style={{ marginBottom: 16 }} />
      ) : null}
      {!isLoadingSubcontractors && subcontractors.length === 0 ? (
        <Alert
          type="warning"
          showIcon
          message={t('ADMIN_DASHBOARD_SEND_TO_SUBCONTRACTOR_NONE')}
          style={{ marginBottom: 16 }}
        />
      ) : null}
      <Form form={form} name="send-to-subcontractor" layout="vertical" onFinish={handleFinish}>
        <Form.Item
          label={t('ADMIN_DASHBOARD_CHOOSE_SUBCONTRACTOR_LABEL')}
          name="subcontractor"
          rules={[{ required: true }]}>
          <Select
            loading={isLoadingSubcontractors}
            onChange={value => setSubcontractor(subcontractors.find(s => s['@id'] === value))}
            options={subcontractors.map(s => ({ value: s['@id'], label: s.name }))}
          />
        </Form.Item>
        {subcontractor ? <SubcontractorTerms subcontractor={subcontractor} /> : null}
        <p className="text-muted small">{t('ADMIN_DASHBOARD_SEND_TO_SUBCONTRACTOR_HELP')}</p>
        <Form.Item>
          <Button type="primary" htmlType="submit" loading={isSending} disabled={isSending || !subcontractor}>
            {t('ADMIN_DASHBOARD_SEND_TO_SUBCONTRACTOR_SUBMIT')}
          </Button>
        </Form.Item>
      </Form>
    </div>
  )
}

export default SendToSubcontractorModalContent
