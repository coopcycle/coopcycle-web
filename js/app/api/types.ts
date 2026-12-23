// API Types for RTK Query endpoints

export type Uri = string;

// Base JSON-LD entity interface
export interface JsonLdEntity {
  '@id': Uri;
  '@type': string;
}

// Common Hydra JSON-LD response structure
export interface HydraCollection<T> {
  'hydra:member': T[];
  'hydra:totalItems': number;
  'hydra:view'?: {
    '@id': Uri;
    '@type': string;
    'hydra:first'?: string;
    'hydra:last'?: string;
    'hydra:previous'?: string;
    'hydra:next'?: string;
  };
}

export interface HydraError {
  '@type': string;
  'hydra:title': string;
  'hydra:description': string;
}

export type GeoCoordinates = {
  latitude: number;
  longitude: number;
};

export type TsRange = {
  lower: string;
  upper: string;
};

export type TaxRate = {
  id: string;
  code: string;
  amount: number;
  name: string;
  category: string;
  alternatives: TaxRate[];
};

export type Tag = JsonLdEntity & {
  id: number;
  name: string;
  slug: string;
  color: string;
};

export type Zone = JsonLdEntity & {
  id: number;
  name: string;
  polygon: string; // GeoJSON string
};

export type Package = JsonLdEntity & {
  id: number;
  name: string;
  volumeUnits: number;
  packageSet?: PackageSet;
};

export type PackageSet = {
  id: number;
  name: string;
};

export type Address = JsonLdEntity & {
  id: number;
  streetAddress: string;
  addressLocality: string;
  addressCountry: string;
  addressRegion?: string;
  postalCode: string;
  geo: GeoCoordinates;
  name?: string;
  description?: string;
  contactName?: string;
  telephone?: string;
  company?: string;
};

export type TimeSlot = JsonLdEntity & {
  id: number;
  name: string;
  interval: string;
  workingDaysOnly: boolean;
  priorNotice?: string;
  openingHours?: string[];
  choices?: TimeSlotChoice[];
};

export type StoreTimeSlot = JsonLdEntity & {
  id: number;
  name: string;
};

export type TimeSlotChoice = {
  // "2025-07-24T07:00:00Z/2025-07-25T06:59:00Z"
  value: string;
  label: string;
};

export type TimeSlotChoices = {
  choices: TimeSlotChoice[];
};

export type Store = JsonLdEntity & {
  id: number;
  name: string;
  enabled: boolean;
  address: Address;
  timeSlot?: Uri;
  timeSlots: Uri[];
  pricingRuleSet?: Uri;
  prefillPickupAddress: boolean;
  weightRequired: boolean;
  packagesRequired: boolean;
  multiDropEnabled: boolean;
  multiPickupEnabled: boolean;
};

export type ProductVariant = JsonLdEntity & {
  id: number;
  name: string;
  code: string;
  price: number;
};

export type LocalBusiness = JsonLdEntity & {
  id: number;
  name: string;
  enabled: boolean;
  description?: string;
  address?: Address;
};

export type InvoiceLineItemGroupedByOrganization = {
  // IRI of the organization: either "/api/stores/{id}" or "/api/restaurants/{id}"
  organizationId: string;
  organizationLegalName: string;
  storeName: string;
  ordersCount: number;
  subTotal: number;
  tax: number;
  total: number;
};

export type GetInvoiceLineItemsGroupedByOrganizationArgs = {
  params: string[];
  page: number;
  pageSize: number;
};

export type InvoiceLineItem = {
  '@id': string;
  '@type': string;
  // IRI of the organization: either "/api/stores/{id}" or "/api/restaurants/{id}"
  organizationId: string;
  orderId: string;
  orderNumber: string;
  // Order state (new/accepted/fulfilled/...), distinct from whether it has
  // been exported/invoiced yet
  orderState: string;
  date: string;
  description: string;
  subTotal: number;
  tax: number;
  total: number;
  // CoopCycle's cut, split by how it was collected: already received via
  // Stripe Connect, vs. still to be invoiced to the organization
  paid: number;
  unpaid: number;
  tip: number;
  exports: Array<{
    requestId: string;
    createdAt: string;
  }>;
  // Whether CoopCycle still needs to invoice this order's organization for it
  // (always true for stores; for restaurants, only meal-voucher-paid orders —
  // card orders are already settled automatically via Stripe Connect)
  needsInvoicing: boolean;
};

