import { Plus } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import { z } from 'zod';
import { useCanChange } from '@/features/auth/session';
import { api } from '@/shared/api/client';
import { useData, useListState } from '@/shared/api/hooks';
import { formatNumber } from '@/shared/lib/format';
import { Button } from '@/shared/ui/button';
import { Modal } from '@/shared/ui/dialog';
import { CheckGroup, Form, SubmitButton, TextField, useSchemaForm } from '@/shared/ui/form';
import { Page } from '@/shared/ui/page';
import { Loaded, Message } from '@/shared/ui/states';
import { DataTable, FilterSelect } from '@/shared/ui/table';
import type { AcademicSession, SchoolClass } from './types';
import { useSave } from './useSave';

export function ClassesPage() {
  const { t } = useTranslation();
  const change = useCanChange();
  const years = useData<AcademicSession[]>('/academic-sessions');
  return (
    <Loaded query={years}>
      {(all) => all.length === 0
        ? <Page title={t('nav.classes')} purpose={t('classes.purpose')}><Message title={t('classes.noYear')} action={change('academic_session.manage') && <Button asChild><Link to="/academic-years">{t('years.add')}</Link></Button>}>{t('classes.noYearHint')}</Message></Page>
        : <ClassList years={all} />}
    </Loaded>
  );
}

function ClassList({ years }: { years: AcademicSession[] }) {
  const { t } = useTranslation();
  const change = useCanChange();
  const state = useListState();
  const year = years.find(({ id }) => String(id) === state.get('session')) ?? years.find(({ status }) => status === 'current') ?? years[0]!;
  const path = `/classes?filter[session]=${year.id}`;
  const query = useData<SchoolClass[]>(path);
  const [adding, setAdding] = useState(false);
  const add = year.status !== 'closed' && change('class.manage') && <Button onClick={() => setAdding(true)}><Plus aria-hidden />{t('classes.add')}</Button>;
  return (
    <Page title={t('nav.classes')} purpose={t('classes.purpose')} action={add}>
      <FilterSelect state={{ ...state, get: () => String(year.id) }} name="session" label={t('years.year')} options={years.map(({ id, name, status }) => [id, `${name} · ${t(`status.${status}`)}`])} />
      <Loaded query={query}>
        {(classes) => classes.length === 0 ? <Message title={t('classes.empty', { name: year.name })} action={add}>{t('classes.emptyHint')}</Message> : (
          <DataTable caption={t('nav.classes')} rows={classes} columns={[
            { key: 'name', header: t('classes.class'), cell: (row) => <Link className="text-primary underline underline-offset-4" to={`/classes/${row.id}`}>{row.name}</Link> },
            { key: 'sections', header: t('classes.sections'), cell: (row) => row.sections.map(({ name }) => name).join(', ') || '—' },
            { key: 'subjects', header: t('nav.subjects'), align: 'right', cell: (row) => formatNumber(row.subjects.length) },
            { key: 'teachers', header: t('classes.withTeacher'), align: 'right', cell: (row) => t('classes.ofSections', { count: row.sections.filter(({ teachers }) => teachers.some((one) => one.subject_id === null)).length, total: row.sections.length }) },
          ]} />
        )}
      </Loaded>
      <Modal open={adding} onOpenChange={setAdding} title={t('classes.addTo', { name: year.name })}>
        <AddClasses year={year} taken={(query.data ?? []).map(({ numeric_level }) => numeric_level)} onDone={() => setAdding(false)} />
      </Modal>
    </Page>
  );
}

const schema = z.object({
  levels: z.array(z.string()).min(1).transform((all) => all.map(Number)),
  sections: z.string().trim().min(1).transform((text) => [...new Set(text.split(',').map((name) => name.trim()).filter(Boolean))]),
});

function AddClasses({ year, taken, onDone }: { year: AcademicSession; taken: number[]; onDone: () => void }) {
  const { t } = useTranslation();
  const form = useSchemaForm(schema, { levels: [], sections: 'A' });
  const save = useSave(['/classes', '/academic-sessions', '/dashboard'], onDone);
  const free = Array.from({ length: 12 }, (_, index) => index + 1).filter((level) => !taken.includes(level));
  return (
    <Form form={form} onSubmit={async (values) => {
      await api.post('/classes', { academic_session_id: year.id, ...values });
      await save(t('classes.added', { count: values.levels.length }));
    }}>
      <CheckGroup name="levels" label={t('nav.classes')} className="grid-cols-3 sm:grid-cols-4" options={free.map((level) => [level, t('classes.level', { level })])} />
      <TextField name="sections" label={t('classes.sections')} hint={t('classes.sectionsHint')} />
      <SubmitButton>{t('classes.add')}</SubmitButton>
    </Form>
  );
}
