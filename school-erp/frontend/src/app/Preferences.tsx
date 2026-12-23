import { Languages, Moon, Sun } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useMe } from '@/features/auth/session';
import { api } from '@/shared/api/client';
import { queryClient } from '@/shared/api/queryClient';
import type { Locale, Me } from '@/shared/api/types';
import { setLocale } from '@/shared/i18n';
import { toggleTheme, useTheme } from '@/shared/lib/browser';
import { Button } from '@/shared/ui/button';

export function Preferences() {
  const { t, i18n } = useTranslation();
  const theme = useTheme();
  const { data: me } = useMe();
  const other: Locale = i18n.resolvedLanguage === 'hi' ? 'en' : 'hi';

  const switchLanguage = async () => {
    await setLocale(other);
    if (!me) return;
    queryClient.setQueryData<Me | null>(['me'], (current) => current && { ...current, user: { ...current.user, locale: other } });
    // Remembered for other devices and emails. The screen has already changed, so a failure needs no message.
    await api.patch('/auth/profile', { locale: other }).catch(() => undefined);
    // Role names and server texts follow the language.
    await queryClient.invalidateQueries({ predicate: (query) => query.queryKey[0] !== 'me' });
  };

  return (
    <div className="flex items-center">
      <Button variant="ghost" size="sm" onClick={() => void switchLanguage()} aria-label={t('app.switchLanguage')}>
        <Languages aria-hidden />{/* System font: one word should not download the whole Devanagari font. */}<span lang={other} className="font-[system-ui]">{t('app.otherLanguage')}</span>
      </Button>
      <Button variant="ghost" size="icon" onClick={toggleTheme} aria-label={t(theme === 'dark' ? 'app.useLight' : 'app.useDark')}>
        {theme === 'dark' ? <Sun aria-hidden /> : <Moon aria-hidden />}
      </Button>
    </div>
  );
}
