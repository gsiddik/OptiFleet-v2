export interface Paginated<T> {
  data: T[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
  };
}

export interface TenantMembership {
  tenant_id: string;
  tenant_code: string;
  tenant_name: string;
  tenant_logo_url: string | null;
  /** The tenant's identity at OptiNexus (null when the tenant is not linked). */
  optinexus_tenant_id?: string | null;
  status: 'active' | 'inactive';
  roles: string[];
}

export interface CurrentUser {
  id: string;
  name: string;
  email: string;
  scope: 'platform' | 'tenant';
  permissions: string[];
  memberships: TenantMembership[];
  /** i18n: the user's own choice (`en` / `id`), or null to follow the tenant default / browser / English. */
  preferred_locale?: string | null;
  /** i18n: the active tenant's default language, if any. */
  tenant_default_locale?: string | null;
  /** Who decides what this person may do in the active tenant: OptiNexus (CENTRAL) or this application (LOCAL, legacy). */
  governance?: Governance | null;
}

export interface Governance {
  mode: 'LOCAL' | 'CENTRAL';
  source: 'local' | 'optinexus';
  /** CENTRAL only: OK, NO_PERMISSIONS or the reason access was withdrawn. */
  status: string | null;
  refreshed_at: string | null;
  expires_at: string | null;
}

/**
 * What OptiNexus told us when the SSO session was opened: the tenant it signed in to. `apps` is the list as of sign-in and is
 * NOT used for switching: the product switcher asks the server (GET /auth/products) every time it is shown.
 */
export interface SsoSession {
  tenant_id: string;
  apps: { code: string; name: string; launch_url: string | null }[];
  logout_url: string | null;
}

export interface Tenant {
  id: string;
  code: string;
  name: string;
  legal_name?: string | null;
  industry?: string | null;
  /** Default UI / document language for the tenant's users ('en' | 'id'); null = none. */
  default_locale?: 'en' | 'id' | null;
  status: 'DRAFT' | 'ACTIVE' | 'INACTIVE' | 'SUSPENDED';
  created_at: string;
}

export interface ModuleCatalogItem {
  id: string;
  code: string;
  name: string;
  description: string | null;
  category: string;
  is_core: boolean;
  is_sellable: boolean;
  status: 'ACTIVE' | 'INACTIVE';
}

export interface ModuleDependency {
  id: string;
  module_id: string;
  module_code: string;
  depends_on_module_id: string;
  depends_on_module_code: string;
}

export interface TenantModuleEntitlement {
  id: string;
  tenant_id: string;
  module_id: string;
  module_code: string;
  module_name: string;
  active: boolean;
  valid_from: string | null;
  valid_until: string | null;
  source: string;
}

export interface CapacityLimit {
  id: string;
  tenant_id: string;
  resource_type: string;
  max_count: number;
  current_count: number;
}

export interface Branch {
  id: string;
  code: string;
  name: string;
  address: string | null;
  province: string | null;
  city: string | null;
  status: 'DRAFT' | 'ACTIVE' | 'INACTIVE' | 'CLOSED';
}

export interface Workshop {
  id: string;
  branch_id: string | null;
  code: string;
  name: string;
  workshop_type: 'INTERNAL' | 'SATELLITE' | 'MOBILE';
  capacity: number | null;
  number_of_service_bays: number | null;
  status: 'DRAFT' | 'ACTIVE' | 'INACTIVE' | 'CLOSED';
}

export interface Warehouse {
  id: string;
  branch_id: string | null;
  workshop_id: string | null;
  code: string;
  name: string;
  warehouse_type: 'CENTRAL' | 'BRANCH' | 'WORKSHOP' | 'TIRE' | 'CONSUMABLE' | 'SCRAP' | 'QUARANTINE';
  status: 'DRAFT' | 'ACTIVE' | 'INACTIVE' | 'CLOSED';
}

export interface VehicleCategory {
  id: string;
  tenant_id: string | null;
  code: string;
  name: string;
  description: string | null;
  is_system: boolean;
  status: 'ACTIVE' | 'INACTIVE';
  component_group_ids?: string[];
}

export interface VehicleBrandItem {
  id: string;
  tenant_id: string | null;
  code: string;
  name: string;
  logo_url: string | null;
  logo_available: boolean;
  usage_type: 'CAR' | 'TRUCK' | 'BUS' | 'HEAVY_EQUIPMENT' | null;
  usage_types: ('CAR' | 'TRUCK' | 'BUS' | 'HEAVY_EQUIPMENT')[] | null;
  /** "Brand Of": linked Vehicle Categories (usage_type / usage_types are legacy, read-only). */
  vehicle_categories?: { id: string; code: string; name: string; status: string }[];
  is_system: boolean;
  status: 'ACTIVE' | 'INACTIVE';
}

export interface VehicleModelItem {
  id: string;
  tenant_id: string | null;
  vehicle_brand_id: string;
  code: string;
  name: string;
  is_system: boolean;
  status: 'ACTIVE' | 'INACTIVE';
  brand?: VehicleBrandItem;
}

export interface ComponentGroup {
  id: string;
  tenant_id: string | null;
  code: string;
  name: string;
  /** Exactly 3 letters A-Z; null only on legacy tenant groups created before abbreviations existed. */
  abbreviation: string | null;
  parent_id: string | null;
  sequence: number;
  description: string | null;
  is_system: boolean;
  status: 'ACTIVE' | 'INACTIVE';
  /** Present on Component Group list/detail endpoints only. */
  is_used?: boolean;
  abbreviation_locked?: boolean;
  is_deleted?: boolean;
  updated_at?: string;
  deleted_at?: string | null;
}

/** L2 Category / Assembly beneath a Component Group (mechanical taxonomy, not the commercial Product Category). */
export interface ComponentCategory {
  id: string;
  tenant_id?: string | null;
  component_group_id: string;
  code: string;
  name: string;
  description?: string | null;
  sequence?: number;
  is_system?: boolean;
  status: 'ACTIVE' | 'INACTIVE';
  deleted_at?: string | null;
  updated_at?: string;
  is_used?: boolean;
  is_deleted?: boolean;
  component_group?: ComponentGroup | null;
}

export type ComponentItemType = 'SPARE_PART' | 'CONSUMABLE' | 'TIRE' | 'RIM' | 'TOOL' | 'EQUIPMENT';

/** L3 Subcategory / Component Family beneath a Category; empty `item_types` = unrestricted. */
export interface ComponentSubcategory {
  id: string;
  tenant_id?: string | null;
  component_category_id: string;
  code: string;
  name: string;
  description?: string | null;
  sequence?: number;
  is_system?: boolean;
  status: 'ACTIVE' | 'INACTIVE';
  deleted_at?: string | null;
  updated_at?: string;
  is_used?: boolean;
  is_deleted?: boolean;
  item_types?: ComponentItemType[];
  /** Product-form lookup only: whether the current Item Type may use it. */
  allowed?: boolean;
  category?: ComponentCategory | null;
}

export interface RoleItem {
  id: string;
  /** Canonical identifier of a system-defined role (e.g. PLATFORM_SUPERADMIN); null for tenant roles. Never shown. */
  code?: string | null;
  name: string;
  scope: 'platform' | 'tenant';
  is_system: boolean;
  description?: string | null;
  permissions: string[];
  permission_ids?: string[];
  /** False only for the platform superadmin role (always holds every platform permission). */
  editable?: boolean;
}

export interface PermissionItem {
  id: string;
  name: string;
  group: string;
  scope?: 'platform' | 'tenant';
  description?: string | null;
  /** Module -> Feature -> Action metadata (derived server-side from the module-gated routes). */
  module?: string;
  module_name?: string;
  feature?: string;
  feature_name?: string;
  action?: string;
  action_name?: string;
}

// --- Phase 2: Commercial SaaS ---

export interface BundleItem {
  id: string;
  code: string;
  name: string;
  description: string | null;
  status: 'DRAFT' | 'PUBLISHED' | 'ARCHIVED';
  is_active: boolean;
  effective_from: string | null;
  effective_until: string | null;
  modules?: ModuleCatalogItem[];
}

export interface PricingVersionItem {
  id: string;
  pricing_id: string;
  version_number: number;
  amount: string;
  effective_from: string;
  effective_until: string | null;
  status: 'DRAFT' | 'ACTIVE' | 'EXPIRED';
}

export interface PricingItem {
  id: string;
  priceable_type: 'MODULE' | 'BUNDLE' | 'ADD_ON' | 'CAPACITY';
  priceable_code: string;
  pricing_method: string;
  billing_frequency: 'MONTHLY' | 'QUARTERLY' | 'SEMIANNUAL' | 'ANNUAL' | 'CUSTOM';
  currency: string;
  status: 'DRAFT' | 'ACTIVE' | 'ARCHIVED';
  versions?: PricingVersionItem[];
}

export interface ContractItemRow {
  id: string;
  product_type: 'BUNDLE' | 'MODULE' | 'ADD_ON' | 'CAPACITY' | 'SETUP_FEE' | 'OTHER';
  product_reference: string | null;
  description: string;
  quantity: string;
  unit_price: string;
  discount: string;
  tax: string;
  final_amount: string;
  billing_frequency: string;
  valid_from: string;
  valid_until: string | null;
}

export interface ContractItem {
  id: string;
  contract_number: string;
  tenant_id: string;
  start_date: string;
  end_date: string;
  billing_cycle: string;
  payment_terms_days: number;
  grace_period_days: number;
  currency: string;
  subtotal: string;
  discount: string;
  tax: string;
  total: string;
  status: 'DRAFT' | 'PENDING_APPROVAL' | 'APPROVED' | 'ACTIVE' | 'EXPIRING' | 'EXPIRED' | 'REJECTED' | 'CANCELLED' | 'TERMINATED';
  activation_requires_payment: boolean;
  notes: string | null;
  approved_at: string | null;
  activated_at: string | null;
  renewed_from_contract_id?: string | null;
  tenant?: Tenant;
  items?: ContractItemRow[];
  amendments?: ContractAmendmentItem[];
  subscription?: SubscriptionItem | null;
}

export interface ContractAmendmentLineItem {
  id: string;
  action: 'ADD' | 'REMOVE';
  product_type: string;
  product_reference: string | null;
  description: string;
  quantity: string;
  unit_price: string;
  final_amount: string;
  contract_item_id: string | null;
}

export interface ContractAmendmentItem {
  id: string;
  contract_id: string;
  amendment_number: number;
  status: 'DRAFT' | 'PENDING_APPROVAL' | 'APPROVED' | 'REJECTED' | 'APPLIED';
  reason: string | null;
  effective_date: string;
  proration_amount: string | null;
  approved_at: string | null;
  items?: ContractAmendmentLineItem[];
}

export interface NexusSubscriptionDetails {
  subscription_number: string;
  product_name: string | null;
  plan_name: string | null;
  currency: string;
  billing_interval: string;
  current_period_start: string | null;
  current_period_end: string | null;
  grace_period_days: number;
  items: { id: string; price_type: string | null; item_type: string; plan_name: string | null; addon_name: string | null; quantity: string; unit_price: string | null; total_price: string | null }[];
}

export interface SubscriptionItem {
  source?: 'OPTINEXUS';
  details?: NexusSubscriptionDetails;
  id: string;
  tenant_id: string;
  contract_id: string;
  start_date: string;
  end_date: string;
  next_billing_date: string;
  grace_period_end: string | null;
  status: 'PENDING' | 'ACTIVE' | 'EXPIRING' | 'PAST_DUE' | 'GRACE_PERIOD' | 'SUSPENDED' | 'EXPIRED' | 'CANCELLED' | 'TERMINATED';
  activated_at: string | null;
  suspended_at: string | null;
  contract?: ContractItem;
  tenant?: Tenant;
}

