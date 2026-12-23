import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import { useData, useListState } from '@/shared/api/hooks';
import { formatDate, formatNumber } from '@/shared/lib/format';
import { Button } from '@/shared/ui/button';
import { Page } from '@/shared/ui/page';
import { Loaded, Message } from '@/shared/ui/states';
import { Badge, Notice } from '@/shared/ui/surface';
import { DataTable, FilterDate } from '@/shared/ui/table';
import { today, type Overview, type SectionDay } from './types';

/** Every section on one day: what is marked and what is still to do. */
export function AttendancePage() {
  const { t } = useTranslation();
  const state = useListState();
  const day = state.get('date') || today();
  const query = useData<Overview>(`/attendance/overview?date=${day}`);
  return (
    <Page title={t('nav.attendance')} purpose={t('attendance.purpose')} action={<Button asChild variant="secondary"><Link to="/attendance/corrections">{t('attendance.corrections')}</Link></Button>}>
      <FilterDate state={{ ...state, get: () => day }} name="date" label={t('attendance.date')} />
      <Loaded query={query}>
        {(data) => data.sections.length === 0 ? <Message title={t('attendance.noSections')}>{t('attendance.noSectionsHint')}</Message> : (
          <div className="space-y-4">
            {data.state !== 'open' && <Notice>{t(`attendance.states.${data.state}`)}</Notice>}
            <SectionTable data={data} />
          </div>
        )}
      </Loaded>
    </Page>
  );
}

export function SectionTable({ data }: { data: Overview }) {
  const { t } = useTranslation();
  const link = (row: SectionDay) => `/attendance/${row.section_id}?date=${data.date}`;
  return (
    <DataTable caption={t('attendance.on', { date: formatDate(data.date) })} rows={data.sections.map((row) => ({ id: row.section_id, ...row }))} columns={[
      { key: 'section', header: t('students.section'), cell: (row) => <Link className="text-primary underline underline-offset-4" to={link(row)}>{row.class} {row.section}</Link> },
      { key: 'state', header: t('fields.status'), cell: (row) => row.students === 0 ? '—' : row.marked === 0 ? <Badge tone="amber">{t('attendance.notMarked')}</Badge> : row.marked < row.students ? <Badge tone="amber">{t('attendance.partly', { count: row.marked, total: row.students })}</Badge> : <Badge tone="green">{t('attendance.marked')}</Badge> },
      { key: 'students', header: t('nav.students'), align: 'right', cell: (row) => formatNumber(row.students) },
      { key: 'present', header: t('attendance.marks.present'), align: 'right', cell: (row) => (row.marked === 0 ? '—' : formatNumber((row.counts.present ?? 0) + (row.counts.late ?? 0) + (row.counts.half_day ?? 0))) },
      { key: 'absent', header: t('attendance.marks.absent'), align: 'right', cell: (row) => (row.marked === 0 ? '—' : formatNumber(row.counts.absent ?? 0)) },
      { key: 'leave', header: t('attendance.marks.on_leave'), align: 'right', cell: (row) => (row.marked === 0 ? '—' : formatNumber(row.counts.on_leave ?? 0)) },
    ]} />
  );
}
