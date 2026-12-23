import { ArrowUpFromLine, BookOpen, Building2, CalendarDays, CalendarRange, ChartNoAxesColumn, ClipboardCheck, ClipboardList, FileText, GraduationCap, PhoneIncoming, CreditCard, GitBranch, HeartPulse, House, KeyRound, Library, LifeBuoy, ScrollText, Settings2, Tags, Ticket, UserCheck, Users, School, type LucideIcon } from 'lucide-react';

interface Item { to: string; label: `nav.${Key}`; icon: LucideIcon; permission?: string; end?: boolean }
type Key = 'dashboard' | 'years' | 'classes' | 'subjects' | 'holidays' | 'people' | 'roles' | 'school' | 'branches' | 'settings' | 'subscription' | 'support' | 'audit'
  | 'students' | 'attendance' | 'enquiries' | 'applications' | 'promotion' | 'reports' | 'overview' | 'schools' | 'subscriptions' | 'plans' | 'supportAccess' | 'tickets' | 'platformAudit' | 'health';

export const schoolNav: Item[] = [
  { to: '/dashboard', label: 'nav.dashboard', icon: House },
  { to: '/students', label: 'nav.students', icon: GraduationCap, permission: 'student.view' },
  { to: '/attendance', label: 'nav.attendance', icon: ClipboardCheck, permission: 'attendance.view' },
  { to: '/enquiries', label: 'nav.enquiries', icon: PhoneIncoming, permission: 'enquiry.view' },
  { to: '/applications', label: 'nav.applications', icon: FileText, permission: 'application.view' },
  { to: '/promotion', label: 'nav.promotion', icon: ArrowUpFromLine, permission: 'promotion.run' },
  { to: '/reports', label: 'nav.reports', icon: ClipboardList, permission: 'report.view_basic' },
];

/** Set up once and changed now and then, so it sits below the daily work. */
export const setupNav: Item[] = [
  { to: '/classes', label: 'nav.classes', icon: Library, permission: 'academic_structure.view' },
  { to: '/subjects', label: 'nav.subjects', icon: BookOpen, permission: 'academic_structure.view' },
  { to: '/academic-years', label: 'nav.years', icon: CalendarRange, permission: 'academic_structure.view' },
  { to: '/holidays', label: 'nav.holidays', icon: CalendarDays, permission: 'academic_structure.view' },
  { to: '/people', label: 'nav.people', icon: Users, permission: 'member.view' },
  { to: '/roles', label: 'nav.roles', icon: KeyRound, permission: 'role.view' },
  { to: '/school', label: 'nav.school', icon: School, permission: 'school.view' },
  { to: '/branches', label: 'nav.branches', icon: GitBranch, permission: 'branch.view' },
  { to: '/settings', label: 'nav.settings', icon: Settings2, permission: 'school.settings.view' },
  { to: '/subscription', label: 'nav.subscription', icon: CreditCard, permission: 'subscription.view' },
  { to: '/support', label: 'nav.support', icon: LifeBuoy, permission: 'support_ticket.view' },
  { to: '/audit', label: 'nav.audit', icon: ScrollText, permission: 'audit.view' },
];

export const platformNav: Item[] = [
  { to: '/platform', label: 'nav.overview', icon: ChartNoAxesColumn, permission: 'platform.dashboard', end: true },
  { to: '/platform/schools', label: 'nav.schools', icon: Building2, permission: 'platform.schools.view' },
  { to: '/platform/subscriptions', label: 'nav.subscriptions', icon: CreditCard, permission: 'platform.subscriptions.view' },
  { to: '/platform/plans', label: 'nav.plans', icon: Tags, permission: 'platform.plans.view' },
  { to: '/platform/tickets', label: 'nav.tickets', icon: Ticket, permission: 'platform.tickets.view' },
  { to: '/platform/support-access', label: 'nav.supportAccess', icon: UserCheck, permission: 'platform.support.grant' },
  { to: '/platform/audit', label: 'nav.platformAudit', icon: ScrollText, permission: 'platform.audit.view' },
  { to: '/platform/health', label: 'nav.health', icon: HeartPulse, permission: 'platform.health.view' },
];
