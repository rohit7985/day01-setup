import { useEffect, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Preferences } from '@/app/Preferences';

export function AuthLayout({ title, intro, children }: { title: string; intro?: ReactNode; children: ReactNode }) {
  const { t } = useTranslation();
  useEffect(() => { document.title = `${title} · ${t('app.name')}`; }, [title, t]);
  return (
    <div className="grid min-h-dvh lg:grid-cols-[minmax(20rem,5fr)_7fr]">
      <header className="on-board flex items-center gap-3 bg-board px-5 py-4 text-chalk lg:flex-col lg:items-start lg:justify-between lg:p-12">
        <div className="flex items-center gap-3"><img src="/favicon.svg" alt="" width={40} height={40} className="rounded-lg border border-chalk-muted/40" /><span className="text-xl font-semibold">{t('app.name')}</span></div>
        <div className="hidden lg:block">
          <p className="max-w-sm text-4xl leading-tight font-semibold text-balance">{t('app.tagline')}</p>
          <div className="mt-6 h-1 w-20 rounded-full bg-marigold" />
        </div>
        <span className="hidden lg:block" />
      </header>
      <div className="flex flex-col">
        <nav aria-label={t('app.preferences')} className="flex justify-end p-3"><Preferences /></nav>
        <main className="mx-auto w-full max-w-md flex-1 px-5 pt-4 pb-12 lg:pt-[12vh]">
          <h1 className="text-3xl">{title}</h1>
          {intro && <div className="mt-2 text-muted">{intro}</div>}
          <div className="mt-6">{children}</div>
        </main>
      </div>
    </div>
  );
}
