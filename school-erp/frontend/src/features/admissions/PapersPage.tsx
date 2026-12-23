import { Plus } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { z } from 'zod';
import { useSave } from '@/features/academics/useSave';
import { useCanChange } from '@/features/auth/session';
import { chosenId } from '@/features/students/fields';
import { api } from '@/shared/api/client';
import { useAction, useData } from '@/shared/api/hooks';
import i18n from '@/shared/i18n';
import { Button } from '@/shared/ui/button';
import { Confirm, Modal } from '@/shared/ui/dialog';
import { CheckField, Form, SelectField, SubmitButton, TextField, useSchemaForm } from '@/shared/ui/form';
import { Page } from '@/shared/ui/page';
import { Loaded, Message } from '@/shared/ui/states';
import { DataTable } from '@/shared/ui/table';
import { useLevels } from './fields';
import type { Paper } from './types';

/** Which papers each class must bring. */
export function PapersPage() {
  const { t } = useTranslation();
  const editable = useCanChange()('school.settings.update');
  const query = useData<Paper[]>('/document-requirements');
  const [editing, setEditing] = useState<Paper | 'new' | null>(null);
  const remove = useAction((row: Paper) => api.delete(`/document-requirements/${row.id}`), { success: t('papers.deleted'), refresh: ['/document-requirements', '/applications'] });
  const add = editable && <Button onClick={() => setEditing('new')}><Plus aria-hidden />{t('papers.add')}</Button>;
  return (
    <Page title={t('papers.title')} purpose={t('papers.purpose')} back={{ to: '/applications', label: t('nav.applications') }} action={add}>
      <Loaded query={query}>
        {(rows) => rows.length === 0 ? <Message title={t('papers.empty')}>{t('papers.emptyHint')}</Message> : (
          <DataTable caption={t('papers.title')} rows={rows} columns={[
            { key: 'name', header: t('fields.name'), cell: (row) => row.name },
            { key: 'classes', header: t('nav.classes'), cell: (row) => t('papers.range', { from: row.from_level, to: row.to_level }) },
            { key: 'needed', header: t('papers.needed'), cell: (row) => t(row.is_mandatory ? 'papers.yes' : 'papers.no') },
            ...(editable ? [{ key: 'actions', header: t('fields.actions'), align: 'right' as const, cell: (row: Paper) => (
              <span className="inline-flex flex-wrap justify-end gap-2">
                <Button variant="secondary" size="sm" aria-label={t('common.editNamed', { name: row.name })} onClick={() => setEditing(row)}>{t('common.edit')}</Button>
                <Confirm title={t('classes.deleteTitle', { name: row.name })} action={t('classes.delete')} onConfirm={() => remove.mutateAsync(row)}
                  trigger={<Button variant="secondary" size="sm" aria-label={t('classes.deleteNamed', { name: row.name })}>{t('classes.delete')}</Button>}>{t('papers.deleteHint')}</Confirm>
              </span>
            ) }] : []),
          ]} />
        )}
      </Loaded>
      <Modal open={editing !== null} onOpenChange={() => setEditing(null)} title={t(editing === 'new' ? 'papers.add' : 'papers.edit')}>{editing && <PaperForm paper={editing === 'new' ? null : editing} onDone={() => setEditing(null)} />}</Modal>
    </Page>
  );
}

const schema = z.object({ name: z.string().trim().min(1).max(100), from_level: chosenId, to_level: chosenId, is_mandatory: z.boolean() })
  .refine((values) => values.to_level >= values.from_level, { path: ['to_level'], error: () => i18n.t('papers.order') });

function PaperForm({ paper, onDone }: { paper: Paper | null; onDone: () => void }) {
  const { t } = useTranslation();
  const levels = useLevels();
  const form = useSchemaForm(schema, { name: paper?.name ?? '', from_level: String(paper?.from_level ?? 1), to_level: String(paper?.to_level ?? 12), is_mandatory: paper?.is_mandatory ?? true });
  const save = useSave(['/document-requirements', '/applications'], onDone);
  return (
    <Form form={form} onSubmit={async (values) => { await (paper ? api.patch(`/document-requirements/${paper.id}`, values) : api.post('/document-requirements', values)); await save(t('papers.saved')); }}>
      <TextField name="name" label={t('fields.name')} hint={t('papers.nameHint')} />
      <div className="grid gap-4 sm:grid-cols-2"><SelectField name="from_level" label={t('papers.from')} options={levels} /><SelectField name="to_level" label={t('papers.to')} options={levels} /></div>
      <CheckField name="is_mandatory" label={t('papers.mandatory')} />
      <SubmitButton>{t('common.save')}</SubmitButton>
    </Form>
  );
}
