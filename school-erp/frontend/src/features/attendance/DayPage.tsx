import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useBlocker, useParams } from 'react-router-dom';
import { z } from 'zod';
import { useSave } from '@/features/academics/useSave';
import { useCanChange } from '@/features/auth/session';
import { api } from '@/shared/api/client';
import { useAction, useData, useListState } from '@/shared/api/hooks';
import { cn } from '@/shared/lib/cn';
import { formatDate } from '@/shared/lib/format';
import { Button } from '@/shared/ui/button';
import { Modal } from '@/shared/ui/dialog';
import { Form, SelectField, SubmitButton, TextField, useSchemaForm } from '@/shared/ui/form';
import { Page } from '@/shared/ui/page';
import { Loaded, Message } from '@/shared/ui/states';
import { Badge, Notice } from '@/shared/ui/surface';
import { FilterDate } from '@/shared/ui/table';
import { colours, letters, marks, today, type DaySheet, type Mark, type Overview } from './types';

export function DayPage() {
  const { t } = useTranslation();
  const { id } = useParams();
  const state = useListState();
  const day = state.get('date') || today();
  const overview = useData<Overview>(`/attendance/overview?date=${day}`);
  const query = useData<DaySheet>(`/attendance?section_id=${id}&date=${day}`);
  const section = overview.data?.sections.find((row) => String(row.section_id) === id);
  return (
    <Page title={section ? `${section.class} ${section.section}` : t('nav.attendance')} purpose={t('attendance.on', { date: formatDate(day) })} back={{ to: `/attendance?date=${day}`, label: t('nav.attendance') }}
      action={<Button asChild variant="secondary"><Link to={`/attendance/${id}/month?month=${day.slice(0, 7)}`}>{t('attendance.month')}</Link></Button>}>
      <FilterDate state={{ ...state, get: () => day }} name="date" label={t('attendance.date')} />
      <Loaded query={query}>{(sheet) => (sheet.students.length === 0 ? <Message title={t('attendance.nobody')} /> : <Sheet key={sheet.date} sheet={sheet} />)}</Loaded>
    </Page>
  );
}