export type GetInvoiceLineItemsArgs = {
  params: string[];
  page: number;
  pageSize: number;
};

export type GetPendingInvoiceLineItemsArgs = {
  params: string[];
};

export type Customer = {
  username: string;
  email: string;
  fullName: string;
  telephone?: string;
  phoneNumber?: string;
};

export const MENU_ITEM_MODIFIER_ADJUSTMENT = 'menu_item_modifier';
export const ORDER_ITEM_PACKAGE_DELIVERY_CALCULATED_ADJUSTMENT =
  'order_item_package_delivery_calculated';
export const ORDER_ITEM_PACKAGE_DELIVERY_MANUAL_SUPPLEMENT_ADJUSTMENT =
  'order_item_package_delivery_manual_supplement';

export type AdjustmentType =
  | typeof MENU_ITEM_MODIFIER_ADJUSTMENT
  | typeof ORDER_ITEM_PACKAGE_DELIVERY_CALCULATED_ADJUSTMENT
  | typeof ORDER_ITEM_PACKAGE_DELIVERY_MANUAL_SUPPLEMENT_ADJUSTMENT;

export type OrderItem = {
  id: number;
  quantity: number;
  total: number;
  unitPrice: number;
  adjustments: Record<AdjustmentType, Adjustment[]>;
  variant?: ProductVariant;
};

export type Adjustment = {
  label: string;
  amount: number;
};

export type OrderEvent = {
  type: string;
  createdAt: string;
  data?: Record<string, unknown>;
};

export type TaskEvent = {
  name: string;
  createdAt: string;
  data?: Record<string, unknown>;
};

export type OrderTimeline = {
  preparationExpectedAt?: string;
  pickupExpectedAt?: string;
  dropoffExpectedAt?: string;
  preparationTime?: string;
  shippingTime?: string;
};

type PackageDeliveryOrderMinimal = JsonLdEntity & {
  number: string;
};

export type Order = JsonLdEntity & {
  id: number;
  number: string;
  state: string;
  total: number;
  itemsTotal: number;
  taxTotal: number;
  // Only with the order_tax_breakdown serialization group
  itemsTaxTotal?: number;
  incidentTaxTotal?: number;
  customer: Customer;
  vendor?: LocalBusiness;
  restaurant?: LocalBusiness;
  shippingAddress: Address;
  shippingTimeRange: TsRange;
  items: OrderItem[];
  notes?: string;
  createdAt: string;
  takeaway: boolean;
  fulfillmentMethod?: string;
  paymentMethod?: string;
  hasReceipt?: boolean;
  shippedAt?: string;
  events?: OrderEvent[];
  timeline?: OrderTimeline;
  preparationExpectedAt?: string;
  pickupExpectedAt?: string;
  reusablePackagingEnabled?: boolean;
  reusablePackagingQuantity?: number;
  preparationTime?: string;
  shippingTime?: string;
  hasEdenredCredentials?: boolean;
};

export type TaskPackage = {
  short_code: string;
  name: string;
  type: string;
  volume_per_package: number;
  quantity: string | number;
  labels: string[];
};

export type TaskGroup = {
  id: number;
  name: string;
};

export type User = {
  username: string;
  email: string;
  telephone?: string;
  roles: string[];
  givenName?: string;
  familyName?: string;
};

export type IncidentEvent = {
  id: number;
  type: string;
  message?: string;
  metadata: Record<string, unknown>;
  createdBy?: Uri;
  createdAt: string;
};

export type Incident = JsonLdEntity & {
  id: number;
  title?: string;
  status: string;
  priority: number;
  failureReasonCode?: string;
  description?: string;
  events: IncidentEvent[];
  createdBy?: Uri;
  metadata: object | unknown[];
  createdAt: string;
  updatedAt?: string;
};

export type IncidentMetadataSuggestion = {
  id: number; // Delivery id
  tasks: TaskPayload[];
  order: OrderPayload;
};