export interface BillingItem {
  id: string;
  subscription_id: string;
  tenant_id: string;
  contract_id: string;
  billing_period_start: string;
  billing_period_end: string;
  invoice_date: string;
  due_date: string;
  subtotal: string;
  discount: string;
  tax: string;
  total: string;
  status: 'DRAFT' | 'GENERATED' | 'INVOICED' | 'PAID' | 'PARTIALLY_PAID' | 'PAST_DUE' | 'CANCELLED';
  tenant?: Tenant;
  contract?: ContractItem;
  items?: InvoiceItemRow[];
}

export interface InvoiceItemRow {
  id: string;
  description: string;
  quantity: string;
  unit_price: string;
  discount: string;
  tax: string;
  amount: string;
}

export interface InvoiceItem {
  source?: 'OPTINEXUS';
  id: string;
  invoice_number: string;
  tenant_id: string;
  contract_id: string;
  subscription_id: string;
  invoice_date: string;
  due_date: string;
  currency: string;
  subtotal: string;
  discount: string;
  tax: string;
  total: string;
  paid_amount: string;
  outstanding_amount: string;
  status: 'DRAFT' | 'ISSUED' | 'OUTSTANDING' | 'PARTIALLY_PAID' | 'PAID' | 'OVERDUE' | 'VOID';
  issued_at: string | null;
  paid_at: string | null;
  tenant?: Tenant;
  items?: InvoiceItemRow[];
}

export interface PaymentProofItem {
  id: string;
  original_filename: string;
  mime_type: string;
  size: number;
}

export interface PaymentItem {
  source?: 'OPTINEXUS';
  id: string;
  tenant_id: string;
  invoice_id: string;
  payment_date: string;
  amount: string;
  payment_method: string;
  bank_name: string | null;
  account_name: string | null;
  transaction_reference: string | null;
  note: string | null;
  status: 'DRAFT' | 'SUBMITTED' | 'UNDER_REVIEW' | 'VERIFIED' | 'REJECTED' | 'REVERSED';
  verification_note: string | null;
  tenant?: Tenant;
  invoice?: InvoiceItem;
  proofs?: PaymentProofItem[];
}

export interface AuditLogEntry {
  id: string;
  actor_user_id: string | null;
  actor_name: string | null;
  tenant_id: string | null;
  resource_type: string;
  resource_id: string;
  action: string;
  old_values: Record<string, unknown> | null;
  new_values: Record<string, unknown> | null;
  ip_address: string | null;
  created_at: string;
}

// --- Phase 3: Core VMS Operations ---

export interface VehicleDriverPeriod {
  driver_name: string;
  driver_phone: string | null;
  license_masked: string | null;
  first_assigned_at: string;
  last_assigned_at: string;
  assignments: number;
  last_reference: string | null;
}

export interface VehicleItem {
  driver_history_available?: boolean;
  id: string;
  branch_id: string | null;
  default_workshop_id: string | null;
  vehicle_category_id: string;
  brand: string;
  vehicle_brand_id: string | null;
  model: string;
  vehicle_model_id: string | null;
  vehicle_type: string | null;
  registration_number: string;
  vin: string | null;
  chassis_number: string | null;
  engine_number: string | null;
  year: number | null;
  purchase_month: number | null;
  purchase_year: number | null;
  fuel_type: string | null;
  transmission_type: string | null;
  current_odometer: string;
  engine_hour: string | null;
  status: 'DRAFT' | 'ACTIVE' | 'IN_MAINTENANCE' | 'BREAKDOWN' | 'OUT_OF_SERVICE' | 'INACTIVE' | 'DISPOSED';
  operational_status: 'AVAILABLE' | 'IN_USE' | 'ON_HOLD';
  color: string | null;
  doors: number | null;
  seats: number | null;
  length_mm: string | null;
  width_mm: string | null;
  height_mm: string | null;
  fuel_tank_capacity_liters: string | null;
  engine_capacity_cc: string | null;
  suspension_type: string | null;
  axle_count: number | null;
  empty_weight_kg: string | null;
  load_weight_kg: string | null;
  wheel_count: number | null;
  photo_url: string | null;
  photo_mime_type: string | null;
  photo_size: number | null;
  photo_available: boolean;
  branch?: Branch;
  default_workshop?: Workshop;
  vehicle_category?: VehicleCategory;
  vehicle_brand?: VehicleBrandItem;
  vehicle_model?: VehicleModelItem;
}

export interface VehicleAssignmentItem {
  id: string;
  vehicle_id: string;
  from_branch_id: string | null;
  to_branch_id: string | null;
  from_workshop_id: string | null;
  to_workshop_id: string | null;
  effective_from: string;
  effective_until: string | null;
  notes: string | null;
  from_branch?: Branch | null;
  to_branch?: Branch | null;
}

export interface VehicleTransferItem {
  id: string;
  vehicle_id: string;
  from_branch_id: string;
  to_branch_id: string;
  from_workshop_id: string | null;
  to_workshop_id: string | null;
  status: 'DRAFT' | 'REQUESTED' | 'APPROVED' | 'IN_TRANSIT' | 'RECEIVED' | 'COMPLETED' | 'REJECTED' | 'CANCELLED';
  reason: string | null;
  notes: string | null;
  vehicle?: VehicleItem;
  from_branch?: Branch;
  to_branch?: Branch;
}

export interface VehicleDocumentItem {
  id: string;
  vehicle_id: string;
  document_type: 'REGISTRATION' | 'INSPECTION_CERTIFICATE' | 'INSURANCE' | 'PERMIT' | 'VEHICLE_TAX' | 'WARRANTY' | 'OTHER';
  document_number: string | null;
  issue_date: string | null;
  /** "Have an Expiry Date?" — expiry_date is set exactly when true. */
  has_expiry?: boolean;
  expiry_date: string | null;
  /** "Need to be extended?" — extension_deadline is set exactly when true. */
  needs_extension?: boolean;
  extension_deadline?: string | null;
  original_filename: string;
  mime_type: string;
  size: number;
  notes: string | null;
}

export interface InspectionTemplateItemRow {
  id: string;
  component_group_id: string | null;
  item_text: string;
  input_type: 'CHECKBOX' | 'PASS_FAIL' | 'TEXT' | 'NUMBER' | 'SELECT' | 'PHOTO';
  options: string[] | null;
  required: boolean;
  sequence: number;
  threshold: string | null;
  is_system: boolean;
}

export interface InspectionTemplateItem {
  id: string;
  vehicle_category_id: string | null;
  inspection_type: 'PRE_TRIP' | 'POST_TRIP' | 'PERIODIC' | 'WORKSHOP' | 'MAINTENANCE';
  name: string;
  description: string | null;
  status: 'DRAFT' | 'ACTIVE' | 'ARCHIVED';
  items?: InspectionTemplateItemRow[];
  items_count?: number;
  vehicle_category?: VehicleCategory;
}

export interface InspectionResultItem {
  id: string;
  inspection_template_item_id: string;
  value_text: string | null;
  value_number: string | null;
  value_bool: boolean | null;
  passed: boolean | null;
}

export interface InspectionFindingItem {
  id: string;
  component_group_id: string | null;
  severity: 'INFO' | 'LOW' | 'MEDIUM' | 'HIGH' | 'CRITICAL';
  description: string;
  recommended_action: string | null;
}

export interface InspectionItem {
  id: string;
  branch_id: string;
  workshop_id: string | null;
  vehicle_id: string;
  inspection_template_id: string;
  inspection_type: 'PRE_TRIP' | 'POST_TRIP' | 'PERIODIC' | 'WORKSHOP' | 'MAINTENANCE';
  status: 'CREATED' | 'ASSIGNED' | 'STARTED' | 'SUBMITTED' | 'PASSED' | 'WARNING' | 'FAILED';
  odometer_at_inspection: string | null;
  notes: string | null;
  submitted_at?: string | null;
  reviewed_by?: string | null;
  reviewed_at?: string | null;
  review_notes?: string | null;
  created_at: string;
  template_snapshot: InspectionTemplateSnapshotItem[] | null;
  vehicle?: VehicleItem;
  template?: InspectionTemplateItem;
  results?: InspectionResultItem[];
  findings?: InspectionFindingItem[];
}

export interface InspectionTemplateSnapshotItem {
  id: string;
  item_text: string;
  input_type: 'CHECKBOX' | 'PASS_FAIL' | 'TEXT' | 'NUMBER' | 'SELECT' | 'PHOTO';
  options: string[] | null;
  required: boolean;
  sequence: number;
  is_system: boolean;
}

export interface InspectionLogEntry {
  id: string;
  actor_user_id: string | null;
  actor_name: string | null;
  action: string;
  old_values: Record<string, unknown> | null;
  new_values: Record<string, unknown> | null;
  created_at: string;
}

export interface MaintenancePackageItemRow {
  id: string;
  component_group_id: string | null;
  component_group?: ComponentGroup | null;
  service_item: string;
  recommended_part_reference: string | null;
  standard_labor_hours: string | null;
}

export interface MaintenanceIntervalItem {
  id: string;
  trigger_type: 'ODOMETER' | 'ENGINE_HOUR' | 'CALENDAR_DAY' | 'MONTH' | 'COMBINATION' | 'CONDITION_BASED';
  odometer_km: number | null;
  engine_hours: number | null;
  calendar_days: number | null;
  months: number | null;
  tolerance_km: number;
  tolerance_days: number;
  condition_notes: string | null;
}

export interface MaintenancePackageItemType {
  id: string;
  code: string;
  name: string;
  maintenance_type: 'PREVENTIVE' | 'CORRECTIVE' | 'BREAKDOWN' | 'INSPECTION' | 'CAMPAIGN' | 'PERIODIC';
  description: string | null;
  standard_labor_hours: string | null;
  status: 'DRAFT' | 'ACTIVE' | 'ARCHIVED';
  period_by: 'CALENDAR_DAY' | 'MONTH' | 'ODOMETER' | 'ENGINE_HOUR' | null;
  threshold_days: number | null;
  threshold_month: number | null;
  threshold_km: number | null;
  threshold_engine_hour: number | null;
  schedule_period: number | null;
  items?: MaintenancePackageItemRow[];
  intervals?: MaintenanceIntervalItem[];
  component_groups?: ComponentGroup[];
}

export interface MaintenanceScheduleItem {
  id: string;
  vehicle_id: string;
  maintenance_package_id: string;
  schedule_start_date: string | null;
  next_due_date: string | null;
  next_due_odometer: number | null;
  next_due_engine_hour: number | null;
  tolerance_days: number;
  tolerance_odometer: number;
  status: 'UPCOMING' | 'DUE_SOON' | 'DUE' | 'OVERDUE' | 'SCHEDULED' | 'COMPLETED';
  last_completed_at: string | null;
  vehicle?: VehicleItem;
  package?: MaintenancePackageItemType;
}

export interface MaintenanceRequestItem {
  id: string;
  request_number: string;
  branch_id: string;
  workshop_id: string | null;
  vehicle_id: string;
  component_group_id: string | null;
  source_type: 'USER' | 'INSPECTION' | 'SCHEDULE' | 'BREAKDOWN' | 'TELEMATICS' | 'MECHANIC' | 'INTELLIGENCE';
  source_inspection_id: string | null;
  priority: 'LOW' | 'MEDIUM' | 'HIGH' | 'URGENT';
  complaint: string;
  status: 'DRAFT' | 'SUBMITTED' | 'UNDER_REVIEW' | 'APPROVED' | 'WORK_ORDER_CREATED' | 'REJECTED' | 'NEED_INFORMATION' | 'CANCELLED';
  review_note: string | null;
  cancellation_reason: string | null;
  work_order_id: string | null;
  requested_by: string | null;
  created_at: string;
  vehicle?: VehicleItem;
  branch?: Branch;
  workshop?: Workshop;
  component_group?: ComponentGroup;
  requested_by_user?: { id: string; name: string } | null;
}

