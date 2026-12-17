import { createApi } from '@reduxjs/toolkit/query/react';
import { baseQueryWithReauth } from './baseQuery';
import { fetchAllRecordsUsingFetchWithBQ } from './utils';
import {
  GetInvoiceLineItemsGroupedByOrganizationArgs,
  GetInvoiceLineItemsArgs,
  GetPendingInvoiceLineItemsArgs,
  HydraCollection,
  InvoiceLineItemGroupedByOrganization,
  InvoiceLineItem,
  TaxRate,
  Tag,
  Zone,
  Subcontractor,
  Package,
  StoreTimeSlot,
  Order,
  OrderTiming,
  OrderValidation,
  Store,
  Address,
  PricingMatrix,
  PricingRuleSet,
  PricingRuleSetName,
  Delivery,
  RecurrenceRule,
  UpdateOrderRequest,
  PatchAddressRequest,
  PostStoreAddressRequest,
  CalculatePriceRequest,
  RetailPrice,
  SuggestOptimizationsRequest,
  OptimizationSuggestions,
  PostDeliveryRequest,
  PutDeliveryRequest,
  PutRecurrenceRuleRequest,
  RecurrenceRulesGenerateOrdersRequest,
  RecurrenceRuleGeneration,
  SubcontractRequest,
  RejectSubcontractRequestRequest,
  CreatePricingRuleSetRequest,
  UpdatePricingRuleSetRequest,
  TimeSlotChoices,
  TimeSlot,
  Uri,
  Incident,
  User,
  TaskEvent,
  PaymentMethodsOutput,
  Shift,
  ShiftPayload,
  PutShiftRequest,
  DateRangeArgs,
  GetHolidayRequestsArgs,
  HolidayRequest,
  PostHolidayRequestRequest,
  AvailabilityRule,
  PostAvailabilityRuleRequest,
  PutAvailabilityRuleRequest,
  CopyWeekRequest,
  ClearWeekRequest,
  ShiftWeekClearResult,
  ShiftTemplate,
  CreateShiftTemplateRequest,
  ApplyShiftTemplateRequest,
  ApplyShiftTemplateResult,
  ShiftPreset,
  CreateShiftPresetRequest,
  PlanningUser,
  ShiftSettings,
  PutShiftSettingsRequest,
  ShiftTimeTracking,
  ValidateShiftTimeRequest,
  EmployeeProfile,
  EmployeeProfilePayload,
  ReportShiftTimeRequest,
  ShiftScheduleSuggestion,
  ShiftBatchResult,
  ShiftDispatchSyncResult,
  ProposedShift,
  BankHolidays,
  ShiftCalendar,
  ShiftCompliance,
  ShiftDashboard,
  GetShiftDashboardArgs,
  Skill,
  SkillWithUsers,
  SkillPayload,
  PutSkillRequest,
  ShiftActivity,
  ShiftActivityPayload,
  PutShiftActivityRequest,
  Me,
  SchedulePublication,
} from './types';

