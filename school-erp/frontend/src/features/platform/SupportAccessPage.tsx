import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { useSession } from '@/features/auth/session';
import { permissionLabel } from '@/features/people/permissions';
import { api } from '@/shared/api/client';
import { useAction, useList, useListState } from '@/shared/api/hooks';
import { refreshSession } from '@/shared/api/queryClient';
import type { SupportGrant } from '@/shared/api/types';
import { formatDateTime } from '@/shared/lib/format';
import { Button } from '@/shared/ui/button';
import { Page } from '@/shared/ui/page';
import { Badge } from '@/shared/ui/surface';
import { ListView } from '@/shared/ui/table';

const path = '/platform/support-access-grants';

/** Points this session at the school the grant is for, then opens it read-only. */
export const useStartSupport = (onDone: () => void) => useAction(async (id: number) => {
  await api.post(`${path}/${id}/activate`);
  await refreshSession();
}, { refresh: [path], onDone });

export function SupportAccessPage() {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const { active_school: active, user } = useSession();
  const state = useListState();
  const query = useList<SupportGrant>(path, state.params);
  const start = useStartSupport(() => void navigate('/dashboard'));
  const end = useAction(async (id: number) => { await api.delete(`${path}/${id}`); await refreshSession(); }, { success: t('supportAccess.ended'), refresh: [path] });
  return (
    <Page title={t('nav.supportAccess')} purpose={t('supportAccess.purpose')}>
      <ListView caption={t('nav.supportAccess')} query={query} state={state} empty={{ title: t('supportAccess.empty'), text: t('supportAccess.emptyHint') }} columns={[
        { key: 'school', header: t('schools.one'), cell: (grant) => grant.school.name },
        { key: 'who', header: t('supportAccess.who'), cell: (grant) => grant.granted_to },
        { key: 'reason', header: t('supportAccess.reason'), cell: (grant) => <>{grant.justification}<span className="block text-sm text-muted">{grant.permissions.map(permissionLabel).join(', ')}</span></> },
        { key: 'until', header: t('supportAccess.until'), cell: (grant) => <><Badge tone={grant.usable ? 'green' : 'slate'}>{t(grant.usable ? 'supportAccess.open' : 'supportAccess.closed')}</Badge><span className="block text-sm">{formatDateTime(grant.revoked_at ?? grant.expires_at)}</span></> },
        { key: 'actions', header: t('fields.actions'), align: 'right', cell: (grant) => grant.usable && (
          <span className="inline-flex flex-wrap justify-end gap-2">
            {grant.granted_to === user.name && !(active?.support_expires_at && active.school.id === grant.school.id) && <Button variant="secondary" size="sm" onClick={() => start.mutate(grant.id)}>{t('supportAccess.enter')}</Button>}
            <Button variant="secondary" size="sm" busy={end.isPending && end.variables === grant.id} aria-label={t('supportAccess.endNamed', { school: grant.school.name })} onClick={() => end.mutate(grant.id)}>{t('supportAccess.end')}</Button>
          </span>
        ) },
      ]} />
    </Page>
  );
}