export const INSPECTION_GROUP_CODES = [
  'ENGINE', 'LUBRICATION_SYSTEM', 'CLUTCH_TORQUE_CONVERTER', 'COOLING_SYSTEM',
  'FUEL_SYSTEM', 'TRANSMISSION_SYSTEM', 'EXHAUST_SYSTEM', 'STEERING_SYSTEM',
  'DRIVE_AXLE_ASSEMBLY', 'FRAME_CHASSIS', 'ELECTRICAL_SYSTEM', 'BRAKE_SYSTEM',
  'SUSPENSION_SYSTEM', 'TYRE_WHEEL',
] as const;

export type InspectionGroupCode = (typeof INSPECTION_GROUP_CODES)[number];
export type InspectionGroupStatus = 'GOOD' | 'ATTENTION' | 'REPAIR_REQUIRED' | 'CRITICAL_UNSAFE' | 'NOT_APPLICABLE';

export interface MaintenanceRequestInspectionGroupItem {
  group_code: InspectionGroupCode;
  status: InspectionGroupStatus;
  notes: string | null;
}

export interface MaintenanceRequestAssessmentItem {
  id: string;
  maintenance_request_id: string;
  assessed_by: string | null;
  assessed_at: string | null;
  notes: string | null;
  groups: MaintenanceRequestInspectionGroupItem[];
}

export interface BreakdownItem {
  id: string;
  branch_id: string;
  vehicle_id: string;
  reported_at: string;
  location: string | null;
  severity: 'MINOR' | 'MAJOR' | 'IMMOBILIZED';
  description: string;
  response_notes: string | null;
  downtime_start_at: string | null;
  status: 'REPORTED' | 'VERIFIED' | 'ASSESSED' | 'REPAIR_REQUIRED' | 'WORK_ORDER_CREATED' | 'RESOLVED';
  maintenance_request_id: string | null;
  work_order_id: string | null;
  resolved_at: string | null;
  vehicle?: VehicleItem;
  branch?: Branch;
}

export interface WorkOrderFindingItem {
  id: string;
  component_group_id: string | null;
  severity: 'INFO' | 'LOW' | 'MEDIUM' | 'HIGH' | 'CRITICAL';
  description: string;
  status: 'OPEN' | 'RESOLVED';
  resolution_notes: string | null;
  resolved_by: string | null;
  resolved_at: string | null;
}

export interface WorkOrderDiagnosisItem {
  id: string;
  work_order_finding_id: string | null;
  root_cause: string;
  notes: string | null;
}

export interface WorkOrderCorrectiveActionItem {
  id: string;
  action_description: string;
  status: 'PLANNED' | 'IN_PROGRESS' | 'DONE';
}

export interface WorkOrderLaborLogItem {
  id: string;
  maintenance_job_id: string;
  worker_id: string;
  status: 'RUNNING' | 'PAUSED' | 'FINISHED';
  started_at: string;
  paused_duration_minutes: number;
  last_paused_at: string | null;
  completed_at: string | null;
  actual_minutes: number | null;
  worker?: WorkerItem;
}

export interface MaintenanceJobItem {
  id: string;
  work_order_id: string;
  component_group_id: string | null;
  service_item: string | null;
  description: string;
  estimated_hours: string | null;
  actual_hours: string | null;
  status: 'PENDING' | 'ASSIGNED' | 'IN_PROGRESS' | 'ON_HOLD' | 'COMPLETED' | 'CANCELLED';
  assigned_mechanic: string | null;
  estimated_labor_cost_computed: string | null;
  labor_logs?: WorkOrderLaborLogItem[];
}

export interface WorkOrderPlannedPartItem {
  id: string;
  maintenance_job_id: string | null;
  product_id: string | null;
  warehouse_id: string | null;
  product_reference: string | null;
  description: string;
  quantity: string;
  notes: string | null;
  stock_condition?: 'NEW' | 'USED';
  status: 'PLANNED' | 'REQUESTED' | 'RESERVED' | 'PARTIALLY_RESERVED' | 'ISSUED' | 'PARTIALLY_ISSUED' | 'CONSUMED' | 'RETURNED' | 'CANCELLED';
  planned_quantity: string;
  reserved_quantity: string;
  issued_quantity: string;
  consumed_quantity: string;
  returned_quantity: string;
  unit_cost_at_issue: string | null;
  /** Issue-time cost snapshot of everything issued (analytics); NOT the line's Total Cost. */
  total_cost: string | null;
  /** Issue cost averaged over the issued quantity (backend-computed). */
  average_unit_cost?: string | null;
  /** Total Cost = consumed quantity × unit cost, 2 decimals (backend-computed; returns never count). */
  consumed_total_cost?: string | null;
  /** issued − consumed − returned; 0 once CONSUMED (backend-computed). */
  returnable_quantity?: string | number;
  /** The Product master is the line's identity; description is its name snapshot (or legacy free text). */
  product?: { id: string; name: string; sku?: string | null; code?: string | null; uom?: UomItem | null } | null;
  warehouse?: { id: string; name: string } | null;
}

/** Doc's true "Planned Parts" tab — pure budgeting, never touches warehouse stock. */
export interface WorkOrderPlannedPartEstimateItem {
  id: string;
  work_order_id: string;
  product_id: string;
  quantity: string;
  notes: string | null;
  product?: ProductItem;
}

export interface WorkOrderPartReturnEvidenceItem {
  id: string;
  work_order_planned_part_id: string;
  work_order_part_return_id: string | null;
  original_filename: string | null;
}

/** Owner decision: an old/removed component taken off the vehicle, distinct from an unused-issued-stock return. */
export interface WorkOrderRemovedComponentItem {
  id: string;
  work_order_id: string;
  maintenance_job_id: string | null;
  replaced_by_planned_part_id: string | null;
  product_id: string;
  quantity: string;
  condition: 'GOOD' | 'FAULTY';
  notes: string | null;
  status: 'PENDING_RETURN' | 'RETURNED';
  removed_at: string;
  product?: ProductItem;
  maintenance_job?: MaintenanceJobItem;
  return?: WorkOrderRemovedComponentReturnItem | null;
  evidence?: WorkOrderRemovedComponentEvidenceItem[];
}

export interface WorkOrderRemovedComponentReturnItem {
  id: string;
  work_order_removed_component_id: string;
  warehouse_id: string;
  quantity: string;
  reason: string | null;
}

export interface WorkOrderRemovedComponentEvidenceItem {
  id: string;
  work_order_removed_component_id: string;
  original_filename: string | null;
}

export interface PartRequestLineItem {
  id: string;
  part_request_id: string;
  product_id: string | null;
  product_reference: string | null;
  description: string;
  quantity_requested: string;
  quantity_approved: string | null;
  planned_part_id: string | null;
  /** NEW = warehouse stock, USED = used tire quantity (REUSE tires of a Tire Operation). */
  stock_condition?: 'NEW' | 'USED';
  product?: ProductItem;
  planned_part?: WorkOrderPlannedPartItem;
}

export interface PartRequestItem {
  id: string;
  work_order_id: string;
  tire_operation_id?: string | null;
  notes: string | null;
  /** REQUESTED -> APPROVED | REJECTED | CANCELLED; APPROVED -> ISSUED (backend state machine). */
  status: 'REQUESTED' | 'APPROVED' | 'REJECTED' | 'CANCELLED' | 'ISSUED';
  requested_by: string | null;
  requested_at: string | null;
  decided_by: string | null;
  decided_at: string | null;
  decision_note: string | null;
  warehouse_id?: string | null;
  issued_by?: string | null;
  issued_at?: string | null;
  warehouse?: { id: string; code: string; name: string } | null;
  items?: PartRequestLineItem[];
  work_order?: WorkOrderItem;
  created_at?: string;
}

export type ExternalWorkOrderInvoiceAction =
  | 'generate_authorization'
  | 'view_authorization'
  | 'deliver'
  | 'acknowledge'
  | 'view_acknowledgement'
  | 'complete'
  | 'view_bill'
  | 'settle'
  | 'view_settlement'
  | 'cancel'
  | 'view_history';

/** "Perbaikan Tenant Portal - Work Order Status External dan Workshop Invoice" — the tenant-facing
 * "Workshop Invoice" tracking entity, distinct from any WorkshopInvoiceItem (the pre-existing,
 * unrelated R1 externally-issued-invoice-recording feature). */
export interface ExternalWorkOrderInvoiceItem {
  id: string;
  tenant_id: string;
  branch_id: string;
  work_order_id: string;
  status: 'NEW_EXTERNAL_WO' | 'DELIVERED' | 'IN_PROGRESS' | 'CANCELLED' | 'BILLED' | 'PAID';
  work_authorization_status: 'NOT_GENERATED' | 'GENERATED' | 'ACKNOWLEDGED';
  wal_number: string | null;
  wal_issue_date: string | null;
  wal_workshop_partner_id: string | null;
  wal_workshop_name: string | null;
  wal_workshop_address: string | null;
  wal_workshop_pic: string | null;
  wal_workshop_phone: string | null;
  wal_vehicle_unit_number: string | null;
  wal_vehicle_registration_number: string | null;
  wal_vehicle_make_model: string | null;
  wal_vehicle_odometer: string | null;
  wal_company_name: string | null;
  wal_revision: number;
  wal_generated_at: string | null;
  delivered_at: string | null;
  acknowledged_at: string | null;
  vendor_invoice_date: string | null;
  vendor_invoice_amount: string | null;
  payment_term: string | null;
  completed_at: string | null;
  payment_date: string | null;
  paid_amount: string | null;
  settled_at: string | null;
  cancelled_at: string | null;
  cancellation_reason: string | null;
  allowed_actions: ExternalWorkOrderInvoiceAction[];
  work_order?: WorkOrderItem & { vehicle?: VehicleItem; workshop?: Workshop };
}

export interface WorkOrderExternalServiceItem {
  id: string;
  memo_number: string | null;
  work_order_id: string;
  partner_id: string;
  description: string;
  diagnosis: string | null;
  requested_parts_services: string | null;
  photo_evidence: string | null;
  condition_notes: string | null;
  priority: 'LOW' | 'MEDIUM' | 'HIGH' | 'URGENT' | null;
  reference_number: string | null;
  cost: string | null;
  status: 'REQUESTED' | 'COMPLETED' | 'CANCELLED' | 'BILLED' | 'PAID';
  workshop_invoice_id: string | null;
  requested_by: string | null;
  requested_at: string | null;
  completed_by: string | null;
  completed_at: string | null;
  cancelled_by: string | null;
  cancelled_at: string | null;
  partner?: PartnerItem;
}

/** R1: Workshop Invoice is issued EXTERNALLY by the Workshop Partner — OptiFleet records it, never issues it. */
export interface WorkshopInvoiceItem {
  id: string;
  work_order_external_service_id: string;
  work_order_id: string;
  partner_id: string;
  external_invoice_number: string;
  invoice_date: string;
  due_date: string | null;
  currency: string;
  subtotal: string | null;
  tax_total: string | null;
  discount_total: string | null;
  total_amount: string;
  line_items: { description: string; quantity?: string; unit_price?: string; line_total?: string }[] | null;
  partner_reference: string | null;
  returned_memo_attachment_url: string | null;
  invoice_attachment_url: string | null;
  notes: string | null;
  reconciliation_note: string | null;
  status: 'RECORDED' | 'CORRECTION_REQUESTED' | 'CANCELLATION_REQUESTED' | 'CANCELLED';
  received_by: string | null;
  received_at: string | null;
  partner?: PartnerItem;
  work_order?: WorkOrderItem;
  memo?: WorkOrderExternalServiceItem;
  payment?: WorkshopInvoicePaymentItem | null;
  corrections?: WorkshopInvoiceCorrectionItem[];
  cancellations?: WorkshopInvoiceCancellationItem[];
}

export interface WorkshopInvoicePaymentItem {
  id: string;
  workshop_invoice_id: string;
  payment_date: string;
  paid_amount: string;
  payment_method: string | null;
  reference_number: string | null;
  evidence_url: string;
  notes: string | null;
  uploaded_by: string;
  uploaded_at: string;
}

