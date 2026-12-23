import { Download, Printer } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useParams } from 'react-router-dom';
import { useCan } from '@/features/auth/session';
import { api } from '@/shared/api/client';
import { useAction, useData, useListState } from '@/shared/api/hooks';
import { cn } from '@/shared/lib/cn';
import { Button } from '@/shared/ui/button';
import { Page } from '@/shared/ui/page';
import { Loaded, Message } from '@/shared/ui/states';
import { colours, letters, marks, today, type MonthSheet, type Overview } from './types';

export function MonthPage() {
  const { t } = useTranslation();
  const { id } = useParams();
  const can = useCan();
  const state = useListState();
  const month = /^\d{4}-\d{2}$/.test(state.get('month')) ? state.get('month') : today().slice(0, 7);
  const overview = useData<Overview>('/attendance/overview');
  const query = useData<MonthSheet>(`/attendance/month?section_id=${id}&month=${month}`);
  const download = useAction(() => api.download('/attendance/month/export', { section_id: id, month }));
  const section = overview.data?.sections.find((row) => String(row.section_id) === id);
  const cell = 'border border-line px-1.5 py-1.5 text-center text-sm tabular-nums';
  return (
    <Page title={t('attendance.monthTitle', { name: section ? `${section.class} ${section.section}` : '' })} back={{ to: '/attendance', label: t('nav.attendance') }} action={(
      <div className="no-print flex flex-wrap gap-2">
        <Button variant="secondary" onClick={() => window.print()}><Printer aria-hidden />{t('reports.print')}</Button>
        {can('attendance.export') && <Button variant="secondary" busy={download.isPending} onClick={() => download.mutate()}><Download aria-hidden />{t('students.export')}</Button>}
      </div>
    )}>
      <label className="block w-full sm:w-52"><span className="mb-1 block text-sm font-medium">{t('attendance.monthLabel')}</span>
        <input type="month" value={month} max={today().slice(0, 7)} onChange={(event) => { if (event.target.value) state.set({ month: event.target.value }); }} className="h-11 w-full rounded-lg border border-control bg-surface px-3" />
      </label>
      <Loaded query={query}>
        {({ days, students }) => days.length === 0 ? <Message title={t('attendance.noDays')} /> : (
          <>
            <div className="overflow-x-auto rounded-xl border border-line bg-surface" tabIndex={0} role="region" aria-label={t('attendance.month')}>
              <table className="w-full border-collapse">
                <caption className="sr-only">{t('attendance.month')}</caption>
                <thead className="bg-raised">
                  <tr>
                    <th scope="col" className={cn(cell, 'sticky left-0 bg-raised px-3 text-left')}>{t('fields.name')}</th>
                    {days.map((day) => <th key={day} scope="col" className={cell}>{Number(day.slice(8))}</th>)}
                    {marks.map((mark) => <th key={mark} scope="col" className={cell}><abbr title={t(`attendance.marks.${mark}`)} className="no-underline">{letters[mark]}</abbr></th>)}
                    <th scope="col" className={cell}>%</th>
                  </tr>
                </thead>
                <tbody>
                  {students.map((row) => (
                    <tr key={row.student_id}>
                      <th scope="row" className={cn(cell, 'sticky left-0 bg-surface px-3 text-left font-medium whitespace-nowrap')}><span className="mr-2 text-muted">{row.roll_no}</span>{row.name}</th>
                      {days.map((day) => { const mark = row.marks[day]; return <td key={day} className={cn(cell, mark && colours[mark])}>{mark ? letters[mark] : ''}</td>; })}
                      {marks.map((mark) => <td key={mark} className={cell}>{row.counts[mark] ?? 0}</td>)}
                      <td className={cn(cell, 'font-semibold')}>{row.percentage ?? '—'}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <p className="text-sm text-muted">{marks.map((mark) => `${letters[mark]} ${t(`attendance.marks.${mark}`)}`).join(' · ')}</p>
          </>
        )}
      </Loaded>
    </Page>
  );
}
