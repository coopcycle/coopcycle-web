import React, { useState } from 'react'
import { useDispatch, useSelector } from 'react-redux'
import { useTranslation } from 'react-i18next'
import { Alert, Button, Form, Select } from 'antd'

import { sendToSubcontractor } from '../redux/actions'
import { selectSelectedTasks } from '../redux/selectors'
import { useGetSubcontractorsQuery } from '../../api/slice'

// The whole delivery of the selected tasks is sent: the subcontractor does all of it
const SendToSubcontractorModalContent = () => {
  const { t } = useTranslation()
  const dispatch = useDispatch()
  const selectedTasks = useSelector(selectSelectedTasks)
  const { data: subcontractors = [], isLoading: isLoadingSubcontractors } = useGetSubcontractorsQuery()

  const [subcontractor, setSubcontractor] = useState(null)
  const [isSending, setIsSending] = useState(false)
  const [error, setError] = useState(null)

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
    <div className="px-5 pt-5">
      <Alert
        type="info"
        showIcon
        message={t('ADMIN_DASHBOARD_SEND_TO_SUBCONTRACTOR_HELP')}
        style={{ marginBottom: 16 }}
      />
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
      <Form name="send-to-subcontractor" layout="vertical" onFinish={handleFinish}>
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
        <Form.Item>
          <Button type="primary" htmlType="submit" loading={isSending} disabled={isSending}>
            {t('ADMIN_DASHBOARD_SEND_TO_SUBCONTRACTOR_SUBMIT')}
          </Button>
        </Form.Item>
      </Form>
    </div>
  )
}

export default SendToSubcontractorModalContent
