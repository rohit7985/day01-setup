import { Download, Printer } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import { useCan } from '@/features/auth/session';
import type { StudentStatus } from '@/features/students/types';
import { api } from '@/shared/api/client';
import { useAction, useList, useListState } from '@/shared/api/hooks';
import { formatDate } from '@/shared/lib/format';
import { Button } from '@/shared/ui/button';
import { Page } from '@/shared/ui/page';
import { StatusPill } from '@/shared/ui/status';
import { FilterDate, FilterSelect, ListView, SearchBox } from '@/shared/ui/table';

interface Entry {
  id: number; admission_number: string; name: string; dob: string; guardian: string | null; mobile: string | null; first_class: string | null; last_class: string | null;
  admitted_on: string; left_on: string | null; status: StudentStatus; leaving_reason: string | null;
}

/** Who joined and who left, in the order of the paper registers. */
export function RegisterPage() {
  const { t } = useTranslation();
  const can = useCan();
  const state = useListState(['kind', 'from', 'to']);
  const query = useList<Entry>('/reports/register', state.params);
  const left = state.get('kind') === 'left';
  const download = useAction(() => { const filters = Object.entries(state.params).filter(([key]) => key.startsWith('filter')); return api.download('/reports/register/export', Object.fromEntries(filters)); });
  return (
    <Page title={t(left ? 'reports.withdrawals' : 'reports.admissions')} back={{ to: '/reports', label: t('nav.reports') }} action={(
      <div className="no-print flex flex-wrap gap-2">
        <Button variant="secondary" onClick={() => window.print()}><Printer aria-hidden />{t('reports.print')}</Button>
        {can('report.export') && <Button variant="secondary" busy={download.isPending} onClick={() => download.mutate()}><Download aria-hidden />{t('students.export')}</Button>}
      </div>
    )}>
      <ListView caption={t('reports.registers')} query={query} state={state} empty={{ title: t('students.empty'), text: t('reports.noEntries') }} filters={<>
        <SearchBox state={state} label={t('students.searchName')} />
        <FilterSelect state={state} name="kind" label={t('reports.register')} all={t('reports.admissions')} options={[['left', t('reports.withdrawals')]]} />
        <FilterDate state={state} name="from" label={t('audit.from')} /><FilterDate state={state} name="to" label={t('audit.to')} />
      </>} columns={[
        { key: 'name', header: t('fields.name'), cell: (row) => <Link className="text-primary underline underline-offset-4" to={`/students/${row.id}`}>{row.name}</Link> },
        { key: 'number', header: t('students.admissionNo'), cell: (row) => row.admission_number },
        { key: 'dob', header: t('students.dob'), cell: (row) => formatDate(row.dob) },
        { key: 'guardian', header: t('students.guardian'), cell: (row) => <>{row.guardian ?? '—'}<span className="block text-sm text-muted">{row.mobile}</span></> },
        { key: 'class', header: t('classes.class'), cell: (row) => (left ? row.last_class : row.first_class) ?? '—' },
        { key: 'date', header: t(left ? 'students.lastDay' : 'students.admittedOn'), cell: (row) => formatDate(left ? row.left_on : row.admitted_on) },
        left ? { key: 'reason', header: t('students.reason'), cell: (row) => row.leaving_reason ?? '—' } : { key: 'status', header: t('fields.status'), cell: (row) => <StatusPill status={row.status} /> },
      ]} />
    </Page>
  );
}
