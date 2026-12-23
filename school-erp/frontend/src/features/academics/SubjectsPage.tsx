import { Plus } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { z } from 'zod';
import { useCanChange } from '@/features/auth/session';
import { api } from '@/shared/api/client';
import { useAction, useData, useList, useListState } from '@/shared/api/hooks';
import { Button } from '@/shared/ui/button';
import { Confirm, Modal } from '@/shared/ui/dialog';
import { Form, SubmitButton, TextField, useSchemaForm } from '@/shared/ui/form';
import { Page } from '@/shared/ui/page';
import { Loaded } from '@/shared/ui/states';
import { Card } from '@/shared/ui/surface';
import { ListView, SearchBox } from '@/shared/ui/table';
import type { Stream, Subject } from './types';
import { useSave } from './useSave';

const subjectLists = ['/subjects'];

export function SubjectsPage() {
  const { t } = useTranslation();
  const change = useCanChange();
  const state = useListState();
  const query = useList<Subject>('/subjects', state.params);
  const [editing, setEditing] = useState<Subject | 'new' | null>(null);
  const remove = useAction((subject: Subject) => api.delete(`/subjects/${subject.id}`), { success: t('subjects.deleted'), refresh: subjectLists });
  const editable = change('subject.manage');
  const add = editable && <Button onClick={() => setEditing('new')}><Plus aria-hidden />{t('subjects.add')}</Button>;
  return (
    <Page title={t('nav.subjects')} purpose={t('subjects.purpose')} action={add}>
      <ListView caption={t('nav.subjects')} query={query} state={state} filters={<SearchBox state={state} label={t('subjects.search')} />} empty={{ title: t('subjects.empty'), text: t('subjects.emptyHint'), action: add }} columns={[
        { key: 'name', header: t('fields.name'), cell: (subject) => subject.name },
        { key: 'name_hi', header: t('subjects.nameHi'), cell: (subject) => subject.name_hi ? <span lang="hi">{subject.name_hi}</span> : '—' },
        { key: 'code', header: t('subjects.code'), cell: (subject) => subject.code ?? '—' },
        { key: 'group', header: t('subjects.group'), cell: (subject) => subject.group_name ?? '—' },
        ...(editable ? [{ key: 'actions', header: t('fields.actions'), align: 'right' as const, cell: (subject: Subject) => (
          <span className="inline-flex flex-wrap justify-end gap-2">
            <Button variant="secondary" size="sm" aria-label={t('common.editNamed', { name: subject.name })} onClick={() => setEditing(subject)}>{t('common.edit')}</Button>
            <Confirm title={t('classes.deleteTitle', { name: subject.name })} action={t('classes.delete')} onConfirm={() => remove.mutateAsync(subject)}
              trigger={<Button variant="secondary" size="sm" aria-label={t('classes.deleteNamed', { name: subject.name })}>{t('classes.delete')}</Button>}>{t('subjects.deleteHint')}</Confirm>
          </span>
        ) }] : []),
      ]} />
      <Streams editable={change('stream.manage')} />
      <Modal open={editing !== null} onOpenChange={() => setEditing(null)} title={editing === 'new' ? t('subjects.add') : t('subjects.edit')}>
        {editing && <SubjectForm subject={editing === 'new' ? null : editing} onDone={() => setEditing(null)} />}
      </Modal>
    </Page>
  );
}

const text = (max: number) => z.string().trim().max(max).transform((value) => value || null);
const schema = z.object({ name: z.string().trim().min(1).max(64), name_hi: text(64), code: text(16), group_name: text(64) });

function SubjectForm({ subject, onDone }: { subject: Subject | null; onDone: () => void }) {
  const { t } = useTranslation();
  const form = useSchemaForm(schema, { name: subject?.name ?? '', name_hi: subject?.name_hi ?? '', code: subject?.code ?? '', group_name: subject?.group_name ?? '' });
  const save = useSave(subjectLists, onDone);
  return (
    <Form form={form} onSubmit={async (values) => {
      await (subject ? api.patch(`/subjects/${subject.id}`, values) : api.post('/subjects', values));
      await save(t('subjects.saved', { name: values.name }));
    }}>
      <div className="grid gap-4 sm:grid-cols-2">
        <TextField name="name" label={t('fields.name')} />
        <TextField name="name_hi" label={t('subjects.nameHi')} lang="hi" optional />
        <TextField name="code" label={t('subjects.code')} optional />
        <TextField name="group_name" label={t('subjects.group')} hint={t('subjects.groupHint')} optional />
      </div>
      <SubmitButton>{t('common.save')}</SubmitButton>
    </Form>
  );
}

function Streams({ editable }: { editable: boolean }) {
  const { t } = useTranslation();
  const query = useData<Stream[]>('/streams');
  const [editing, setEditing] = useState<Stream | 'new' | null>(null);
  const remove = useAction((stream: Stream) => api.delete(`/streams/${stream.id}`), { success: t('streams.deleted'), refresh: ['/streams'] });
  return (
    <Card title={t('streams.title')} description={t('streams.purpose')} actions={editable && <Button variant="secondary" onClick={() => setEditing('new')}><Plus aria-hidden />{t('streams.add')}</Button>}>
      <Loaded query={query}>
        {(streams) => streams.length === 0 ? <p className="text-muted">{t('streams.empty')}</p> : (
          <ul className="divide-y divide-line">
            {streams.map((stream) => (
              <li key={stream.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                <span className="font-medium">{stream.name}</span>
                {editable && (
                  <span className="inline-flex gap-2">
                    <Button variant="secondary" size="sm" aria-label={t('common.editNamed', { name: stream.name })} onClick={() => setEditing(stream)}>{t('common.edit')}</Button>
                    <Confirm title={t('classes.deleteTitle', { name: stream.name })} action={t('classes.delete')} onConfirm={() => remove.mutateAsync(stream)}
                      trigger={<Button variant="secondary" size="sm" aria-label={t('classes.deleteNamed', { name: stream.name })}>{t('classes.delete')}</Button>}>{t('subjects.deleteHint')}</Confirm>
                  </span>
                )}
              </li>
            ))}
          </ul>
        )}
      </Loaded>
      <Modal open={editing !== null} onOpenChange={() => setEditing(null)} title={editing === 'new' ? t('streams.add') : t('streams.edit')}>
        {editing && <StreamForm stream={editing === 'new' ? null : editing} onDone={() => setEditing(null)} />}
      </Modal>
    </Card>
  );
}

function StreamForm({ stream, onDone }: { stream: Stream | null; onDone: () => void }) {
  const { t } = useTranslation();
  const form = useSchemaForm(z.object({ name: z.string().trim().min(1).max(64) }), { name: stream?.name ?? '' });
  const save = useSave(['/streams'], onDone);
  return (
    <Form form={form} onSubmit={async (values) => { await (stream ? api.patch(`/streams/${stream.id}`, values) : api.post('/streams', values)); await save(t('streams.saved', { name: values.name })); }}>
      <TextField name="name" label={t('fields.name')} hint={t('streams.hint')} />
      <SubmitButton>{t('common.save')}</SubmitButton>
    </Form>
  );
}
