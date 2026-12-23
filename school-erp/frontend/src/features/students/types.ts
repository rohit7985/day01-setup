import type { Status } from '@/shared/ui/status';

export const genders = ['male', 'female', 'transgender', 'other'] as const;
export const bloodGroups = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as const;
export const relations = ['father', 'mother', 'guardian', 'other'] as const;
export const purposes = ['school_record', 'photo', 'messages', 'publicity'] as const;
export const leftStatuses = ['transferred', 'withdrawn', 'graduated', 'inactive'] as const;
export type Relation = (typeof relations)[number];
export type Purpose = (typeof purposes)[number];
export type StudentStatus = Extract<Status, 'active' | (typeof leftStatuses)[number]>;

export interface StudentRow {
  id: number; admission_number: string; name: string; status: StudentStatus; class: string | null; section: string | null; section_id: number | null;
  roll_no: number | null; has_photo: boolean; guardian: { name: string; mobile: string } | null;
}
export interface Guardian { id: number; name: string; mobile: string; email: string | null; relation: Relation; is_primary: boolean; is_emergency_contact: boolean }
export interface Child {
  first_name: string; middle_name: string | null; last_name: string | null; dob: string; gender: (typeof genders)[number];
  address_line1: string | null; address_line2: string | null; city: string | null; state: string | null; pin_code: string | null; previous_school_name: string | null;
}
export interface Student extends StudentRow, Child {
  blood_group: string | null; mobile: string | null; email: string | null; admitted_on: string; left_on: string | null; leaving_reason: string | null;
  guardians: Guardian[]; siblings: { id: number; name: string; admission_number: string }[];
  consents: { purpose: Purpose; notice_version: string; guardian: string; granted_at: string; withdrawn_at: string | null }[];
  enrollments: { id: number; session: string; session_status: string; class: string; section: string; section_id: number; roll_no: number | null; entry_type: 'new' | 'promoted' | 'retained'; starts_on: string; ends_on: string | null }[];
}
export interface StudentDocument { id: number; title: string; requirement_id: number | null; mime: string; size_bytes: number; verified_at: string | null; created_at: string | null }
export interface StudentImport { id: number; status: 'previewed' | 'running' | 'done' | 'failed' | 'expired'; total_rows: number; valid_rows: number; created_rows: number }