export interface WorkshopInvoiceCorrectionItem {
  id: string;
  workshop_invoice_id: string;
  previous_values: Record<string, unknown>;
  requested_values: Record<string, unknown>;
  reason: string;
  status: 'PENDING' | 'APPROVED' | 'REJECTED';
  requested_by: string;
  requested_at: string;
  decided_by: string | null;
  decided_at: string | null;
  decision_note: string | null;
}

export interface WorkshopInvoiceCancellationItem {
  id: string;
  workshop_invoice_id: string;
  reason: string;
  status: 'PENDING' | 'APPROVED' | 'REJECTED';
  requested_by: string;
  requested_at: string;
  decided_by: string | null;
  decided_at: string | null;
  decision_note: string | null;
}

export interface WorkshopInvoiceReconciliation {
  expected_amount: string | null;
  invoiced_amount: string;
  variance_amount: string | null;
  variance_percent: string | null;
  reconciliation_status: 'MATCHED' | 'VARIANCE' | 'NO_EXPECTED_AMOUNT';
  missing_source_records: string[];
  unmatched_line_items: string[];
  work_order_estimated_total_cost: string | null;
  reconciliation_note: string | null;
}

export interface WorkOrderAdditionalWorkItem {
  id: string;
  description: string;
  status: 'REQUESTED' | 'APPROVED' | 'REJECTED';
  decision_note: string | null;
}

export interface WorkOrderMechanicAssignmentItem {
  id: string;
  work_order_id: string;
  maintenance_job_id: string | null;
  worker_id: string;
  role: 'PRIMARY' | 'ASSISTANT';
  hourly_rate_snapshot: string | null;
  assigned_at: string;
  unassigned_at: string | null;
  worker?: WorkerItem;
}

export interface WorkOrderItem {
  last_driver?: { driver_name: string; driver_phone: string | null; license_masked: string | null; assigned_at: string } | null;
  id: string;
  wo_number: string;
  branch_id: string;
  workshop_id: string;
  workspace_id: string | null;
  vehicle_id: string;
  maintenance_request_id: string | null;
  maintenance_type: 'PREVENTIVE' | 'CORRECTIVE' | 'BREAKDOWN' | 'INSPECTION' | 'CAMPAIGN';
  priority: 'LOW' | 'MEDIUM' | 'HIGH' | 'URGENT';
  complaint: string | null;
  current_odometer: string | null;
  estimated_labor_cost: string | null;
  estimated_parts_cost: string | null;
  estimated_total_cost: string | null;
  estimated_by: string | null;
  estimated_at: string | null;
  result_summary: string | null;
  result_recorded_by: string | null;
  result_recorded_at: string | null;
  target_start_at: string | null;
  target_completion_at: string | null;
  started_at: string | null;
  completed_at: string | null;
  closed_at: string | null;
  status: 'DRAFT' | 'SUBMITTED' | 'APPROVED' | 'ASSIGNED' | 'SCHEDULED' | 'IN_PROGRESS' | 'ON_HOLD' | 'WAITING_PART' | 'EXTERNAL' | 'QC_PENDING' | 'REWORK' | 'COMPLETED' | 'CLOSED' | 'REJECTED' | 'CANCELLED';
  execution_mode: 'INTERNAL' | 'EXTERNAL';
  external_finalized_revision: number;
  cancellation_reason: string | null;
  estimated_labor_cost_computed?: string | null;
  estimated_total_hours?: string | null;
  estimated_number_of_mechanics?: number;
  estimated_parts_cost_computed?: string | null;
  vehicle?: VehicleItem;
  branch?: Branch;
  workshop?: Workshop;
  findings?: WorkOrderFindingItem[];
  diagnoses?: WorkOrderDiagnosisItem[];
  corrective_actions?: WorkOrderCorrectiveActionItem[];
  jobs?: MaintenanceJobItem[];
  planned_parts?: WorkOrderPlannedPartItem[];
  planned_part_estimates?: WorkOrderPlannedPartEstimateItem[];
  removed_components?: WorkOrderRemovedComponentItem[];
  additional_works?: WorkOrderAdditionalWorkItem[];
  mechanic_assignments?: WorkOrderMechanicAssignmentItem[];
  road_tests?: RoadTestItem[];
  vehicle_release?: VehicleReleaseItem | null;
  external_services?: WorkOrderExternalServiceItem[];
  workspace_reservations?: WorkspaceReservationItem[];
}

export interface WorkerSkillItem {
  id: string;
  component_group_id: string;
  skill_level: number | null;
  component_group?: ComponentGroup;
}

export interface WorkerItem {
  id: string;
  employee_code: string;
  name: string;
  branch_id: string;
  workshop_id: string | null;
  worker_type: 'LEAD_MECHANIC' | 'MECHANIC' | 'TECHNICIAN' | 'INSPECTOR' | 'QC';
  worker_type_id: string | null;
  status: 'ACTIVE' | 'INACTIVE';
  user_id: string | null;
  phone: string | null;
  email: string | null;
  address: string | null;
  monthly_rate: string | null;
  hourly_rate: string | null;
  photo_url: string | null;
  branch?: Branch;
  workshop?: Workshop;
  skills?: WorkerSkillItem[];
  active_job_count?: number;
  worker_type_master?: WorkerTypeItem;
}

export interface WorkspaceItem {
  id: string;
  workshop_id: string;
  code: string;
  name: string;
  workspace_type: 'GENERAL_SERVICE_BAY' | 'HEAVY_VEHICLE_BAY' | 'INSPECTION_BAY' | 'ELECTRICAL_BAY' | 'TIRE_BAY' | 'QC_BAY' | 'WASHING_BAY' | 'PARKING_LOT' | 'HOLDING_AREA' | 'OTHER';
  capacity: number | null;
  capacity_unit: string | null;
  status: 'AVAILABLE' | 'RESERVED' | 'OCCUPIED' | 'BLOCKED' | 'UNDER_MAINTENANCE' | 'INACTIVE';
  workshop?: Workshop;
  vehicle_categories?: VehicleCategory[];
  /** Workshop Scheduler only: capacity used for occupancy (null capacity = 1). */
  effective_capacity?: number;
}

export interface WorkspaceReservationItem {
  id: string;
  workspace_id: string;
  work_order_id: string | null;
  start_at: string;
  end_at: string;
  /** RESERVED = requested; APPROVED = approved (legacy ACTIVE counts as approved); TRANSFERRED = history after a transfer. */
  status: WorkspaceAssignmentStatus;
  created_by?: string | null;
  approved_by?: string | null;
  approved_at?: string | null;
  transferred_from_id?: string | null;
  transferred_by?: string | null;
  transferred_at?: string | null;
  completed_at?: string | null;
  cancelled_at?: string | null;
  workspace?: WorkspaceItem;
  work_order?: WorkOrderItem;
  approver?: { id: string; name: string } | null;
  transferrer?: { id: string; name: string } | null;
  transferred_from?: (WorkspaceReservationItem & { workspace?: Pick<WorkspaceItem, 'id' | 'name' | 'code'> }) | null;
}

export type WorkspaceAssignmentStatus = 'RESERVED' | 'APPROVED' | 'ACTIVE' | 'TRANSFERRED' | 'COMPLETED' | 'CANCELLED';

/** GET /work-orders/{id}/available-workspaces — workspaces with a free capacity slot in the window. */
export interface AvailableWorkspaceItem {
  id: string;
  code: string;
  name: string;
  workspace_type: WorkspaceItem['workspace_type'];
  status: WorkspaceItem['status'];
  capacity: number;
  /** Peak number of current assignments overlapping the window. */
  occupied: number;
}

export interface QcInspectionItem {
  id: string;
  work_order_id: string;
  inspector_worker_id: string | null;
  status: 'QC_PENDING' | 'QC_STARTED' | 'PASS' | 'FAIL' | 'COMPLETED';
  notes: string | null;
  findings?: { id: string; description: string; severity: string; resolved: boolean; resolved_by?: string | null; resolved_at?: string | null }[];
}

export interface RoadTestItem {
  id: string;
  work_order_id: string;
  tester_worker_id: string | null;
  start_odometer: string | null;
  end_odometer: string | null;
  duration_minutes: number | null;
  result: 'PASS' | 'FAIL' | 'NOT_REQUIRED';
  notes: string | null;
}

export interface VehicleReleaseItem {
  id: string;
  work_order_id: string;
  vehicle_id: string;
  released_at: string;
  release_odometer: string | null;
  release_condition: string | null;
  notes: string | null;
}

export interface HistoryEventItem {
  type: 'INSPECTION' | 'MAINTENANCE_REQUEST' | 'BREAKDOWN' | 'WORK_ORDER' | 'QC' | 'VEHICLE_RELEASE';
  id: string;
  at: string;
  summary: string;
  work_order_id?: string;
  status?: string;
  reference?: string;
  vehicle_id?: string;
  /** Vehicle identity (Maintenance History lists many vehicles). */
  vehicle?: { id: string; registration_number: string; brand: string | null; model: string | null; branch_id: string | null; branch_name?: string | null };
}

// --- Phase 4: Supply Chain & Asset Lifecycle ---

export type ItemType = 'SPARE_PART' | 'TOOL' | 'TIRE' | 'CONSUMABLE' | 'EQUIPMENT' | 'RIM' | 'OTHER';

export interface ProductCategoryItem {
  id: string;
  code: string;
  name: string;
  parent_id: string | null;
  item_type: ItemType | null;
  description: string | null;
  is_system: boolean;
  status: string;
  requires_specification_grade: boolean;
}

export interface UomItem {
  id: string;
  code: string;
  name: string;
  measure_type: 'LENGTH' | 'PACKAGING' | 'CAPACITY' | 'WEIGHT' | 'PRESSURE' | null;
  /** Measured unit (Liter, Kg…): fractional quantities allowed; counted units take whole numbers. */
  allows_fractional_quantity?: boolean;
  description: string | null;
  is_system: boolean;
  status: string;
}

export interface ProductCompatibilityItem {
  id: string;
  product_id: string;
  component_group_id: string | null;
  vehicle_category_id: string | null;
  /** Vehicle Brand / Model master ids; vehicle_brand / vehicle_model keep the name snapshot (or legacy text). */
  vehicle_brand_id?: string | null;
  vehicle_model_id?: string | null;
  vehicle_brand: string | null;
  vehicle_model: string | null;
  variant: string | null;
  year_from: number | null;
  year_to: number | null;
  position: string | null;
  component_group?: ComponentGroup;
  vehicle_category?: VehicleCategory;
  brand_master?: { id: string; name: string; status: string; deleted_at: string | null } | null;
  model_master?: { id: string; vehicle_brand_id: string; name: string; status: string; deleted_at: string | null } | null;
}

export interface WarehouseZoneItem {
  id: string;
  warehouse_id: string;
  code: string;
  name: string;
  status: string;
}

export interface WarehouseRackItem {
  id: string;
  warehouse_zone_id: string;
  code: string;
  name: string;
  status: string;
}

export interface WarehouseBinItem {
  id: string;
  warehouse_rack_id: string;
  code: string;
  name: string;
  status: string;
}

export interface ToolTypeItem {
  id: string;
  code: string;
  name: string;
  is_system: boolean;
  status: string;
}

export interface EquipmentTypeItem {
  id: string;
  code: string;
  name: string;
  is_system: boolean;
  status: string;
}

export interface StorageRequirementItem {
  id: string;
  code: string;
  name: string;
  is_system: boolean;
  status: string;
}

export interface WorkerTypeItem {
  id: string;
  code: string;
  name: string;
  is_system: boolean;
  status: string;
}

export interface TireLoadIndexItem {
  id: string;
  code: string;
  max_load_single_kg: string | null;
  max_load_dual_kg: string | null;
  status: string;
}

export interface TireSpeedRatingItem {
  id: string;
  code: string;
  max_speed_kmh: string | null;
  status: string;
}

export interface TirePlyRatingItem {
  id: string;
  code: string;
  load_range: string | null;
  status: string;
}

export interface TireTraCodeItem {
  id: string;
  code: string;
  profile: string | null;
  status: string;
}

