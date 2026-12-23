import { useQueryClient } from '@tanstack/react-query';
import { Check } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useNavigate, useParams } from 'react-router-dom';
import { toast } from 'sonner';
import { z } from 'zod';
import { useCanChange, useSchool } from '@/features/auth/session';
import { api } from '@/shared/api/client';
import { useAction, useData } from '@/shared/api/hooks';
import type { Role } from '@/shared/api/types';
import { Button } from '@/shared/ui/button';
import { Confirm } from '@/shared/ui/dialog';
import { CheckGroup, Form, SubmitButton, TextArea, TextField, useSchemaForm } from '@/shared/ui/form';
import { Page } from '@/shared/ui/page';
import { Loaded, Message } from '@/shared/ui/states';
import { Card, Notice } from '@/shared/ui/surface';
import { permissionLabel } from './permissions';

interface Catalogue { modules: Record<string, string[]>; owner_only: string[] }

export function NewRolePage() {
  const { t } = useTranslation();
  const catalogue = useData<Catalogue>('/permissions');
  return <Page title={t('roles.create')} purpose={t('roles.createHint')} back={{ to: '/roles', label: t('nav.roles') }}><Loaded query={catalogue}>{(data) => <RoleForm catalogue={data} />}</Loaded></Page>;
}

export function RolePage() {
  const { t } = useTranslation();
  const id = Number(useParams().id);
  const manage = useCanChange()('role.manage');
  const navigate = useNavigate();
  const roles = useData<Role[]>('/roles');
  const catalogue = useData<Catalogue>('/permissions');
  const role = roles.data?.find((candidate) => candidate.id === id);
  const remove = useAction(() => api.delete(`/roles/${id}`), { success: t('roles.deleted'), refresh: ['/roles', '/roles/assignable'], onDone: () => void navigate('/roles') });
  const back = { to: '/roles', label: t('nav.roles') };
  if (roles.data && !role) return <Page title={t('errors.notFoundTitle')} back={back}><Message title={t('roles.missing')} /></Page>;
  return (
    <Page title={role?.name ?? t('roles.role')} purpose={role?.description ?? undefined} back={back}
      action={role && !role.is_system && manage && (
        <Confirm trigger={<Button variant="secondary">{t('roles.delete')}</Button>} title={t('roles.deleteTitle', { name: role.name })} action={t('roles.delete')} onConfirm={() => remove.mutateAsync()}>{t('roles.deleteText')}</Confirm>
      )}>
      <Loaded query={catalogue}>
        {(data) => role ? (role.is_system || !manage ? <>
          {role.is_system && <Notice>{t('roles.standardNotice')}</Notice>}
          <PermissionList catalogue={data} held={role.permissions ?? []} />
        </> : <RoleForm key={role.id} catalogue={data} role={role} />) : null}
      </Loaded>
    </Page>
  );
}

function PermissionList({ catalogue, held }: { catalogue: Catalogue; held: string[] }) {
  const { t } = useTranslation();
  return (
    <div className="grid items-start gap-4 lg:grid-cols-2">
      {Object.entries(catalogue.modules).map(([module, permissions]) => {
        const granted = permissions.filter((permission) => held.includes(permission));
        return granted.length > 0 && (
          <Card key={module} title={t(`permissionModules.${module}` as 'permissionModules.school')}>
            <ul className="space-y-1.5">{granted.map((permission) => <li key={permission} className="flex gap-2"><Check className="mt-1 size-4 shrink-0 text-green" aria-hidden />{permissionLabel(permission)}</li>)}</ul>
          </Card>
        );
      })}
    </div>
  );
}

const schema = z.object({ display_name: z.string().trim().min(1).max(100), description: z.string().trim().max(500).transform((value) => value || null), permissions: z.array(z.string()).min(1) });

function RoleForm({ catalogue, role }: { catalogue: Catalogue; role?: Role }) {
  const { t } = useTranslation();
  const client = useQueryClient();
  const navigate = useNavigate();
  const owner = useSchool().roles.some(({ slug }) => slug === 'school_owner');
  const form = useSchemaForm(schema, { display_name: role?.name ?? '', description: role?.description ?? '', permissions: role?.permissions ?? [] });
  return (
    <Form form={form} onSubmit={async (values) => {
      const { data } = await (role ? api.patch<{ data: Role }>(`/roles/${role.id}`, values) : api.post<{ data: Role }>('/roles', values));
      await Promise.all(['/roles', '/roles/assignable', '/members'].map((path) => client.invalidateQueries({ queryKey: [path] })));
      toast.success(t('roles.saved', { name: data.name }));
      void navigate('/roles');
    }}>
      <Card>
        <div className="max-w-xl space-y-4">
          <TextField name="display_name" label={t('roles.name')} maxLength={100} />
          <TextArea name="description" label={t('roles.description')} rows={2} optional />
        </div>
      </Card>
      <div className="grid items-start gap-4 lg:grid-cols-2">
        {Object.entries(catalogue.modules).map(([module, permissions]) => {
          // Owner-only permissions show to others only when the role already has them.
          const offered = permissions.filter((permission) => owner || !catalogue.owner_only.includes(permission) || role?.permissions?.includes(permission));
          return offered.length > 0 && (
            <Card key={module}><CheckGroup name="permissions" label={t(`permissionModules.${module}` as 'permissionModules.school')} options={offered.map((permission) => [permission, permissionLabel(permission)])} className="sm:grid-cols-1" /></Card>
          );
        })}
      </div>
      {form.formState.errors.permissions && <Notice tone="red" role="alert">{t('roles.needsPermission')}</Notice>}
      <SubmitButton>{t(role ? 'roles.save' : 'roles.create')}</SubmitButton>
    </Form>
  );
}
