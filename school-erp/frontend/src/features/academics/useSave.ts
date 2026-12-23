import { useQueryClient } from '@tanstack/react-query';
import { toast } from 'sonner';
import { refreshPaths } from '@/shared/api/hooks';

/** After a form is stored: refresh what it changed, say so, close it. */
export function useSave(refresh: string[], onDone: () => void) {
  const client = useQueryClient();
  return async (message: string) => {
    await refreshPaths(client, refresh);
    toast.success(message);
    onDone();
  };
}
