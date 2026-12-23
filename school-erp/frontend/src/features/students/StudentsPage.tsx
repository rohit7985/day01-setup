import { Download, FileUp, UserPlus } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import { useCan, useCanChange } from '@/features/auth/session';
import { api } from '@/shared/api/client';
import { useAction, useList, useListState } from '@/shared/api/hooks';
import { Button } from '@/shared/ui/button';
import { Page } from '@/shared/ui/page';
import { StatusPill } from '@/shared/ui/status';
import { FilterSelect, ListView, SearchBox } from '@/shared/ui/table';
import { useSections } from './fields';
import { leftStatuses, type StudentRow } from './types';

export function StudentsPage() {
  const { t } = useTranslation();
  const can = useCan();
  const change = useCanChange();
  const state = useListState(['section', 'status']);
  const query = useList<StudentRow>('/students', state.params);
  const sections = useSections(undefined, undefined, can('academic_structure.view'));
  const download = useAction(() => { return api.download('/students/export', { ...state.params, page: undefined }); });
  return (
    <Page title={t('nav.students')} purpose={t('students.purpose')} action={(
      <div className="flex flex-wrap gap-2">
        {can('student.export') && <Button variant="secondary" busy={download.isPending} onClick={() => download.mutate()}><Download aria-hidden />{t('students.export')}</Button>}
        {change('admission.bulk_import') && <Button asChild variant="secondary"><Link to="/students/import"><FileUp aria-hidden />{t('students.import')}</Link></Button>}
        {change('student.create') && <Button asChild><Link to="/students/new"><UserPlus aria-hidden />{t('students.add')}</Link></Button>}
      </div>
    )}>
      <ListView caption={t('nav.students')} query={query} state={state} empty={{ title: t('students.empty'), text: t('students.emptyHint') }}
        filters={<>
          <SearchBox state={state} label={t('students.search')} />
          {sections.length > 0 && <FilterSelect state={state} name="section" label={t('students.section')} all={t('common.all')} options={sections} />}
          <FilterSelect state={state} name="status" label={t('fields.status')} all={t('status.active')} options={[...leftStatuses.map((status) => [status, t(`status.${status}`)] as const), ['all', t('common.all')]]} />
        </>} columns={[
          { key: 'name', header: t('fields.name'), cell: (row) => <Link className="text-primary underline underline-offset-4" to={`/students/${row.id}`}>{row.name}</Link> },
          { key: 'number', header: t('students.admissionNo'), cell: (row) => row.admission_number },
          { key: 'class', header: t('classes.class'), cell: (row) => (row.class ? `${row.class} ${row.section}` : '—') },
          { key: 'roll', header: t('students.rollNo'), align: 'right', cell: (row) => row.roll_no ?? '—' },
          { key: 'guardian', header: t('students.guardian'), cell: (row) => (row.guardian ? <>{row.guardian.name}<span className="block text-sm text-muted">{row.guardian.mobile}</span></> : '—') },
          { key: 'status', header: t('fields.status'), cell: (row) => <StatusPill status={row.status} /> },
        ]} />
    </Page>
  );
}
