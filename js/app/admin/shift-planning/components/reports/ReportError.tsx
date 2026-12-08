import React from 'react';
import { Alert } from 'antd';
import { useTranslation } from 'react-i18next';

export default function ReportError({ error }: { error: Error }) {
  const { t } = useTranslation();

  return (
    <Alert
      type="error"
      showIcon
      message={t('SHIFT_REPORTS_ERROR')}
      description={error.message}
    />
  );
}
