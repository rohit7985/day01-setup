import i18n from 'i18next';
import { initReactI18next } from 'react-i18next';
import { z } from 'zod';
import type { Locale } from '@/shared/api/types';
import { preference } from '@/shared/lib/browser';
import en from './en.json';
import hi from './hi.json';

const stored = preference.get('erp.locale');
const initial: Locale = stored === 'hi' || (stored === null && navigator.language.startsWith('hi')) ? 'hi' : 'en';

void i18n.use(initReactI18next).init({
  resources: { en: { translation: en }, hi: { translation: hi } },
  lng: initial, fallbackLng: 'en', supportedLngs: ['en', 'hi'], interpolation: { escapeValue: false },
});

function syncDocument(): void {
  document.documentElement.lang = i18n.resolvedLanguage ?? 'en';
}
i18n.on('languageChanged', syncDocument);
syncDocument();

export async function setLocale(locale: Locale): Promise<void> {
  preference.set('erp.locale', locale);
  if (i18n.resolvedLanguage !== locale) await i18n.changeLanguage(locale);
}

// One place turns every form-check failure into a sentence, in the current language.
z.config({
  customError: (issue) => {
    if (issue.code === 'too_small') {
      if (issue.origin === 'string') return Number(issue.minimum) <= 1 ? i18n.t('validation.required') : i18n.t('validation.minLength', { count: Number(issue.minimum) });
      if (issue.origin === 'array') return i18n.t('validation.chooseOne');
      return i18n.t('validation.min', { value: Number(issue.minimum) });
    }
    if (issue.code === 'too_big') {
      return issue.origin === 'string' ? i18n.t('validation.maxLength', { count: Number(issue.maximum) }) : i18n.t('validation.max', { value: Number(issue.maximum) });
    }
    if (issue.code === 'invalid_format' && issue.format === 'email') return i18n.t('validation.email');
    if (issue.code === 'invalid_format' && issue.format === 'url') return i18n.t('validation.url');
    return i18n.t('validation.invalid');
  },
});

export default i18n;
