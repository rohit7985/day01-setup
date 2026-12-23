import { keepPreviousData, useMutation, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';
import { useSearchParams } from 'react-router-dom';
import { toast } from 'sonner';
import { api, ApiError } from './client';
import type { Page } from './types';

/** One record or a short list: unwraps `data`. */
export function useData<T>(path: string, enabled = true) {
  return useQuery({ queryKey: [path], queryFn: async () => (await api.get<{ data: T }>(path)).data, enabled });
}

/** Marks everything read from these addresses as out of date, whatever filters or record followed the address. */
export function refreshPaths(client: QueryClient, paths: readonly string[]) {
  return client.invalidateQueries({
    predicate: ({ queryKey: [key] }) => typeof key === 'string' && paths.some((path) => key === path || key.startsWith(`${path}?`) || key.startsWith(`${path}/`)),
  });
}

/** Page, search and filters live in the address bar, so Back, refresh and shared links work. */
export function useListState(filterNames: readonly string[] = []) {
  const [search, setSearch] = useSearchParams();
  const set = (changes: Record<string, string>) => setSearch((current) => {
    const next = new URLSearchParams(current);
    if (!('page' in changes)) next.delete('page');
    for (const [key, value] of Object.entries(changes)) {
      if (value === '') next.delete(key); else next.set(key, value);
    }
    return next;
  }, { replace: !('page' in changes) });
  const params: Record<string, string> = {};
  for (const key of ['page', 'q', 'sort']) if (search.get(key)) params[key] = search.get(key)!;
  for (const key of filterNames) if (search.get(key)) params[`filter[${key}]`] = search.get(key)!;
  return { params, get: (key: string) => search.get(key) ?? '', set, filtered: Object.keys(params).some((key) => key !== 'page' && key !== 'sort') };
}

export function useList<T>(path: string, params: Record<string, string>) {
  return useQuery({ queryKey: [path, params], queryFn: () => api.get<Page<T>>(path, params), placeholderData: keepPreviousData });
}

/** A button action: says what happened, refreshes the lists it touched, explains failures. */
export function useAction<V = void, R = unknown>(run: (input: V) => Promise<R>, options: {
  success?: string; refresh?: string[]; onDone?: (result: R, input: V) => void;
} = {}) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: run,
    onSuccess: async (result, input) => {
      await refreshPaths(client, options.refresh ?? []);
      if (options.success) toast.success(options.success);
      options.onDone?.(result, input);
    },
    onError: (error) => {
      const text = error instanceof ApiError && Object.keys(error.errors).length > 0 ? Object.values(error.errors).flat().join(' ') : error.message;
      toast.error(text);
    },
  });
}
