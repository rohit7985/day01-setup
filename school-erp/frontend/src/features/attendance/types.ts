export const marks = ['present', 'absent', 'late', 'half_day', 'on_leave'] as const;
export type Mark = (typeof marks)[number];
export type Counts = Partial<Record<Mark, number>>;
export type DayState = 'open' | 'locked' | 'year_closed' | 'future' | 'closed_day' | 'outside_year';
export interface DaySheet { section_id: number; date: string; state: DayState; marked: boolean; can_mark: boolean; students: { enrollment_id: number; student_id: number; name: string; roll_no: number | null; status: Mark | null }[] }
export interface SectionDay { section_id: number; class: string; section: string; students: number; marked: number; counts: Counts }
export interface Overview { date: string; state: DayState; sections: SectionDay[] }
export interface MonthSheet { days: string[]; students: { student_id: number; name: string; roll_no: number | null; marks: Record<string, Mark>; counts: Counts; percentage: number | null }[] }
export interface Correction {
  id: number; student: string; student_id: number; class: string; date: string; from_status: Mark | null; to_status: Mark; reason: string; status: 'pending' | 'approved' | 'rejected';
  requested_by: string | null; is_own: boolean; created_at: string | null; decided_by: string | null; decided_at: string | null; decision_note: string | null;
}
/** Letter and colour together, so a mark never depends on colour alone. */
export const letters: Record<Mark, string> = { present: 'P', absent: 'A', late: 'L', half_day: 'H', on_leave: 'OL' };
export const colours: Record<Mark, string> = { present: 'bg-green-soft text-green', absent: 'bg-red-soft text-red', late: 'bg-amber-soft text-amber', half_day: 'bg-amber-soft text-amber', on_leave: 'bg-slate-soft text-slate' };
/** Today in India, whatever the clock of the device says about its zone. */
export const today = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(new Date());
