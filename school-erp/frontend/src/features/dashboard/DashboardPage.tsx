import { CircleCheck, Circle, ArrowRight } from 'lucide-react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import type { Step } from '@/features/admissions/types';
import { SectionTable } from '@/features/attendance/AttendancePage';
import type { Overview } from '@/features/attendance/types';
import { useCan, useCanChange, useSchool, useSession } from '@/features/auth/session';
import { api } from '@/shared/api/client';
import { useAction, useData } from '@/shared/api/hooks';
import { refreshSession } from '@/shared/api/queryClient';
import type { SetupState, Subscription } from '@/shared/api/types';
import { formatDate, formatNumber } from '@/shared/lib/format';
import { Button } from '@/shared/ui/button';
import { Page } from '@/shared/ui/page';
import { Loaded, Message } from '@/shared/ui/states';
import { StatusPill } from '@/shared/ui/status';
import { Card } from '@/shared/ui/surface';

interface Dashboard {
  members?: { active: number; suspended: number; pending_invitations: number }; branches?: number; subscription?: Subscription; setup?: SetupState;
  students?: number; attendance?: Overview; corrections?: number; follow_ups?: number; applications?: Partial<Record<Step, number>>;
}

export function DashboardPage() {
  const { t } = useTranslation();
  const { user } = useSession();
  const { school } = useSchool();
  const query = useData<Dashboard>('/dashboard');
  return (
    <Page title={t('dashboard.title', { name: user.name })} purpose={school.name}>
      <Loaded query={query}>
        {(data) => Object.keys(data).length === 0 ? <Card><Message title={t('dashboard.emptyTitle')}>{t('dashboard.empty')}</Message></Card> : (
          <div className="space-y-6">
            {data.setup && !data.setup.completed && <SetupChecklist setup={data.setup} />}
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
              {data.students !== undefined && <Tile to="/students" label={t('nav.students')} value={formatNumber(data.students)} />}
              {data.attendance && data.attendance.sections.length > 0 && data.attendance.state === 'open' && <Tile to="/attendance" label={t('dashboard.presentToday')} value={presentText(data.attendance)} note={toMark(data.attendance) > 0 ? t('dashboard.toMark', { count: toMark(data.attendance) }) : t('dashboard.allMarked')} />}
              {data.applications && <Tile to="/applications" label={t('dashboard.openApplications')} value={formatNumber(Object.values(data.applications).reduce((total, count) => total + count, 0))} note={(data.applications.approved ?? 0) > 0 ? t('dashboard.toEnrol', { count: data.applications.approved }) : undefined} />}
              {data.follow_ups !== undefined && <Tile to="/enquiries?due=1" label={t('dashboard.followUps')} value={formatNumber(data.follow_ups)} />}
              {data.corrections !== undefined && data.corrections > 0 && <Tile to="/attendance/corrections?status=pending" label={t('dashboard.corrections')} value={formatNumber(data.corrections)} />}
              {data.members && <Tile to="/people" label={t('dashboard.members')} value={formatNumber(data.members.active)} note={data.members.suspended > 0 ? t('dashboard.suspended', { count: data.members.suspended }) : undefined} />}
              {data.members && <Tile to="/people?tab=invitations" label={t('dashboard.invitations')} value={formatNumber(data.members.pending_invitations)} note={data.members.pending_invitations > 0 ? t('dashboard.invitationsNote') : undefined} />}
              {data.branches !== undefined && <Tile to="/branches" label={t('dashboard.branches')} value={formatNumber(data.branches)} />}
              {data.subscription && <Tile to="/subscription" label={t('dashboard.plan')} value={data.subscription.plan.name}
                note={<span className="flex flex-wrap items-center gap-2"><StatusPill status={data.subscription.status} />{data.subscription.status === 'trial' && t('dashboard.trialEnds', { date: formatDate(data.subscription.trial_ends_at) })}</span>} />}
            </div>
            {data.attendance && data.attendance.sections.length > 0 && (
              <section className="space-y-3" aria-labelledby="today">
                <h2 id="today" className="text-xl">{t('dashboard.today')}</h2>
                {data.attendance.state === 'open' ? <SectionTable data={data.attendance} /> : <p className="text-muted">{t(`attendance.states.${data.attendance.state}`)}</p>}
              </section>
            )}
          </div>
        )}
      </Loaded>
    </Page>
  );
}

const toMark = ({ sections }: Overview) => sections.filter((row) => row.marked < row.students).length;
/** Everyone who came at all, out of those marked so far. */
const presentText = ({ sections }: Overview) => {
  const marked = sections.reduce((total, row) => total + row.marked, 0);
  const came = sections.reduce((total, { counts }) => total + (counts.present ?? 0) + (counts.late ?? 0) + (counts.half_day ?? 0), 0);
  return marked === 0 ? '—' : `${formatNumber(came)} / ${formatNumber(marked)}`;
};

export function Tile({ to, label, value, note }: { to: string; label: string; value: string; note?: ReactNode }) {
  return (
    <Link to={to} className="group flex flex-col rounded-xl border border-line bg-surface p-5 hover:border-primary">
      <span className="flex items-center justify-between text-muted">{label}<ArrowRight className="size-4 opacity-0 transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100" aria-hidden /></span>
      <span className="mt-1 text-3xl leading-tight font-semibold">{value}</span>
      {note && <span className="mt-2 text-sm text-muted">{note}</span>}
    </Link>
  );
}

const stepLinks = { profile: '/school', settings: '/settings', logo: '/school#branding', team: '/people', academics: '/academic-years' } as const;

function SetupChecklist({ setup }: { setup: SetupState }) {
  const { t } = useTranslation();
  const can = useCan();
  const change = useCanChange();
  const complete = useAction(() => api.post('/school/setup/complete'), { success: t('setup.completed'), refresh: ['/dashboard'], onDone: () => void refreshSession() });
  const done = setup.steps.filter((step) => step.done).length;
  return (
    <Card title={t('setup.title')} description={t('setup.intro')} actions={<p className="font-medium">{t('setup.progress', { done, total: setup.steps.length })}</p>}>
      <ul className="divide-y divide-line">
        {setup.steps.map((step) => (
          <li key={step.key} className="flex flex-wrap items-center gap-3 py-3">
            {step.done ? <CircleCheck className="size-6 text-green" aria-hidden /> : <Circle className="size-6 text-muted" aria-hidden />}
            <div className="min-w-0 flex-1">
              <p className="font-medium">{t(`setup.${step.key}`)}{!step.required && <span className="font-normal text-muted"> {t('common.optional')}</span>}</p>
              <p className="text-sm text-muted">{t(`setup.${step.key}Hint`)}</p>
            </div>
            {step.done ? <span className="text-sm text-green">{t('setup.done')}</span>
              : <Button asChild variant="secondary" size="sm"><Link to={stepLinks[step.key]}>{t(`setup.${step.key}Action`)}</Link></Button>}
          </li>
        ))}
      </ul>
      {can('school.update') && (
        <div className="mt-4 flex flex-wrap items-center gap-3">
          <Button disabled={!setup.ready || !change('school.update')} busy={complete.isPending} onClick={() => complete.mutate()}>{t('setup.finish')}</Button>
          {!setup.ready && <p className="text-sm text-muted">{t('setup.notReady')}</p>}
        </div>
      )}
    </Card>
  );
}
