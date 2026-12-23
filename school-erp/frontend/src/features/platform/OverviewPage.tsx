import { useTranslation } from 'react-i18next';
import { Bar, BarChart, LabelList, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { Tile } from '@/features/dashboard/DashboardPage';
import { useData } from '@/shared/api/hooks';
import type { SchoolStatus, SubscriptionStatus } from '@/shared/api/types';
import { formatMoney, formatNumber } from '@/shared/lib/format';
import { Page } from '@/shared/ui/page';
import { Loaded } from '@/shared/ui/states';
import { Card } from '@/shared/ui/surface';

interface Overview {
  schools: { total: number; by_status: Record<SchoolStatus, number> }; subscriptions: Record<SubscriptionStatus, number>;
  trials_ending_soon: number; members: number; monthly_recurring_revenue: string; subscriptions_without_price: number; open_tickets: number;
}

export function OverviewPage() {
  const { t } = useTranslation();
  const query = useData<Overview>('/platform/dashboard');
  return (
    <Page title={t('nav.overview')} purpose={t('overview.purpose')}>
      <Loaded query={query}>
        {(data) => (
          <div className="space-y-6">
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
              <Tile to="/platform/schools" label={t('nav.schools')} value={formatNumber(data.schools.total)} note={t('overview.schoolsNote', { active: data.schools.by_status.active, onboarding: data.schools.by_status.onboarding })} />
              <Tile to="/platform/subscriptions?status=trial&sort=trial_ends_at" label={t('overview.trials')} value={formatNumber(data.trials_ending_soon)} note={t('overview.trialsNote')} />
              <Tile to="/platform/tickets?status=open" label={t('overview.tickets')} value={formatNumber(data.open_tickets)} />
              <Tile to="/platform/subscriptions?status=active" label={t('overview.mrr')} value={formatMoney(data.monthly_recurring_revenue)}
                note={data.subscriptions_without_price > 0 ? t('overview.unpriced', { count: data.subscriptions_without_price }) : undefined} />
            </div>
            <Card title={t('overview.chart')} description={t('overview.members', { value: formatNumber(data.members) })}><StatusChart counts={data.subscriptions} /></Card>
          </div>
        )}
      </Loaded>
    </Page>
  );
}

const order: SubscriptionStatus[] = ['trial', 'active', 'past_due', 'expired', 'suspended'];

/** One measure across five states: one hue, a number at each bar's end, and the same numbers as a table for screen readers. */
function StatusChart({ counts }: { counts: Overview['subscriptions'] }) {
  const { t } = useTranslation();
  const rows = order.map((status) => ({ name: t(`status.${status}`), value: counts[status] }));
  const ink = { fill: 'var(--c-ink)', fontSize: 14 };
  return (
    <figure>
      <div aria-hidden className="h-60">
        <ResponsiveContainer width="100%" height="100%">
          <BarChart data={rows} layout="vertical" margin={{ left: 0, right: 40, top: 0, bottom: 0 }} accessibilityLayer={false}>
            <XAxis type="number" hide allowDecimals={false} domain={[0, (max: number) => Math.max(1, max)]} />
            <YAxis type="category" dataKey="name" width={112} axisLine={{ stroke: 'var(--c-line)' }} tickLine={false} tick={ink} />
            <Tooltip cursor={{ fill: 'var(--c-raised)' }} formatter={(value) => [formatNumber(Number(value)), t('overview.count')]}
              contentStyle={{ background: 'var(--c-surface)', border: '1px solid var(--c-line)', borderRadius: 8, color: 'var(--c-ink)' }} itemStyle={{ color: 'var(--c-ink)' }} />
            <Bar dataKey="value" fill="var(--c-series)" barSize={20} radius={[0, 4, 4, 0]} isAnimationActive={false}><LabelList dataKey="value" position="right" {...ink} /></Bar>
          </BarChart>
        </ResponsiveContainer>
      </div>
      <table className="sr-only">
        <caption>{t('overview.chart')}</caption>
        <thead><tr><th scope="col">{t('fields.status')}</th><th scope="col">{t('overview.count')}</th></tr></thead>
        <tbody>{rows.map((row) => <tr key={row.name}><th scope="row">{row.name}</th><td>{row.value}</td></tr>)}</tbody>
      </table>
    </figure>
  );
}
