import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, Navigate, Outlet, useLocation } from 'react-router-dom';
import { useCan, useMe, useSession } from '@/features/auth/session';
import type { Me } from '@/shared/api/types';
import { Button } from '@/shared/ui/button';
import { Page } from '@/shared/ui/page';
import { Failure, Loading } from '@/shared/ui/states';

export function homeOf(me: Me): string {
  if (me.mfa_setup_required) return '/setup-mfa';
  if (me.active_school?.usable) return '/dashboard';
  if (me.is_platform_admin) return '/platform';
  return '/choose-school';
}

export function SignedIn() {
  const me = useMe();
  const location = useLocation();
  if (me.data) {
    if (me.data.mfa_setup_required && location.pathname !== '/setup-mfa') return <Navigate to="/setup-mfa" replace />;
    return <Outlet />;
  }
  if (me.data === null) {
    const from = location.pathname + location.search;
    return <Navigate to={from === '/' ? '/login' : `/login?next=${encodeURIComponent(from)}`} replace />;
  }
  if (me.error) return <main className="mx-auto max-w-xl p-6"><Failure error={me.error} retry={() => void me.refetch()} /></main>;
  return <main className="mx-auto max-w-xl p-6"><Loading /></main>;
}

export function Home() {
  return <Navigate to={homeOf(useSession())} replace />;
}

export function NeedsSchool() {
  return useSession().active_school?.usable ? <Outlet /> : <Navigate to="/choose-school" replace />;
}

export function NeedsPlatform() {
  return useSession().is_platform_admin ? <Outlet /> : <Navigate to="/" replace />;
}

export function Allowed({ permission, children }: { permission: string; children: ReactNode }) {
  const { t } = useTranslation();
  return useCan()(permission) ? children : <Page title={t('errors.forbiddenTitle')} purpose={t('errors.forbiddenHint')}><Button asChild><Link to="/">{t('errors.goHome')}</Link></Button></Page>;
}