export interface TireTraStarRatingItem {
  id: string;
  tra_code_id: string;
  star_rating: string;
  purpose: string | null;
}

export interface ProductSparepartSpecItem {
  part_number: string;
  part_type: 'GENUINE' | 'OEM' | 'OES' | 'AFTERMARKET';
  oem_part_number: string | null;
  alternate_part_numbers: string[] | null;
  specification: string | null;
  applicable_position: string[] | null;
  critical_part: boolean | null;
  warranty_period_value: number | null;
  warranty_period_unit: string | null;
  warranty_mileage_km: number | null;
  shelf_life_value: number | null;
  shelf_life_unit: string | null;
}

export interface ProductConsumableSpecItem {
  grade_specification: string | null;
  package_size_value: string | null;
  package_size_uom_id: string | null;
  purchase_uom_id: string | null;
  conversion_to_base_uom: string | null;
  issue_uom_id: string | null;
  track_expiry: boolean;
  shelf_life_value: number | null;
  shelf_life_unit: string | null;
  is_hazardous: boolean;
  sds_file_path: string | null;
  sds_original_filename: string | null;
  storage_requirements?: StorageRequirementItem[];
}

export interface ProductRimSpecItem {
  model: string | null;
  rim_type: 'STEEL' | 'ALLOY' | 'FORGED';
  diameter_inch: string;
  width_inch: string;
  bolt_holes: number;
  pcd_mm: string;
  center_bore_mm: string | null;
  offset_mm: string | null;
  material: string | null;
  max_load_kg: string | null;
  compatible_tire_sizes: string[] | null;
}

export interface ProductTireSpecItem {
  vehicle_group: 'CAR' | 'TRUCK_BUS' | 'OTR';
  pattern_name: string;
  width_mm: number;
  aspect_ratio_percent: number;
  construction_type: 'RADIAL' | 'BIAS';
  rim_diameter_inch: string;
  tire_type: 'TUBELESS' | 'TUBE_TYPE';
  single_load_index_id: string;
  speed_rating_id: string;
  dual_load_index_id: string | null;
  ply_rating_id: string | null;
  tra_code_id: string | null;
  tra_star_rating_id: string | null;
  tire_size_computed: string | null;
  single_max_load_kg_computed: string | null;
  max_speed_kmh_computed: string | null;
  dual_max_load_kg_computed: string | null;
  load_range_computed: string | null;
  tra_profile_computed: string | null;
  purpose_computed: string | null;
}

export interface ProductToolSpecItem {
  model: string | null;
  tool_type_id: string;
  specification: string | null;
  checkout_required: boolean;
  calibration_required: boolean;
  calibration_interval_value: number | null;
  calibration_interval_unit: string | null;
  maintenance_required: boolean;
  maintenance_interval_value: number | null;
  maintenance_interval_unit: string | null;
  tool_type?: ToolTypeItem;
}

export interface ProductEquipmentSpecItem {
  model: string;
  equipment_type_id: string;
  specification: string | null;
  capacity_value: string | null;
  capacity_uom_id: string | null;
  power_source: string | null;
  power_rating_value: string | null;
  power_rating_unit: string | null;
  voltage_v: number | null;
  maintenance_required: boolean;
  maintenance_interval_value: number | null;
  maintenance_interval_unit: string | null;
  inspection_required: boolean;
  inspection_interval_value: number | null;
  inspection_interval_unit: string | null;
  calibration_required: boolean;
  calibration_interval_value: number | null;
  calibration_interval_unit: string | null;
  certification_required: boolean | null;
  certification_type: string | null;
  equipment_type?: EquipmentTypeItem;
}

export interface ProductItem {
  id: string;
  code: string;
  sku: string;
  name: string;
  product_category_id: string;
  product_type: ItemType;
  uom_id: string;
  default_storage_bin_id: string | null;
  description: string | null;
  brand: string | null;
  manufacturer: string | null;
  material: string | null;
  production_year: number | null;
  weight_kg: string | null;
  length_mm: string | null;
  width_mm: string | null;
  height_mm: string | null;
  image_url: string | null;
  image_path: string | null;
  image_original_filename: string | null;
  manufacturer_part_number: string | null;
  track_serial_number: boolean;
  track_batch: boolean;
  is_system: boolean;
  status: 'ACTIVE' | 'INACTIVE';
  /** Phase F / BD-3: "KTN" source for TIRE products — required before a tire can be scored. */
  reference_tread_depth_mm: string | null;
  category?: ProductCategoryItem;
  uom?: UomItem;
  default_storage_bin?: WarehouseBinItem;
  component_groups?: ComponentGroup[];
  compatibilities?: ProductCompatibilityItem[];
  /** Mechanical classification (Component Group -> Category -> Subcategory); independent of `category` above. */
  component_group_id?: string | null;
  component_category_id?: string | null;
  component_subcategory_id?: string | null;
  component_group?: ComponentGroup | null;
  component_category?: ComponentCategory | null;
  component_subcategory?: ComponentSubcategory | null;
  sparepart_spec?: ProductSparepartSpecItem;
  consumable_spec?: ProductConsumableSpecItem;
  rim_spec?: ProductRimSpecItem;
  tire_spec?: ProductTireSpecItem;
  tool_spec?: ProductToolSpecItem;
  equipment_spec?: ProductEquipmentSpecItem;
}

export interface WarehouseStockItem {
  id: string;
  tenant_id: string;
  warehouse_id: string;
  product_id: string;
  quantity_on_hand: string;
  quantity_reserved: string;
  quantity_available: number;
  minimum_stock: string;
  maximum_stock: string | null;
  reorder_point: string | null;
  average_unit_cost: string;
  reorder_status: 'HEALTHY' | 'LOW_STOCK' | 'REORDER_REQUIRED' | 'OUT_OF_STOCK';
  warehouse?: Warehouse;
  product?: ProductItem;
}

export interface StockMovementItem {
  id: string;
  warehouse_id: string;
  product_id: string;
  movement_type: 'OPENING' | 'RECEIPT' | 'RESERVATION' | 'RELEASE_RESERVATION' | 'ISSUE' | 'RETURN' | 'TRANSFER_OUT' | 'TRANSFER_IN' | 'ADJUSTMENT_PLUS' | 'ADJUSTMENT_MINUS' | 'STOCK_OPNAME' | 'SCRAP' | 'CONSUME' | 'SALE';
  quantity: string;
  unit_cost: string | null;
  reference_type: string | null;
  reference_id: string | null;
  occurred_at: string;
  reason: string | null;
  warehouse?: Warehouse;
  product?: ProductItem;
}

/**
 * One record per returned / removed part, in one of three explicit lifecycles (return_source):
 * NEW_PART (Return + Returned Parts Processing), REMOVED_COMPONENT and legacy USED_PART
 * (Used Sparepart Processing).
 */
export interface WorkOrderPartReturnItem {
  id: string;
  return_number: string | null;
  return_source: 'NEW_PART' | 'REMOVED_COMPONENT' | 'USED_PART';
  work_order_id: string | null;
  work_order_planned_part_id: string | null;
  work_order_removed_component_id: string | null;
  warehouse_id: string | null;
  product_id: string;
  quantity: string;
  /** Reported condition (as declared on the Work Order). */
  condition: 'UNUSED_NEW' | 'UNUSED_FAULTY' | 'USED_GOOD' | 'USED_FAULTY';
  /** Returned Parts Processing (NEW_PART): what the inspector found. */
  actual_condition: 'UNUSED_NEW' | 'UNUSED_FAULTY' | null;
  inspection_result: 'MATCH' | 'MISMATCH' | null;
  disposition_status:
    | 'PENDING_PROCESSING' | 'RESTOCKED' | 'QUARANTINED' | 'WARRANTY_CLAIM' | 'REPAIR' | 'SCRAP'
    | 'PENDING_RETURN' | 'PENDING_INSPECTION' | 'INSPECTED' | 'PENDING_APPROVAL' | 'REJECTED' | 'FINALIZED';
  accepted_quantity: string | null;
  returned_by: string | null;
  inspected_by: string | null;
  inspected_at: string | null;
  inspection_notes: string | null;
  inspection_evidence: string | null;
  disposition: 'REPAIR' | 'REUSE' | 'QUARANTINE' | 'SCRAP' | 'SELL_ELIGIBLE' | null;
  disposition_reason: string | null;
  proposed_by: string | null;
  finalized_at: string | null;
  /** Repair → Reuse: set when a finalized REPAIR was completed (item back to INSPECTED). */
  repair_completed_at?: string | null;
  repair_notes?: string | null;
  reason: string | null;
  evidence: string | null;
  created_at: string;
  product?: ProductItem;
  warehouse?: { id: string; code?: string; name: string } | null;
  work_order?: { id: string; wo_number: string; vehicle?: { id: string; registration_number: string } | null } | null;
  planned_part?: { id: string; description: string; work_order?: { id: string; wo_number: string } };
  removed_component?: { id: string; removed_by: string | null; removed_at: string; condition: 'GOOD' | 'FAULTY'; notes: string | null; status: string } | null;
  returner?: { id: string; name: string } | null;
  inspector?: { id: string; name: string } | null;
  /** Faulty (QUARANTINED) new-part return routed to its follow-up disposition. */
  routed_by?: string | null;
  routed_at?: string | null;
  router?: { id: string; name: string } | null;
  remaining_eligible_quantity?: number;
}

export interface SparePartSaleItem {
  id: string;
  /** USED_SPAREPART (a finalized used return) or SCRAPPED_TIRE (one serialized scrapped tire). */
  source_type?: 'USED_SPAREPART' | 'SCRAPPED_TIRE' | 'COMPONENT_ASSET';
  work_order_part_return_id: string | null;
  tire_id?: string | null;
  tire_serial_number?: string | null;
  /** COMPONENT_ASSET source: the physical asset sold (approval marks it SOLD). */
  component_asset_id?: string | null;
  asset_number?: string | null;
  tire_status?: string | null;
  tire_condition?: string | null;
  product_id: string;
  warehouse_id: string | null;
  quantity: string;
  sale_type: 'OPERATIONAL_REUSE' | 'SCRAP_MATERIAL';
  buyer_type: 'PARTNER' | 'EXTERNAL';
  partner_id: string | null;
  buyer_name: string | null;
  unit_price: string;
  total_amount: string;
  status: 'DRAFT' | 'PENDING_APPROVAL' | 'APPROVED' | 'REJECTED' | 'CANCELLED';
  requested_by: string | null;
  rejection_reason: string | null;
  notes: string | null;
  created_at: string;
  product?: ProductItem;
  warehouse?: Warehouse;
  partner?: { id: string; name: string };
}

export interface StockOpnameItemLine {
  id: string;
  product_id: string;
  system_quantity: string;
  physical_quantity: string | null;
  notes: string | null;
  product?: ProductItem;
}

export interface StockOpnameItem {
  id: string;
  opname_number: string;
  warehouse_id: string;
  status: 'DRAFT' | 'COUNTING' | 'SUBMITTED' | 'APPROVED' | 'POSTED';
  warehouse?: Warehouse;
  items?: StockOpnameItemLine[];
}

export interface StockTransferItemLine {
  id: string;
  product_id: string;
  quantity_sent: string;
  quantity_received: string | null;
  quantity_damaged: string | null;
  quantity_lost: string | null;
  unit_cost: string | null;
  discrepancy_reason: string | null;
  product?: ProductItem;
}

export interface StockTransferItem {
  id: string;
  transfer_number: string;
  from_warehouse_id: string;
  to_warehouse_id: string;
  status: 'DRAFT' | 'REQUESTED' | 'APPROVED' | 'PREPARED' | 'DISPATCHED' | 'IN_TRANSIT' | 'RECEIVED' | 'COMPLETED' | 'REJECTED' | 'CANCELLED';
  dispatched_at: string | null;
  dispatched_by: string | null;
  received_at: string | null;
  received_by: string | null;
  dispatched_by_name?: string | null;
  received_by_name?: string | null;
  status_history?: { status: string; at: string; by: string | null }[];
  from_warehouse?: Warehouse;
  to_warehouse?: Warehouse;
  items?: StockTransferItemLine[];
}

