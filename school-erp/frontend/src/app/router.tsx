import type { ReactNode } from 'react';
import { createBrowserRouter, type RouteObject } from 'react-router-dom';
import { AcceptInvitePage, ForgotPasswordPage, ResetPasswordPage } from '@/features/auth/RecoveryPages';
import { ChooseSchoolPage } from '@/features/auth/ChooseSchoolPage';
import { LoginPage } from '@/features/auth/LoginPage';
import { Crashed, NotFound } from './ErrorPages';
import { Allowed, Home, NeedsPlatform, NeedsSchool, SignedIn } from './guards';

/** Screens beyond the first are fetched when opened, to keep the first load small on slow phones. */
const later = (path: string, permission: string | null, load: () => Promise<() => ReactNode>): RouteObject => ({
  path,
  lazy: async () => {
    const Screen = await load();
    return { Component: () => (permission === null ? <Screen /> : <Allowed permission={permission}><Screen /></Allowed>) };
  },
});

export const routes: RouteObject[] = [{
  errorElement: <Crashed />,
  hydrateFallbackElement: <span />,
  children: [
    { path: '/login', element: <LoginPage /> },
    { path: '/forgot-password', element: <ForgotPasswordPage /> },
    { path: '/reset-password', element: <ResetPasswordPage /> },
    { path: '/accept-invite', element: <AcceptInvitePage /> },
    {
      element: <SignedIn />,
      children: [
        { path: '/', element: <Home /> },
        later('/setup-mfa', null, async () => (await import('@/features/auth/SetupMfaPage')).SetupMfaPage),
        { path: '/choose-school', element: <ChooseSchoolPage /> },
        {
          lazy: async () => ({ Component: (await import('./AppShell')).AppShell }),
          errorElement: <Crashed />,
          children: [
            later('/account', null, async () => (await import('@/features/account/AccountPage')).AccountPage),
            {
              element: <NeedsSchool />,
              children: [
                later('/dashboard', null, async () => (await import('@/features/dashboard/DashboardPage')).DashboardPage),
                later('/classes', 'academic_structure.view', async () => (await import('@/features/academics/ClassesPage')).ClassesPage),
                later('/classes/:id', 'academic_structure.view', async () => (await import('@/features/academics/ClassPage')).ClassPage),
                later('/subjects', 'academic_structure.view', async () => (await import('@/features/academics/SubjectsPage')).SubjectsPage),
                later('/academic-years', 'academic_structure.view', async () => (await import('@/features/academics/YearsPage')).YearsPage),
                later('/holidays', 'academic_structure.view', async () => (await import('@/features/academics/HolidaysPage')).HolidaysPage),
                later('/school', 'school.view', async () => (await import('@/features/school/ProfilePage')).ProfilePage),
                later('/settings', 'school.settings.view', async () => (await import('@/features/school/SettingsPage')).SettingsPage),
                later('/branches', 'branch.view', async () => (await import('@/features/school/BranchesPage')).BranchesPage),
                later('/subscription', 'subscription.view', async () => (await import('@/features/school/SubscriptionPage')).SubscriptionPage),
                later('/support', 'support_ticket.view', async () => (await import('@/features/school/SupportPage')).SupportPage),
                later('/audit', 'audit.view', async () => (await import('@/features/school/AuditPage')).SchoolAuditPage),
                later('/people', 'member.view', async () => (await import('@/features/people/PeoplePage')).PeoplePage),
                later('/roles', 'role.view', async () => (await import('@/features/people/RolesPage')).RolesPage),
                later('/roles/new', 'role.manage', async () => (await import('@/features/people/RolePage')).NewRolePage),
                later('/roles/:id', 'role.view', async () => (await import('@/features/people/RolePage')).RolePage),
              ],
            },
            {
              path: '/platform',
              element: <NeedsPlatform />,
              children: [
                later('', 'platform.dashboard', async () => (await import('@/features/platform/OverviewPage')).OverviewPage),
                later('schools', 'platform.schools.view', async () => (await import('@/features/platform/SchoolsPage')).SchoolsPage),
                later('schools/new', 'platform.schools.create', async () => (await import('@/features/platform/OnboardPage')).OnboardPage),
                later('schools/:id', 'platform.schools.view', async () => (await import('@/features/platform/SchoolPage')).SchoolPage),
                later('subscriptions', 'platform.subscriptions.view', async () => (await import('@/features/platform/SubscriptionsPage')).SubscriptionsPage),
                later('plans', 'platform.plans.view', async () => (await import('@/features/platform/PlansPage')).PlansPage),
                later('support-access', 'platform.support.grant', async () => (await import('@/features/platform/SupportAccessPage')).SupportAccessPage),
                later('tickets', 'platform.tickets.view', async () => (await import('@/features/platform/TicketsPage')).TicketsPage),
                later('audit', 'platform.audit.view', async () => (await import('@/features/school/AuditPage')).PlatformAuditPage),
                later('health', 'platform.health.view', async () => (await import('@/features/platform/HealthPage')).HealthPage),
              ],
            },
            { path: '*', element: <NotFound /> },
          ],
        },
      ],
    },
  ],
}];

export const router = createBrowserRouter(routes);
