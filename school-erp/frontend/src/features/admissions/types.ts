import type { Child, Relation, StudentDocument } from '@/features/students/types';

export const sources = ['walk_in', 'phone', 'website', 'referral', 'other'] as const;
export const steps = ['draft', 'submitted', 'verified', 'assessed', 'approved', 'enrolled', 'rejected', 'withdrawn'] as const;
export type Step = (typeof steps)[number];
export interface Enquiry {
  id: number; academic_session_id: number; session: string; class_level: number; source: (typeof sources)[number]; child_name: string; dob: string | null; guardian_name: string;
  mobile: string; email: string | null; notes: string | null; follow_up_on: string | null; status: 'open' | 'converted' | 'closed'; created_at: string | null;
}
export interface ApplicationRow { id: number; application_no: string; name: string; academic_session_id: number; session: string; class_level: number; status: Step; guardian_name: string; mobile: string; created_at: string | null }
export interface Requirement { id: number; name: string; is_mandatory: boolean }
export interface Application extends ApplicationRow, Child {
  guardian_relation: Relation; email: string | null; next: Step[]; decision_reason: string | null; student_id: number | null; requirements: Requirement[]; documents: StudentDocument[];
  events: { from: Step | null; to: Step; remarks: string | null; by: string | null; at: string }[];
}
export interface Paper extends Requirement { from_level: number; to_level: number }
