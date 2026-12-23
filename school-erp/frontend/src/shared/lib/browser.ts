import { useSyncExternalStore } from 'react';

export function useMediaQuery(query: string): boolean {
  return useSyncExternalStore((notify) => {
    const list = matchMedia(query);
    list.addEventListener('change', notify);
    return () => list.removeEventListener('change', notify);
  }, () => matchMedia(query).matches);
}

export function useOnline(): boolean {
  return useSyncExternalStore((notify) => {
    addEventListener('online', notify);
    addEventListener('offline', notify);
    return () => { removeEventListener('online', notify); removeEventListener('offline', notify); };
  }, () => navigator.onLine);
}

/** Storage can be blocked in private windows; a preference is never worth a crash. */
export const preference = {
  get(key: string): string | null { try { return localStorage.getItem(key); } catch { return null; } },
  set(key: string, value: string): void { try { localStorage.setItem(key, value); } catch { /* not remembered */ } },
};

const themeListeners = new Set<() => void>();
export function toggleTheme(): void {
  const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
  document.documentElement.dataset.theme = next;
  preference.set('erp.theme', next);
  themeListeners.forEach((notify) => notify());
}
export function useTheme(): 'light' | 'dark' {
  return useSyncExternalStore((notify) => { themeListeners.add(notify); return () => themeListeners.delete(notify); },
    () => (document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light'));
}

/** "Chrome · Windows" from a browser's own long description; other clients send a readable name, kept as is. */
export function deviceName(raw: string): string {
  if (!raw.startsWith('Mozilla/')) return raw;
  const first = (names: [RegExp, string][]) => names.find(([pattern]) => pattern.test(raw))?.[1];
  // Order matters: Edge, Opera and Samsung also say Chrome, Chrome also says Safari, Android also says Linux.
  const browser = first([[/Edg/, 'Edge'], [/OPR\//, 'Opera'], [/SamsungBrowser/, 'Samsung Internet'], [/Firefox|FxiOS/, 'Firefox'], [/Chrome|CriOS/, 'Chrome'], [/Safari/, 'Safari']]);
  const system = first([[/iPhone/, 'iPhone'], [/iPad/, 'iPad'], [/Android/, 'Android'], [/Windows/, 'Windows'], [/CrOS/, 'ChromeOS'], [/Mac OS/, 'Mac'], [/Linux/, 'Linux']]);
  return [browser, system].filter(Boolean).join(' · ') || raw;
}