export interface PartnerPerformanceSummary {
  purchase_orders_issued: number;
  deliveries_on_time: number;
  deliveries_late: number;
  on_time_rate: number | null;
  quantity_accepted: number;
  quantity_rejected: number;
  total_purchase_value: number;
  returns: number;
}

export interface PartnerItem {
  id: string;
  code: string;
  name: string;
  partner_type: 'SUPPLIER' | 'SPARE_PART_SUPPLIER' | 'TIRE_SUPPLIER' | 'EXTERNAL_WORKSHOP' | 'TOWING_PROVIDER' | 'OTHER_SERVICE_PROVIDER';
  contact_name: string | null;
  contact_phone: string | null;
  contact_email: string | null;
  address: string | null;
  province: string | null;
  city: string | null;
  tax_id: string | null;
  payment_terms: string | null;
  bank: string | null;
  account_holder: string | null;
  account_number: string | null;
  description: string | null;
  status: 'ACTIVE' | 'INACTIVE';
  performance?: PartnerPerformanceSummary;
}

export interface PurchaseRequestItemLine {
  id: string;
  product_id: string;
  requested_quantity: string;
  estimated_unit_price: string | null;
  notes: string | null;
  line_status: 'PENDING' | 'APPROVED' | 'ON_HOLD' | 'REJECTED';
  line_reason: string | null;
  product?: ProductItem;
}

export interface PurchaseRequestItem {
  id: string;
  pr_number: string;
  warehouse_id: string;
  source_type: 'MANUAL' | 'WORK_ORDER' | 'REORDER_POINT' | 'STOCK_PLANNING';
  work_order_id: string | null;
  priority: 'LOW' | 'MEDIUM' | 'HIGH' | 'URGENT';
  status: 'DRAFT' | 'SUBMITTED' | 'UNDER_REVIEW' | 'APPROVED' | 'PROCUREMENT' | 'REJECTED' | 'CANCELLED';
  required_date: string | null;
  notes: string | null;
  warehouse?: Warehouse;
  work_order?: WorkOrderItem;
  items?: PurchaseRequestItemLine[];
}

export interface RfqItemLine {
  id: string;
  product_id: string;
  quantity: string;
  product?: ProductItem;
}

export interface RfqItem {
  id: string;
  rfq_number: string;
  warehouse_id: string;
  purchase_request_id: string | null;
  status: 'DRAFT' | 'ISSUED' | 'CLOSED' | 'CANCELLED';
  issue_date: string | null;
  response_deadline: string | null;
  warehouse?: Warehouse;
  items?: RfqItemLine[];
  vendors?: PartnerItem[];
  quotations?: VendorQuotationItem[];
}

export interface VendorQuotationItemLine {
  id: string;
  product_id: string;
  quantity: string;
  unit_price: string;
  discount_percent: string;
  tax_percent: string;
  line_total: string;
  product?: ProductItem;
}

export interface VendorQuotationItem {
  id: string;
  rfq_id: string;
  rfq?: { id: string; rfq_number: string; warehouse_id?: string; status?: string } | null;
  partner_id: string;
  status: 'SUBMITTED' | 'SELECTED' | 'REJECTED';
  lead_time_days: number | null;
  payment_terms: string | null;
  freight_cost: string | null;
  subtotal: string;
  tax_total: string;
  total: string;
  validity_date: string | null;
  partner?: PartnerItem;
  items?: VendorQuotationItemLine[];
  /** PO created from this quotation (server relation), if any. */
  purchase_order?: { id: string; po_number: string; status: string } | null;
  /** Server-computed: SELECTED and no PO yet. The backend enforces the same rule on create. */
  can_create_purchase_order?: boolean;
}

export interface PurchaseOrderItemLine {
  id: string;
  product_id: string;
  quantity_ordered: string;
  quantity_received: string;
  unit_price: string;
  discount_percent: string;
  tax_percent: string;
  line_total: string;
  /** Sent back to the vendor (any Return Order) / refund requested or accepted. */
  quantity_returned?: string;
  quantity_refunded?: string;
  product?: ProductItem;
}

export type PurchaseReturnOption = 'REFUND' | 'REDELIVERY';
export type PurchaseReturnStatus = 'REFUND_REQUESTED' | 'REFUND_ACCEPTED' | 'REDELIVERY_REQUESTED' | 'REDELIVERY_READY' | 'REDELIVERY_PENDING' | 'REDELIVERY_RECEIVED';

export interface PurchaseReturnItem {
  id: string;
  return_number: string;
  purchase_order_id: string;
  return_option: PurchaseReturnOption;
  status: PurchaseReturnStatus;
  returned_at: string;
  /** Only an accepted refund has an amount. */
  refunded_amount: string | null;
  vendor_decision: 'ACCEPTED' | 'REJECTED' | null;
  vendor_decided_at: string | null;
  printed_at: string | null;
  redelivery_received_at: string | null;
  notes: string | null;
  items: { id: string; purchase_order_item_id: string; product_id: string; quantity: string; refund_amount: string | null; product?: { id: string; name: string; sku: string | null } }[];
  events: { id: string; from_status: string | null; to_status: string; event: string; note: string | null; occurred_at: string; performer?: { id: string; name: string } | null }[];
}

/** Server-computed Return to Vendor state of a PO (the UI follows these flags). */
export interface PurchaseReturnSummary {
  can_return: boolean;
  open_return_id: string | null;
  goods_receipt_blocked: boolean;
  /** Per PO line, calculated by the backend (PurchaseOrderQuantityService) — the UI never recomputes them. */
  items: Record<string, PurchaseOrderLineQuantities>;
}

export interface PurchaseOrderLineQuantities {
  returnable_quantity: string;
  /** Component Assets generated by this line's receipts and still in stock: a return selects the exact Asset#. */
  returnable_assets?: { id: string; asset_number: string | null; serial_number: string | null }[];
  /** Compatibility alias of remaining_receivable_quantity. */
  remaining_quantity: string;
  ordered_quantity: string;
  gross_received_quantity: string;
  returned_quantity: string;
  reopened_for_redelivery_quantity: string;
  refund_requested_quantity: string;
  accepted_refund_quantity: string;
  net_held_quantity: string;
  /** Ordered − Received − Returned + Reopened: the most a Goods Receipt may still post. */
  remaining_receivable_quantity: string;
}

export interface WorkflowApprovalStepItem {
  id: string;
  step_number: number;
  approver_type: string;
  approver_identifier: string;
  status: 'PENDING' | 'APPROVED' | 'REJECTED' | 'SKIPPED';
  decided_by: string | null;
  decided_at: string | null;
  note: string | null;
}

export interface WorkflowApprovalRequestItem {
  id: string;
  status: 'PENDING' | 'APPROVED' | 'REJECTED';
  requested_by: string | null;
  steps?: WorkflowApprovalStepItem[];
}

export interface PurchaseOrderItem {
  id: string;
  po_number: string;
  partner_id: string;
  delivery_warehouse_id: string;
  status: 'DRAFT' | 'SUBMITTED' | 'PENDING_APPROVAL' | 'APPROVED' | 'ISSUED' | 'PARTIALLY_RECEIVED' | 'RECEIVED' | 'CLOSED' | 'REJECTED' | 'CANCELLED';
  order_date: string | null;
  expected_delivery_date: string | null;
  subtotal: string;
  tax_total: string;
  freight_cost: string;
  total: string;
  partner?: PartnerItem;
  delivery_warehouse?: Warehouse;
  items?: PurchaseOrderItemLine[];
  goods_receipts?: GoodsReceiptItem[];
  workflow_approval_request?: WorkflowApprovalRequestItem;
  returns?: PurchaseReturnItem[];
  return_summary?: PurchaseReturnSummary;
}

export interface GoodsReceiptItemLine {
  id: string;
  purchase_order_item_id: string;
  product_id: string;
  quantity_accepted: string;
  quantity_rejected: string;
  quantity_damaged: string;
  batch_number: string | null;
  unit_cost: string;
  product?: ProductItem;
}

export interface GoodsReceiptItem {
  id: string;
  gr_number: string;
  purchase_order_id: string;
  warehouse_id: string;
  partner_id: string;
  status: 'DRAFT' | 'POSTED';
  received_at: string | null;
  notes: string | null;
  vendor_invoice_reference_id: string | null;
  warehouse?: Warehouse;
  partner?: PartnerItem;
  purchase_order?: PurchaseOrderItem;
  items?: GoodsReceiptItemLine[];
  receiver?: { id: string; name: string } | null;
  vendor_invoice_reference?: VendorInvoiceReferenceItem | null;
}

export interface VendorInvoiceReferenceItem {
  id: string;
  partner_id: string;
  purchase_order_id: string | null;
  goods_receipt_id: string | null;
  vendor_invoice_number: string;
  vendor_invoice_date: string | null;
  amount: string | null;
  /** Working days. */
  terms_of_payment_days: number | null;
  due_date: string | null;
  origin: 'MANUAL' | 'GOODS_RECEIPT';
  status: 'RECEIVED' | 'VERIFIED' | 'DISPUTED';
  notes: string | null;
  has_document: boolean;
  attachment_original_name: string | null;
  partner?: PartnerItem;
  purchase_order?: PurchaseOrderItem;
  /** Present once the invoice is paid — a paid invoice can no longer be reused by a receipt. */
  payment?: { id: string; payment_date: string } | null;
}

export type VendorInvoiceStatus = 'NEW' | 'DUE_SOON' | 'LATE' | 'PAID';

/** An invoice as listed on Vendor Invoice References (status derived by the backend). */
export interface VendorInvoiceSummary {
  id: string;
  vendor_invoice_number: string;
  vendor_invoice_date: string | null;
  amount: string | null;
  terms_of_payment_days: number | null;
  due_date: string | null;
  has_document: boolean;
  attachment_original_name: string | null;
  partner: { id: string; name: string } | null;
  status: VendorInvoiceStatus;
  payment: VendorInvoicePaymentInfo | null;
}

/** The single payment that settled an invoice (shared by every receipt row of that invoice). */
export interface VendorInvoicePaymentInfo {
  payment_date: string;
  amount: string;
  proof_original_name: string | null;
  proof_mime_type: string | null;
  paid_by: string | null;
  recorded_at: string | null;
}

/** One Vendor Invoice References row = one Goods Receipt and the invoice it was received against. */
export interface VendorInvoiceReceiptRow {
  id: string;
  gr_number: string;
  received_at: string | null;
  purchase_order: { id: string; po_number: string } | null;
  invoice: VendorInvoiceSummary;
}

export interface RimItem {
  id: string;
  code: string;
  brand: string;
  material: string | null;
  width_inch: string | null;
  diameter_inch: string | null;
  disc_thickness_mm: string | null;
  offset_mm: string | null;
  bolt_holes: number | null;
  bolt_diameter_mm: string | null;
  pcd_mm: string | null;
  hub_hole_diameter_mm: string | null;
  status: 'ACTIVE' | 'INACTIVE';
}

export interface WheelConfigurationItem {
  id: string;
  tenant_id: string | null;
  vehicle_category_id: string;
  position_code: string;
  label: string;
  axle_number: number | null;
  sequence: number | null;
  vehicle_category?: VehicleCategory;
}

export interface TireInstallationItem {
  id: string;
  tire_id: string;
  vehicle_id: string;
  wheel_position: string;
  installed_at: string;
  installation_date_source: 'KNOWN' | 'ESTIMATED' | 'UNKNOWN';
  installation_odometer: string | null;
  removed_at: string | null;
  vehicle?: VehicleItem;
}

export interface TireRotationItem {
  id: string;
  tire_id: string;
  from_position: string | null;
  to_position: string;
  odometer: string | null;
  occurred_at: string;
}

export interface TireInspectionItem {
  id: string;
  tire_id: string;
  tread_depth_mm: string | null;
  pressure_psi: string | null;
  condition: string | null;
  damage: string | null;
  recommendation: string | null;
  inspected_at: string;
}

