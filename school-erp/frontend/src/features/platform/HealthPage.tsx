import { CircleAlert, CircleCheck, RefreshCw } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useData } from '@/shared/api/hooks';
import { Button } from '@/shared/ui/button';
import { Page } from '@/shared/ui/page';
import { Loaded } from '@/shared/ui/states';
import { Badge, Card, Notice } from '@/shared/ui/surface';

const names = ['database', 'cache', 'storage', 'queue', 'scheduler'] as const;
interface Health { ok: boolean; checks: Record<(typeof names)[number], { ok: boolean; latency_ms: number; detail: string | null }> }

export function HealthPage() {
  const { t } = useTranslation();
  const query = useData<Health>('/platform/health');
  return (
    <Page title={t('nav.health')} purpose={t('health.purpose')} action={<Button variant="secondary" busy={query.isFetching} onClick={() => void query.refetch()}><RefreshCw aria-hidden />{t('health.check')}</Button>}>
      <Loaded query={query}>
        {({ ok, checks }) => (
          <>
            <Notice role="status" tone={ok ? 'green' : 'red'} icon={ok ? CircleCheck : CircleAlert}>{t(ok ? 'health.ok' : 'health.bad')}</Notice>
            <Card>
              <ul className="divide-y divide-line">
                {names.map((name) => (
                  <li key={name} className="flex flex-wrap items-center gap-x-4 gap-y-1 py-3">
                    <div className="flex-1"><p className="font-medium">{t(`health.${name}`)}</p>{checks[name].detail && <p className="text-sm text-muted">{checks[name].detail}</p>}</div>
                    <span className="text-sm text-muted tabular-nums">{t('health.latency', { ms: checks[name].latency_ms })}</span>
                    <Badge tone={checks[name].ok ? 'green' : 'red'}>{t(checks[name].ok ? 'health.working' : 'health.failing')}</Badge>
                  </li>
                ))}
              </ul>
            </Card>
          </>
        )}
      </Loaded>
    </Page>
  );
}
