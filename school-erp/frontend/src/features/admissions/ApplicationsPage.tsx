import { Plus } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import { useCanChange } from '@/features/auth/session';
import { useList, useListState } from '@/shared/api/hooks';
import { formatDate } from '@/shared/lib/format';
import { Button } from '@/shared/ui/button';
import { Page } from '@/shared/ui/page';
import { FilterSelect, ListView, SearchBox } from '@/shared/ui/table';
import { useLevels } from './fields';
import { StepPill } from './StepPill';
import { steps, type ApplicationRow } from './types';

export function ApplicationsPage() {
  const { t } = useTranslation();
  const change = useCanChange();
  const state = useListState(['status', 'level']);
  const query = useList<ApplicationRow>('/applications', state.params);
  const add = change('application.create') && <Button asChild><Link to="/applications/new"><Plus aria-hidden />{t('applications.add')}</Link></Button>;
  return (
    <Page title={t('nav.applications')} purpose={t('applications.purpose')} action={<div className="flex flex-wrap gap-2"><Button asChild variant="secondary"><Link to="/applications/papers">{t('papers.title')}</Link></Button>{add}</div>}>
      <ListView caption={t('nav.applications')} query={query} state={state} empty={{ title: t('applications.empty'), text: t('applications.emptyHint') }} filters={<>
        <SearchBox state={state} label={t('applications.search')} />
        <FilterSelect state={state} name="status" label={t('fields.status')} all={t('common.all')} options={steps.map((step) => [step, t(`applications.steps.${step}`)])} />
        <FilterSelect state={state} name="level" label={t('classes.class')} all={t('common.all')} options={useLevels()} />
      </>} columns={[
        { key: 'name', header: t('fields.name'), cell: (row) => <Link className="text-primary underline underline-offset-4" to={`/applications/${row.id}`}>{row.name}</Link> },
        { key: 'number', header: t('applications.number'), cell: (row) => row.application_no },
        { key: 'class', header: t('classes.class'), cell: (row) => <>{t('classes.level', { level: row.class_level })}<span className="block text-sm text-muted">{row.session}</span></> },
        { key: 'guardian', header: t('students.guardian'), cell: (row) => <>{row.guardian_name}<span className="block text-sm text-muted">{row.mobile}</span></> },
        { key: 'date', header: t('fields.created'), cell: (row) => formatDate(row.created_at) },
        { key: 'status', header: t('fields.status'), cell: (row) => <StepPill step={row.status} /> },
      ]} />
    </Page>
  );
}
