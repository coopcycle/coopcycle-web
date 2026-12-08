const { securityContext: { instance: tenant_instance } } = COMPILE_CONTEXT

// Shift planning, one row per shift slot (see coopcycle:export:shifts).
//
// Each export run writes a complete snapshot of every month in its window, so
// only the latest snapshot_at of each (instance, month) is current: older ones
// still contain shifts that have since been deleted or reassigned. The marker
// rows (one per exported month, no shift) only exist so that an emptied month
// still gets a newer, empty snapshot; they are filtered out here.
//
// active_users is, by design, the same number shift planning is invoiced on.
const latestSnapshot = tenant_instance
  ? `
    SELECT * FROM default.shift_slots_v2
    WHERE instance = '${tenant_instance}'
      AND row_kind = 'slot'
      AND (month, snapshot_at) IN (
        SELECT month, max(snapshot_at) FROM default.shift_slots_v2
        WHERE instance = '${tenant_instance}'
        GROUP BY month
      )`
  : `
    SELECT * FROM default.shift_slots_v2
    WHERE row_kind = 'slot'
      AND (instance, month, snapshot_at) IN (
        SELECT instance, month, max(snapshot_at) FROM default.shift_slots_v2
        GROUP BY instance, month
      )`

cube(`ShiftSlotExport`, {
  data_source: `clickhouse`,
  sql: latestSnapshot,

  dimensions: {
    instance: {
      sql: `instance`,
      type: `string`,
    },

    month: {
      sql: `month`,
      type: `string`,
    },

    shift_id: {
      sql: `shift_id`,
      type: `number`,
    },

    activity: {
      sql: `activity`,
      type: `string`,
    },

    activity_label: {
      sql: `activity_label`,
      type: `string`,
    },

    activity_color: {
      sql: `activity_color`,
      type: `string`,
    },

    // Activities whose shifts are added to the dispatch, i.e. delivery work.
    is_delivery: {
      sql: `activity_add_to_dispatch`,
      type: `boolean`,
    },

    user: {
      sql: `user`,
      type: `string`,
    },

    user_id: {
      sql: `user_id`,
      type: `number`,
    },

    has_adjustment: {
      sql: `has_adjustment`,
      type: `boolean`,
    },

    validated: {
      sql: `validated`,
      type: `boolean`,
    },

    starts_at: {
      sql: `starts_at`,
      type: `time`,
    },

    // Rather than an ends_at time dimension: plain dimensions are not shifted
    // into the query's timezone, so the end is rebuilt from starts_at.
    duration_minutes: {
      sql: `dateDiff('minute', starts_at, ends_at)`,
      type: `number`,
    },
  },

  measures: {
    slots: {
      type: `count`,
    },

    filled_slots: {
      type: `count`,
      filters: [ { sql: `${CUBE}.user_id IS NOT NULL` } ],
    },

    open_slots: {
      type: `count`,
      filters: [ { sql: `${CUBE}.user_id IS NULL` } ],
    },

    fill_rate: {
      sql: `100.0 * ${filled_slots} / nullIf(${slots}, 0)`,
      type: `number`,
    },

    shift_count: {
      sql: `shift_id`,
      type: `count_distinct`,
    },

    // Same definition as the billing: users with at least one assignment.
    active_users: {
      sql: `user_id`,
      type: `count_distinct`,
    },

    planned_hours: {
      sql: `planned_minutes / 60.0`,
      type: `sum`,
      filters: [ { sql: `${CUBE}.user_id IS NOT NULL` } ],
    },

    worked_hours: {
      sql: `worked_minutes / 60.0`,
      type: `sum`,
      filters: [ { sql: `${CUBE}.user_id IS NOT NULL` } ],
    },

    overtime_hours: {
      sql: `(worked_minutes - planned_minutes) / 60.0`,
      type: `sum`,
      filters: [ { sql: `${CUBE}.user_id IS NOT NULL` } ],
    },

    open_hours: {
      sql: `planned_minutes / 60.0`,
      type: `sum`,
      filters: [ { sql: `${CUBE}.user_id IS NULL` } ],
    },

    last_snapshot: {
      sql: `snapshot_at`,
      type: `max`,
    },
  },

  pre_aggregations: {}
});