// Define our single API slice object
export const apiSlice = createApi({
  reducerPath: 'api',
  baseQuery: baseQueryWithReauth,
  tagTypes: [
    'PricingRuleSet',
    'Shift',
    'TimeTracking',
    'HolidayRequest',
    'AvailabilityRule',
    'ShiftSettings',
    'Skill',
    'ShiftActivity',
    'SchedulePublication',
    'EmployeeProfile',
    'ShiftTemplate',
    'ShiftPreset',
    'SubcontractRequest',
  ],
  // The "endpoints" represent operations and requests for this server
  // uri is passed in JSON-LD '@id' key, https://www.w3.org/TR/2014/REC-json-ld-20140116/#node-identifiers
  endpoints: builder => ({
    getTaxRates: builder.query<HydraCollection<TaxRate>, void>({
      query: () => ({
        url: `api/tax_rates`,
        headers: { Accept: 'application/ld+json' },
      }),
    }),
    getTags: builder.query<Tag[], void>({
      queryFn: async (args, queryApi, extraOptions, baseQuery) => {
        return await fetchAllRecordsUsingFetchWithBQ<Tag>(
          baseQuery,
          'api/tags',
          100,
        );
      },
    }),
    getZones: builder.query<Zone[], void>({
      queryFn: async (args, queryApi, extraOptions, baseQuery) => {
        return await fetchAllRecordsUsingFetchWithBQ<Zone>(
          baseQuery,
          'api/zones',
          100,
        );
      },
    }),
    // The coops a delivery can be sent to
    getSubcontractors: builder.query<Subcontractor[], void>({
      query: () => 'api/subcontracting/subcontractors',
      transformResponse: (response: HydraCollection<Subcontractor>) =>
        response['hydra:member'],
    }),
    getPackages: builder.query<Package[], void>({
      queryFn: async (args, queryApi, extraOptions, baseQuery) => {
        return await fetchAllRecordsUsingFetchWithBQ<Package>(
          baseQuery,
          'api/packages',
          100,
        );
      },
    }),

    getOrderTiming: builder.query<OrderTiming, string>({
      query: (uri: string) => `${uri}/timing`,
    }),
    getOrderValidate: builder.query<OrderValidation, string>({
      query: (uri: string) => `${uri}/validate`,
    }),
    getOrder: builder.query<Order, string>({
      query: (uri: string) => uri,
    }),
    updateOrder: builder.mutation<Order, UpdateOrderRequest>({
      query: ({ nodeId, ...patch }) => ({
        url: nodeId,
        method: 'PUT',
        body: patch,
      }),
    }),

    getTimeSlots: builder.query<TimeSlot[], void>({
      queryFn: async (args, queryApi, extraOptions, baseQuery) => {
        return await fetchAllRecordsUsingFetchWithBQ<TimeSlot>(
          baseQuery,
          'api/time_slots',
          100,
        );
      },
    }),
    getTimeSlotChoices: builder.query<TimeSlotChoices, string>({
      query: (uri: string) => `${uri}/choices`,
    }),

    patchAddress: builder.mutation<Address, PatchAddressRequest>({
      query({ '@id': uri, ...patch }) {
        return {
          url: uri,
          method: 'PATCH',
          body: patch,
        };
      },
    }),

    getStore: builder.query<Store, Uri>({
      query: (uri: Uri) => uri,
    }),
    getStorePaymentMethods: builder.query<PaymentMethodsOutput, Uri>({
      query: (uri: Uri) => `${uri}/payment_methods`,
    }),
    getStoreAddresses: builder.query<Address[], string>({
      queryFn: async (args, queryApi, extraOptions, baseQuery) => {
        return await fetchAllRecordsUsingFetchWithBQ<Address>(
          baseQuery,
          `${args}/addresses`,
          100,
        );
      },
    }),
    getStoreTimeSlots: builder.query<StoreTimeSlot[], string>({
      queryFn: async (args, queryApi, extraOptions, baseQuery) => {
        return await fetchAllRecordsUsingFetchWithBQ<StoreTimeSlot>(
          baseQuery,
          `${args}/time_slots`,
          100,
        );
      },
    }),
    getStorePackages: builder.query<Package[], string>({
      queryFn: async (args, queryApi, extraOptions, baseQuery) => {
        return await fetchAllRecordsUsingFetchWithBQ<Package>(
          baseQuery,
          `${args}/packages`,
          100,
        );
      },
    }),
    postStoreAddress: builder.mutation<Address, PostStoreAddressRequest>({
      query({ storeUri, ...body }) {
        return {
          url: `${storeUri}/addresses`,
          method: 'POST',
          body,
        };
      },
    }),

    calculatePrice: builder.mutation<RetailPrice, CalculatePriceRequest>({
      query(body) {
        return {
          url: `/api/retail_prices/calculate`,
          method: 'POST',
          body,
        };
      },
    }),
    suggestOptimizations: builder.mutation<
      OptimizationSuggestions,
      SuggestOptimizationsRequest
    >({
      query(body) {
        return {
          url: `/api/deliveries/suggest_optimizations`,
          method: 'POST',
          body,
        };
      },
    }),
    postDelivery: builder.mutation<Delivery, PostDeliveryRequest>({
      query(body) {
        return {
          url: `/api/deliveries`,
          method: 'POST',
          body,
        };
      },
    }),
    cancelDelivery: builder.mutation<void, string>({
      query: uri => ({
        url: uri,
        method: 'DELETE',
      }),
    }),
    putDelivery: builder.mutation<Delivery, PutDeliveryRequest>({
      query({ '@id': uri, ...body }) {
        return {
          url: uri,
          method: 'PUT',
          body,
        };
      },
    }),

    putRecurrenceRule: builder.mutation<
      RecurrenceRule,
      PutRecurrenceRuleRequest
    >({
      query({ '@id': uri, ...body }) {
        return {
          url: uri,
          method: 'PUT',
          body,
        };
      },
    }),
    deleteRecurrenceRule: builder.mutation<void, string>({
      query: uri => ({
        url: uri,
        method: 'DELETE',
      }),
    }),
    recurrenceRulesGenerateOrders: builder.mutation<
      RecurrenceRuleGeneration,
      RecurrenceRulesGenerateOrdersRequest
    >({
      query: date => ({
        url: 'api/recurrence_rules/generate_orders',
        method: 'POST',
        params: {
          date: date.format('YYYY-MM-DD'),
        },
      }),
    }),
    getRecurrenceRuleGeneration: builder.query<RecurrenceRuleGeneration, Uri>({
      query: (uri: Uri) => uri,
    }),

    getPendingSubcontractRequests: builder.query<SubcontractRequest[], void>({
      query: () => 'api/subcontracting/requests',
      transformResponse: (response: HydraCollection<SubcontractRequest>) =>
        response['hydra:member'],
      providesTags: ['SubcontractRequest'],
    }),
    acceptSubcontractRequest: builder.mutation<SubcontractRequest, Uri>({
      query: (uri: Uri) => ({
        url: `${uri}/accept`,
        method: 'POST',
      }),
      invalidatesTags: ['SubcontractRequest'],
    }),
    rejectSubcontractRequest: builder.mutation<
      SubcontractRequest,
      RejectSubcontractRequestRequest
    >({
      query: ({ '@id': uri, reason }) => ({
        url: `${uri}/reject`,
        method: 'POST',
        body: { reason },
      }),
      invalidatesTags: ['SubcontractRequest'],
    }),

    getInvoiceLineItemsGroupedByOrganization: builder.query<
      HydraCollection<InvoiceLineItemGroupedByOrganization>,
      GetInvoiceLineItemsGroupedByOrganizationArgs
    >({
      query: args => {
        return {
          url: `api/invoice_line_items/grouped_by_organization?${args.params.join(
            '&',
          )}`,
          params: {
            page: args.page,
            itemsPerPage: args.pageSize,
          },
        };
      },
    }),
    getInvoiceLineItems: builder.query<
      HydraCollection<InvoiceLineItem>,
      GetInvoiceLineItemsArgs
    >({
      query: args => {
        return {
          url: `api/invoice_line_items?${args.params.join('&')}`,
          params: {
            page: args.page,
            itemsPerPage: args.pageSize,
          },
        };
      },
    }),

    getPendingInvoiceLineItems: builder.query<
      HydraCollection<InvoiceLineItem>,
      GetPendingInvoiceLineItemsArgs
    >({
      query: args => {
        return {
          url: `api/invoice_line_items/pending?${args.params.join('&')}`,
          // Only the count is used, so don't pay for a full page of results
          params: {
            page: 1,
            itemsPerPage: 1,
          },
        };
      },
    }),

    // Only the names, without the rules, to choose a rule set
    getPricingRuleSetNames: builder.query<PricingRuleSetName[], void>({
      queryFn: async (args, queryApi, extraOptions, baseQuery) => {
        return await fetchAllRecordsUsingFetchWithBQ<PricingRuleSetName>(
          baseQuery,
          'api/pricing_rule_sets',
          100,
          { 'properties[]': 'name' },
        );
      },
      providesTags: ['PricingRuleSet'],
    }),
    getPricingRuleSet: builder.query<PricingRuleSet, Uri>({
      query: (uri: Uri) => uri,
      providesTags: (result, error, id) => [{ type: 'PricingRuleSet', id }],
    }),
    createPricingRuleSet: builder.mutation<
      PricingRuleSet,
      CreatePricingRuleSetRequest
    >({
      query: newPricingRuleSet => ({
        url: 'api/pricing_rule_sets',
        method: 'POST',
        body: newPricingRuleSet,
      }),
      invalidatesTags: ['PricingRuleSet'],
    }),
    updatePricingRuleSet: builder.mutation<
      PricingRuleSet,
      UpdatePricingRuleSetRequest
    >({
      query: ({ id, ...patch }) => ({
        url: `api/pricing_rule_sets/${id}`,
        method: 'PUT',
        body: patch,
      }),
      invalidatesTags: (result, error, { id }) => [
        { type: 'PricingRuleSet', id },
      ],
    }),
    createPricingMatrix: builder.mutation<
      PricingMatrix,
      Partial<PricingMatrix>
    >({
      query: matrix => ({
        url: 'api/pricing_matrices',
        method: 'POST',
        body: matrix,
      }),
      invalidatesTags: ['PricingRuleSet'],
    }),
    updatePricingMatrix: builder.mutation<
      PricingMatrix,
      { id: number } & Partial<PricingMatrix>
    >({
      query: ({ id, ...patch }) => ({
        url: `api/pricing_matrices/${id}`,
        method: 'PUT',
        body: patch,
      }),
      invalidatesTags: ['PricingRuleSet'],
    }),
    deletePricingMatrix: builder.mutation<void, number>({
      query: id => ({
        url: `api/pricing_matrices/${id}`,
        method: 'DELETE',
      }),
      invalidatesTags: ['PricingRuleSet'],
    }),
    deletePricingRuleSet: builder.mutation<void, number>({
      query: id => ({
        url: `api/pricing_rule_sets/${id}`,
        method: 'DELETE',
      }),
      invalidatesTags: ['PricingRuleSet'],
    }),
    incidentAction: builder.mutation<
      Incident,
      { incidentId: number; action: string; diff?: number }
    >({
      query: ({ incidentId, ...body }) => ({
        url: `api/incidents/${incidentId}/action`,
        method: 'PUT',
        body: body,
      }),
    }),
    getUser: builder.query<User, Uri>({
      query: (uri: Uri) => uri,
    }),
    getTaskEvents: builder.query<TaskEvent[], string>({
      query: (taskUri: string) => `${taskUri}/events`,
      transformResponse: (response: HydraCollection<TaskEvent>) =>
        response['hydra:member'],
    }),
    getTaskIncidents: builder.query<Incident[], string>({
      query: (taskUri: string) => `${taskUri}/incidents`,
      transformResponse: (response: HydraCollection<Incident>) =>
        response['hydra:member'],
    }),
    getIncidents: builder.query<
      HydraCollection<Incident>,
      { page: number; pageSize: number; params?: string[] }
    >({
      query: ({ page, pageSize, params = [] }) => ({
        url: `api/incidents?${params.join('&')}`,
        params: {
          page,
          itemsPerPage: pageSize,
        },
      }),
    }),
    getIncidentFilters: builder.query<
      {
        stores: { id: number; name: string }[];
        restaurants: { id: number; name: string }[];
        authors: { id: number; username: string }[];
        customers: { id: number; username: string }[];
      },
      void
    >({
      query: () => 'api/incidents/filters',
    }),
    // TODO Add types
    updateShopCollection: builder.mutation({
      query({ '@id': uri, ...body }) {
        return {
          url: uri,
          method: 'PUT',
          body,
        };
      },
    }),
    // TODO Add types
    createShopCollection: builder.mutation({
      query(body) {
        return {
          url: `/api/shop_collections`,
          method: 'POST',
          body,
        };
      },
    }),
    deleteShopCollection: builder.mutation<void, string>({
      query: uri => ({
        url: uri,
        method: 'DELETE',
      }),
    }),

    getShifts: builder.query<HydraCollection<Shift>, DateRangeArgs>({
      query: ({ after, before }) => ({
        url: 'api/shifts',
        params: { 'date[after]': after, 'date[before]': before },
      }),
      providesTags: ['Shift'],
    }),
    getMyShifts: builder.query<HydraCollection<Shift>, DateRangeArgs>({
      query: ({ after, before }) => ({
        url: 'api/me/shifts',
        params: { 'date[after]': after, 'date[before]': before },
      }),
      providesTags: ['Shift'],
    }),
    postShift: builder.mutation<Shift, ShiftPayload>({
      query: body => ({
        url: 'api/shifts',
        method: 'POST',
        body,
      }),
      invalidatesTags: ['Shift'],
    }),
    putShift: builder.mutation<Shift, PutShiftRequest>({
      query: ({ '@id': uri, ...body }) => ({
        url: uri,
        method: 'PUT',
        body,
      }),
      invalidatesTags: ['Shift'],
      // Optimistically patch the cached week(s) so the grid reflects the
      // change on drop (calendar drag/resize) instead of snapping back until
      // the invalidation refetch lands; undone if the request fails.
      // Assignments are left untouched — the payload only has user IRIs, the
      // refetch reconciles them.
      async onQueryStarted(arg, { dispatch, getState, queryFulfilled }) {
        const patches = apiSlice.util
          .selectCachedArgsForQuery(getState(), 'getShifts')
          .map(args =>
            dispatch(
              apiSlice.util.updateQueryData('getShifts', args, draft => {
                const shift = draft['hydra:member'].find(
                  s => s['@id'] === arg['@id'],
                );
                if (shift) {
                  shift.activity = arg.activity;
                  shift.startsAt = arg.startsAt;
                  shift.endsAt = arg.endsAt;
                  shift.slots = arg.slots;
                  if (arg.breakMinutes !== undefined) {
                    shift.breakMinutes = arg.breakMinutes;
                  }
                  if (arg.comment !== undefined) {
                    shift.comment = arg.comment;
                  }
                }
              }),
            ),
          );

        try {
          await queryFulfilled;
        } catch {
          patches.forEach(patch => patch.undo());
        }
      },
    }),
    deleteShift: builder.mutation<void, Uri>({
      query: uri => ({
        url: uri,
        method: 'DELETE',
      }),
      invalidatesTags: ['Shift'],
    }),
    copyWeek: builder.mutation<void, CopyWeekRequest>({
      query: body => ({
        url: 'api/shifts/copy_week',
        method: 'POST',
        body,
      }),
      invalidatesTags: ['Shift'],
    }),
    clearWeek: builder.mutation<ShiftWeekClearResult, ClearWeekRequest>({
      query: body => ({
        url: 'api/shifts/clear_week',
        method: 'POST',
        body,
      }),
      invalidatesTags: ['Shift'],
    }),
    getShiftTemplates: builder.query<ShiftTemplate[], void>({
      query: () => 'api/shift_templates',
      transformResponse: (response: HydraCollection<ShiftTemplate>) =>
        response['hydra:member'],
      providesTags: ['ShiftTemplate'],
    }),
    createShiftTemplate: builder.mutation<
      ShiftTemplate,
      CreateShiftTemplateRequest
    >({
      query: body => ({
        url: 'api/shift_templates',
        method: 'POST',
        body,
      }),
      invalidatesTags: ['ShiftTemplate'],
    }),
    deleteShiftTemplate: builder.mutation<void, Uri>({
      query: uri => ({
        url: uri,
        method: 'DELETE',
      }),
      invalidatesTags: ['ShiftTemplate'],
    }),
    applyShiftTemplate: builder.mutation<
      ApplyShiftTemplateResult,
      ApplyShiftTemplateRequest
    >({
      query: ({ uri, ...body }) => ({
        url: `${uri}/apply`,
        method: 'POST',
        body,
      }),
      invalidatesTags: ['Shift'],
    }),
    getShiftPresets: builder.query<ShiftPreset[], void>({
      query: () => 'api/shift_presets',
      transformResponse: (response: HydraCollection<ShiftPreset>) =>
        response['hydra:member'],
      providesTags: ['ShiftPreset'],
    }),
    createShiftPreset: builder.mutation<ShiftPreset, CreateShiftPresetRequest>({
      query: body => ({
        url: 'api/shift_presets',
        method: 'POST',
        body,
      }),
      invalidatesTags: ['ShiftPreset'],
    }),
    putShiftPreset: builder.mutation<
      ShiftPreset,
      CreateShiftPresetRequest & { '@id': Uri }
    >({
      query: ({ '@id': uri, ...body }) => ({
        url: uri,
        method: 'PUT',
        body,
      }),
      invalidatesTags: ['ShiftPreset'],
    }),
    deleteShiftPreset: builder.mutation<void, Uri>({
      query: uri => ({
        url: uri,
        method: 'DELETE',
      }),
      invalidatesTags: ['ShiftPreset'],
    }),
    getHolidayRequests: builder.query<
      HydraCollection<HolidayRequest>,
      GetHolidayRequestsArgs
    >({
      query: ({ after, before, status }) => {
        const params = new URLSearchParams({
          'date[after]': after,
          'date[before]': before,
        });
        (status || []).forEach(s => params.append('status[]', s));
        return { url: `api/holiday_requests?${params.toString()}` };
      },
      providesTags: ['HolidayRequest'],
    }),
    getMyHolidayRequests: builder.query<HydraCollection<HolidayRequest>, void>({
      query: () => 'api/me/holiday_requests',
      providesTags: ['HolidayRequest'],
    }),
    postHolidayRequest: builder.mutation<
      HolidayRequest,
      PostHolidayRequestRequest
    >({
      query: body => ({
        url: 'api/holiday_requests',
        method: 'POST',
        body,
      }),
      invalidatesTags: ['HolidayRequest'],
    }),
    approveHolidayRequest: builder.mutation<HolidayRequest, Uri>({
      query: uri => ({
        url: `${uri}/approve`,
        method: 'PUT',
        body: {},
      }),
      invalidatesTags: ['HolidayRequest'],
    }),
    rejectHolidayRequest: builder.mutation<HolidayRequest, Uri>({
      query: uri => ({
        url: `${uri}/reject`,
        method: 'PUT',
        body: {},
      }),
      invalidatesTags: ['HolidayRequest'],
    }),
    deleteHolidayRequest: builder.mutation<void, Uri>({
      query: uri => ({
        url: uri,
        method: 'DELETE',
      }),
      invalidatesTags: ['HolidayRequest'],
    }),
    getAvailabilityRules: builder.query<AvailabilityRule[], void>({
      query: () => 'api/availability_rules',
      transformResponse: (response: HydraCollection<AvailabilityRule>) =>
        response['hydra:member'],
      providesTags: ['AvailabilityRule'],
    }),
    getMyAvailabilityRules: builder.query<
      HydraCollection<AvailabilityRule>,
      void
    >({
      query: () => 'api/me/availability_rules',
      providesTags: ['AvailabilityRule'],
    }),
    postAvailabilityRule: builder.mutation<
      AvailabilityRule,
      PostAvailabilityRuleRequest
    >({
      query: body => ({
        url: 'api/availability_rules',
        method: 'POST',
        body,
      }),
      invalidatesTags: ['AvailabilityRule'],
    }),
    putAvailabilityRule: builder.mutation<
      AvailabilityRule,
      PutAvailabilityRuleRequest
    >({
      query: ({ '@id': uri, ...body }) => ({
        url: uri,
        method: 'PUT',
        body,
      }),
      invalidatesTags: ['AvailabilityRule'],
    }),
    deleteAvailabilityRule: builder.mutation<void, Uri>({
      query: uri => ({
        url: uri,
        method: 'DELETE',
      }),
      invalidatesTags: ['AvailabilityRule'],
    }),
    getPlanningUsers: builder.query<PlanningUser[], void>({
      query: () =>
        'api/users?roles[]=ROLE_COURIER&roles[]=ROLE_DISPATCHER&roles[]=ROLE_ADMIN',
      transformResponse: (response: HydraCollection<PlanningUser>) =>
        response['hydra:member'],
      // A user's skills come from here, so a skill (un)assignment must refresh it
      providesTags: ['Skill'],
    }),

    getEmployeeProfiles: builder.query<EmployeeProfile[], void>({
      query: () => 'api/employee_profiles',
      transformResponse: (response: HydraCollection<EmployeeProfile>) =>
        response['hydra:member'],
      providesTags: ['EmployeeProfile'],
    }),
    postEmployeeProfile: builder.mutation<
      EmployeeProfile,
      EmployeeProfilePayload
    >({
      query: body => ({
        url: 'api/employee_profiles',
        method: 'POST',
        body,
      }),
      invalidatesTags: ['EmployeeProfile'],
    }),
    putEmployeeProfile: builder.mutation<
      EmployeeProfile,
      EmployeeProfilePayload & { '@id': Uri }
    >({
      query: ({ '@id': uri, ...body }) => ({
        url: uri,
        method: 'PUT',
        body,
      }),
      invalidatesTags: ['EmployeeProfile'],
    }),
    getSkills: builder.query<SkillWithUsers[], void>({
      query: () => 'api/skills',
      transformResponse: (response: HydraCollection<SkillWithUsers>) =>
        response['hydra:member'],
      providesTags: ['Skill'],
    }),
    postSkill: builder.mutation<Skill, SkillPayload>({
      query: body => ({
        url: 'api/skills',
        method: 'POST',
        body,
      }),
      invalidatesTags: ['Skill'],
    }),
    putSkill: builder.mutation<Skill, PutSkillRequest>({
      query: ({ '@id': uri, ...body }) => ({
        url: uri,
        method: 'PUT',
        body,
      }),
      invalidatesTags: ['Skill'],
    }),
    deleteSkill: builder.mutation<void, Uri>({
      query: uri => ({
        url: uri,
        method: 'DELETE',
      }),
      invalidatesTags: ['Skill'],
    }),

    getShiftActivities: builder.query<ShiftActivity[], void>({
      query: () => 'api/shift_activities',
      transformResponse: (response: HydraCollection<ShiftActivity>) =>
        response['hydra:member'],
      providesTags: ['ShiftActivity'],
    }),
    postShiftActivity: builder.mutation<ShiftActivity, ShiftActivityPayload>({
      query: body => ({
        url: 'api/shift_activities',
        method: 'POST',
        body,
      }),
      invalidatesTags: ['ShiftActivity'],
    }),
    putShiftActivity: builder.mutation<ShiftActivity, PutShiftActivityRequest>({
      query: ({ '@id': uri, ...body }) => ({
        url: uri,
        method: 'PUT',
        body,
      }),
      invalidatesTags: ['ShiftActivity'],
    }),
    deleteShiftActivity: builder.mutation<void, Uri>({
      query: uri => ({
        url: uri,
        method: 'DELETE',
      }),
      invalidatesTags: ['ShiftActivity'],
    }),

    getShiftSettings: builder.query<ShiftSettings, void>({
      query: () => 'api/shift_settings',
      providesTags: ['ShiftSettings'],
    }),
    putShiftSettings: builder.mutation<ShiftSettings, PutShiftSettingsRequest>({
      query: body => ({
        url: 'api/shift_settings',
        method: 'PUT',
        body,
      }),
      invalidatesTags: ['ShiftSettings', 'TimeTracking'],
    }),

    getShiftTimeTracking: builder.query<ShiftTimeTracking, { week: string }>({
      query: ({ week }) => `api/shifts/time_tracking?week=${week}`,
      providesTags: ['TimeTracking'],
    }),
    getMyTimeTracking: builder.query<ShiftTimeTracking, { week: string }>({
      query: ({ week }) => `api/me/time_tracking?week=${week}`,
      providesTags: ['TimeTracking'],
    }),
    validateShiftTime: builder.mutation<
      ShiftTimeTracking,
      ValidateShiftTimeRequest
    >({
      query: body => ({
        url: 'api/shifts/time_tracking/validate',
        method: 'POST',
        body,
      }),
      invalidatesTags: ['TimeTracking', 'Shift'],
    }),

    generateSchedule: builder.mutation<
      ShiftScheduleSuggestion,
      { week: string }
    >({
      query: body => ({
        url: 'api/shifts/generate_schedule',
        method: 'POST',
        body,
      }),
    }),
    batchCreateShifts: builder.mutation<
      ShiftBatchResult,
      { shifts: ProposedShift[] }
    >({
      query: body => ({
        url: 'api/shifts/batch',
        method: 'POST',
        body,
      }),
      invalidatesTags: ['Shift'],
    }),
    // Creates the task lists of the couriers planned on a day, see the dispatch dashboard
    syncDispatch: builder.mutation<ShiftDispatchSyncResult, { date: string }>({
      query: body => ({
        url: 'api/shifts/dispatch_sync',
        method: 'POST',
        body,
      }),
    }),

    getBankHolidays: builder.query<BankHolidays, DateRangeArgs>({
      query: ({ after, before }) => ({
        url: 'api/bank_holidays',
        params: { 'date[after]': after, 'date[before]': before },
      }),
    }),

    getShiftDashboard: builder.query<ShiftDashboard, GetShiftDashboardArgs>({
      query: ({ weeks, from } = {}) => ({
        url: 'api/shifts/dashboard',
        params: { ...(weeks ? { weeks } : {}), ...(from ? { from } : {}) },
      }),
      providesTags: ['Shift', 'SchedulePublication'],
    }),

    getMe: builder.query<Me, void>({
      query: () => 'api/me',
    }),
    getSchedulePublications: builder.query<
      SchedulePublication[],
      { weekStart: string }
    >({
      query: ({ weekStart }) => ({
        url: 'api/schedule_publications',
        params: { weekStart },
      }),
      transformResponse: (response: HydraCollection<SchedulePublication>) =>
        response['hydra:member'],
      providesTags: ['SchedulePublication'],
    }),
    publishWeek: builder.mutation<void, { week: string }>({
      query: body => ({
        url: 'api/shifts/publish_week',
        method: 'POST',
        body,
      }),
      invalidatesTags: ['SchedulePublication', 'Shift'],
    }),
    getOpenShifts: builder.query<HydraCollection<Shift>, DateRangeArgs>({
      query: ({ after, before }) => ({
        url: 'api/shifts/open',
        params: { 'date[after]': after, 'date[before]': before },
      }),
      providesTags: ['Shift', 'SchedulePublication'],
    }),
    getShiftCompliance: builder.query<ShiftCompliance, { week: string }>({
      query: ({ week }) => ({
        url: 'api/shifts/compliance',
        params: { week },
      }),
      // Recheck whenever shifts change or the legal config is edited
      providesTags: ['Shift', 'ShiftSettings'],
    }),
    getShiftCalendar: builder.query<ShiftCalendar, void>({
      query: () => 'api/me/shift_calendar',
    }),
    applyToShift: builder.mutation<Shift, Uri>({
      query: uri => ({
        url: `${uri}/apply`,
        method: 'PUT',
        body: {},
      }),
      invalidatesTags: ['Shift'],
    }),
    reportShiftTime: builder.mutation<Shift, ReportShiftTimeRequest>({
      query: ({ uri, ...body }) => ({
        url: `${uri}/report_time`,
        method: 'PUT',
        body,
      }),
      invalidatesTags: ['Shift', 'TimeTracking'],
    }),
    unapplyFromShift: builder.mutation<Shift, Uri>({
      query: uri => ({
        url: `${uri}/unapply`,
        method: 'PUT',
        body: {},
      }),
      invalidatesTags: ['Shift'],
    }),
  }),
});