function Sheet({ sheet }: { sheet: DaySheet }) {
  const { t } = useTranslation();
  const change = useCanChange();
  const editable = sheet.state === 'open' && sheet.can_mark && change('attendance.mark');
  const correctable = sheet.state === 'locked' && change('attendance.correct');
  const [changes, setChanges] = useState<Record<number, Mark>>({});
  const [asking, setAsking] = useState<DaySheet['students'][number] | null>(null);
  const statusOf = (row: DaySheet['students'][number]) => changes[row.enrollment_id] ?? row.status;
  const dirty = Object.keys(changes).length > 0;
  const left = sheet.students.filter((row) => statusOf(row) === null).length;
  const save = useAction(() => api.put('/attendance', { section_id: sheet.section_id, date: sheet.date, marks: Object.entries(changes).map(([enrollment, status]) => ({ enrollment_id: Number(enrollment), status })) }),
    { success: t('attendance.saved'), refresh: ['/attendance', '/students', '/dashboard'], onDone: () => setChanges({}) });
  useWarnUnsaved(dirty, t('attendance.unsaved'));
  return (
    <div className="space-y-4">
      {sheet.state !== 'open' && <Notice>{t(correctable ? 'attendance.lockedAsk' : `attendance.states.${sheet.state}`)}</Notice>}
      {sheet.state === 'open' && !editable && <Notice>{t('attendance.viewOnly')}</Notice>}
      {editable && <Button variant="secondary" onClick={() => setChanges({ ...changes, ...Object.fromEntries(sheet.students.filter((row) => statusOf(row) === null).map((row) => [row.enrollment_id, 'present' as const])) })} disabled={left === 0}>{t('attendance.restPresent')}</Button>}
      <ul className="divide-y divide-line rounded-xl border border-line bg-surface">
        {sheet.students.map((row) => (
          <li key={row.enrollment_id} className="px-4 py-3">
            {editable ? (
              <fieldset className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                <legend className="float-left font-medium"><span className="mr-2 inline-block min-w-6 text-right text-muted tabular-nums">{row.roll_no}</span>{row.name}</legend>
                <div className="flex gap-1.5">
                  {marks.map((mark) => (
                    <label key={mark} title={t(`attendance.marks.${mark}`)} className={cn('grid size-11 cursor-pointer place-items-center rounded-lg border border-control font-semibold has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-primary', statusOf(row) === mark && ['border-2 border-current', colours[mark]])}>
                      <input type="radio" className="sr-only" name={`mark-${row.enrollment_id}`} value={mark} checked={statusOf(row) === mark} onChange={() => setChanges({ ...changes, [row.enrollment_id]: mark })} aria-label={t(`attendance.marks.${mark}`)} />
                      <span aria-hidden>{letters[mark]}</span>
                    </label>
                  ))}
                </div>
              </fieldset>
            ) : (
              <div className="flex flex-wrap items-center justify-between gap-3">
                <span className="font-medium"><span className="mr-2 inline-block min-w-6 text-right text-muted tabular-nums">{row.roll_no}</span>{row.name}</span>
                <span className="flex items-center gap-3">
                  {row.status === null ? <span className="text-muted">{t('attendance.notMarked')}</span> : <Badge tone={{ present: 'green', absent: 'red', late: 'amber', half_day: 'amber', on_leave: 'slate' }[row.status] as 'green'}>{t(`attendance.marks.${row.status}`)}</Badge>}
                  {correctable && <Button variant="secondary" size="sm" aria-label={t('attendance.askNamed', { name: row.name })} onClick={() => setAsking(row)}>{t('attendance.ask')}</Button>}
                </span>
              </div>
            )}
          </li>
        ))}
      </ul>
      {editable && (
        <div className="sticky bottom-0 -mx-1 flex flex-wrap items-center gap-x-5 gap-y-2 border-t border-line bg-page px-1 py-3">
          <Button busy={save.isPending} disabled={!dirty} onClick={() => save.mutate()}>{t('attendance.save')}</Button>
          <p className="text-sm" aria-live="polite">{marks.map((mark) => `${t(`attendance.marks.${mark}`)} ${sheet.students.filter((row) => statusOf(row) === mark).length}`).join(' · ')}{left > 0 && ` · ${t('attendance.left', { count: left })}`}</p>
        </div>
      )}
      <Modal open={asking !== null} onOpenChange={() => setAsking(null)} title={t('attendance.askNamed', { name: asking?.name ?? '' })} description={t('attendance.askHint')}>
        {asking && <AskForm row={asking} date={sheet.date} onDone={() => setAsking(null)} />}
      </Modal>
    </div>
  );
}

function AskForm({ row, date, onDone }: { row: DaySheet['students'][number]; date: string; onDone: () => void }) {
  const { t } = useTranslation();
  const form = useSchemaForm(z.object({ status: z.string().min(1), reason: z.string().trim().min(1).max(255) }), { status: '', reason: '' });
  const save = useSave(['/attendance', '/dashboard'], onDone);
  return (
    <Form form={form} onSubmit={async (values) => { await api.post('/attendance/corrections', { enrollment_id: row.enrollment_id, date, ...values }); await save(t('attendance.asked')); }}>
      <SelectField name="status" label={t('attendance.shouldBe')} placeholder={t('common.choose')} options={marks.filter((mark) => mark !== row.status).map((mark) => [mark, t(`attendance.marks.${mark}`)])} />
      <TextField name="reason" label={t('students.reason')} />
      <SubmitButton>{t('attendance.ask')}</SubmitButton>
    </Form>
  );
}

/** A class of marks is too much to lose to a stray tap. */
function useWarnUnsaved(dirty: boolean, question: string): void {
  const blocker = useBlocker(dirty);
  useEffect(() => {
    if (blocker.state !== 'blocked') return;
    if (window.confirm(question)) blocker.proceed(); else blocker.reset();
  }, [blocker, question]);
  useEffect(() => {
    if (!dirty) return;
    const warn = (event: BeforeUnloadEvent) => event.preventDefault();
    addEventListener('beforeunload', warn);
    return () => removeEventListener('beforeunload', warn);
  }, [dirty]);
}
