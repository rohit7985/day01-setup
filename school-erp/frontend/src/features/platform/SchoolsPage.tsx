import { Plus } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import { useList, useListState } from '@/shared/api/hooks';
import type { School } from '@/shared/api/types';
import { Button } from '@/shared/ui/button';
import { Page } from '@/shared/ui/page';
import { StatusPill } from '@/shared/ui/status';
import { FilterSelect, ListView, SearchBox } from '@/shared/ui/table';

export function SchoolsPage() {
  const { t } = useTranslation();
  const state = useListState(['status']);
  const query = useList<School>('/platform/schools', state.params);
  return (
    <Page title={t('nav.schools')} purpose={t('schools.purpose')} action={<Button asChild><Link to="/platform/schools/new"><Plus aria-hidden />{t('schools.onboard')}</Link></Button>}>
      <ListView caption={t('nav.schools')} query={query} state={state} empty={{ title: t('schools.empty'), text: t('schools.emptyHint') }}
        filters={<><SearchBox state={state} label={t('schools.search')} /><FilterSelect state={state} name="status" label={t('fields.status')} all={t('common.all')} options={(['onboarding', 'active', 'suspended'] as const).map((status) => [status, t(`status.${status}`)])} /></>}
        columns={[
          { key: 'name', header: t('fields.name'), cell: (school) => <Link to={`/platform/schools/${school.id}`} className="inline-flex min-h-11 items-center text-primary underline underline-offset-4 md:min-h-0">{school.name}</Link> },
          { key: 'code', header: t('schools.code'), cell: (school) => school.code },
          { key: 'city', header: t('profile.city'), cell: (school) => school.city ?? '—' },
          { key: 'status', header: t('fields.status'), cell: (school) => <StatusPill status={school.status} /> },
        ]} />
    </Page>
  );
}
