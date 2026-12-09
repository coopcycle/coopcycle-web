import React, { useState } from 'react';
import {
  App,
  Button,
  DatePicker,
  Drawer,
  Form,
  Input,
  Modal,
  Popconfirm,
  Select,
  Space,
  Table,
  Tag,
} from 'antd';
import { MedicineBoxOutlined } from '@ant-design/icons';
import { Dayjs } from 'dayjs';
import { useTranslation } from 'react-i18next';
import moment from 'moment';
import {
  useApproveHolidayRequestMutation,
  useDeleteHolidayRequestMutation,
  usePostHolidayRequestMutation,
  useRejectHolidayRequestMutation,
} from '../../../api/slice';
import {
  HolidayRequest,
  HolidayRequestStatus,
  PlanningUser,
  Uri,
} from '../../../api/types';
import { datePickerProps } from '../../../utils/antd';

const STATUS_COLORS: Record<HolidayRequestStatus, string> = {
  pending: 'gold',
  approved: 'green',
  rejected: 'red',
};

type SickLeaveFormValues = {
  user: Uri;
  range: [Dayjs, Dayjs];
  comment?: string;
};

type SickLeaveModalProps = {
  open: boolean;
  users: PlanningUser[];
  onClose: () => void;
};

function SickLeaveModal({ open, users, onClose }: SickLeaveModalProps) {
  const { t } = useTranslation();
  const { message } = App.useApp();
  const [form] = Form.useForm<SickLeaveFormValues>();

  const [postHolidayRequest, { isLoading }] = usePostHolidayRequestMutation();

  const onFinish = async (values: SickLeaveFormValues) => {
    try {
      await postHolidayRequest({
        type: 'sick_leave',
        user: values.user,
        startDate: values.range[0].format('YYYY-MM-DD'),
        endDate: values.range[1].format('YYYY-MM-DD'),
        comment: values.comment,
      }).unwrap();
      message.success(t('SHIFT_PLANNING_SAVED'));
      form.resetFields();
      onClose();
    } catch (e) {
      message.error(t('SHIFT_PLANNING_ERROR'));
    }
  };

  return (
    <Modal
      open={open}
      title={t('SHIFT_PLANNING_ADD_SICK_LEAVE')}
      okText={t('SHIFT_PLANNING_SAVE')}
      confirmLoading={isLoading}
      onOk={() => form.submit()}
      onCancel={onClose}
      destroyOnHidden>
      <Form form={form} layout="vertical" onFinish={onFinish}>
        <Form.Item
          name="user"
          label={t('SHIFT_PLANNING_USER')}
          rules={[{ required: true }]}>
          <Select
            showSearch
            optionFilterProp="label"
            options={users.map(u => ({ value: u['@id'], label: u.username }))}
          />
        </Form.Item>
        <Form.Item
          name="range"
          label={t('SHIFT_PLANNING_PERIOD')}
          rules={[{ required: true }]}>
          <DatePicker.RangePicker
            style={{ width: '100%' }}
            format={datePickerProps.format}
          />
        </Form.Item>
        <Form.Item name="comment" label={t('SHIFT_PLANNING_COMMENT')}>
          <Input.TextArea rows={2} />
        </Form.Item>
      </Form>
    </Modal>
  );
}

type Props = {
  open: boolean;
  holidayRequests: HolidayRequest[];
  users: PlanningUser[];
  onClose: () => void;
};

export default function HolidayRequestsDrawer({
  open,
  holidayRequests,
  users,
  onClose,
}: Props) {
  const { t } = useTranslation();
  const { message } = App.useApp();

  const [sickLeaveModalOpen, setSickLeaveModalOpen] = useState(false);

  const [approve, { isLoading: isApproving }] =
    useApproveHolidayRequestMutation();
  const [reject, { isLoading: isRejecting }] =
    useRejectHolidayRequestMutation();
  const [deleteRequest, { isLoading: isDeleting }] =
    useDeleteHolidayRequestMutation();

  const action = async (
    fn: typeof approve | typeof deleteRequest,
    request: HolidayRequest,
  ) => {
    try {
      await fn(request['@id']).unwrap();
      message.success(t('SHIFT_PLANNING_SAVED'));
    } catch (e) {
      message.error(t('SHIFT_PLANNING_ERROR'));
    }
  };

  const columns = [
    {
      title: t('SHIFT_PLANNING_USER'),
      render: (r: HolidayRequest) => r.user.username,
    },
    {
      title: t('SHIFT_PLANNING_ABSENCE_TYPE'),
      render: (r: HolidayRequest) =>
        r.type === 'sick_leave' ? (
          <Tag color="volcano">{t('SHIFT_PLANNING_SICK_LEAVE')}</Tag>
        ) : (
          <Tag color="cyan">{t('SHIFT_PLANNING_HOLIDAY')}</Tag>
        ),
    },
    {
      title: t('SHIFT_PLANNING_PERIOD'),
      render: (r: HolidayRequest) =>
        `${moment(r.startDate.slice(0, 10)).format('ll')} - ${moment(
          r.endDate.slice(0, 10),
        ).format('ll')}`,
    },
    {
      title: t('SHIFT_PLANNING_COMMENT'),
      render: (r: HolidayRequest) => r.comment,
    },
    {
      title: t('SHIFT_PLANNING_STATUS'),
      // Sick leaves have no approval workflow, their status says nothing
      render: (r: HolidayRequest) =>
        r.type === 'sick_leave' ? null : (
          <Tag color={STATUS_COLORS[r.status]}>
            {t(`SHIFT_PLANNING_STATUS_${r.status.toUpperCase()}`)}
          </Tag>
        ),
    },
    {
      title: '',
      render: (r: HolidayRequest) => {
        if (r.type === 'sick_leave') {
          return (
            <Popconfirm
              title={t('SHIFT_PLANNING_DELETE_CONFIRM')}
              onConfirm={() => action(deleteRequest, r)}>
              <Button size="small" danger loading={isDeleting}>
                {t('SHIFT_PLANNING_DELETE')}
              </Button>
            </Popconfirm>
          );
        }

        return r.status === 'pending' ? (
          <Space>
            <Popconfirm
              title={t('SHIFT_PLANNING_APPROVE_CONFIRM')}
              onConfirm={() => action(approve, r)}>
              <Button size="small" type="primary" loading={isApproving}>
                {t('SHIFT_PLANNING_APPROVE')}
              </Button>
            </Popconfirm>
            <Popconfirm
              title={t('SHIFT_PLANNING_REJECT_CONFIRM')}
              onConfirm={() => action(reject, r)}>
              <Button size="small" danger loading={isRejecting}>
                {t('SHIFT_PLANNING_REJECT')}
              </Button>
            </Popconfirm>
          </Space>
        ) : null;
      },
    },
  ];

  return (
    <Drawer
      open={open}
      onClose={onClose}
      width={820}
      title={t('SHIFT_PLANNING_ABSENCES')}
      extra={
        <Button
          icon={<MedicineBoxOutlined />}
          onClick={() => setSickLeaveModalOpen(true)}>
          {t('SHIFT_PLANNING_ADD_SICK_LEAVE')}
        </Button>
      }>
      <Table
        rowKey="@id"
        dataSource={holidayRequests}
        columns={columns}
        pagination={false}
        size="small"
      />
      <SickLeaveModal
        open={sickLeaveModalOpen}
        users={users}
        onClose={() => setSickLeaveModalOpen(false)}
      />
    </Drawer>
  );
}
