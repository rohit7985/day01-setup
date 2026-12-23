import type { TFunction } from 'i18next';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import { useCan } from '@/features/auth/session';
import { useData } from '@/shared/api/hooks';
import type { Subscription } from '@/shared/api/types';
import { formatDate, formatMoney, formatNumber } from '@/shared/lib/format';
import { Button } from '@/shared/ui/button';
import { Page } from '@/shared/ui/page';
import { Loaded } from '@/shared/ui/states';
import { StatusPill } from '@/shared/ui/status';
import { Badge, Card, Facts } from '@/shared/ui/surface';
import type { ModuleKey } from './modules';

export function SubscriptionPage() {
  const { t } = useTranslation();
  const can = useCan();
  const query = useData<{ subscription: Subscription; usage: { branches: number; students: number } }>('/subscription');
  return (
    <Page title={t('nav.subscription')} purpose={t('subscription.purpose')}
      action={can('support_ticket.create') && <Button asChild variant="secondary"><Link to="/support">{t('subscription.ask')}</Link></Button>}>
      <Loaded query={query}>
        {({ subscription, usage }) => (
          <div className="grid items-start gap-6 lg:grid-cols-2">
            <Card title={t('subscription.planTitle', { plan: subscription.plan.name })} actions={<StatusPill status={subscription.status} />}>
              <Facts items={subscriptionFacts(subscription, t)} />
            </Card>
            <Card title={t('subscription.limits')}>
              <Facts items={[
                [t('limits.branches'), t('subscription.used', { used: formatNumber(usage.branches), limit: limitText(subscription.plan.limits.branches, t) })],
                [t('limits.students'), t('subscription.used', { used: formatNumber(usage.students), limit: limitText(subscription.plan.limits.students, t) })],
                [t('limits.staff'), limitText(subscription.plan.limits.staff, t)],
              ]} />
            </Card>
            <Card title={t('subscription.modules')} description={t('subscription.modulesHint')} className="lg:col-span-2">
              <ul className="flex flex-wrap gap-2">{subscription.plan.modules.map((module) => <li key={module}><Badge>{t(`modules.${module as ModuleKey}`)}</Badge></li>)}</ul>
            </Card>
          </div>
        )}
      </Loaded>
    </Page>
  );
}

export const limitText = (limit: number | null | undefined, t: TFunction) => (limit == null ? t('subscription.unlimited') : formatNumber(limit));

export function subscriptionFacts(subscription: Subscription, t: TFunction): [string, React.ReactNode][] {
  return [
    [t('subscription.cycle'), t(`cycles.${subscription.billing_cycle}`)],
    [t('subscription.price'), subscription.price === null ? t('subscription.noPrice') : formatMoney(subscription.price)],
    [t('subscription.started'), formatDate(subscription.started_at)],
    ...(subscription.status === 'trial' ? [[t('subscription.trialEnds'), formatDate(subscription.trial_ends_at)] as [string, string]] : []),
    ...(subscription.current_period_end ? [[t('subscription.periodEnds'), formatDate(subscription.current_period_end)] as [string, string]] : []),
    ...(subscription.grace_ends_at ? [[t('subscription.graceEnds'), formatDate(subscription.grace_ends_at)] as [string, string]] : []),
  ];
}