export interface TireRemovalItem {
  id: string;
  tire_id: string;
  removal_odometer: string | null;
  removal_reason: string;
  disposition: 'REUSE' | 'RETREAD' | 'REPAIR' | 'SCRAP';
  removed_at: string;
  replaced_by_tire_id: string | null;
}

/** Phase E: shared send -> receive -> final-inspect -> approve governance shape for both cycle types. */
export type TireServiceCycleStatus = 'SENT' | 'RECEIVED' | 'FINAL_INSPECTED' | 'APPROVED' | 'REJECTED';
export type TireServiceCycleApprovalDisposition = 'RETURN_TO_SERVICE' | 'SCRAP' | 'QUARANTINE';

export interface TireRetreadItem {
  id: string;
  tire_id: string;
  cycle_number: number;
  sent_at: string;
  sent_by: string | null;
  received_at: string | null;
  received_by: string | null;
  partner_id: string | null;
  cost: string | null;
  notes: string | null;
  status: TireServiceCycleStatus;
  final_inspected_by: string | null;
  final_inspected_at: string | null;
  final_inspection_result: 'SAFE' | 'UNSAFE' | null;
  final_inspection_notes: string | null;
  approved_by: string | null;
  approved_at: string | null;
  approval_disposition: TireServiceCycleApprovalDisposition | null;
  approval_reason: string | null;
}

/** Phase E (G-27): distinct REPAIR lifecycle — same governance shape as retread, separate table. */
export type TireRepairItem = TireRetreadItem;

/** Tire List row: a Product of Item Type TIRE with its physical-tire inventory counts. */
export interface TireProductListItem {
  id: string;
  tenant_id: string | null;
  code: string;
  sku: string | null;
  name: string;
  brand: string | null;
  status: string;
  rim_diameter_inch: string | null;
  tire_size_computed: string | null;
  new_qty: number;
  installed_qty: number;
  used_qty: number;
  /** used tires available for installation (status REUSE) */
  reusable_qty: number;
}

export type TireInventoryCategory = 'NEW' | 'INSTALLED' | 'USED';

export interface TireInventorySummary {
  new_qty: number;
  installed_qty: number;
  used_qty: number;
  /** used tires available for installation (status REUSE); the other used statuses are not available */
  reusable_qty: number;
}

/** One physical tire in a Tire Detail inventory table; usage fields are present for USED only. */
export interface TireInventoryRow {
  id: string;
  serial_number: string;
  current_status: TireItem['current_status'];
  current_position: string | null;
  manufacture_date_code: string | null;
  purchase_date: string | null;
  vehicle_id: string | null;
  registration_number: string | null;
  current_odometer: string | null;
  engine_hour: string | null;
  usage_km?: string | null;
  usage_hours?: string | null;
  current_tread_depth_mm?: string | null;
}

export type TireActivityType = 'INSTALLATION' | 'ROTATION' | 'INSPECTION' | 'REMOVAL' | 'RETREAD' | 'REPAIR' | 'SCRAP';

/** One Tire History event (GET /app/tire-activity). */
export interface TireActivityItem {
  type: TireActivityType;
  id: string;
  tire_id: string;
  occurred_at: string;
  vehicle_id: string | null;
  position: string | null;
  odometer: string | null;
  status: string | null;
  detail: string | null;
  serial_number: string;
  current_status: TireItem['current_status'];
  product_id: string;
  product_name: string | null;
  product_brand: string | null;
  registration_number: string | null;
  /** Retread / repair cycle rows: the cycle's own state (SENT, RECEIVED, FINAL_INSPECTED, APPROVED, REJECTED). */
  stage?: string | null;
  /** Retread / repair cycle rows: the tire's usage up to entering the cycle (null when unknown, never a guessed 0). */
  usage_km?: string | null;
  usage_hours?: string | null;
}

export interface TireItem {
  id: string;
  product_id: string;
  serial_number: string;
  manufacturer: string | null;
  manufacture_date_code: string | null;
  tire_size: string | null;
  pattern: string | null;
  construction_type: 'RADIAL' | 'BIAS' | null;
  tube_type: 'TUBELESS' | 'TUBE' | null;
  section_width_mm: number | null;
  aspect_ratio: number | null;
  rim_diameter_inch: string | null;
  load_index: number | null;
  speed_rating: string | null;
  ply_rating: number | null;
  purchase_date: string | null;
  purchase_cost: string | null;
  warranty_months: number | null;
  warranty_km: number | null;
  current_status: 'IN_STOCK' | 'RESERVED' | 'INSTALLED' | 'IN_USE' | 'REMOVED' | 'REUSE' | 'HOLD' | 'UNDER_INSPECTION' | 'RETREAD' | 'REPAIR' | 'QUARANTINED' | 'SCRAPPED' | 'SOLD' | 'LOST';
  current_vehicle_id: string | null;
  current_position: string | null;
  current_warehouse_id: string | null;
  product?: ProductItem;
  current_vehicle?: VehicleItem;
  current_warehouse?: Warehouse;
  installations?: TireInstallationItem[];
  rotations?: TireRotationItem[];
  inspections?: TireInspectionItem[];
  removals?: TireRemovalItem[];
  retreads?: TireRetreadItem[];
  repairs?: TireRepairItem[];
  sales?: TireSaleItem[];
  /** Serial Detail of an installed tire (backend-computed); null when the tire is not on a vehicle. */
  installed?: TireInstalledSummary | null;
}

export interface TireInstalledSummary {
  position_code: string;
  installed_at: string | null;
  vehicle: { id: string; registration_number: string | null };
  usage_km: string | null;
  usage_hours: string | null;
  current_tread_depth_mm: string | null;
  reference_tread_depth_mm: string | null;
  /** current < reference (exact decimal comparison on the server); null when either is unknown */
  tread_below_reference: boolean | null;
  configuration: {
    config_code: string;
    version_number: number;
    vehicle_type: string | null;
    truck_configuration_type: string | null;
    front_axles: number[];
    rear_axles: number[];
    spare_tires: number;
  } | null;
}

/** Phase F (BD-5): a tire's terminal sell disposition. */
export interface TireSaleItem {
  id: string;
  tire_id: string;
  sell_type: 'SELL_FOR_OPERATIONAL_REUSE' | 'SELL_AS_RETREADABLE_CASING' | 'SELL_AS_SCRAP_OR_RECYCLABLE_MATERIAL';
  /** Legacy (historical): the retired Tire Scoring result an older sale referenced. */
  tire_scoring_result_id: string | null;
  /** The approved Used Tire Inspection that justified a sale for operational reuse. */
  tire_used_inspection_id?: string | null;
  reason: string;
  sold_by: string | null;
  sold_at: string;
}

export interface ComponentInstallationItem {
  id: string;
  component_asset_id: string;
  vehicle_id: string;
  position_location: string | null;
  installed_at: string;
  installation_odometer: string | null;
  removed_at: string | null;
  vehicle?: VehicleItem;
}

export interface ComponentRemovalItem {
  id: string;
  component_asset_id: string;
  removal_odometer: string | null;
  removal_reason: string;
  disposition: 'REUSE' | 'REPAIR' | 'SCRAP';
  diagnosis_note: string | null;
  removed_at: string;
  replaced_by_asset_id: string | null;
}

export interface ComponentRepairItem {
  id: string;
  component_asset_id: string;
  description: string;
  started_at: string;
  completed_at: string | null;
  outcome: 'RECONDITIONED' | 'SCRAPPED' | 'RETURNED_TO_SERVICE' | null;
  cost: string | null;
}

export interface ComponentAssetItem {
  id: string;
  product_id: string | null;
  component_group_id: string | null;
  serial_number: string | null;
  asset_number: string | null;
  purchase_date: string | null;
  purchase_cost: string | null;
  current_status: ComponentAssetStatus;
  current_vehicle_id: string | null;
  current_warehouse_id?: string | null;
  goods_receipt_item_id?: string | null;
  sold_at?: string | null;
  product?: ProductItem & { component_groups?: ComponentGroup[] };
  component_group?: ComponentGroup;
  current_vehicle?: VehicleItem;
  installations?: ComponentInstallationItem[];
  removals?: ComponentRemovalItem[];
  repairs?: ComponentRepairItem[];
  /** Detail only: derived from the current relations (null for SOLD / RETURNED_TO_VENDOR). */
  location?: ComponentAssetLocation | null;
  source?: { goods_receipt_id: string; gr_number: string; purchase_order_id: string | null; po_number: string | null } | null;
  sale?: { id: string; status: string; buyer_name: string | null; unit_price: string; decided_at: string | null } | null;
  purchase_return?: { id: string; return_number: string; status: string } | null;
  status_history?: { action: string; at: string; from: string | null; to: string | null }[];
}

export type ComponentAssetStatus =
  | 'IN_STOCK' | 'INSTALLED' | 'ACTIVE' | 'FAILED' | 'REMOVED' | 'UNDER_REPAIR' | 'RECONDITIONED' | 'SCRAPPED' | 'SOLD' | 'RETURNED_TO_VENDOR';

export interface ComponentAssetLocation {
  type: 'VEHICLE' | 'WAREHOUSE';
  id: string;
  label: string | null;
}

/** Inventory → Component Assets register row (GET /app/component-assets): a component asset or a physical tire. */
export interface ComponentAssetRegisterRow {
  kind: 'COMPONENT' | 'TIRE';
  id: string;
  /** Component asset status, or the tire's own status for a tire row. */
  status: string;
  serial_number: string | null;
  /** Generated Asset# for a component; the Serial Number for a tire. */
  asset_number: string | null;
  product_id: string | null;
  product_name: string | null;
  component_group: string | null;
  location: ComponentAssetLocation | null;
}

export interface WarrantyItem {
  id: string;
  coverage_basis: 'DATE' | 'MILEAGE' | 'ENGINE_HOUR' | 'COMBINATION';
  duration_months: number | null;
  duration_km: number | null;
  duration_engine_hours: number | null;
  starts_at: string;
  partner_id: string | null;
  product_id: string | null;
  component_asset_id: string | null;
  tire_id: string | null;
  status: 'ACTIVE' | 'EXPIRED' | 'VOID';
  notes: string | null;
  partner?: PartnerItem;
  product?: ProductItem;
}

export interface WarrantyClaimItem {
  id: string;
  claim_number: string;
  warranty_id: string | null;
  partner_id: string | null;
  vehicle_id: string;
  component_asset_id: string | null;
  tire_id: string | null;
  failure_date: string;
  failure_odometer: string | null;
  claim_amount: string | null;
  reason: string;
  status: 'DRAFT' | 'SUBMITTED' | 'UNDER_REVIEW' | 'APPROVED' | 'REJECTED' | 'REPLACEMENT' | 'REPAIR' | 'SETTLED' | 'CLOSED';
  review_note: string | null;
  vehicle?: VehicleItem;
  partner?: PartnerItem;
  warranty?: WarrantyItem;
}

// --- Phase 5: Tenant Configuration & Business Rules ---

export type ConfigurationType = 'NUMBERING' | 'TEMPLATE' | 'WORKFLOW' | 'NOTIFICATION';
export type ConfigurationVersionStatus = 'DRAFT' | 'PUBLISHED' | 'ARCHIVED';

export interface ConfigurationVersionItem {
  id: string;
  configuration_set_id: string;
  version_number: number;
  status: ConfigurationVersionStatus;
  payload: Record<string, unknown>;
  change_summary: string | null;
  created_by: string | null;
  published_by: string | null;
  published_at: string | null;
  archived_at: string | null;
}

export interface ConfigurationSetItem {
  id: string;
  tenant_id: string | null;
  type: ConfigurationType;
  code: string;
  scope_type: string;
  name: string;
  is_system: boolean;
  versions: ConfigurationVersionItem[];
}

/** Central Document Type Registry entry (GET /configuration/metadata). */
export interface DocumentTypeOption {
  key: string;
  label: string;
  numbering: boolean;
  template: boolean;
  /** Tokens only this document type can fill (e.g. ITEMTYPE / CG for Product SKU). */
  extra_tokens: string[];
}

