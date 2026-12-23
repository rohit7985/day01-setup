export interface AcademicSession { id: number; name: string; start_date: string; end_date: string; status: 'draft' | 'current' | 'closed'; classes_count: number }
export interface Subject { id: number; name: string; name_hi: string | null; code: string | null; group_name: string | null }
export interface Stream { id: number; name: string }
export interface Holiday { id: number; name: string; name_hi: string | null; starts_on: string; ends_on: string; type: HolidayType }
export const holidayTypes = ['national', 'religious', 'school', 'optional', 'working_day'] as const;
export type HolidayType = (typeof holidayTypes)[number];
export interface Teaching { id: number; user_id: number; name: string; subject_id: number | null; subject: string | null; from_date: string }
export interface Section { id: number; class_id: number; name: string; stream_id: number | null; stream: string | null; capacity: number | null; room: string | null; teachers: Teaching[] }
export interface ClassSubject { subject_id: number; name: string; stream_id: number | null; is_compulsory: boolean }
export interface SchoolClass {
  id: number; academic_session_id: number; session_status: AcademicSession['status']; name: string; numeric_level: number; sections: Section[]; subjects: ClassSubject[];
}
export interface Teacher { user_id: number; name: string }
