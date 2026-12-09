import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Provider } from 'react-redux';
import { Badge, Button, Dropdown, Segmented, Space, Spin } from 'antd';
import { CarryOutOutlined, EllipsisOutlined } from '@ant-design/icons';
import { useHotkey } from '@tanstack/react-hotkeys';
import dayjs, { Dayjs } from 'dayjs';
import isoWeek from 'dayjs/plugin/isoWeek';
import { useTranslation } from 'react-i18next';
import { store } from './redux/store';
import {
  useGetAvailabilityRulesQuery,
  useGetBankHolidaysQuery,
  useGetHolidayRequestsQuery,
  useGetPlanningUsersQuery,
  useGetShiftActivitiesQuery,
  useGetShiftSettingsQuery,
  useGetShiftsQuery,
} from '../../api/slice';
import { Shift, Uri } from '../../api/types';
import WeekNavigator from './components/WeekNavigator';
import EmployeeGrid from './components/EmployeeGrid';
import ActivityGrid from './components/ActivityGrid';
import CalendarGrid from './components/CalendarGrid';
import ShiftModal, { ShiftModalState } from './components/ShiftModal';
import ShiftPresetPickerModal from './components/ShiftPresetPickerModal';
import HolidayRequestsDrawer from './components/HolidayRequestsDrawer';
import WeekActionsMenu from './components/WeekActionsMenu';
import ClearWeekButton from './components/ClearWeekButton';
import ShiftTypeFilter, {
  ShiftTypeFilterHandle,
} from './components/ShiftTypeFilter';
import ComplianceAlert from './components/ComplianceAlert';
import ShiftSettingsModal from './components/ShiftSettingsModal';
import GenerateScheduleButton from './components/GenerateScheduleButton';
import AddToDispatchButton from './components/AddToDispatchButton';
import PayrollExportButton from './components/PayrollExportButton';
import WeekOverviewStrip from './components/WeekOverviewStrip';
import SkillsManager from './components/SkillsManager';
import ActivitiesManager from './components/ActivitiesManager';
import EmployeesManager from './components/EmployeesManager';
import PublishWeekButton from './components/PublishWeekButton';
import TimeTrackingView from './components/TimeTrackingView';
import ReportsView from './components/reports/ReportsView';
import { syncWeekToUrl, weekFromParams } from './utils/weekUrl';

type View =
  | 'employee'
  | 'calendar'
  | 'type'
  | 'timesheet'
  | 'skills'
  | 'activities'
  | 'hr'
  | 'reports';

dayjs.extend(isoWeek);