export type Task = JsonLdEntity & {
  id: number;
  type: 'PICKUP' | 'DROPOFF';
  status: 'TODO' | 'DOING' | 'DONE' | 'FAILED' | 'CANCELLED';
  address: Address;
  comments?: string;
  createdAt: string;
  updatedAt?: string;
  after: string;
  before: string;
  group?: TaskGroup;
  assignedTo?: User;
  subcontract?: TaskSubcontract | null;
  doorstep: boolean;
  ref?: string;
  recurrenceRule?: RecurrenceRule;
  weight?: number;
  incidents?: Incident[];
  emittedCo2: number;
  traveledDistanceMeter: number;
  packages?: TaskPackage[];
  metadata: Record<string, unknown>;
};

export type SubcontractState =
  | 'pending'
  | 'accepted'
  | 'rejected'
  | 'expired'
  | 'withdrawn'
  | 'completed'
  | 'failed'
  | 'cancelled'
  | 'released';

// The coop that does the task instead of our couriers
export type TaskSubcontract = {
  state: SubcontractState;
  subcontractor: string;
};

export type Subcontractor = JsonLdEntity & {
  id: number;
  name: string;
  priceMode: 'share' | 'subcontractor_pricing';
  // Whole percents of our price before tax, when priceMode is 'share'
  sharePercent: number | null;
  // Minutes it has to answer a request
  acceptTimeout: number;
};

export type Delivery = JsonLdEntity & {
  id: number;
  pickup?: Task;
  dropoff?: Task;
  tasks: Task[];
  order?: PackageDeliveryOrderMinimal;
  trackingUrl?: string;
  hasEdifactImport?: boolean;
  waybillUrl?: string | null;
};

export type EDIFACTMessage = {
  id: number;
  direction: 'INBOUND' | 'OUTBOUND';
  syncedAt: string | null;
  messageType: 'SCONTR' | 'PICKUP' | 'REPORT' | 'DISPOR';
  subMessageType: string | null;
  ediMessage: string | null;
  createdAt: string;
  pods: string[];
};

// Mirrors Transporter\Enum\ReportSituation (vendor/coopcycle/transporter)
export type ReportSituation =
  | 'AAR' | 'CHG' | 'COM' | 'DCH' | 'DIF' | 'ECH' | 'EDI' | 'EML'
  | 'ENE' | 'EPC' | 'EXP' | 'LIV' | 'MAJ' | 'MLV' | 'PAQ' | 'PCH'
  | 'POD' | 'POP' | 'QIN' | 'RAQ' | 'REN' | 'RST' | 'SEQ' | 'SOL';

// Delivery Template for RecurrenceRule
export type DeliveryTemplate = {
  '@type': string;
  'hydra:member'?: TaskTemplate[];
  // For single task templates
  after?: string;
  before?: string;
  address?: Partial<Address>;
  type?: 'PICKUP' | 'DROPOFF';
  comments?: string;
  packages?: TaskPackage[];
  weight?: number;
};

export type TaskTemplate = {
  '@type': string;
  after: string;
  before: string;
  address: Partial<Address>;
  type: 'PICKUP' | 'DROPOFF';
  comments?: string;
  packages?: TaskPackage[];
  weight?: number;
};

export type RecurrenceRule = JsonLdEntity & {
  id: number;
  rule: string;
  template: DeliveryTemplate;
  store?: Store;
  generateOrders?: boolean;
};

export type PricingRuleTarget = 'DELIVERY' | 'TASK' | 'LEGACY_TARGET_DYNAMIC';

export type PricingRule = JsonLdEntity & {
  id: number;
  target: PricingRuleTarget;
  position: number;
  name?: string;
  expression: string;
  expressionAst: object;
  price: string;
  priceAst: object;
  // Set when the rule was generated from a cell of a pricing matrix,
  // which makes it read-only: it is rewritten whenever the matrix is saved
  matrix?: Uri | null;
};

export type MatrixAxisVariable =
  | 'packages.totalVolumeUnits()'
  | 'delivery.packages.totalVolumeUnits()'
  | 'weight'
  | 'distance'
  | 'order.itemsTotal'
  | 'zone'
  | 'time_slot';

export type MatrixAddressSource = 'pickup' | 'dropoff' | 'task';

export type MatrixAxisEntry = {
  key: string;
  label?: string;
  // Numeric axes, inclusive bounds, either one null for an open-ended entry
  min?: number | null;
  max?: number | null;
  // Enumerated axes: the zone name, the time slot IRI, ...
  value?: string | null;
};

export type MatrixAxis = {
  variable: MatrixAxisVariable;
  entries: MatrixAxisEntry[];
  addressSource?: MatrixAddressSource;
};

