import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import type { AcademicSession, SchoolClass } from '@/features/academics/types';
import { useCanChange } from '@/features/auth/session';
import { api } from '@/shared/api/client';
import { useAction, useData } from '@/shared/api/hooks';
import { formatNumber } from '@/shared/lib/format';
import { Button } from '@/shared/ui/button';
import { Confirm } from '@/shared/ui/dialog';
import { Page } from '@/shared/ui/page';
import { Loaded, Message } from '@/shared/ui/states';
import { Notice } from '@/shared/ui/surface';
import { DataTable } from '@/shared/ui/table';

const actions = ['promote', 'retain', 'graduate', 'skip'] as const;
type Action = (typeof actions)[number];
interface Row { enrollment_id: number; name: string; admission_number: string; section: string; roll_no: number | null; action: Action; section_id: number | null }
interface Plan { level: number; sections: { id: number; name: string; level: number }[]; students: Row[] }
type Choice = { action: Action; section_id: number | null };
const select = 'h-11 w-full rounded-lg border border-control bg-surface px-3 sm:w-52';

export function PromotionPage() {
  const { t } = useTranslation();
  const years = useData<AcademicSession[]>('/academic-sessions');
  const current = years.data?.find(({ status }) => status === 'current');
  const later = (years.data ?? []).filter((year) => current !== undefined && year.status === 'draft' && year.start_date > current.start_date);
  const classes = useData<SchoolClass[]>('/classes');
  const [from, setFrom] = useState('');
  const [chosenYear, setYear] = useState('');
  const to = chosenYear || String(later[0]?.id ?? '');
  return (
    <Page title={t('nav.promotion')} purpose={t('promotion.purpose')}>
      <Loaded query={years}>
        {() => later.length === 0 ? <Message title={t('promotion.noYear')}>{t('promotion.noYearHint')}</Message> : (
          <>
            <div className="flex flex-wrap gap-3">
              <label className="block w-full sm:w-52"><span className="mb-1 block text-sm font-medium">{t('promotion.from')}</span>
                <select className={select} value={from} onChange={(event) => setFrom(event.target.value)}><option value="">{t('common.choose')}</option>{classes.data?.map((row) => <option key={row.id} value={row.id}>{row.name}</option>)}</select>
              </label>
              <label className="block w-full sm:w-52"><span className="mb-1 block text-sm font-medium">{t('promotion.to')}</span>
                <select className={select} value={to} onChange={(event) => setYear(event.target.value)}>{later.map((year) => <option key={year.id} value={year.id}>{year.name}</option>)}</select>
              </label>
            </div>
            {from !== '' && <PlanView key={`${from}:${to}`} classId={Number(from)} to={Number(to)} />}
          </>
        )}
      </Loaded>
    </Page>
  );
}

function PlanView({ classId, to }: { classId: number; to: number }) {
  const { t } = useTranslation();
  const editable = useCanChange()('promotion.run');
  const query = useData<Plan>(`/promotions?class_id=${classId}&to_session_id=${to}`);
  const [changes, setChanges] = useState<Record<number, Choice>>({});
  const run = useAction((rows: (Choice & { enrollment_id: number })[]) => api.post<{ data: { promoted: number; retained: number; graduated: number; skipped: number } }>('/promotions', { class_id: classId, to_session_id: to, rows }),
    { success: t('promotion.done'), refresh: ['/promotions', '/students', '/reports', '/dashboard'], onDone: () => setChanges({}) });
  return (
    <Loaded query={query}>
      {(plan) => {
        if (plan.students.length === 0) return <Message title={t('promotion.nobody')}>{t('promotion.nobodyHint')}</Message>;
        const choice = (row: Row): Choice => changes[row.enrollment_id] ?? row;
        const sectionsFor = (action: Action) => plan.sections.filter(({ level }) => level === plan.level + (action === 'promote' ? 1 : 0));
        const count = (action: Action) => plan.students.filter((row) => choice(row).action === action).length;
        const set = (row: Row, next: Choice) => setChanges({ ...changes, [row.enrollment_id]: next });
        const setAction = (row: Row, action: Action) => {
          const options = action === 'promote' || action === 'retain' ? sectionsFor(action) : [];
          set(row, { action, section_id: (options.find(({ name }) => name.endsWith(` ${row.section}`)) ?? options[0])?.id ?? null });
        };
        const missing = sectionsFor('promote').length === 0 && plan.level < 12;
        const incomplete = plan.students.some((row) => ['promote', 'retain'].includes(choice(row).action) && choice(row).section_id === null);
        return (
          <div className="space-y-4">
            {missing && <Notice tone="amber">{t('promotion.noNextClass', { level: plan.level + 1 })}</Notice>}
            <DataTable caption={t('nav.students')} rows={plan.students.map((row) => ({ id: row.enrollment_id, ...row }))} columns={[
              { key: 'name', header: t('fields.name'), cell: (row) => <>{row.name}<span className="block text-sm font-normal text-muted">{row.admission_number}</span></> },
              { key: 'section', header: t('students.section'), cell: (row) => row.section },
              { key: 'action', header: t('promotion.result'), cell: (row) => (
                <select className={select} aria-label={t('promotion.resultFor', { name: row.name })} value={choice(row).action} onChange={(event) => setAction(row, event.target.value as Action)}>
                  {actions.map((action) => <option key={action} value={action}>{t(`promotion.actions.${action}`)}</option>)}
                </select>
              ) },
              { key: 'to', header: t('promotion.newSection'), cell: (row) => ['promote', 'retain'].includes(choice(row).action) ? (
                <select className={select} aria-label={t('promotion.sectionFor', { name: row.name })} value={choice(row).section_id ?? ''} onChange={(event) => set(row, { action: choice(row).action, section_id: Number(event.target.value) || null })}>
                  <option value="">{t('common.choose')}</option>
                  {sectionsFor(choice(row).action).map((section) => <option key={section.id} value={section.id}>{section.name}</option>)}
                </select>
              ) : '—' },
            ]} />
            {editable && (
              <div className="flex flex-wrap items-center gap-4">
                <Confirm danger={false} title={t('promotion.confirmTitle')} action={t('promotion.run')} trigger={<Button disabled={incomplete}>{t('promotion.run')}</Button>}
                  onConfirm={() => run.mutateAsync(plan.students.map((row) => ({ enrollment_id: row.enrollment_id, action: choice(row).action, section_id: choice(row).section_id })))}>
                  <ul>{actions.map((action) => <li key={action}>{t(`promotion.actions.${action}`)}: {formatNumber(count(action))}</li>)}</ul>
                  <p className="mt-2">{t('promotion.confirmHint')}</p>
                </Confirm>
                {incomplete && <p className="text-sm text-muted">{t('promotion.incomplete')}</p>}
              </div>
            )}
          </div>
        );
      }}
    </Loaded>
  );
}
