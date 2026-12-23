import { useTranslation } from 'react-i18next';
import { Toaster } from 'sonner';
import { useTheme } from '@/shared/lib/browser';

export function Toasts() {
  const { t } = useTranslation();
  return <Toaster theme={useTheme()} position="bottom-right" closeButton containerAriaLabel={t('common.notifications')}
    toastOptions={{ duration: 6000, style: { fontFamily: 'inherit', fontSize: '1rem', background: 'var(--c-surface)', color: 'var(--c-ink)', border: '1px solid var(--c-line)' } }} />;
}