export type PricingMatrix = JsonLdEntity & {
  id: number;
  name?: string | null;
  target: 'DELIVERY' | 'TASK';
  taskType?: 'PICKUP' | 'DROPOFF' | null;
  rowAxis: MatrixAxis;
  columnAxis: MatrixAxis;
  // Prices in cents, keyed by "<rowKey>:<columnKey>"
  cells: Record<string, number>;
};

export type PricingRuleSet = JsonLdEntity & {
  id: number;
  name: string;
  strategy: string;
  // options: Record<string, any>
  rules: PricingRule[];
  matrices: PricingMatrix[];
};

export type PricingRuleSetName = Pick<PricingRuleSet, '@id' | 'name'>;

export type OptimizationGain = {
  distance?: number;
  duration?: number;
  co2?: number;
  cost?: number;
};

export type OptimizationSuggestion = {
  gain: OptimizationGain;
  order: Task[];
};

export type OptimizationSuggestions = {
  suggestions: OptimizationSuggestion[];
};

export type CalculationItemDetail = {
  rule: PricingRule;
  matched: boolean;
};

export type CalculationItem = {
  target: PricingRuleTarget;
  rules: CalculationItemDetail[];
};

export type CalculationOutput = {
  ruleSet: Uri;
  strategy: string;
  items: CalculationItem[];
};

export type RetailPrice = {
  amount: number;
  tax: {
    amount: number;
    included: boolean;
  };
  order: Order;
  calculation: CalculationOutput;
};

export type UpdateOrderRequest = {
  nodeId: string;
  state?: string;
  notes?: string;
  shippingTimeRange?: TsRange;
  fulfillmentMethod?: string;
  paymentMethod?: string;
  reusablePackagingEnabled?: boolean;
  reusablePackagingQuantity?: number;
};

export type PatchAddressRequest = AddressPayload & {
  '@id': Uri;
};

export type PostStoreAddressRequest = AddressPayload & {
  storeUri: Uri;
};

export type CalculatePriceRequest = PostDeliveryRequest;

export type SuggestOptimizationsRequest = {
  tasks: Task[];
  vehicle?: string;
};

export type ManualSupplementValues = {
  pricingRule: Uri;
  quantity: number;
};

export type OrderPayload = {
  manualSupplements: ManualSupplementValues[];
  paymentMethod?: string;
  arbitraryPrice?: {
    variantName: string;
    variantPrice: number;
  };
  recalculatePrice?: boolean;
  isSavedOrder?: boolean;
  // A rule set chosen by a dispatcher, null to use the store's one
  pricingRuleSet?: Uri | null;
};

export type AddressPayload = {
  '@id'?: string;
  streetAddress: string;
  name: string;
  contactName: string;
  telephone: string | null;
  formattedTelephone?: string | null; // Form-specific field for display
  geo?: {
    latitude: number;
    longitude: number;
  };
  description?: string;
};

export type InputPackage = {
  '@id'?: string;
  name: string;
  type: string;
  quantity: number;
};

export type TaskPayload = {
  '@id'?: string;
  id?: number;
  createdAt?: string;
  updatedAt?: string;
  type: 'PICKUP' | 'DROPOFF';
  after: string;
  before: string;
  timeSlot: StoreTimeSlot | null;
  timeSlotUrl: string | null;
  comments: string;
  address: AddressPayload;
  updateInStoreAddresses?: boolean;
  saveInStoreAddresses?: boolean;
  packages: InputPackage[];
  weight: number;
  // Slugs
  tags: string[];
  metadata: Record<string, unknown>;
};

export type PostDeliveryRequest = {
  store?: Uri;
  // the delivery that failed at a partner coop, which this one does again
  retryOf?: Uri;
  tasks: TaskPayload[];
  order?: OrderPayload;
  rrule?: string;
  rruleStartDate?: string | null;
  rruleEndDate?: string | null;
};

export type PutDeliveryRequest = {
  '@id': Uri;
  tasks?: TaskPayload[];
  order?: OrderPayload;
};

export type PutRecurrenceRuleRequest = {
  '@id': Uri;
  rule?: string;
  template?: DeliveryTemplate;
  store?: Uri;
  generateOrders?: boolean;
  pricingRuleSet?: Uri | null;
};

export type CreatePricingRuleSetRequest = {
  name: string;
  strategy?: string;
  // options?: Record<string, any>
  rules?: PricingRule[];
};

