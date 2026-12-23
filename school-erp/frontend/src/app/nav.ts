import { Building2, ChartNoAxesColumn, CreditCard, GitBranch, HeartPulse, House, KeyRound, LifeBuoy, ScrollText, Settings2, Tags, Ticket, UserCheck, Users, School, type LucideIcon } from 'lucide-react';

interface Item { to: string; label: `nav.${Key}`; icon: LucideIcon; permission?: string; end?: boolean }
type Key = 'dashboard' | 'people' | 'roles' | 'school' | 'branches' | 'settings' | 'subscription' | 'support' | 'audit'
  | 'overview' | 'schools' | 'subscriptions' | 'plans' | 'supportAccess' | 'tickets' | 'platformAudit' | 'health';

export const schoolNav: Item[] = [
  { to: '/dashboard', label: 'nav.dashboard', icon: House },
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
