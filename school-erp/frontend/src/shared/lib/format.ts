import i18n from '@/shared/i18n';

const locale = () => (i18n.resolvedLanguage === 'hi' ? 'hi-IN-u-nu-latn' : 'en-IN');
const timeZone = 'Asia/Kolkata';

export const formatDate = (iso: string | null | undefined) =>
  iso ? new Intl.DateTimeFormat(locale(), { day: 'numeric', month: 'short', year: 'numeric', timeZone }).format(new Date(iso)) : '—';

export const formatDateTime = (iso: string | null | undefined) =>
  iso ? new Intl.DateTimeFormat(locale(), { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit', timeZone }).format(new Date(iso)) : '—';

export const formatNumber = (value: number) => new Intl.NumberFormat('en-IN').format(value);

/** Amounts arrive as decimal strings and are formatted as strings, so no digit passes through a float. */
export function formatMoney(amount: string): string {
  const [whole = '0', fraction = ''] = amount.split('.');
  return `₹${new Intl.NumberFormat('en-IN').format(BigInt(whole))}.${fraction.padEnd(2, '0').slice(0, 2)}`;
}

/** "2026-07" as "July 2026". */
export const formatMonth = (month: string) => new Intl.DateTimeFormat(locale(), { month: 'long', year: 'numeric', timeZone }).format(new Date(`${month}-15T00:00:00Z`));