export type UpdatePricingRuleSetRequest = {
  id: number;
  name?: string;
  strategy?: string;
  // options?: Record<string, any>
  rules?: PricingRule[];
};

// For recurrenceRulesGenerateOrders, the parameter is a moment.js date object
export type RecurrenceRulesGenerateOrdersRequest = {
  format: (format: string) => string; // Moment.js date object with format method
};

export type OrderTiming = {
  preparation?: {
    expectedAt: string;
    time: string;
  };
  pickup?: {
    expectedAt: string;
    time: string;
  };
  dropoff?: {
    expectedAt: string;
    time: string;
  };
  shipping?: {
    time: string;
  };
};

export type OrderValidation = {
  valid: boolean;
  errors?: string[];
  warnings?: string[];
};

// The state of one run of the order generation, for one date. There is at most
// one per date, and it outlives the run, so a failure is still readable later.
/**
 * A delivery another coop asks us to do, see docs/subcontracting.md
 */
export type SubcontractRequest = {
  '@id': Uri;
  id: number;
  remoteId: string;
  state:
    | 'pending'
    | 'accepted'
    | 'rejected'
    | 'expired'
    | 'withdrawn'
    | 'cancelled'
    | 'released';
  rejectionReason: string | null;
  // In cents, before tax. Null when we price the delivery with our own rules
  price: number | null;
  expiresAt: string;
  contractorName: string;
  requestedTasks: {
    type: 'PICKUP' | 'DROPOFF';
    streetAddress: string;
    after: string | null;
    before: string;
    comments: string | null;
  }[];
  tasks: { ref: string; status: string }[];
};

export type RejectSubcontractRequestRequest = {
  '@id': Uri;
  reason: string;
};

export type RecurrenceRuleGeneration = {
  '@id': Uri;
  date: string;
  status: 'pending' | 'started' | 'completed' | 'failed';
  succeeded: number;
  failed: number;
  attempts: number;
  errors: {
    recurrence_rule: number | null;
    message: string;
  }[];
};

export type PaymentMethod = {
  type: string;
};

export type PaymentMethodsOutput = {
  methods: PaymentMethod[];
};

// Shift planning

export type Skill = JsonLdEntity & {
  id: number;
  name: string;
};

export type SkillWithUsers = Skill & {
  users: Uri[];
};

export type SkillPayload = {
  name: string;
  users?: Uri[];
};

export type PutSkillRequest = SkillPayload & { '@id': Uri };

export type ShiftActivity = JsonLdEntity & {
  id: number;
  slug: string;
  label: string;
  color: string | null;
  addToDispatch: boolean;
};

export type ShiftActivityPayload = {
  label: string;
  color?: string | null;
  addToDispatch?: boolean;
};

export type PutShiftActivityRequest = ShiftActivityPayload & { '@id': Uri };

export type EmployeeProfile = JsonLdEntity & {
  id: number;
  // User IRI (the relation serializes as a reference)
  user: Uri;
  contractStartDate: string | null;
  dateOfBirth: string | null;
  addressStreet: string | null;
  addressPostalCode: string | null;
  addressLocality: string | null;
  addressCountry: string | null;
  salaryType: 'hourly' | 'monthly' | null;
  salaryAmount: string | null;
  weeklyContractedHours: string | null;
};

export type EmployeeProfilePayload = Omit<
  EmployeeProfile,
  keyof JsonLdEntity | 'id'
>;

export type PlanningUser = JsonLdEntity & {
  username: string;
  roles?: string[];
  givenName?: string | null;
  familyName?: string | null;
  skills?: Skill[];
};

// Actual worked time reported for an assignment (null = worked as planned)
export type ShiftTimeAdjustment = {
  startsAt: string;
  endsAt: string;
  breakMinutes: number;
  comment: string | null;
  reportedBy: PlanningUser | null;
  updatedAt: string;
  // 'duty' = written from validated clock-in/out, 'report' = declared
  source?: 'report' | 'duty';
  validatedAt?: string | null;
  validatedBy?: PlanningUser | null;
};

export type ShiftAssignment = {
  user: PlanningUser;
  createdAt: string;
  adjustment: ShiftTimeAdjustment | null;
};

export type ShiftWaitlistEntry = {
  user: PlanningUser;
  createdAt: string;
};

