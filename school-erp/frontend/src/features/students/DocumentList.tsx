import { useRef } from 'react';
import { useTranslation } from 'react-i18next';
import { api } from '@/shared/api/client';
import { useAction, useData } from '@/shared/api/hooks';
import { formatDate } from '@/shared/lib/format';
import { Button } from '@/shared/ui/button';
import { Confirm } from '@/shared/ui/dialog';
import { Loaded } from '@/shared/ui/states';
import { Badge } from '@/shared/ui/surface';
import type { StudentDocument } from './types';

/** Papers of a student or an application: upload, download, tick as checked, delete. */
export function DocumentList({ list, item, canUpload, canCheck }: { list: string; item: (id: number) => string; canUpload: boolean; canCheck: boolean }) {
  const query = useData<StudentDocument[]>(list);
  return <Loaded query={query} rows={2}>{(documents) => <DocumentRows {...{ documents, item, canUpload, canCheck }} upload={list} refresh={[list]} />}</Loaded>;
}

export function DocumentRows({ documents, item, upload, refresh, canUpload, canCheck, requirements = [] }: {
  documents: StudentDocument[]; item: (id: number) => string; upload: string; refresh: string[]; canUpload: boolean; canCheck: boolean; requirements?: { id: number; name: string }[];
}) {
  const { t } = useTranslation();
  const form = useRef<HTMLFormElement>(null);
  const add = useAction((body: FormData) => api.post(upload, body), { success: t('documents.added'), refresh, onDone: () => form.current?.reset() });
  const check = useAction((row: StudentDocument) => api.patch(item(row.id), { verified: row.verified_at === null }), { success: t('documents.saved'), refresh });
  const remove = useAction((row: StudentDocument) => api.delete(item(row.id)), { success: t('documents.deleted'), refresh });
  const download = useAction((row: StudentDocument) => api.download(item(row.id)));
  return (
    <div className="space-y-5">
      {documents.length === 0 ? <p className="text-muted">{t('documents.empty')}</p> : (
        <ul className="divide-y divide-line">
          {documents.map((row) => (
            <li key={row.id} className="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0">
              <div><p className="flex flex-wrap items-center gap-2 font-medium">{row.title}{row.verified_at ? <Badge tone="green">{t('documents.checked')}</Badge> : <Badge tone="amber">{t('documents.unchecked')}</Badge>}</p>
                <p className="text-sm text-muted">{formatDate(row.created_at)} · {t('documents.size', { size: Math.max(1, Math.round(row.size_bytes / 1024)) })}</p></div>
              <div className="flex flex-wrap gap-2">
                <Button variant="secondary" size="sm" aria-label={t('documents.downloadNamed', { name: row.title })} onClick={() => download.mutate(row)}>{t('documents.download')}</Button>
                {canCheck && <Button variant="secondary" size="sm" aria-label={t(row.verified_at ? 'documents.uncheckNamed' : 'documents.checkNamed', { name: row.title })} onClick={() => check.mutate(row)}>{t(row.verified_at ? 'documents.uncheck' : 'documents.check')}</Button>}
                {canUpload && <Confirm title={t('classes.deleteTitle', { name: row.title })} action={t('classes.delete')} onConfirm={() => remove.mutateAsync(row)}
                  trigger={<Button variant="secondary" size="sm" aria-label={t('classes.deleteNamed', { name: row.title })}>{t('classes.delete')}</Button>}>{t('classes.deleteHint')}</Confirm>}
              </div>
            </li>
          ))}
        </ul>
      )}
      {canUpload && (
        <form ref={form} className="flex flex-wrap items-end gap-4 border-t border-line pt-5" onSubmit={(event) => {
          event.preventDefault();
          const body = new FormData(event.currentTarget);
          const wanted = requirements.find(({ id }) => String(id) === body.get('requirement_id'));
          if (wanted) body.set('title', wanted.name); else body.delete('requirement_id');
          if (!body.get('title')) body.set('title', (body.get('file') as File).name.slice(0, 100));
          add.mutate(body);
        }}>
          {requirements.length > 0 && (
            <label className="block w-full sm:w-52"><span className="mb-1 block font-medium">{t('documents.kind')}</span>
              <select name="requirement_id" className="h-11 w-full rounded-lg border border-control bg-surface px-3">{requirements.map(({ id, name }) => <option key={id} value={id}>{name}</option>)}<option value="">{t('documents.other')}</option></select>
            </label>
          )}
          {requirements.length === 0 && <label className="block w-full sm:w-52"><span className="mb-1 block font-medium">{t('documents.name')}</span><input name="title" maxLength={100} required className="h-11 w-full rounded-lg border border-control bg-surface px-3" /></label>}
          <label className="block w-full sm:w-72"><span className="mb-1 block font-medium">{t('documents.file')}</span><input required name="file" type="file" accept="application/pdf,image/png,image/jpeg" className="h-11 w-full rounded-lg border border-control bg-surface px-3 py-2 text-sm" /></label>
          <Button type="submit" variant="secondary" busy={add.isPending}>{t('documents.upload')}</Button>
        </form>
      )}
    </div>
  );
}
