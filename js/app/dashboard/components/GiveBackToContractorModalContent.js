import React, { useState } from 'react'
import { useDispatch, useSelector } from 'react-redux'
import { useTranslation } from 'react-i18next'
import { Alert, Button, Form, Input } from 'antd'

import { giveBackToContractor } from '../redux/actions'
import { selectSelectedTasks } from '../redux/selectors'

// The whole delivery of the selected task goes back to the coop that sent it
const GiveBackToContractorModalContent = () => {
  const { t } = useTranslation()
  const dispatch = useDispatch()
  const selectedTasks = useSelector(selectSelectedTasks)

  const [isSending, setIsSending] = useState(false)
  const [error, setError] = useState(null)

  const handleFinish = async ({ reason }) => {
    if (isSending || selectedTasks.length === 0) {
      return
    }

    setIsSending(true)
    setError(null)
    try {
      await dispatch(giveBackToContractor(selectedTasks[0], reason))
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
        message={t('ADMIN_DASHBOARD_GIVE_BACK_TO_CONTRACTOR_HELP')}
        style={{ marginBottom: 16 }}
      />
      {error ? (
        <Alert type="error" showIcon message={error} style={{ marginBottom: 16 }} />
      ) : null}
      <Form name="give-back-to-contractor" layout="vertical" onFinish={handleFinish}>
        <Form.Item
          label={t('ADMIN_DASHBOARD_GIVE_BACK_TO_CONTRACTOR_REASON_LABEL')}
          name="reason"
          rules={[{ required: true, whitespace: true, max: 255 }]}>
          <Input.TextArea rows={3} maxLength={255} />
        </Form.Item>
        <Form.Item>
          <Button type="primary" danger htmlType="submit" loading={isSending} disabled={isSending}>
            {t('ADMIN_DASHBOARD_GIVE_BACK_TO_CONTRACTOR_SUBMIT')}
          </Button>
        </Form.Item>
      </Form>
    </div>
  )
}

export default GiveBackToContractorModalContent
