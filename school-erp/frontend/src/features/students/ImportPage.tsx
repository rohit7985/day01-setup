import { useQuery } from '@tanstack/react-query';
import { Download } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import type { AcademicSession } from '@/features/academics/types';
import { api } from '@/shared/api/client';
import { useAction, useData } from '@/shared/api/hooks';
import { formatNumber } from '@/shared/lib/format';
import { Button } from '@/shared/ui/button';
import { Page } from '@/shared/ui/page';
import { Loaded } from '@/shared/ui/states';
import { Card, Notice } from '@/shared/ui/surface';
import { DataTable } from '@/shared/ui/table';
import type { StudentImport } from './types';

type Checked = StudentImport & { problems: { line: number; name: string; errors: string[] }[] };

/** Nothing is added until the person has seen what is wrong with the file. */
export function ImportPage() {
  const { t } = useTranslation();
  const years = useData<AcademicSession[]>('/academic-sessions');
  const [checked, setChecked] = useState<Checked | null>(null);
  const [started, setStarted] = useState(false);
  const template = useAction(() => api.download('/students/import/template'));
  const upload = useAction((body: FormData) => api.post<{ data: Checked }>('/students/import', body), { onDone: ({ data }) => { setChecked(data); setStarted(false); } });
  const confirm = useAction((id: number) => api.post(`/students/import/${id}/confirm`), { onDone: () => setStarted(true) });
  return (
    <Page title={t('import.title')} purpose={t('import.purpose')} back={{ to: '/students', label: t('nav.students') }}>
      <Card title={t('import.step1')} description={t('import.step1Hint')}>
        <Button variant="secondary" busy={template.isPending} onClick={() => template.mutate()}><Download aria-hidden />{t('import.template')}</Button>
      </Card>
      <Card title={t('import.step2')} description={t('import.step2Hint')}>
        <Loaded query={years} rows={1}>{(all) => <UploadForm years={all.filter(({ status }) => status !== 'closed')} busy={upload.isPending} onUpload={(body) => upload.mutate(body)} />}</Loaded>
      </Card>
      {checked && (
        <Card title={t('import.step3')} aria-live="polite">
          <div className="space-y-4">
            <Notice tone={checked.valid_rows === checked.total_rows ? 'green' : 'amber'}>{t('import.result', { valid: formatNumber(checked.valid_rows), total: formatNumber(checked.total_rows) })}</Notice>
            {checked.problems.length > 0 && !started && (
              <DataTable caption={t('import.problems')} rows={checked.problems.map((problem) => ({ id: problem.line, ...problem }))} columns={[
                { key: 'line', header: t('import.line'), cell: (row) => row.line }, { key: 'name', header: t('fields.name'), cell: (row) => row.name || '—' },
                { key: 'errors', header: t('import.problems'), cell: (row) => row.errors.join(' ') },
              ]} />
            )}
            {started ? <Progress id={checked.id} />
              : checked.valid_rows > 0 && <Button busy={confirm.isPending} onClick={() => confirm.mutate(checked.id)}>{t('import.confirm', { count: checked.valid_rows })}</Button>}
          </div>
        </Card>
      )}
    </Page>
  );
}

function UploadForm({ years, busy, onUpload }: { years: AcademicSession[]; busy: boolean; onUpload: (body: FormData) => void }) {
  const { t } = useTranslation();
  const form = useRef<HTMLFormElement>(null);
  return (
    <form ref={form} className="flex flex-wrap items-end gap-4" onSubmit={(event) => { event.preventDefault(); onUpload(new FormData(event.currentTarget)); }}>
      <label className="block w-full sm:w-52"><span className="mb-1 block font-medium">{t('years.year')}</span>
        <select name="academic_session_id" defaultValue={years.find(({ status }) => status === 'current')?.id} className="h-11 w-full rounded-lg border border-control bg-surface px-3">
          {years.map(({ id, name }) => <option key={id} value={id}>{name}</option>)}
        </select>
      </label>
      <label className="block w-full sm:w-80"><span className="mb-1 block font-medium">{t('import.file')}</span>
        <input required name="file" type="file" accept=".xlsx,.csv" className="h-11 w-full rounded-lg border border-control bg-surface px-3 py-2 text-sm" />
      </label>
      <Button type="submit" busy={busy}>{t('import.check')}</Button>
    </form>
  );
}

function Progress({ id }: { id: number }) {
  const { t } = useTranslation();
  const query = useQuery({
    queryKey: [`/students/import/${id}`], queryFn: async () => (await api.get<{ data: StudentImport }>(`/students/import/${id}`)).data,
    refetchInterval: ({ state }) => (state.data === undefined || state.data.status === 'running' ? 2000 : false),
  });
  const finished = query.data?.status === 'done';
  const refresh = useAction(async () => undefined, { refresh: ['/students', '/dashboard', '/reports'] });
  const { mutate } = refresh;
  useEffect(() => { if (finished) mutate(); }, [finished, mutate]);
  if (finished) return <Notice tone="green" role="status" action={<Button asChild variant="secondary"><Link to="/students">{t('import.see')}</Link></Button>}>{t('import.done', { count: query.data?.created_rows })}</Notice>;
  if (query.data?.status === 'failed') return <Notice tone="red" role="alert">{t('import.failed')}</Notice>;
  return <Notice role="status">{t('import.running')}</Notice>;
}
