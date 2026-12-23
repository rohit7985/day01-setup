import { ChevronLeft } from 'lucide-react';
import { useEffect, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';

export function Page({ title, purpose, action, back, children }: {
  title: string; purpose?: string; action?: ReactNode; back?: { to: string; label: string }; children: ReactNode;
}) {
  const { t } = useTranslation();
  useEffect(() => { document.title = `${title} · ${t('app.name')}`; }, [title, t]);
  return (
    <div className="space-y-6">
      <header>
        {back && <Link to={back.to} className="mb-1 -ml-1 inline-flex min-h-11 items-center gap-1 text-sm font-medium text-primary hover:underline md:min-h-8"><ChevronLeft className="size-4" aria-hidden />{back.label}</Link>}
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div className="min-w-0">
            <h1 className="text-2xl leading-tight break-words sm:text-3xl">{title}</h1>
            {purpose && <p className="mt-1 max-w-prose text-muted">{purpose}</p>}
          </div>
          {action}
        </div>
      </header>
      {children}
    </div>
  );
}