export type Shift = JsonLdEntity & {
  id: number;
  activity: string;
  startsAt: string;
  endsAt: string;
  slots: number;
  breakMinutes: number;
  comment: string | null;
  requiredSkills: Skill[];
  assignments: ShiftAssignment[];
  waitlist: ShiftWaitlistEntry[];
};

export type Me = JsonLdEntity & {
  username: string;
  skills?: Skill[];
};

export type SchedulePublication = JsonLdEntity & {
  weekStart: string;
  createdAt: string;
};

export type ShiftPayload = {
  activity: string;
  startsAt: string;
  endsAt: string;
  slots: number;
  breakMinutes?: number;
  comment?: string | null;
  requiredSkills?: Uri[];
  users: Uri[];
};

export type PutShiftRequest = ShiftPayload & { '@id': Uri };

export type DateRangeArgs = {
  after: string;
  before: string;
};

export type GetHolidayRequestsArgs = DateRangeArgs & {
  status?: string[];
};

export type HolidayRequestStatus = 'pending' | 'approved' | 'rejected';

// A holiday is requested by the employee; a sick leave is recorded by a
// dispatcher and is approved right away
export type HolidayRequestType = 'holiday' | 'sick_leave';

export type HolidayRequest = JsonLdEntity & {
  id: number;
  user: PlanningUser;
  startDate: string;
  endDate: string;
  status: HolidayRequestStatus;
  type: HolidayRequestType;
  comment: string | null;
  actionedBy: PlanningUser | null;
  actionedAt: string | null;
  createdAt: string;
};

export type PostHolidayRequestRequest = {
  startDate: string;
  endDate: string;
  comment?: string;
  // Only for sick leaves, which dispatchers record for a given user
  type?: HolidayRequestType;
  user?: Uri;
};

export type CopyWeekRequest = {
  sourceWeek: string;
  targetWeek: string;
};

export type AvailabilityRuleType = 'available' | 'unavailable';

export type AvailabilityRule = JsonLdEntity & {
  id: number;
  user: Uri;
  type: AvailabilityRuleType;
  // ISO day of week, 1 (Monday) to 7 (Sunday)
  dayOfWeek: number;
  startTime: string; // "HH:MM"
  endTime: string; // "HH:MM"
  comment: string | null;
};

export type AvailabilityRulePayload = {
  type: AvailabilityRuleType;
  dayOfWeek: number;
  startTime: string;
  endTime: string;
  comment?: string | null;
};

// Only honored when the requester is a dispatcher creating a rule on behalf
// of an employee; couriers are always forced to themselves server-side.
export type PostAvailabilityRuleRequest = AvailabilityRulePayload & {
  user?: Uri;
};

export type PutAvailabilityRuleRequest = AvailabilityRulePayload & {
  '@id': Uri;
};

export type ClearWeekRequest = {
  week: string;
};

export type ShiftTemplateShift = {
  '@id': Uri;
  activity: string;
  dayOfWeek: number;
  startTime: string; // "HH:MM"
  endTime: string; // "HH:MM"
  slots: number;
  breakMinutes: number;
  comment: string | null;
  requiredSkills: Skill[];
};

export type ShiftTemplate = JsonLdEntity & {
  id: number;
  name: string;
  shifts: ShiftTemplateShift[];
  shiftCount: number;
  hasAssignees: boolean;
};

export type CreateShiftTemplateRequest = {
  name: string;
  week: string;
};

export type ApplyShiftTemplateRequest = {
  uri: Uri;
  targetWeek: string;
  includeAssignees: boolean;
};

export type ApplyShiftTemplateResult = JsonLdEntity & {
  created: number;
};

/**
 * A reusable, named shape for a single shift — never assignees. Distinct
 * from ShiftTemplate, which snapshots a whole week (with assignees).
 */
export type ShiftPreset = JsonLdEntity & {
  id: number;
  name: string;
  activity: string;
  startTime: string; // "HH:MM"
  endTime: string; // "HH:MM"
  slots: number;
  breakMinutes: number;
  comment: string | null;
  requiredSkills: Skill[];
};

export type CreateShiftPresetRequest = {
  name: string;
  activity: string;
  startTime: string;
  endTime: string;
  slots: number;
  breakMinutes?: number;
  comment?: string | null;
  requiredSkills?: Uri[];
};

