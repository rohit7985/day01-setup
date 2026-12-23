import { MutationCache, QueryCache, QueryClient } from '@tanstack/react-query';
import { toast } from 'sonner';
import i18n from '@/shared/i18n';
import { ApiError, setActiveSchool } from './client';
import type { Me } from './types';

const ACCESS_CHANGED = ['no-active-school', 'school-suspended', 'mfa-setup-required', 'support-grant-expired'];

/** When the server says our idea of who is signed in, or where, is out of date, ask again. */
function onError(error: Error): void {
  if (!(error instanceof ApiError)) return;
  if (error.status === 401 && error.code === 'unauthenticated') {
    queryClient.setQueryData(['me'], adoptSession(null));
  } else if (error.code === 'tenant-mismatch') {
    toast.warning(i18n.t('errors.schoolChanged'), { id: 'school-changed' });
    void refreshSession();
  } else if (ACCESS_CHANGED.includes(error.code)) {
    void queryClient.invalidateQueries({ queryKey: ['me'] });
  }
}

export const queryClient = new QueryClient({
  queryCache: new QueryCache({ onError }),
  mutationCache: new MutationCache({ onError }),
  defaultOptions: {
    queries: {
      staleTime: 15_000,
      retry: (count, error) => count < 2 && error instanceof ApiError && (error.status === 0 || error.status >= 502),
    },
  },
});

let shownContext: string | null = null;

/**
 * Take on who is signed in and which school is active. When either changed (here or in another tab)
 * everything read before is dropped, so one school's data can never appear under another's name.
 */
export function adoptSession(me: Me | null): Me | null {
  const context = me === null ? 'signed-out' : `${me.user.id}:${me.active_school?.school.id ?? '-'}:${me.active_school?.support_expires_at ?? '-'}`;
  setActiveSchool(me?.active_school?.school.id ?? null);
  if (shownContext !== null && shownContext !== context) {
    queryClient.removeQueries({ predicate: (query) => query.queryKey[0] !== 'me' });
  }
  shownContext = context;
  return me;
}

export async function refreshSession(): Promise<void> {
  await queryClient.invalidateQueries({ queryKey: ['me'] });
}