// Export the auto-generated hook for the query endpoints
export const {
  useGetTaxRatesQuery,
  useGetTagsQuery,
  useGetZonesQuery,
  useGetSubcontractorsQuery,
  useGetPackagesQuery,
  useGetOrderTimingQuery,
  useGetOrderQuery,
  useUpdateOrderMutation,
  useGetTimeSlotsQuery,
  useGetTimeSlotChoicesQuery,
  useGetStoreQuery,
  useGetStoreAddressesQuery,
  useGetStoreTimeSlotsQuery,
  useGetStorePackagesQuery,
  useGetStorePaymentMethodsQuery,
  usePostStoreAddressMutation,
  usePatchAddressMutation,
  useCalculatePriceMutation,
  useSuggestOptimizationsMutation,
  usePostDeliveryMutation,
  useCancelDeliveryMutation,
  usePutDeliveryMutation,
  usePutRecurrenceRuleMutation,
  useDeleteRecurrenceRuleMutation,
  useRecurrenceRulesGenerateOrdersMutation,
  useGetRecurrenceRuleGenerationQuery,
  useGetPendingSubcontractRequestsQuery,
  useAcceptSubcontractRequestMutation,
  useRejectSubcontractRequestMutation,
  useLazyGetInvoiceLineItemsGroupedByOrganizationQuery,
  useGetInvoiceLineItemsQuery,
  useGetPendingInvoiceLineItemsQuery,
  useGetPricingRuleSetNamesQuery,
  useGetPricingRuleSetQuery,
  useCreatePricingRuleSetMutation,
  useUpdatePricingRuleSetMutation,
  useDeletePricingRuleSetMutation,
  useCreatePricingMatrixMutation,
  useUpdatePricingMatrixMutation,
  useDeletePricingMatrixMutation,
  useIncidentActionMutation,
  useGetUserQuery,
  useGetTaskEventsQuery,
  useGetTaskIncidentsQuery,
  useGetIncidentsQuery,
  useGetIncidentFiltersQuery,
  useUpdateShopCollectionMutation,
  useCreateShopCollectionMutation,
  useDeleteShopCollectionMutation,
  useGetShiftsQuery,
  useGetMyShiftsQuery,
  usePostShiftMutation,
  usePutShiftMutation,
  useDeleteShiftMutation,
  useCopyWeekMutation,
  useClearWeekMutation,
  useGetShiftTemplatesQuery,
  useCreateShiftTemplateMutation,
  useDeleteShiftTemplateMutation,
  useApplyShiftTemplateMutation,
  useGetShiftPresetsQuery,
  useCreateShiftPresetMutation,
  usePutShiftPresetMutation,
  useDeleteShiftPresetMutation,
  useGetHolidayRequestsQuery,
  useGetMyHolidayRequestsQuery,
  usePostHolidayRequestMutation,
  useApproveHolidayRequestMutation,
  useRejectHolidayRequestMutation,
  useDeleteHolidayRequestMutation,
  useGetAvailabilityRulesQuery,
  useGetMyAvailabilityRulesQuery,
  usePostAvailabilityRuleMutation,
  usePutAvailabilityRuleMutation,
  useDeleteAvailabilityRuleMutation,
  useGetPlanningUsersQuery,
  useGetShiftSettingsQuery,
  usePutShiftSettingsMutation,
  useGetShiftTimeTrackingQuery,
  useGetMyTimeTrackingQuery,
  useValidateShiftTimeMutation,
  useGenerateScheduleMutation,
  useBatchCreateShiftsMutation,
  useSyncDispatchMutation,
  useGetBankHolidaysQuery,
  useGetShiftDashboardQuery,
  useGetSkillsQuery,
  useGetEmployeeProfilesQuery,
  usePostEmployeeProfileMutation,
  usePutEmployeeProfileMutation,
  usePostSkillMutation,
  usePutSkillMutation,
  useDeleteSkillMutation,
  useGetShiftActivitiesQuery,
  usePostShiftActivityMutation,
  usePutShiftActivityMutation,
  useDeleteShiftActivityMutation,
  useGetMeQuery,
  useGetSchedulePublicationsQuery,
  usePublishWeekMutation,
  useGetOpenShiftsQuery,
  useGetShiftComplianceQuery,
  useGetShiftCalendarQuery,
  useReportShiftTimeMutation,
  useApplyToShiftMutation,
  useUnapplyFromShiftMutation,
} = apiSlice;