// null = that rule is disabled
export type LegalRules = Record<string, number | null>;

export type LegalConfig = {
  template: string | null;
  rules: LegalRules;
};

export type LegalTemplate = {
  country: string;
  sector: string;
  rules: Record<string, number>;
};

export type ShiftSettings = JsonLdEntity & {
  throughput: number;
  serviceLevel: number;
  legal: LegalConfig;
  legalTemplates: Record<string, LegalTemplate>;
  timeTracking: boolean;
};

export type PutShiftSettingsRequest = {
  throughput?: number;
  serviceLevel?: number;
  legal?: LegalConfig;
  timeTracking?: boolean;
};

export type TimeTrackingStatus =
  | 'upcoming'
  | 'missing'
  | 'open'
  | 'pending'
  | 'reported'
  | 'validated';

// Planned assignment vs the courier's duty sessions (clock-in/out)
export type TimeTrackingEntry = {
  assignment: number;
  shift: Uri;
  activity: string;
  username: string;
  fullName: string | null;
  plannedStartsAt: string;
  plannedEndsAt: string;
  plannedBreakMinutes: number;
  plannedMinutes: number;
  clockIn: string | null;
  clockOut: string | null;
  startDeltaMinutes: number | null;
  endDeltaMinutes: number | null;
  workedMinutes: number;
  gapMinutes: number;
  sessions: { startedAt: string; endedAt: string | null }[];
  status: TimeTrackingStatus;
  adjustment: {
    startsAt: string;
    endsAt: string;
    breakMinutes: number;
    comment: string | null;
    source: 'report' | 'duty';
    validatedAt: string | null;
    validatedBy: string | null;
  } | null;
};

export type ShiftTimeTracking = JsonLdEntity & {
  week: string | null;
  enabled: boolean;
  entries: TimeTrackingEntry[];
};

export type ValidateShiftTimeRequest = {
  entries: {
    assignment: number;
    startsAt?: string;
    endsAt?: string;
    breakMinutes?: number;
    comment?: string | null;
  }[];
};

export type ComplianceViolation = {
  username: string;
  rule: string;
  limit: number;
  actual: number;
  date?: string;
  weeks?: number;
  from?: string;
  to?: string;
  workedHours?: number;
  thresholdHours?: number;
};

export type ShiftCompliance = JsonLdEntity & {
  week: string;
  template: string | null;
  violations: ComplianceViolation[];
};

export type ShiftDashboardWeek = {
  weekStart: string;
  weekEnd: string;
  totalSlots: number;
  totalAssignments: number;
  fillRate: number;
  published: boolean;
};

export type ShiftDashboard = JsonLdEntity & {
  weeks: ShiftDashboardWeek[];
};

export type GetShiftDashboardArgs = {
  weeks?: number;
  from?: string;
};

export type ProposedShift = {
  activity: string;
  startsAt: string;
  endsAt: string;
  slots: number;
};

export type DemandBucket = {
  hour: number;
  demand: number;
  coverage: number;
};

export type ScheduleDay = {
  date: string;
  dow: number;
  buckets: DemandBucket[];
};

export type ShiftScheduleSuggestion = JsonLdEntity & {
  shifts: ProposedShift[];
  days: ScheduleDay[];
  meta: {
    lookbackWeeks: number;
    serviceLevel: number;
    throughput: number;
    observations: number;
    forecaster: 'prophet' | 'heuristic';
  };
};

export type ShiftCalendar = JsonLdEntity & {
  feedUrl: string;
};

export type ReportShiftTimeRequest = {
  uri: Uri;
  // Dispatchers can report for any assignee; employees omit this (self)
  user?: Uri;
  startsAt?: string;
  endsAt?: string;
  breakMinutes?: number;
  comment?: string | null;
  // true = delete the report, back to "worked as planned"
  clear?: boolean;
};

export type ShiftBatchResult = JsonLdEntity & {
  created: number;
};

export type ShiftDispatchSyncResult = JsonLdEntity & {
  added: number;
  // The task lists newly created, serialized like POST /api/task_lists
  taskLists: (JsonLdEntity & { username: string; date: string })[];
};

export type ShiftWeekClearResult = JsonLdEntity & {
  cleared: number;
};

export type BankHoliday = {
  date: string;
  name: string;
};

export type BankHolidays = JsonLdEntity & {
  holidays: BankHoliday[];
};
