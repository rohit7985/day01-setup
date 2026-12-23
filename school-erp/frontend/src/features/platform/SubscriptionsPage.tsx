import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import { useList, useListState } from '@/shared/api/hooks';
import type { Subscription } from '@/shared/api/types';
import { formatDate, formatMoney } from '@/shared/lib/format';
import { Page } from '@/shared/ui/page';
import { StatusPill } from '@/shared/ui/status';
import { FilterSelect, ListView } from '@/shared/ui/table';

export function SubscriptionsPage() {
  const { t } = useTranslation();
  const state = useListState(['status']);
  const query = useList<Subscription>('/platform/subscriptions', state.params);
  return (
    <Page title={t('nav.subscriptions')} purpose={t('subscriptions.purpose')}>
      <ListView caption={t('nav.subscriptions')} query={query} state={state} empty={{ title: t('subscriptions.empty'), text: t('schools.emptyHint') }}
        filters={<FilterSelect state={state} name="status" label={t('fields.status')} all={t('common.all')} options={(['trial', 'active', 'past_due', 'expired', 'suspended'] as const).map((status) => [status, t(`status.${status}`)])} />}
        columns={[
          { key: 'school', header: t('schools.one'), cell: (row) => <Link to={`/platform/schools/${row.school_id}`} className="inline-flex min-h-11 items-center text-primary underline underline-offset-4 md:min-h-0">{row.school?.name}</Link> },
          { key: 'plan', header: t('dashboard.plan'), cell: (row) => row.plan.name },
          { key: 'status', header: t('fields.status'), cell: (row) => <StatusPill status={row.status} /> },
          { key: 'ends', header: t('subscriptions.ends'), cell: (row) => formatDate(row.status === 'trial' ? row.trial_ends_at : row.current_period_end) },
          { key: 'price', header: t('subscription.price'), align: 'right', cell: (row) => (row.price === null ? '—' : `${formatMoney(row.price)} · ${t(`cycles.${row.billing_cycle}`)}`) },
        ]} />
    </Page>
  );
}