/** One Format Builder card. */
export interface NumberingTokenDefinition {
  token: string;
  label: string;
  description: string;
  /** Setting the token uses (doc_code, tenant_initial, …, sequence_digits) — null when none. */
  parameter: string | null;
  parameter_label: string | null;
}

export interface NumberingMetadata {
  document_types: DocumentTypeOption[];
  token_definitions: NumberingTokenDefinition[];
  reset_rules: { value: string; label: string }[];
  max_sequence_digits: number;
}

/** Numbering configuration as stored (the numbering engine's payload). */
export interface NumberingPayload {
  format: string;
  doc_code?: string;
  reset_rule?: string;
  tenant_initial?: string;
  branch_initial?: string;
  workshop_initial?: string;
  warehouse_initial?: string;
  sequence_start?: number;
  sequence_padding?: number;
  [key: string]: unknown;
}

/** A Format segment: literal text the user typed, or a token card. */
export type NumberingSegment = { type: 'literal'; value: string } | { type: 'token'; token: string };

/** Visual template editor catalog (GET /configuration/metadata?type=TEMPLATE&code=…). */
export interface TemplateVariable {
  key: string;
  label: string;
  category: string;
  type: string;
  description: string;
}

export interface TemplateBlock {
  name: string;
  label: string;
  description: string;
  fields: TemplateVariable[];
}

export interface TemplateCatalog {
  variables: TemplateVariable[];
  blocks: TemplateBlock[];
}

/** Template editor document (stored as payload.editor; the server builds payload.html from it). */
export type TemplateEditorNode =
  | { t: 'text'; v: string }
  | { t: 'var'; path: string }
  | { t: 'section'; name: string; inverted?: boolean; mode: 'element' | 'block' | 'inline'; children: TemplateEditorNode[] }
  | { t: 'el'; tag: string; attrs: Record<string, string>; children: TemplateEditorNode[] };

export interface TemplateEditorState {
  version: 1;
  nodes: TemplateEditorNode[];
}

export interface ConfigurationHistoryRow {
  id: string;
  type: ConfigurationType;
  code: string;
  name: string;
  version_number: number;
  status: ConfigurationVersionStatus;
  created_by: string | null;
  published_by: string | null;
  published_at: string | null;
  archived_at: string | null;
  change_summary: string | null;
}

export interface NotificationRecipientRule {
  type: string;
  identifier?: string;
}

/** A leaf condition {field, op, value} compared by the server's ConditionEvaluator. */
export interface NotificationCondition {
  field: string;
  op: string;
  value?: unknown;
}

export interface NotificationConditionSet {
  operator: string;
  rules: Array<NotificationCondition | NotificationConditionSet>;
}

export interface NotificationEscalation {
  after_minutes: number;
  recipient_rules: NotificationRecipientRule[];
  unresolved_condition_set?: NotificationConditionSet | null;
}

export interface NotificationRuleItem {
  id: string;
  tenant_id: string | null;
  event_code: string;
  name: string;
  is_active: boolean;
  is_system: boolean;
  condition_set: NotificationConditionSet | null;
  recipient_rules: NotificationRecipientRule[];
  channels: string[];
  escalation: NotificationEscalation | null;
}

export interface NotificationEventInfo {
  code: string;
  label: string;
  platform_locked: boolean;
  variables: { scalars: string[]; sections: Record<string, string[]> };
}

/** Configuration metadata for the Notification forms (GET /configuration/metadata?type=NOTIFICATION). */
export interface NotificationMetadata {
  events: Array<{
    code: string;
    label: string;
    platform_locked: boolean;
    variables: Array<{ key: string; label: string }>;
  }>;
  channels: Array<{ value: string; label: string }>;
  recipient_types: Array<{
    value: string;
    label: string;
    description: string;
    identifier: "user" | "role" | "permission" | "email" | null;
  }>;
  operators: Array<{
    value: string;
    label: string;
    needs_value: boolean;
    multiple: boolean;
  }>;
  unresolved_fields: Array<{ key: string; label: string }>;
}

/** NOTIFICATION configuration payload: the message per channel. */
export interface NotificationMessagePayload {
  channels: Partial<Record<"IN_APP" | "EMAIL", { subject?: string; body: string }>>;
}

/** Workflow definition (WORKFLOW configuration payload) — the runtime's source of truth. */
export interface WorkflowStatusDef {
  code: string;
  display_name?: string;
  is_start?: boolean;
  [key: string]: unknown;
}

export interface WorkflowTransitionDef {
  from_status: string;
  to_status: string;
  action_code: string;
  action_label?: string;
  required_permission?: string | null;
  condition_set?: Record<string, unknown> | null;
  approval_rule?: {
    type: string;
    steps: Array<{ step_number: number; approver_type: string; approver_identifier: string }>;
  } | null;
  automated_actions?: Array<string | { action_code: string; [key: string]: unknown }>;
  [key: string]: unknown;
}

export interface WorkflowPayload {
  statuses: WorkflowStatusDef[];
  transitions: WorkflowTransitionDef[];
  [key: string]: unknown;
}

/** The statuses a document can have and the ones a module action can move it into. */
export interface WorkflowCatalog {
  statuses: Array<{ code: string; display_name: string }>;
  targets: string[];
  entry_statuses: string[];
}

export interface WorkflowMetadata {
  actions: string[];
  operators: string[];
  catalog: WorkflowCatalog | null;
  resource_types: Array<{ code: string; name: string }>;
}

export interface WorkflowIssue {
  type: string;
  message: string;
  status?: string;
  transition?: number;
}

export interface WorkflowLayoutData {
  positions: Record<string, { x: number; y: number }> | null;
  viewport: { x: number; y: number; zoom: number } | null;
}

/** GET /workflow/available-transitions: what the runtime allows on one record right now. */
export interface AvailableWorkflowTransition {
  action_code: string;
  action_label: string;
  to_status: string;
  requires_approval: boolean;
}

/** Tire Management → Rim: a Rim Product (Item Type RIM) with its spec and serialized rim counts. */
export interface RimProductListItem {
  id: string;
  tenant_id: string | null;
  code: string;
  sku: string | null;
  name: string;
  brand: string | null;
  status: string;
  model: string | null;
  rim_type: string | null;
  diameter_inch: string | null;
  width_inch: string | null;
  bolt_holes: number | null;
  pcd_mm: string | null;
  offset_mm: string | null;
  center_bore_mm: string | null;
  material: string | null;
  new_qty: number;
  installed_qty: number;
  used_qty: number;
}

export type RimInventoryCategory = 'NEW' | 'INSTALLED' | 'USED';

export interface RimInventorySummary {
  new_qty: number;
  installed_qty: number;
  used_qty: number;
}

/** One physical rim (Component Asset of a Rim Product). */
export interface RimInventoryRow {
  id: string;
  serial_number: string | null;
  asset_number: string | null;
  current_status: string;
  purchase_date: string | null;
  vehicle_id: string | null;
  registration_number: string | null;
  position_code: string | null;
  installed_at: string | null;
  warehouse_id: string | null;
  warehouse_name: string | null;
}

/** Shared Excel import (Rim serials, Vehicles, Products): preview / result payloads. */
export type ExcelImportRowStatus = 'VALID' | 'DUPLICATE' | 'INVALID';

export interface ExcelImportColumn {
  id: string;
  header: string;
  required: boolean;
}

export interface ExcelImportPreviewRow {
  row: number;
  values: Record<string, string | number | boolean | null>;
  status: ExcelImportRowStatus;
  errors: string[];
}

export interface ExcelImportPreview {
  columns: ExcelImportColumn[];
  rows: ExcelImportPreviewRow[];
  summary: { total: number; valid: number; duplicate: number; invalid: number };
}

export interface ExcelImportResult {
  status: 'SUCCESS' | 'PARTIAL' | 'FAILED';
  imported: number;
  created: { row: number; id: string; label: string }[];
  failed: { row: number; values: Record<string, string | number | boolean | null>; status: ExcelImportRowStatus; reason: string }[];
}

export interface OdometerReadingItem {
  id: string;
  vehicle_id: string;
  /** Who produced the value: manual, optinexus, inspection, work_order, tire_operation, vehicle_release. */
  source: string;
  origin: string | null;
  kind: 'DEVICE_ODOMETER' | 'GPS_DISTANCE' | 'MANUAL_ENTRY' | null;
  device_ref: string | null;
  reported_km: string;
  effective_km: string | null;
  previous_odometer: string;
  unit: 'km';
  applied: boolean;
  disposition: 'applied' | 'stored' | 'held' | 'late' | 'quarantined' | 'correction';
  quality: 'OK' | 'SUSPECT' | 'LATE' | 'UNCALIBRATED';
  anomaly_code: string | null;
  review_status: 'pending' | 'rebased' | 'accepted' | 'dismissed' | null;
  /** When the value was true (the device's clock or the person's reading). */
  measured_at: string | null;
  /** When OptiFleet stored it. */
  received_at: string | null;
  recorded_at: string | null;
  note: string | null;
  reference_type: string | null;
  reference_id: string | null;
  reviewed_at: string | null;
  review_note: string | null;
  entered_by?: { id: string; name: string } | null;
  reviewed_by?: { id: string; name: string } | null;
}

/** Current odometer of a vehicle and where it came from; provenance_known is false for a value typed in before the ledger existed. */
export interface OdometerCurrent {
  value: string;
  unit: 'km';
  source: string | null;
  measured_at: string | null;
  reading_id: string | null;
  provenance_known: boolean;
}

export interface OdometerDeviceItem {
  id: string;
  device_ref: string;
  status: 'active' | 'review';
  last_measured_at: string | null;
  last_received_at: string | null;
  age_seconds: number | null;
  stale: boolean;
}

export interface TelematicsReview {
  reason: string | null;
  opened_at: string | null;
  reading: OdometerReadingItem | null;
}

export interface TelematicsLinkItem {
  id: string;
  vehicle_id: string;
  registration_number: string;
  current_odometer: string;
  device_ref: string;
  odometer_offset_km: string | null;
  rebase_offset_km: string | null;
  calibrated: boolean;
  /** GPS distance is not an odometer: true until calibrated, unless the device reports a real odometer. */
  needs_calibration: boolean;
  calibrated_at: string | null;
  status: 'active' | 'review';
  has_readings: boolean;
  last_measured_at: string | null;
  last_received_at: string | null;
  /** Seconds since the device's newest reading was measured; null = it has never reported (not zero). */
  age_seconds: number | null;
  stale: boolean;
  review: TelematicsReview | null;
  latest_reading: {
    kind: 'DEVICE_ODOMETER' | 'GPS_DISTANCE';
    reported_km: string;
    effective_km: string | null;
    applied: boolean;
    unit: 'km';
    disposition: OdometerReadingItem['disposition'];
    quality: OdometerReadingItem['quality'];
    anomaly_code: string | null;
    measured_at: string | null;
    received_at: string | null;
    recorded_at: string;
  } | null;
}

export interface TelematicsStatusData {
  integration: {
    enabled: boolean;
    linked: boolean;
    activated: boolean;
    activated_at: string | null;
    state: string;
    last_attempted_at: string | null;
    last_synced_at: string | null;
    last_reading_received_at: string | null;
    last_error: { code: string; message: string | null } | null;
    consecutive_failures: number;
    sync_stale_after_minutes: number;
    last_stats: {
      published?: number;
      received?: number;
      applied?: number;
      stored?: number;
      held?: number;
      late?: number;
      quarantined?: number;
      duplicates?: number;
      rejected?: number;
      unknown?: number;
      rejected_sample?: { reading_id: string | null; reason: string }[];
    } | null;
  };
  devices: {
    total: number;
    with_readings: number;
    without_readings: number;
    stale: number;
    stale_after_hours: number;
    under_review: number;
    needs_calibration: number;
  };
  quarantined_last_7_days: number;
}
