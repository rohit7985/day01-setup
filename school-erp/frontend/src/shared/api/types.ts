// Response shapes of docs/openapi.json, as this app uses them.
export type Locale = 'en' | 'hi';
export type SubscriptionStatus = 'trial' | 'active' | 'past_due' | 'expired' | 'suspended';
export type SchoolStatus = 'onboarding' | 'active' | 'suspended';
export type TicketStatus = 'open' | 'pending' | 'resolved' | 'closed';
export type Severity = 'S1' | 'S2' | 'S3' | 'S4';
export type LimitKey = 'students' | 'staff' | 'branches';

export interface Page<T> { data: T[]; meta: { current_page: number; last_page: number; per_page: number; total: number } }

export interface School {
  id: number; code: string; slug: string; name: string; name_hi: string | null; board: string | null; status: SchoolStatus;
  udise_code: string | null; affiliation_no: string | null; registration_no: string | null;
  address_line1: string | null; address_line2: string | null; city: string | null; district: string | null; state: string | null; pin_code: string | null;
  contact_email: string | null; contact_phone: string | null; website: string | null;
  principal_name: string | null; principal_phone: string | null; established_on: string | null;
  primary_color: string | null; secondary_color: string | null; has_logo: boolean; logo_version: string | null;
}

export interface ActiveSchool {
  school: School; usable: boolean; roles: { slug: string; name: string }[]; permissions: string[]; modules: string[];
  subscription_status: SubscriptionStatus | null; writable: boolean; default_locale: Locale; support_expires_at: string | null;
}

export interface Me {
  user: { id: number; name: string; email: string; phone: string | null; locale: Locale | null; mfa_enabled: boolean; last_login_at: string | null };
  is_platform_admin: boolean; mfa_setup_required: boolean; platform_permissions: string[];
  schools: { id: number; name: string; code: string; status: SchoolStatus }[];
  active_school: ActiveSchool | null;
}

export interface Plan {
  id: number; code: string; name: string; tier: string; limits: Record<LimitKey, number | null>;
  price_monthly: string | null; price_annual: string | null; trial_days: number; grace_days: number; is_active: boolean; modules: string[];
}

export interface Subscription {
  id: number; school_id: number; school?: { name: string; code: string }; status: SubscriptionStatus; writable: boolean;
  billing_cycle: 'monthly' | 'annual'; price: string | null; started_at: string | null; trial_ends_at: string | null;
  current_period_end: string | null; grace_ends_at: string | null; plan: Plan;
}

export interface Branch {
  id: number; name: string; code: string; address_line1: string | null; address_line2: string | null; city: string | null; state: string | null;
  pin_code: string | null; udise_code: string | null; is_primary: boolean; status: 'active' | 'inactive';
}

export interface RoleRef { id: number; slug: string; name: string }
export interface Role extends RoleRef { description: string | null; is_system: boolean; permissions?: string[]; members_count?: number }
export interface Member {
  id: number; user_id: number; name: string; email: string; phone: string | null; status: 'active' | 'suspended';
  mfa_enabled: boolean; last_login_at: string | null; joined_at: string | null; roles?: Role[];
}
export interface Invitation {
  id: number; name: string; email: string; role_ids: number[]; state: 'pending' | 'accepted' | 'revoked' | 'expired';
  last_sent_at: string | null; expires_at: string | null; created_at: string | null;
}
export interface AuditLog {
  id: number; action: string; actor_type: string; actor: { id: number; name: string } | null; school_id: number | null;
  entity_type: string | null; entity_id: number | null; before: Record<string, unknown> | null; after: Record<string, unknown> | null;
  ip_address: string | null; correlation_id: string | null; created_at: string;
}
export interface Ticket {
  id: number; subject: string; body: string; severity: Severity; status: TicketStatus; resolution_note: string | null;
  raised_by?: string; school?: { id: number; name: string }; created_at: string | null; resolved_at: string | null;
}
export interface SupportGrant {
  id: number; school: { id: number; name: string }; granted_to: string; permissions: string[]; justification: string;
  usable: boolean; expires_at: string; revoked_at: string | null; created_at: string | null;
}
export interface SetupState { steps: { key: 'profile' | 'settings' | 'logo' | 'team' | 'academics'; done: boolean; required: boolean }[]; ready: boolean; completed: boolean }
export interface Session { id: number; device: string; ip_address: string | null; current: boolean; last_used_at: string | null; expires_at: string | null }
