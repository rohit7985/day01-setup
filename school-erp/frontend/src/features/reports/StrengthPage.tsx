import { Download, Printer } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import type { AcademicSession } from '@/features/academics/types';
import { useCan } from '@/features/auth/session';
import { api } from '@/shared/api/client';
import { useAction, useData, useListState } from '@/shared/api/hooks';
import { formatNumber } from '@/shared/lib/format';
import { Button } from '@/shared/ui/button';
import { Page } from '@/shared/ui/page';
import { Loaded, Message } from '@/shared/ui/states';
import { DataTable, FilterSelect } from '@/shared/ui/table';

interface Strength { section_id: number; class: string; section: string; boys: number; girls: number; others: number; total: number; capacity: number | null }

export function StrengthPage() {
  const { t } = useTranslation();
  const can = useCan();
  const state = useListState();
  const years = useData<AcademicSession[]>('/academic-sessions', can('academic_structure.view'));
  const session = state.get('session') || String(years.data?.find(({ status }) => status === 'current')?.id ?? '');
  const query = useData<Strength[]>(`/reports/strength?session_id=${session}`, session !== '');
  const download = useAction(() => api.download('/reports/strength/export', { session_id: session }));
  const sum = (rows: Strength[], key: 'boys' | 'girls' | 'others' | 'total') => formatNumber(rows.reduce((total, row) => total + row[key], 0));
  return (
    <Page title={t('reports.strength')} purpose={t('reports.strengthPurpose')} action={(
      <div className="no-print flex flex-wrap gap-2">
        {can('admission_register.view') && <Button asChild variant="secondary"><Link to="/reports/register">{t('reports.registers')}</Link></Button>}
        <Button variant="secondary" onClick={() => window.print()}><Printer aria-hidden />{t('reports.print')}</Button>
        {can('report.export') && session !== '' && <Button variant="secondary" busy={download.isPending} onClick={() => download.mutate()}><Download aria-hidden />{t('students.export')}</Button>}
      </div>
    )}>
      {!can('academic_structure.view') ? <Message title={t('reports.needsYears')} /> : (
        <Loaded query={years}>
          {(all) => session === '' ? <Message title={t('classes.noYear')}>{t('classes.noYearHint')}</Message> : (
            <>
              <FilterSelect state={{ ...state, get: () => session }} name="session" label={t('years.year')} options={all.map(({ id, name }) => [id, name])} />
              <Loaded query={query}>
                {(rows) => rows.length === 0 ? <Message title={t('reports.noClasses')} /> : (
                  <>
                    <p className="text-lg">{t('reports.total', { total: sum(rows, 'total'), boys: sum(rows, 'boys'), girls: sum(rows, 'girls'), others: sum(rows, 'others') })}</p>
                    <DataTable caption={t('reports.strength')} rows={rows.map((row) => ({ id: row.section_id, ...row }))} columns={[
                      { key: 'class', header: t('students.section'), cell: (row) => `${row.class} ${row.section}` },
                      ...(['boys', 'girls', 'others', 'total'] as const).map((key) => ({ key, header: t(key === 'total' ? 'reports.all' : `reports.${key}`), align: 'right' as const, cell: (row: Strength) => formatNumber(row[key]) })),
                      { key: 'capacity', header: t('classes.capacity'), align: 'right', cell: (row) => (row.capacity === null ? '—' : formatNumber(row.capacity)) },
                    ]} />
                  </>
                )}
              </Loaded>
            </>
          )}
        </Loaded>
      )}
    </Page>
  );
}
