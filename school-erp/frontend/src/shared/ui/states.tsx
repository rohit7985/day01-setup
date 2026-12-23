import { CircleAlert, Inbox, ShieldOff, type LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { ApiError } from '@/shared/api/client';
import { cn } from '@/shared/lib/cn';
import { Button } from './button';

export function Skeleton({ className }: { className?: string }) {
  return <div className={cn('animate-pulse rounded-md bg-raised', className)} aria-hidden />;
}

export function Loading({ rows = 4 }: { rows?: number }) {
  const { t } = useTranslation();
  return (
    <div role="status" className="space-y-3">
      <span className="sr-only">{t('common.loading')}</span>
      {Array.from({ length: rows }, (_, i) => <Skeleton key={i} className="h-12" />)}
    </div>
  );
}

export function Message({ icon: Icon = Inbox, title, children, action, role }: { icon?: LucideIcon; title: string; children?: ReactNode; action?: ReactNode; role?: 'alert' }) {
  return (
    <div role={role} className="flex flex-col items-center gap-2 px-4 py-10 text-center">
      <Icon className="size-8 text-muted" strokeWidth={1.5} aria-hidden />
      <p className="text-lg font-semibold">{title}</p>
      {children && <div className="max-w-md text-muted">{children}</div>}
      {action && <div className="mt-2">{action}</div>}
    </div>
  );
}

export function Reference({ id }: { id: string | null }) {
  const { t } = useTranslation();
  if (!id) return null;
  return <p className="mt-2 text-sm">{t('errors.reference')} <code className="select-all break-all">{id}</code></p>;
}

export function Failure({ error, retry }: { error: Error; retry?: () => void }) {
  const { t } = useTranslation();
  const forbidden = error instanceof ApiError && error.status === 403;
  return (
    <Message role="alert" icon={forbidden ? ShieldOff : CircleAlert} title={t(forbidden ? 'errors.forbiddenTitle' : 'errors.loadTitle')}
      action={retry && !forbidden && <Button variant="secondary" onClick={retry}>{t('common.tryAgain')}</Button>}>
      {error.message}
      {error instanceof ApiError && !forbidden && <Reference id={error.correlationId} />}
    </Message>
  );
}

/** Loading, failed or ready: the same three states for every read. */
export function Loaded<T>({ query, rows, children }: {
  query: { data: T | undefined; error: Error | null; refetch: () => unknown }; rows?: number; children: (data: T) => ReactNode;
}) {
  if (query.data !== undefined) return children(query.data);
  if (query.error) return <Failure error={query.error} retry={() => void query.refetch()} />;
  return <Loading rows={rows} />;
}