const Planning = () => {
  const { t } = useTranslation();

  const [weekStart, setWeekStart] = useState<Dayjs>(
    () => weekFromParams(window.location.search) ?? dayjs().startOf('isoWeek'),
  );
  const [modalState, setModalState] = useState<ShiftModalState>(null);
  const [presetPickerOpen, setPresetPickerOpen] = useState(false);
  const [drawerOpen, setDrawerOpen] = useState(false);
  const [typeFilter, setTypeFilter] = useState<string[]>([]);
  const [view, setView] = useState<View>('employee');

  // Keep the URL (?year=&week=) in sync so weeks are shareable/deep-linkable
  useEffect(() => {
    syncWeekToUrl(weekStart);
  }, [weekStart]);

  const typeFilterRef = useRef<ShiftTypeFilterHandle>(null);
  useHotkey('Mod+F', () => typeFilterRef.current?.focus());

  const after = weekStart.format('YYYY-MM-DD');
  const before = weekStart.add(6, 'day').format('YYYY-MM-DD');

  const { data: shiftsData, isFetching } = useGetShiftsQuery({
    after,
    before,
  });
  const { data: weekHolidaysData } = useGetHolidayRequestsQuery({
    after,
    before,
    status: ['approved', 'pending'],
  });
  const { data: users } = useGetPlanningUsersQuery();
  const { data: activities } = useGetShiftActivitiesQuery();
  const { data: availabilityRules } = useGetAvailabilityRulesQuery();

  const { data: bankHolidaysData } = useGetBankHolidaysQuery({
    after,
    before,
  });
  const bankHolidays = useMemo(() => {
    const map: Record<string, string> = {};
    (bankHolidaysData?.holidays ?? []).forEach(h => {
      map[h.date] = h.name;
    });
    return map;
  }, [bankHolidaysData]);

  // All the requests around today, for the review drawer
  const reviewRange = useMemo(
    () => ({
      after: dayjs().subtract(1, 'month').format('YYYY-MM-DD'),
      before: dayjs().add(1, 'year').format('YYYY-MM-DD'),
    }),
    [],
  );
  const { data: reviewHolidaysData } = useGetHolidayRequestsQuery(reviewRange);

  const shifts = shiftsData?.['hydra:member'] ?? [];

  // Filtered shifts drive what the grid shows (cards + which rider rows appear);
  // the unfiltered `shifts` stay available to the modal for conflict detection
  const filteredShifts = useMemo(
    () =>
      typeFilter.length === 0
        ? shifts
        : shifts.filter(s => typeFilter.includes(s.activity)),
    [shifts, typeFilter],
  );

  const weekHolidays = weekHolidaysData?.['hydra:member'] ?? [];
  const reviewHolidays = reviewHolidaysData?.['hydra:member'] ?? [];
  const pendingCount = reviewHolidays.filter(
    h => h.status === 'pending',
  ).length;

  const sortedUsers = useMemo(
    () =>
      [...(users ?? [])].sort((a, b) => a.username.localeCompare(b.username)),
    [users],
  );

  // The grid only shows users with a shift or holiday in the visible week,
  // plus the ones added manually (until they are removed again)
  const [addedUris, setAddedUris] = useState<Uri[]>([]);
  const [removedUris, setRemovedUris] = useState<Uri[]>([]);

  const shiftUserUris = useMemo(
    () =>
      new Set(
        filteredShifts.flatMap(s => s.assignments.map(a => a.user['@id'])),
      ),
    [filteredShifts],
  );
  const holidayUserUris = useMemo(
    () => new Set(weekHolidays.map(h => h.user['@id'])),
    [weekHolidays],
  );

  const visibleUsers = useMemo(
    () =>
      sortedUsers.filter(user => {
        const uri = user['@id'];
        if (shiftUserUris.has(uri)) {
          return true;
        }
        if (removedUris.includes(uri)) {
          return false;
        }
        return holidayUserUris.has(uri) || addedUris.includes(uri);
      }),
    [sortedUsers, shiftUserUris, holidayUserUris, addedUris, removedUris],
  );

  const addUser = (uri: Uri) => {
    setAddedUris(uris => [...uris, uri]);
    setRemovedUris(uris => uris.filter(u => u !== uri));
  };

  const removeUser = (uri: Uri) => {
    setAddedUris(uris => uris.filter(u => u !== uri));
    setRemovedUris(uris => [...uris, uri]);
  };

  // The week grids (employee/calendar/type) share the week navigator, the
  // week overview strip and the planning toolbar; skills/hr are standalone
  // management views
  const { data: shiftSettings } = useGetShiftSettingsQuery();
  const timeTrackingEnabled = !!shiftSettings?.timeTracking;

  const isPlanningView =
    view === 'employee' ||
    view === 'calendar' ||
    view === 'type' ||
    view === 'timesheet';

  // "Planning" covers the week grids; "Employees" groups the HR section
  // together with skills (a competency is an employee attribute) and
  // activities (the shift-activity catalog)
  const section =
    view === 'hr' || view === 'skills' || view === 'activities'
      ? 'employees'
      : view === 'reports'
        ? 'reports'
        : 'planning';

  return (
    <div className="shift-planning">
      <div className="shift-planning__nav">
        <nav className="shift-planning__nav-links">
          <button
            type="button"
            className={
              section === 'planning' ? 'shift-planning__nav-link--active' : ''
            }
            onClick={() => setView('employee')}>
            {t('SHIFT_PLANNING_NAV_PLANNING')}
          </button>
          <button
            type="button"
            className={
              section === 'employees' ? 'shift-planning__nav-link--active' : ''
            }
            onClick={() => setView('hr')}>
            {t('SHIFT_PLANNING_NAV_EMPLOYEES')}
          </button>
          <button
            type="button"
            className={
              section === 'reports' ? 'shift-planning__nav-link--active' : ''
            }
            onClick={() => setView('reports')}>
            {t('SHIFT_PLANNING_NAV_REPORTS')}
          </button>
        </nav>
        <Space>
          <ShiftSettingsModal />
        </Space>
      </div>
      {isPlanningView && (
        <WeekOverviewStrip weekStart={weekStart} onSelectWeek={setWeekStart} />
      )}
      {isPlanningView && (
        <div className="shift-planning__toolbar">
          <Space>
            <WeekNavigator value={weekStart} onChange={setWeekStart} />
            <ShiftTypeFilter
              ref={typeFilterRef}
              activities={activities ?? []}
              value={typeFilter}
              onChange={setTypeFilter}
            />
          </Space>
          <Segmented
            value={view}
            onChange={value => setView(value as View)}
            options={[
              {
                label: t('SHIFT_PLANNING_VIEW_EMPLOYEE'),
                value: 'employee',
              },
              {
                label: t('SHIFT_PLANNING_VIEW_CALENDAR'),
                value: 'calendar',
              },
              { label: t('SHIFT_PLANNING_VIEW_TYPE'), value: 'type' },
              ...(timeTrackingEnabled || view === 'timesheet'
                ? [
                    {
                      label: t('SHIFT_PLANNING_VIEW_TIMESHEET'),
                      value: 'timesheet',
                    },
                  ]
                : []),
            ]}
          />
        </div>
      )}
      {isPlanningView && view !== 'timesheet' && (
        <div className="shift-planning__toolbar">
          <Space wrap>
            <Badge count={pendingCount}>
              <Button
                icon={<CarryOutOutlined />}
                onClick={() => setDrawerOpen(true)}>
                {t('SHIFT_PLANNING_ABSENCES')}
              </Button>
            </Badge>
            <WeekActionsMenu weekStart={weekStart} />
            <GenerateScheduleButton weekStart={weekStart} />
            <AddToDispatchButton weekStart={weekStart} />
            <ClearWeekButton weekStart={weekStart} />
            <PublishWeekButton weekStart={weekStart} />
          </Space>
          <Dropdown.Button
            type="primary"
            icon={<EllipsisOutlined />}
            trigger={['click']}
            onClick={() => setModalState({ date: weekStart })}
            menu={{
              items: [
                {
                  key: 'preset',
                  label: t('SHIFT_PLANNING_NEW_SHIFT_FROM_TEMPLATE'),
                  onClick: () => setPresetPickerOpen(true),
                },
              ],
            }}>
            {t('SHIFT_PLANNING_NEW_SHIFT')}
          </Dropdown.Button>
        </div>
      )}
      {section === 'employees' && (
        <div className="shift-planning__toolbar">
          <Segmented
            value={view === 'skills' || view === 'activities' ? view : 'hr'}
            onChange={value => setView(value as View)}
            options={[
              { label: t('SHIFT_PLANNING_NAV_EMPLOYEES'), value: 'hr' },
              { label: t('SHIFT_ACTIVITY_NAV'), value: 'activities' },
              { label: t('SHIFT_PLANNING_VIEW_SKILLS'), value: 'skills' },
            ]}
          />
          <PayrollExportButton />
        </div>
      )}
      {view === 'skills' && <SkillsManager />}
      {view === 'activities' && <ActivitiesManager />}
      {view === 'hr' && <EmployeesManager />}
      {view === 'reports' && <ReportsView />}
      {isPlanningView && <ComplianceAlert weekStart={weekStart} />}
      {view === 'timesheet' && <TimeTrackingView weekStart={weekStart} />}
      {view === 'employee' && (
        <Spin spinning={isFetching}>
          <EmployeeGrid
            weekStart={weekStart}
            shifts={filteredShifts}
            allShifts={shifts}
            holidayRequests={weekHolidays}
            users={visibleUsers}
            allUsers={sortedUsers}
            onCreate={(day: Dayjs, userUri?: Uri) =>
              setModalState({ date: day, userUri })
            }
            onEdit={(shift: Shift) => setModalState({ shift })}
            onAddUser={addUser}
            onRemoveUser={removeUser}
            activities={activities}
            bankHolidays={bankHolidays}
          />
        </Spin>
      )}
      {view === 'type' && (
        <Spin spinning={isFetching}>
          <ActivityGrid
            weekStart={weekStart}
            activities={activities ?? []}
            shifts={filteredShifts}
            onCreate={(day: Dayjs, activity: string) =>
              setModalState({ date: day, activity })
            }
            onEdit={(shift: Shift) => setModalState({ shift })}
            bankHolidays={bankHolidays}
          />
        </Spin>
      )}
      {view === 'calendar' && (
        <Spin spinning={isFetching}>
          <CalendarGrid
            weekStart={weekStart}
            shifts={filteredShifts}
            onCreate={(day: Dayjs, time: Dayjs) =>
              setModalState({ date: day, time })
            }
            onEdit={(shift: Shift) => setModalState({ shift })}
            activities={activities}
            bankHolidays={bankHolidays}
          />
        </Spin>
      )}
      <ShiftModal
        state={modalState}
        activities={activities ?? []}
        users={sortedUsers}
        holidayRequests={weekHolidays}
        availabilityRules={availabilityRules ?? []}
        shifts={shifts}
        onClose={() => {
          // Back to the gallery once done editing one of its templates
          if (modalState?.editPreset) {
            setPresetPickerOpen(true);
          }
          setModalState(null);
        }}
      />
      <HolidayRequestsDrawer
        open={drawerOpen}
        holidayRequests={reviewHolidays}
        users={sortedUsers}
        onClose={() => setDrawerOpen(false)}
      />
      <ShiftPresetPickerModal
        activities={activities ?? []}
        open={presetPickerOpen}
        onClose={() => setPresetPickerOpen(false)}
        onSelect={preset => {
          setPresetPickerOpen(false);
          setModalState({ date: weekStart, preset });
        }}
        onEdit={preset => {
          setPresetPickerOpen(false);
          setModalState({ editPreset: preset });
        }}
      />
    </div>
  );
};

export default () => {
  return (
    <Provider store={store}>
      <Planning />
    </Provider>
  );
};
