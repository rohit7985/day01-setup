import { useQuery } from '@tanstack/react-query';
import { useCallback } from 'react';
import { api, ApiError } from '@/shared/api/client';
import { useAction } from '@/shared/api/hooks';
import { adoptSession, queryClient } from '@/shared/api/queryClient';
import type { ActiveSchool, Me } from '@/shared/api/types';
import { setLocale } from '@/shared/i18n';

/** Who is signed in; null when nobody is. */
export function useMe() {
  return useQuery({
    queryKey: ['me'],
    queryFn: async (): Promise<Me | null> => {
      try {
        const me = adoptSession((await api.get<{ data: Me }>('/auth/me')).data);
        const locale = me?.user.locale ?? me?.active_school?.default_locale;
        if (locale) await setLocale(locale);
        return me;
      } catch (error) {
        if (error instanceof ApiError && error.status === 401) return adoptSession(null);
        throw error;
      }
    },
    staleTime: 60_000,
    refetchOnWindowFocus: 'always',
  });
}

/** For screens behind the sign-in guard. */
export function useSession(): Me {
  const { data } = useMe();
  if (!data) throw new Error('useSession needs a signed-in person');
  return data;
}

export function useSchool(): ActiveSchool {
  const { active_school: active } = useSession();
  if (!active) throw new Error('useSchool needs an active school');
  return active;
}

/** Hides what the person cannot do. The server checks every request itself (SEC-Z-6). */
export function useCan(): (permission: string) => boolean {
  const { active_school: active, platform_permissions: platform } = useSession();
  return useCallback((permission) => (permission.startsWith('platform.') ? platform : active?.permissions ?? []).includes(permission), [active, platform]);
}

/** Changing something also needs a live subscription. */
export function useCanChange(): (permission: string) => boolean {
  const can = useCan();
  const { active_school: active } = useSession();
  return (permission) => can(permission) && active?.writable === true;
}

export const useSwitchSchool = (onDone: () => void) => useAction((schoolId: number) => api.post<{ data: Me }>('/auth/switch-tenant', { school_id: schoolId }), {
  onDone: ({ data }) => { queryClient.setQueryData(['me'], adoptSession(data)); onDone(); },
});

export const useSignOut = (everywhere = false) => useAction(() => api.post(everywhere ? '/auth/logout-all' : '/auth/logout'), {
  onDone: () => { queryClient.setQueryData(['me'], adoptSession(null)); },
});
