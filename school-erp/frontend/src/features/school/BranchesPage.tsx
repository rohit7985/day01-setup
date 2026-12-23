import { useQueryClient } from '@tanstack/react-query';
import { Lock, Plus } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import { z } from 'zod';
import { useCan, useCanChange, useSchool } from '@/features/auth/session';
import { api } from '@/shared/api/client';
import { useList, useListState } from '@/shared/api/hooks';
import type { Branch } from '@/shared/api/types';
import { Button } from '@/shared/ui/button';
import { Modal } from '@/shared/ui/dialog';
import { Form, SelectField, SubmitButton, TextField, useSchemaForm } from '@/shared/ui/form';
import { Page } from '@/shared/ui/page';
import { StatusPill } from '@/shared/ui/status';
import { Badge, Notice } from '@/shared/ui/surface';
import { ListView } from '@/shared/ui/table';
import { optionalText, pinCode, udise } from './profileFields';

export function BranchesPage() {
  const { t } = useTranslation();
  const can = useCan();
  const change = useCanChange();
  const { modules } = useSchool();
  const state = useListState();
  const query = useList<Branch>('/branches', state.params);
  const [editing, setEditing] = useState<Branch | 'new' | null>(null);
  const multiple = modules.includes('multi_branch');
  return (
    <Page title={t('nav.branches')} purpose={t('branches.purpose')}
      action={multiple && change('branch.create') && <Button onClick={() => setEditing('new')}><Plus aria-hidden />{t('branches.add')}</Button>}>
      {!multiple && can('branch.create') && <Notice icon={Lock}>{t('branches.locked')}</Notice>}
      <ListView caption={t('nav.branches')} query={query} state={state} empty={{ title: t('branches.empty'), text: t('branches.purpose') }} columns={[
        { key: 'name', header: t('fields.name'), cell: (branch) => <span className="inline-flex flex-wrap items-center gap-2">{branch.name}{branch.is_primary && <Badge>{t('branches.main')}</Badge>}</span> },
        { key: 'code', header: t('branches.code'), cell: (branch) => branch.code },
        { key: 'city', header: t('profile.city'), cell: (branch) => branch.city ?? '—' },
        { key: 'status', header: t('fields.status'), cell: (branch) => <StatusPill status={branch.status} /> },
        ...(change('branch.update') ? [{ key: 'actions', header: t('fields.actions'), align: 'right' as const, cell: (branch: Branch) => <Button variant="secondary" size="sm" aria-label={t('common.editNamed', { name: branch.name })} onClick={() => setEditing(branch)}>{t('common.edit')}</Button> }] : []),
      ]} />
      <Modal open={editing !== null} onOpenChange={(open) => !open && setEditing(null)} title={editing === 'new' ? t('branches.add') : t('branches.edit')}>
        {editing && <BranchForm branch={editing === 'new' ? null : editing} onDone={() => setEditing(null)} />}
      </Modal>
    </Page>
  );
}

const schema = z.object({
  name: z.string().trim().min(1).max(255), code: z.string().trim().min(1).max(16), address_line1: optionalText(255), address_line2: optionalText(255),
  city: optionalText(100), state: optionalText(100), pin_code: pinCode, udise_code: udise, status: z.enum(['active', 'inactive']),
});

function BranchForm({ branch, onDone }: { branch: Branch | null; onDone: () => void }) {
  const { t } = useTranslation();
  const client = useQueryClient();
  const form = useSchemaForm(schema, {
    name: branch?.name ?? '', code: branch?.code ?? '', address_line1: branch?.address_line1 ?? '', address_line2: branch?.address_line2 ?? '',
    city: branch?.city ?? '', state: branch?.state ?? '', pin_code: branch?.pin_code ?? '', udise_code: branch?.udise_code ?? '', status: branch?.status ?? 'active',
  });
  return (
    <Form form={form} onSubmit={async (values) => {
      await (branch ? api.patch(`/branches/${branch.id}`, values) : api.post('/branches', values));
      await Promise.all(['/branches', '/dashboard', '/subscription'].map((path) => client.invalidateQueries({ queryKey: [path] })));
      toast.success(t('branches.saved', { name: values.name }));
      onDone();
    }}>
      <div className="grid gap-4 sm:grid-cols-2">
        <TextField name="name" label={t('fields.name')} />
        <TextField name="code" label={t('branches.code')} hint={t('branches.codeHint')} />
        <TextField name="address_line1" label={t('profile.line1')} optional className="sm:col-span-2" />
        <TextField name="address_line2" label={t('profile.line2')} optional className="sm:col-span-2" />
        <TextField name="city" label={t('profile.city')} optional />
        <TextField name="state" label={t('profile.state')} optional />
        <TextField name="pin_code" label={t('profile.pin')} inputMode="numeric" maxLength={6} optional />
        <TextField name="udise_code" label={t('profile.udise')} inputMode="numeric" optional />
        {!branch?.is_primary && <SelectField name="status" label={t('fields.status')} options={[['active', t('status.active')], ['inactive', t('status.inactive')]]} />}
      </div>
      <SubmitButton>{t('branches.save')}</SubmitButton>
    </Form>
  );
}
