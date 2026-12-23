import { Plus } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import { z } from 'zod';
import { useCanChange } from '@/features/auth/session';
import { api } from '@/shared/api/client';
import { useAction, useData } from '@/shared/api/hooks';
import { formatDate, formatNumber } from '@/shared/lib/format';
import { Button } from '@/shared/ui/button';
import { Confirm, Modal } from '@/shared/ui/dialog';
import { Form, SelectField, SubmitButton, TextField, useSchemaForm } from '@/shared/ui/form';
import { Page } from '@/shared/ui/page';
import { Loaded, Message } from '@/shared/ui/states';
import { StatusPill } from '@/shared/ui/status';
import { DataTable } from '@/shared/ui/table';
import { useSave } from './useSave';
import type { AcademicSession } from './types';

const refresh = ['/academic-sessions', '/classes', '/dashboard'];

export function YearsPage() {
  const { t } = useTranslation();
  const change = useCanChange()('academic_session.manage');
  const query = useData<AcademicSession[]>('/academic-sessions');
  const [editing, setEditing] = useState<AcademicSession | 'new' | null>(null);
  const start = useAction((year: AcademicSession) => api.post(`/academic-sessions/${year.id}/activate`), { success: t('years.started'), refresh });
  const running = query.data?.find((year) => year.status === 'current');
  // Not before the list is here: the suggested dates follow the newest year.
  const add = change && query.data && <Button onClick={() => setEditing('new')}><Plus aria-hidden />{t('years.add')}</Button>;
  return (
    <Page title={t('nav.years')} purpose={t('years.purpose')} action={add}>
      <Loaded query={query}>
        {(years) => years.length === 0 ? <Message title={t('years.empty')} action={add}>{t('years.emptyHint')}</Message> : (
          <DataTable caption={t('nav.years')} rows={years} columns={[
            { key: 'name', header: t('years.year'), cell: (year) => <Link className="text-primary underline underline-offset-4" to={`/classes?session=${year.id}`}>{year.name}</Link> },
            { key: 'dates', header: t('years.dates'), cell: (year) => t('years.range', { from: formatDate(year.start_date), to: formatDate(year.end_date) }) },
            { key: 'classes', header: t('nav.classes'), align: 'right', cell: (year) => formatNumber(year.classes_count) },
            { key: 'status', header: t('fields.status'), cell: (year) => <StatusPill status={year.status} /> },
            ...(change ? [{ key: 'actions', header: t('fields.actions'), align: 'right' as const, cell: (year: AcademicSession) => year.status === 'closed' ? null : (
              <span className="inline-flex flex-wrap justify-end gap-2">
                <Button variant="secondary" size="sm" aria-label={t('common.editNamed', { name: year.name })} onClick={() => setEditing(year)}>{t('common.edit')}</Button>
                {year.status === 'draft' && (
                  <Confirm danger={false} title={t('years.startTitle', { name: year.name })} action={t('years.start')} onConfirm={() => start.mutateAsync(year)}
                    trigger={<Button size="sm" aria-label={t('years.startNamed', { name: year.name })}>{t('years.start')}</Button>}>
                    {running ? t('years.startCloses', { name: running.name }) : t('years.startFirst')}
                  </Confirm>
                )}
              </span>
            ) }] : []),
          ]} />
        )}
      </Loaded>
      <Modal open={editing !== null} onOpenChange={(open) => !open && setEditing(null)} title={editing === 'new' ? t('years.add') : t('years.edit')}>
        {editing && <YearForm year={editing === 'new' ? null : editing} years={query.data ?? []} onDone={() => setEditing(null)} />}
      </Modal>
    </Page>
  );
}

const date = z.string().min(1);
const schema = z.object({ name: z.string().trim().min(1).max(32), start_date: date, end_date: date, copy_from: z.string() });

function YearForm({ year, years, onDone }: { year: AcademicSession | null; years: AcademicSession[]; onDone: () => void }) {
  const { t } = useTranslation();
  const latest = years[0];
  // The next April to March after the newest year.
  const next = latest ? Number(latest.end_date.slice(0, 4)) : new Date().getMonth() >= 3 ? new Date().getFullYear() : new Date().getFullYear() - 1;
  const form = useSchemaForm(schema, year ? { name: year.name, start_date: year.start_date, end_date: year.end_date, copy_from: '' }
    : { name: `${next}-${String(next + 1).slice(2)}`, start_date: `${next}-04-01`, end_date: `${next + 1}-03-31`, copy_from: latest ? String(latest.id) : '' });
  const save = useSave(refresh, onDone);
  return (
    <Form form={form} onSubmit={async ({ copy_from, ...values }) => {
      await (year ? api.patch(`/academic-sessions/${year.id}`, values) : api.post('/academic-sessions', { ...values, copy_from: copy_from ? Number(copy_from) : null }));
      await save(t('years.saved', { name: values.name }));
    }}>
      <TextField name="name" label={t('years.name')} hint={t('years.nameHint')} />
      <div className="grid gap-4 sm:grid-cols-2">
        <TextField name="start_date" type="date" label={t('years.first')} />
        <TextField name="end_date" type="date" label={t('years.last')} />
      </div>
      {!year && years.length > 0 && <SelectField name="copy_from" label={t('years.copy')} hint={t('years.copyHint')} placeholder={t('years.copyNone')} options={years.map(({ id, name }) => [id, name])} />}
      <SubmitButton>{t('years.save')}</SubmitButton>
    </Form>
  );
}
