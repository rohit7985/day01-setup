import { useTranslation } from 'react-i18next';
import { useData } from '@/shared/api/hooks';
import { formatMonth } from '@/shared/lib/format';
import { Loaded } from '@/shared/ui/states';
import { DataTable } from '@/shared/ui/table';
import { marks, type Counts } from './types';

interface Year { enrollment_id: number; session: string; class: string; percentage: number | null; months: { month: string; counts: Counts; percentage: number | null }[] }

export function AttendanceHistory({ studentId }: { studentId: number }) {
  const { t } = useTranslation();
  const query = useData<Year[]>(`/students/${studentId}/attendance`);
  return (
    <Loaded query={query} rows={2}>
      {(years) => years.every(({ months }) => months.length === 0) ? <p className="text-muted">{t('attendance.noneYet')}</p> : (
        <div className="space-y-6">
          {years.filter(({ months }) => months.length > 0).map((year) => (
            <section key={year.enrollment_id} className="space-y-3">
              <h3 className="font-medium">{t('attendance.yearTotal', { session: year.session, name: year.class, percent: year.percentage ?? '—' })}</h3>
              <DataTable caption={year.session} rows={year.months.map((row) => ({ id: Number(row.month.replace('-', '')), ...row }))} columns={[
                { key: 'month', header: t('attendance.monthLabel'), cell: (row) => formatMonth(row.month) },
                ...marks.map((mark) => ({ key: mark, header: t(`attendance.marks.${mark}`), align: 'right' as const, cell: (row: Year['months'][number]) => row.counts[mark] ?? 0 })),
                { key: 'percentage', header: '%', align: 'right' as const, cell: (row) => row.percentage ?? '—' },
              ]} />
            </section>
          ))}
        </div>
      )}
    </Loaded>
  );
}
