export const moduleKeys = [
  'students', 'admissions', 'attendance', 'fees', 'reports_basic', 'hrms', 'payroll', 'examinations', 'parent_portal', 'timetable', 'communication',
  'multi_branch', 'transport', 'library', 'inventory', 'reports_advanced', 'integrations',
] as const;
export type ModuleKey = (typeof moduleKeys)[number];
